# Email Verification OTP Repair Report

## Current implementation notes

- New registration verification codes are stored with `password_hash()`; verification uses `password_verify()`.
- Legacy active HMAC-SHA256 codes remain verifiable during the transition.
- Eligible student sign-ins use a separate `LOGIN` challenge through the same email-verification service; the authenticated session and remember token are created only after code verification.
- Registration submissions are limited to five per IP address per 15 minutes using the existing `login_attempts` table. The namespaced, hashed identifier does not overlap with login identifiers.
- New student records remain email-unverified and Student ID verification pending until Gmail verification and Campus Security review are complete. Admin review is not an additional student-access prerequisite.
- No migration is needed for the code-hash change: the existing `email_verifications.code_hash CHAR(64)` column fits the 60-character bcrypt hash.

## Root cause

The exact invalid-code behavior was caused by cross-purpose and challenge-context mismatches:

1. Registration email verification and login verification used the same verification table and could be confused by challenge lookup.
2. Resend generated a new challenge token but could leave the normal PHP-session fallback holding the old token.
3. The active record lookup was scoped by account and challenge hash, but no explicit email address was stored with each record for ownership validation.
4. The frontend could treat expiration as a generic invalid code.

The original keyed HMAC design was replaced for newly generated codes by password hashing. HMAC verification remains only as a backwards-compatible fallback for existing active codes; codes are never stored as plaintext.

## Files modified

- `api/auth/register.php`
- `api/auth/login.php`
- `api/auth/logout.php`
- `api/auth/student-verification.php`
- `config/mail.php`
- `includes/email-verification.php`
- `register.php`
- `logout.php`
- `staff/student-id-verification.php`
- `student-verify.php`
- `database/migrations/20261202_email_verification_email_address.sql`

## Database changes

Added to `email_verifications`:

- `email_address VARCHAR(120) NULL`
- Account/purpose/email/expiration index

Existing rows were populated from the associated user email.

## OTP lifecycle repair

- Six-digit codes remain generated with `random_int()` and padded as strings.
- New codes are hashed with `password_hash()` and associated with:
  - User ID
  - Email address
  - `EMAIL` or `LOGIN` purpose
  - Challenge hash
  - Session hash
  - Expiration
- Legacy HMAC-SHA256 hashes are still accepted for existing active codes.
- Resend invalidates old records for the same account and purpose, generates a fresh token and code, sends that exact code, and synchronizes the PHP session and auth context.
- Verification lookup uses account, challenge hash, purpose context, active state, and email address.
- Expired codes receive a separate expired-code response.
- Incorrect codes increase attempt count and receive a clear incorrect-code message.
- Attempt limits revoke the challenge.
- Successful use marks the row used and only then updates email verification or creates login authentication.
- Leading zeros are preserved by string normalization and the six-digit numeric input.

## Database findings

- Live schema confirmed `email_address` exists.
- Live purpose counts showed 177 `EMAIL` records and 2 `LOGIN` records.
- Live active-row check found rows for users 181, 180, 177, 176, 67, and 46 with matching stored/account email addresses.
- Several active records shown by the query were expired according to MySQL time.
- No plaintext OTP values were accessed or printed.

## Tests performed

- PHP syntax passed for the verification endpoint, OTP helper, and verification page.
- `student-verify.php?portal=student` returned HTTP 200.
- Live schema and purpose checks passed.
- Live active-row account/email consistency passed.
- Database migration rerun safely showed the email-address column already existed.

## Tests not performed

- Live SMTP delivery to a real mailbox.
- Correct code submission received from email.
- Leading-zero code submission.
- Incorrect, expired, resend, wrong-account, wrong-purpose, and double-submit browser tests.
- Real registration-to-email-verification completion.

The exact browser/SMTP workflow requires a real student account and mailbox and was not claimed as live-tested.

## Backups

- Source: `backup/otp-verification-source-20261202-162730.zip`
- Database: `backup/otp-verification-20261202-162730.sql`
