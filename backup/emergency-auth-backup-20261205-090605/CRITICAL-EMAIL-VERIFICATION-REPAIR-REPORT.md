# Critical Email Verification Repair Report

## Current implementation notes

- Newly issued six-digit registration codes use `password_hash()` and are checked with `password_verify()`; legacy active HMAC-SHA256 codes remain supported.
- Eligible student sign-ins receive a fresh, separate `LOGIN` challenge through the shared email service; session creation and remember-me token issuance happen only after successful code verification.
- Registration submissions are limited to five per IP address per 15 minutes using the existing `login_attempts` table.
- Newly registered students still need verified email and Campus Security Student ID verification before student portal access. Admin review is not a second access gate.
- No migration is needed for the updated code hash because the existing `email_verifications.code_hash CHAR(64)` column fits bcrypt output.

## Root cause shown by screenshot and live database

The screenshot showed a genuinely expired active challenge:

- Student 28 challenge 181 expired at `2026-12-02 16:24:20`.
- At the screenshot/check time, MySQL reported `NOW()` later than expiration.
- The resend flow could leave the browser/tab challenge mismatched or revoke the wrong record.
- Registration and login verification used shared challenge infrastructure without enough resend synchronization.
- SMTP failure could revoke the newly created record but could also leave the old/new lifecycle inconsistent.

The system now keeps old still-valid codes when a new send fails and revokes older codes only after successful email delivery.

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
- `database/smart_campus.sql`

## Verification lifecycle

### Registration

- Registration creates an `EMAIL` challenge.
- The account remains pending.
- The code is generated with `random_int()`, padded to six characters, and securely hashed. New codes use `password_hash()`; legacy active HMAC-SHA256 hashes remain verifiable.
- The email address is stored on the verification record.
- SMTP sends the exact generated code.
- Only after successful SMTP delivery are older active `EMAIL` challenges revoked.

### Login

- Login creates a `LOGIN` challenge only after registration eligibility checks.
- Registration email verification never creates an authenticated student session.
- Login verification rechecks active account, email, Student ID, and Security approval states before authenticating.

### Resend

- Resend identifies the account-bound purpose from the active record.
- A new challenge token and code are generated.
- A failed email delivery preserves the previous still-valid record.
- Successful delivery revokes older active records for the same account and purpose.
- The PHP session and tab auth context receive the fresh challenge hash.

### Verification page

- Server expiration remains authoritative.
- Browser countdown is only a visual indicator.
- Numeric input strips whitespace and non-digits and is limited to six characters.
- Leading zeros remain intact.
- Already-verified accounts receive a safe continuation response.

## Live findings

- PHP syntax passed for registration, login, verification endpoint, OTP helper, and verification page.
- Verification and registration routes returned HTTP 200.
- The live database contains an `email_address` field on verification records.
- Recent verification events show:
  - `CODE_SENT`
  - `CODE_FAILED`
  - `CODE_VERIFIED`
- Active challenge 181 for user 28 was expired at screenshot-time.
- Active challenge 180 for user 10 was expired at screenshot-time.
- No plaintext verification codes were read or printed.

## SMTP

- SMTP credentials could not be treated as successful delivery without a live send.
- Email-delivery success/failure behavior is now handled server-side.
- SMTP credential values were not exposed.

## Tests not performed

- Receiving and entering a fresh live email code.
- Leading-zero browser submission.
- Live resend with SMTP.
- Wrong-account and wrong-purpose codes.
- Double-click Verify and Resend.
- Real account continuation into the Student Dashboard.

These require a real mailbox and browser session.

## Backup

- Source: `backup/otp-verification-source-20261202-162730.zip`
- Database: `backup/otp-verification-20261202-162730.sql`
