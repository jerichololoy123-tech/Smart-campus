# Smart Campus HTTP 500 Investigation

Audit date: 2026-12-06 (Asia/Manila)

## Result

No HTTP 500 was reproduced in the local smoke requests performed for this audit. Therefore, there is no verified root cause or production repair to claim. Hostinger PHP/application error logs and failing production requests were not available in the current session, so the reported production HTTP 500 remains unresolved.

## Local request results

| Request | Result | Interpretation |
|---|---:|---|
| `/` | 200 | Local homepage rendered. |
| `/login.php` | 200 | Local login page rendered. |
| `/student-verify.php` | 302 to student login | Expected without an active student verification context. |
| Student dashboard | 302 to student login | Expected anonymous authorization redirect. |
| Office A dashboard | 302 to staff login | Expected anonymous authorization redirect. |
| Campus Security dashboard | 302 to security login | Expected anonymous authorization redirect. |
| Admin dashboard | 302 to admin login | Expected anonymous authorization redirect. |
| `/api/auth/csrf.php?portal=...` | 200 for all four portals | The portal context is required. A request without it returned 400 as designed. |
| Anonymous protected API samples | 401 | Expected without authentication. |
| CSS and main JavaScript | 200 | Local static assets served. |
| `/uploads/` | 403 | Direct access denied by the local upload rules. |

The checks used local `http://localhost/smart-campus/`; none queried Hostinger.

## Relevant error handling inspected

- `includes/bootstrap.php` logs invalid environment/public URL configuration, production upload path failures, and session path failures, and sends generic configuration errors.
- `config/database.php` validates production DB settings and remote TLS requirements. It logs PDO/configuration exception text server-side and returns a generic API error payload or generic page text.
- The inspected production branches require HTTPS, a writable external upload directory, and a writable external session directory.

No source change was made to these handlers in this audit because no production log entry or failing production request identified a repairable cause. Hostinger logs must be inspected before assigning a production root cause.

## Verification limitation

This report does not claim that all routes, authenticated actions, SQL queries, or production requests were exercised. Browser-side authenticated workflows and the reported live 500 were not reproduced. Preserve the relevant timestamp, URL, and Hostinger error-log entry for a targeted follow-up; redact secrets and personal information before sharing logs.
