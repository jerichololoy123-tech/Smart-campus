# HTTP 401 and HTTP 501 Investigation

Audit date: 2026-12-06 (Asia/Manila)  
Environment tested: local XAMPP/PHP 8.2.12 and local `smart_campus` database. Hostinger Network responses and logs were not available.

## Findings

### HTTP 401

The application intentionally returns 401 for invalid login credentials and for missing, invalid, revoked, or expired authentication contexts. Protected API routes are backed by the current user's server-validated MySQL record and role; JavaScript session storage is only transport for a server-issued per-tab context. Local anonymous API requests returned 401, and local blank login submissions with a valid portal PHP-session cookie and CSRF token reached input validation and returned 422 for Student, Office A, Campus Security, and Admin.

One incorrect 401 condition was identified and repaired. When a valid tab auth context was used against a different portal, `current_user()` returned null due to portal mismatch. `middleware/auth.php` then returned 401 before checking the already-valid token's portal. Page requests already classified this as 403. API requests now do the same and return JSON `PORTAL_CONTEXT_MISMATCH`/403. This avoids treating valid but wrong-portal access as a sign-in expiry and does not grant access.

Other production 401 causes cannot be determined without the actual URL, response body, request headers/cookies, and Hostinger log entry. Production domain canonicalization, `APP_PUBLIC_URL`, browser cookie behavior, account status, and production auth-context state remain unverified.

### HTTP 501

No PHP or JavaScript source in the application contains an HTTP 501 response. The application uses method guards that return JSON 405; the Hostinger 501 was not reproduced locally. Therefore its responding layer (Hostinger proxy/WAF, Apache, PHP handler, or another intermediary) and exact cause remain unconfirmed.

Potential causes to distinguish from the browser Network panel include an incorrect/legacy endpoint path, an unexpected HTTP method, an origin mismatch causing an `OPTIONS` preflight, or a hosting/server handler response. These are possibilities, not confirmed diagnoses. Frontend code inspected here uses same-origin fetch credentials and GET/POST for the checked workflows; the live request must be captured before selecting a production repair.

## Request-path checks

- `assets/js/portal-context.js` scopes same-origin application paths with the active portal, uses `credentials: "same-origin"`, and attaches server-issued `X-Smart-Auth-Context` and `X-Smart-CSRF` headers when the tab context is available.
- `assets/js/app.js` uses POST for forms and one-click actions, includes the session CSRF token, handles non-2xx JSON responses, and does not show success when `body.ok` is false.
- PHP `request_input()` accepts JSON bodies and normal form fields. `json_response()` sets the JSON content type and requested status. `require_method()` returns 405 for unsupported verbs when reached.
- Local login CSRF cookies were accepted for all four portal form flows. The local cookie was host-only, path-scoped to `/smart-campus`, HttpOnly, and SameSite=Lax. Secure is enabled by the production bootstrap; local HTTP correctly omitted Secure. No cookie domain is hard-coded.
- No migration or database schema issue was found in the targeted tests. Temporary auth-context rows used by the direct API-route checks were inside transactions and rolled back.

## Files and endpoints

- Changed PHP: `middleware/auth.php`.
- Changed JavaScript: none. Inspected: `assets/js/portal-context.js`, `assets/js/app.js`, plus referenced workflow fetch clients.
- Affected API behavior verified through: `api/auth/me.php`, `api/user-settings.php`, `api/auth/login.php`, and `api/auth/csrf.php`.
- No reported production endpoint could be matched to the Hostinger 501 without its actual Network URL and response headers.

## Tests performed

- 16 role-to-portal authorization matrix cases: passed (four roles, four portal contexts).
- Rollback-only API route checks: matching context returned 200 for all four portals; valid wrong-portal context returned 403 for all four roles; missing/invalid and expired contexts returned 401.
- Invalid CSRF on authenticated local API route: 403.
- Correct PHP-session cookie plus login CSRF with blank credentials: 422 at credential validation for all four login contexts.
- Anonymous protected API samples: 401.
- Unsupported methods against public GET/POST auth endpoints: JSON 405.
- PHP lint on changed middleware: passed. `assets/js/portal-context.js` and `assets/js/app.js` Node syntax checks: passed.
- Local landing/login, CSS, and JavaScript smoke requests: 200; protected portal pages redirect to the corresponding login.
- Application source scan for HTTP 501 response strings: zero matches.

## Not tested / remaining

- Real valid-password login and logout for existing accounts; no account credentials were submitted.
- Authenticated browser workflows for claims, custody, handover, report uploads, identity/email verification, messages, notifications, transfers, or admin actions.
- Desktop/mobile browser Network panel, Android/iOS, live Hostinger HTTP requests, production cookies, production session storage, Hostinger PHP logs, and actual 501 response headers.
- 501 is not certified fixed. No Hostinger deployment was made. Production `.env` values were not read or changed.
