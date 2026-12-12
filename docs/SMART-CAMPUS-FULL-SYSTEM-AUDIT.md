# Smart Campus Full System Audit

Audit date: 2026-12-06 (Asia/Manila)  
Project: existing PHP/PDO/MySQL Smart Campus application. This is a local audit; production behavior is not certified.

## Architecture and dependencies

- Public entry pages such as `index.php`, `login.php`, and `student-verify.php` load `includes/bootstrap.php`.
- The bootstrap loads environment configuration, then `config/database.php`, `includes/functions.php`, `includes/messaging.php`, and starts the portal-aware session.
- The single `new PDO(...)` construction found in application PHP is in `config/database.php`.
- Private portal pages use `middleware/auth.php` and `middleware/role.php`; endpoint-level access still needs route-by-route authorization review.
- Front-end assets are shared under `assets/css/` and `assets/js/`; `assets/js/app.js` handles shared form and interaction behavior.
- `api/` contains auth, account, report, claim, match, custody, transfer, notification, messaging, and protected file endpoints.
- `database/smart_campus.sql` defines the fresh schema; 62 migration files are present.
- Required PHP source count for this audit: 180 application PHP files (excluding backup/runtime/vendor/bundled PHPMailer trees).
- `composer.json` requires PHP >=8.0, PHPMailer `^6.9`, and Dotenv `^5.6`. No lock file or local Composer autoloader is present; bundled PHPMailer fallback exists.

## Portal audit

| Portal | Static/local evidence | Not established |
|---|---|---|
| Student | Dashboard and report/profile/claim/verification routes exist; anonymous dashboard redirects to student login. Local auth/session code enforces email and Student ID verification gates. | Complete login, OTP email delivery, uploads, claim submission, and cross-device journey were not executed. |
| Office A | `office-a/` pages include reports, claims, custody, release, matches, settings, and notifications; anonymous dashboard redirects to staff login. | Review, custody, handover, return, and release writes were not performed. |
| Office B / Campus Security | `staff/` pages include found-item intake, identity checks, transfer, custody, walk-ins, and reports; anonymous dashboard redirects to security login. | Real Student ID review and transfer workflows were not executed. |
| Admin | `admin/` pages include users, staff-facing reports, claims monitoring, announcements, settings, and audit logs; anonymous dashboard redirects to admin login. | Account/role management and administrative actions were not exercised. |

## Database audit

The existing read-only QA script connected to the local `smart_campus` database. It reported all 17 configured required tables present, zero missing required tables, and zero orphan rows in six checked references (student/user, lost/report item, found/report item, claim/found report, custody/item, release/claim). The claim withdrawal status check was present. This is a limited local integrity check, not a complete schema-to-query comparison and not a Hostinger check.

No migration or database write was run.

## API and workflow audit

Local unauthenticated samples behaved as expected: scoped CSRF initialization returned 200 for each portal; protected API samples returned 401 without credentials. Source inventory confirms API families for reports, claims, matches, found-item transfer, custody, releases, identity checks, messaging, notifications, and private files. The business workflows were not fully exercised with role-authenticated browser sessions.

The HTTP 401/501 follow-up found and corrected one API status-classification issue in `middleware/auth.php`: a valid context used for the wrong portal now returns JSON 403 instead of being mistaken for an expired context and returning 401. No source-generated 501 response was found. See [HTTP 401/501 investigation](HTTP-401-501-INVESTIGATION-REPORT.md).

## Images, uploads, and mobile

- The local upload tree denies direct access and disables script execution. Local direct `/uploads/` access returned 403.
- Upload validation and protected file endpoints exist in source. Actual Hostinger storage, private-file authorization, and image availability were not tested.
- Prior local mobile repairs removed camera-forcing `capture` attributes from 11 PHP forms and added missing filename/preview/clear behavior. Main JS syntax passes. Native Android/iOS chooser behavior remains untested.
- Prior responsive CSS repairs are documented in the root-level mobile report. No real device/browser viewport test was performed.

## Security review boundary

Inspected controls include prepared PDO configuration, HTML output escaping helper, CSRF helpers, auth/role middleware, dedicated portal session names, session cookie flags, server-side production path checks, protected upload rules, and file-serving endpoints. This source inspection is not a penetration test or a line-by-line review of every authorization branch. Password reset, OTP, rate limits, SQL injection resistance, XSS, CSRF, traversal, and role separation need authenticated adversarial tests before a security certification.

## Main unresolved items

- Hostinger production errors, PHP version/extensions, DB/TLS values, environment, storage permissions, dependency deployment, and live routes remain unverified.
- Full authenticated functional testing and real mobile testing remain outstanding.
- The reported production HTTP 500 has not been attributed to a confirmed log entry or reproduced failing request.
- No code or database change was made during this audit.
