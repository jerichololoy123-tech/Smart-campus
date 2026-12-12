# Emergency Authentication Repair Report

Date: 2026-12-05

## 1. Backup

- Timestamped project backup:
  `backup/emergency-auth-backup-20261205-090605/`
- Timestamped database dump:
  `backup/emergency-auth-backup-20261205-090605/smart_campus-20261205-090754.sql`
- Database backup size: 773663 bytes.
- No database records, accounts, passwords, uploads, reports, claims, or
  verification records were deleted or reset.

## 2. Actual root causes found

1. `current_user()` was bearer-context-only. It returned `null` for normal PHP
   navigations that did not carry `X-Smart-Auth-Context`, even when the login
   handler had already issued a valid context and set a PHP session.
2. The browser-side `setContext()` removed a successful login context when
   service-worker synchronization or controller readiness was unavailable.
   That could turn a valid backend login into HTTP 503 or redirect the user
   back to login.
3. The service worker was treated as an unconditional prerequisite for login
   instead of an optional per-tab isolation enhancement.
4. Student pending verification also depended on the bearer context during
   ordinary navigation. A server-side pending verification fallback was absent.
5. The database and account schema themselves were present and usable:
   - `smart_campus` connected successfully.
   - 20 users are active.
   - 16 student profiles are enrolled.
   - 13 of 16 student email addresses are verified.
   - 12 Student ID verifications are verified.
   - All password hashes have the 60-character bcrypt format.
   - No required tables or account/profile orphan relationships were missing.

The recurring login failure is therefore not a database-wide account/schema
failure. The primary verified implementation failure was the authentication
handoff from login through redirect and middleware.

## 3. Repair applied

- Added a server-side PHP-session compatibility fallback in
  `includes/functions.php`.
- The fallback stores only a database user ID, normalized role, and normalized
  portal. Identity is reloaded and validated from MySQL on every request.
- Added idle and absolute PHP-session fallback expiry checks.
- Added session regeneration when the fallback authentication identity changes.
- Added a server-side pending Student verification context for registration,
  email verification, and login OTP flows.
- Updated login, registration, Student verification, and logout handlers to
  bind or unbind the authoritative server-side contexts.
- Updated `portal-context.js` so service-worker absence does not discard a
  valid server-issued login context.
- Preserved service-worker per-client isolation when the worker is available.
- Updated HTML and API logout to revoke pending or active contexts and clear
  the PHP fallback identity.
- Updated conversation-event attribution to use `current_user()` instead of a
  legacy `$_SESSION['user_id']`.

Browser storage remains transport state only. Account identity is never accepted
from browser-supplied IDs or browser storage without MySQL context resolution.

## 4. Files modified

- `includes/functions.php`
- `includes/messaging.php`
- `api/auth/login.php`
- `api/auth/register.php`
- `api/auth/student-verification.php`
- `api/auth/logout.php`
- `student-verify.php`
- `logout.php`
- `assets/js/portal-context.js`

Supporting verification report:
- `AUTHENTICATION-EMERGENCY-REPAIR-20261205.md`

## 5. Session architecture

- Primary identity: database-backed `auth_contexts` bearer context for each tab.
- Compatibility identity: private PHP portal session containing
  `authenticated_user_id`, `authenticated_role`, and `authenticated_portal`.
- Bearer context takes precedence when a bearer header is present.
- Invalid bearer contexts do not fall back to an old PHP session identity.
- Without a valid bearer context, MySQL and the PHP fallback session are
  revalidated by `current_user()`.
- Pending Student verification is stored as a server-side context ID and
  challenge hash in the PHP session.
- PHP sessions remain portal-cookie-namespaced and are not used as identity
  proof by themselves.
- Logout revokes the active or pending server context and clears fallback state.

## 6. Multi-tab behavior

- When the service worker is available, independent contexts remain mapped to
  actual browser clients in IndexedDB and ordinary PHP requests carry the
  matching tab bearer context.
- A new tab is not inherited from its opener by the worker mapping.
- When the worker is unavailable, normal login can use the PHP-session
  compatibility fallback. This mode does not provide independent per-tab
  identity isolation.
- Browser storage/sessionStorage alone is not accepted as identity proof.
- Concurrent two-account browser testing remains not tested.

## 7. Test results

| Test | Status | Evidence |
|---|---|---|
| Complete project backup | PASS | Timestamped project copy created |
| Database export | PASS | 773663-byte SQL dump created |
| Database connection and schema | PASS | Live `smart_campus` database loaded |
| Required tables | PASS | No required tables missing |
| Account/profile relationships | PASS | Zero student, report, claim, custody, and release orphan counts |
| PHP syntax | PASS | 246 application PHP files linted |
| JavaScript syntax | PASS | Portal context and service worker scripts passed |
| 16 portal/role combinations | PASS | 16/16 rollback-only matrix cases passed |
| Four login pages | PASS | Student, Staff, Security, and Admin returned HTTP 200 |
| Invalid credentials - Student | PASS | HTTP 401 |
| Invalid credentials - Staff/Security/Admin | PASS | HTTP 429 when the shared invalid identifier triggered existing lockout protection |
| Anonymous protected routes | PASS | Student, Staff A, Security, and Admin routes reject/redirect without authentication |
| Missing tab context API | PASS | HTTP 401 |
| Real Student login | NOT TESTED | Valid account password and authorized browser test session unavailable |
| Real Staff login | NOT TESTED | Valid account password unavailable |
| Real Security login | NOT TESTED | Valid account password unavailable |
| Real Admin login | NOT TESTED | Valid account password unavailable |
| Two-tab account isolation | NOT TESTED | Requires simultaneous browser login credentials |
| Registration + OTP | NOT TESTED | Requires SMTP/inbox and account lifecycle testing |
| Logout browser lifecycle | NOT TESTED | Requires authenticated browser session |
| Full student workflow | NOT TESTED | Requires authenticated test account |
| Full Office A workflow | NOT TESTED | Requires authenticated Staff account |
| Full Office B workflow | NOT TESTED | Requires authenticated Security account |
| Full Admin workflow | NOT TESTED | Requires authenticated Admin account |

## 8. Database changes

- No database migration or destructive database change was made.
- Existing `auth_contexts`, verification, account, report, claim, custody,
  message, notification, and audit structures were preserved.

## 9. Security checks

- PASS: role-to-portal matrix.
- PASS: invalid credential rejection and login lockout.
- PASS: no orphaned student/profile relationships.
- PASS: unauthorized protected routes require authentication.
- PASS: bearer token is a random context resolved to a server-side account.
- PASS: CSRF protection remains in login and mutation handlers.
- PASS: invalid bearer context does not fall back to identity.
- NOT TESTED: live cross-account private-record tampering.
- NOT TESTED: live logout and session expiry in multiple tabs.
