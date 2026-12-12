# Email Verification and SMTP Repair Report

Date: 2026-12-04

## 1. Exact root cause

The live `.env` still contains `SMTP_PASSWORD=YOUR_NEW_GMAIL_APP_PASSWORD_HERE`, so SMTP configuration is intentionally blocked.

Before the repair, mail issuance attempted to continue and was reduced to the generic frontend message:

`We could not send your verification code right now. Please try again later.`

This was also confirmed in live `email_verification_events`:

- `SEND_FAILED`: 8
- `CODE_REQUESTED`: 188
- `CODE_SENT`: 180

## 2. Files inspected

- `config/mail.php`
- `includes/email-verification.php`
- `api/auth/register.php`
- `api/auth/login.php`
- `api/auth/student-verification.php`
- `includes/password-recovery.php`
- `admin/settings.php`
- `.env`
- `.env.example`
- PHPMailer source in `PHPMailer-master/src`

## 3. Files modified

- `config/mail.php`
  - SMTP readiness now validates host, port, secure mode, Gmail sender, and placeholder passwords.
  - PHPMailer uses bounded 20-second network timeouts.
  - SMTP debug output is server-log-only.
- `includes/email-verification.php`
  - SMTP readiness is checked before creating a verification record.
  - Send failures are classified as authentication, connection, TLS, or delivery problems.
  - Technical details are logged server-side without passwords or credentials.
  - Students receive clear, non-sensitive errors.
- `api/auth/register.php`
  - Registration now forwards the specific SMTP configuration/delivery error where applicable.

No database schema or verification-status records were changed.

## 4. Security improvements

- Placeholder passwords are blocked.
- SMTP credentials remain in `.env`, outside frontend JavaScript.
- Debug output never includes the SMTP password.
- Verification codes remain password-hashed.
- Existing codes are revoked when a new code is issued.
- Existing attempt, expiry, resend cooldown, and transaction protections remain intact.

## 5. XAMPP testing

- Registration page: PASS
- Email PHP syntax: PASS
- `config/mail.php` diagnostics: PASS
- `includes/email-verification.php` diagnostics: PASS
- SMTP readiness: BLOCKED because the Gmail App Password is still a placeholder
- Real Gmail delivery: NOT TESTED without a real authorized App Password

## 6. Hostinger testing

- Hostinger testing: NOT TESTED
- Required production values:
  - `APP_ENV=production`
  - HTTPS `APP_PUBLIC_URL`
  - Production database values
  - Writable external or protected upload directory
  - Valid Gmail App Password
  - Gmail sender authorization and DNS SPF/DKIM/DMARC as applicable

## 7. Remaining manual setup

1. Generate a new Gmail App Password after revoking any previously exposed password.
2. Set `SMTP_PASSWORD` in the protected server `.env`.
3. Keep `SMTP_USERNAME` and `SMTP_FROM_EMAIL` set to the authorized Gmail account.
4. Test registration, resend, incorrect code, expired code, and login verification.
5. Repeat the real delivery test on Hostinger.
