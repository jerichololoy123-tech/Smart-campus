# Independent Multi-Tab Authentication Repair

## Root cause

The warning came from a conflict guard in `api/auth/login.php`. It compared the
new account with `$_SESSION['user_id']` and returned HTTP 409 when they differed.
The original guard is preserved in
`backup/tab-auth-navigation-pre-20261204/api/auth/login.php` for reference.

Portal cookies such as `SC_STUDENT` are shared by every tab in the same portal.
The prior tab token was attached to Fetch requests, but regular PHP navigation,
forms, refreshes, and file requests did not consistently carry it. PHP then
resolved the shared session identity, so removing only the warning would still
have let tabs switch accounts.

The login-form expiry error had a second, direct cause: API portal resolution
used the `Referer` header to choose the PHP session namespace and fell back to
`public` whenever that header was absent. Some Fetch requests omit `Referer`, so
the login handler checked `login_csrf_public` while the page had generated
`login_csrf_student`. The explicit `portal` query was already present but was
ignored in that case. The resolver now uses the validated portal query only to
select that portal's CSRF namespace when no same-origin referrer is available;
the server still derives identity and role from the tab token and database.

## New authentication flow

1. Login checks the existing password, role, account status, student email
   verification, and Campus Security student-ID verification rules.
2. PHP creates a random 256-bit tab token and CSRF secret. It stores SHA-256
   hashes, the database user ID, portal, expiry, and status in the existing
   `auth_contexts` table.
3. The current tab stores its bearer token in `sessionStorage`. The service
   worker also keeps the context against that browser client ID in IndexedDB so
   that normal PHP requests can carry the token.
4. `portal-context.js` attaches the context and CSRF headers to Fetch calls.
   The service worker attaches them to same-origin `.php` navigation, form,
   image, and file requests. For same-tab navigation and refresh it uses the
   replacing client ID and assigns the context to the resulting page client.
5. A newly opened tab has no replacing client ID, so it does not inherit the
   opener's context. If the browser copied `sessionStorage`, the new client has
   no matching worker record and the copied token is cleared before Fetch use.
6. `current_user()` resolves the server-side context on protected requests,
   then loads the account and role from MySQL. JavaScript-supplied IDs and roles
   are not used as authentication proof.

The PHP session cookie remains shared per portal but now carries anonymous CSRF
and short-lived non-identity form state only. Legacy session user IDs are
cleared. Login, email change, password change, and logout no longer rotate or
destroy that shared PHP session. Audit and file-owner defaults now use the
validated tab identity.

## Independent logout and shared data

`logout.php` and `api/auth/logout.php` revoke only the token presented by the
current tab. They do not destroy the PHP session or revoke other tabs' tokens.
Pending student verification contexts can also be cancelled from their own tab.

All tabs continue using the application's existing PDO connection and MySQL
database. Student ownership, staff roles, and admin permissions remain enforced
by the existing middleware and record-level checks. Protected HTML pages remain
`no-store`; private images and message attachments are fetched through the
authenticated request path. PHP downloads marked with a `download` attribute
are fetched in the current tab so they can use its auth header.

## Files changed

- `includes/functions.php` — tab token resolver, shared-session cleanup,
  session expiry, authenticated audit/file attribution, and API portal
  selection when Fetch omits `Referer`.
- `middleware/auth.php` — tab-context error and restoration redirect.
- `api/auth/login.php`, `api/auth/register.php`,
  `api/auth/student-verification.php` — issue and promote independent contexts
  without rotating shared PHP sessions.
- `api/auth/logout.php`, `logout.php` — current-context-only revocation.
- `api/auth/password.php`, `api/account/email-change.php` — remove shared
  PHP-session rotation.
- `login.php`, `register.php`, `student-verify.php` — tab-context setup and
  restoration integration; login CSRF now uses one session-backed per-portal
  token instead of a second cookie that could diverge.
- `assets/js/portal-context.js` — tab-aware request helper, copied-context
  rejection, invalid-context cleanup, and authenticated PHP downloads.
- `smart-campus-tab-auth-worker.js` — per-client header bridge for ordinary
  PHP navigations and requests.
- `MULTI-TAB-AUTHENTICATION-REPORT.md` — this implementation record.

## Database and deployment

No new schema change was needed. The project already contains
`database/migrations/20261130_auth_contexts.sql`, and `auth_contexts` is present
in the pre-change database backup. The table stores token hashes, not raw bearer
tokens.

A full database backup was made before this repair:
`backup/smart-campus-pre-tab-auth-refactor-20261204.sql` (59 tables, 4,944 rows).
The original versions of the key auth files are in
`backup/tab-auth-navigation-pre-20261204/`.

### XAMPP

1. Export the Smart Campus database in phpMyAdmin. The backup above is available
   if you need to restore the state from before this code repair.
2. Confirm that `auth_contexts` exists. If it does not, select the existing
   Smart Campus database in phpMyAdmin and import
   `database/migrations/20261130_auth_contexts.sql`. Do not re-import it when
   the table already exists.
3. Keep `APP_PUBLIC_URL` set to `http://localhost/smart-campus` and restart
   Apache. `localhost` is a secure context for service workers.
4. Refresh existing Smart Campus tabs once so the updated service worker takes
   control, then sign in separately in each tab.

### Hostinger

1. Back up the production database and site files.
2. Upload the changed PHP/JS files and the new root-level
   `smart-campus-tab-auth-worker.js` file.
3. Keep `APP_PUBLIC_URL` on the HTTPS production URL. Service workers do not
   work over ordinary non-local HTTP.
4. Check for `auth_contexts` in phpMyAdmin. If it is missing, select the
   existing Smart Campus database and run the existing migration SQL above.
   Do not create a second database or run the migration against another schema.
5. Reopen or refresh the portal tabs and sign in separately.

## Verification

Passed locally:

- PHP syntax checks passed for 13 changed or directly related PHP files.
- PHP syntax checks passed for all 136 PHP files under the protected portal and
  API folders.
- `node --check` passed for `assets/js/portal-context.js` and
  `smart-campus-tab-auth-worker.js`.
- XAMPP returned HTTP 200 for all four portal login pages and served the worker
  as `text/javascript`.
- Unauthenticated requests to the Student, Staff A, Campus Security, and Admin
  dashboards redirected to their matching portal login URL with a safe return
  path.
- A context lookup without a tab token returned HTTP 401.
- With fresh login-page CSRF tokens, empty login POSTs without a `Referer`
  returned HTTP 422 in Student, Staff A, Staff B, and Admin. HTTP 422 confirms
  the CSRF check passed and the handler rejected the intentionally blank
  credentials before any login-attempt record was written.
- The protected-page scan found no missing auth gate in the Student, Staff,
  Office A, or Admin page folders. `office-a/student-id-status.php` is an alias
  that loads the guarded Staff page. The API scan's remaining ungated routes
  are the public CSRF initializer, the tab-aware logout endpoint, and two
  deprecated endpoints that return HTTP 410 without reading or changing data.

Not run with real authenticated accounts:

| Requested scenario | Result |
|---|---|
| A. Two students sign in and refresh | Not run with real accounts or OTP access. |
| B. Student A/B/C, Staff A/B, and Admin stay signed in | Not run with a complete authorized test-account set. |
| C. Logout one tab only | Endpoint and token-only revocation reviewed; concurrent-account browser test not run. |
| D. Navigation among pages | Unauthenticated portal routing passed; authenticated full-page navigation not run. |
| E. Lost and found reports | Not run with authenticated users. |
| F. Image upload and private access | Not run with authenticated users. |
| G. Messages and notifications | Not run with authenticated users. |
| H. Refresh and browser history | Unauthenticated redirects passed; authenticated browser history test not run. |
| I. One tab expires or is revoked | Resolver expiry/revocation logic reviewed; live concurrent-tab expiry test not run. |
| J. Cross-account access attempt | Missing-token rejection returned HTTP 401; cross-account ID tampering was not run. |

Those require a complete set of real test accounts and the student OTP inbox.
No dummy accounts or records were created. The local CLI PHP binary also lacks
`pdo_mysql`; XAMPP's web PHP served the route checks. Because the authenticated
multi-account flows were not run, they should be exercised in XAMPP before
production deployment.

## Limits

The tab token is held in `sessionStorage` and the service worker's per-client
IndexedDB mapping. Closing a tab may discard `sessionStorage`; the 30-day
“remember me” lifetime applies while that tab context remains available. A
closed tab may need to sign in again. The browser test checklist above remains
necessary before claiming the complete six-account behavior has been verified.

## Login refresh expiration follow-up (2026-12-04)

The persistent `Your sign-in form expired` response was caused by portal context
selection on API requests. When `Referer` was absent, `app_portal_context()`
selected `public` even when the login form submitted `?portal=student`. The
form CSRF token belongs to the portal-specific PHP session, so the API looked
in the wrong session namespace and rejected the valid form token.

`includes/functions.php` now uses the explicit portal query as the anonymous
CSRF/session namespace only when the request has no `Referer`. When a referrer
is present, mismatched portal query values still fall back to `public`. This
does not establish the user identity or role; those remain bound to the
validated tab auth context. Login CSRF remains enabled and server-side.

Verification: with fresh login-page cookies and CSRF tokens, empty-credential
POSTs without a `Referer` returned HTTP 422 for Student, Staff, Security, and
Admin. This shows each request passed CSRF validation and reached credential
validation. The intentionally blank credentials were rejected before login
attempt records were written. PHP lint passed for `includes/functions.php`,
`login.php`, and `api/auth/login.php`. Successful sign-in, wrong-password,
expired-wait, and authenticated dashboard scenarios were not exercised with
real accounts; do not treat those flows as verified.

## Authentication and portal access audit follow-up (2026-12-04)

### Findings and changes

- The prior login form expiration cause remains the anonymous PHP session namespace
  selected by portal context when a request omitted `Referer`; the fix in
  `includes/functions.php` now lets the explicit portal query choose only the
  matching anonymous CSRF namespace in that case.
- Protected-page middleware previously treated an otherwise valid tab token for
  a different portal as an expired/missing identity and redirected to login.
  `middleware/auth.php` now returns HTTP 403 for a resolved token used against a
  different role portal. Invalid supplied tokens still redirect to the matching
  login form with `expired=1`; unauthenticated requests without a token do not
  get a false expiry message.
- The API tab-context response now returns the actual absolute `expires_at` value.
  API requests with invalid contexts continue to receive a JSON HTTP 401.
- The browser fetch handler now carries `expired=1` to the login page after an
  API reports `TAB_CONTEXT_INVALID`.
- `scripts/qa-portal-identity.php` was updated to exercise current per-tab auth
  tokens and database role checks instead of obsolete PHP session identity flags.
  Its temporary `auth_contexts` row is created inside a transaction and rolled
  back; it does not create test accounts or commit application data.
- `README.md` now documents the per-tab context, cookie/session separation,
  service-worker dependency, expiry behavior, and required
  `20261130_auth_contexts.sql` migration for existing databases.

### Verification

- PHP lint passed for all six changed PHP files. `node --check` passed for
  `assets/js/portal-context.js` and `smart-campus-tab-auth-worker.js`.
- Local XAMPP login GETs returned HTTP 200 twice in a row for Student, Staff,
  Security, and Admin. Each refreshed form contained a CSRF token.
- Empty credential POSTs with the fresh portal tokens and no `Referer` returned
  HTTP 422 with the expected validation JSON for all four portals, confirming
  the CSRF check succeeded.
- Unauthenticated dashboard requests for the four portals returned HTTP 302
  redirects to their corresponding login pages with a safe return path.
- A syntactically valid but unknown tab token produced HTTP 302 to the Student
  login page with `expired=1`; the same invalid token at `/api/auth/context.php`
  returned HTTP 401 JSON with `TAB_CONTEXT_INVALID`.
- The updated role/context simulation passed all 16 combinations (four roles
  against four portal contexts). The one currently active Staff role account
  represents the existing Lost & Found Office role; there is no separate
  `office_a` row in the live database. The simulation checks server-side role
  isolation, not password login or complete page workflows.
- `scripts/qa-readonly.php` found required tables present and zero orphan rows
  in its checked student, report, claim, custody, and release relationships.
  The current database has 19 users (15 Student, 2 Security, 1 Staff, 1 Admin).
  No application records were changed by the HTTP checks or committed by the
  role simulation.

### Not verified / deployment requirements

- The browser automation host was unavailable in this run, so browser-console
  and DevTools Network inspection could not be performed. HTTP requests were
  tested directly against the running XAMPP server instead.
- No real credentials were supplied. Successful password login, incorrect
  password/rate-limit, Student Gmail OTP completion, real registration,
  remember-me across browser close/reopen, logout in a browser, and authenticated
  feature workflows were not tested. The live database has no separate active
  `office_a` account; provision one only through the approved existing account
  process before testing that portal.
- Production must use the exact HTTPS `APP_PUBLIC_URL`, keep
  `APP_SESSION_DIR` writable and outside the web root, and have the
  `auth_contexts` migration applied once to the existing Smart Campus database
  if that table is missing. This deployment was not performed.

## Login succeeds then returns to login follow-up (2026-12-04)

The login handoff had a client-control race. The page waited for an active
service-worker registration and wrote the new tab context into IndexedDB, but
it did not confirm that the current login page was actually controlled before
allowing the frontend to navigate to the dashboard. If the first page visit
had an active worker that had not yet taken control of that client, the next
PHP navigation could arrive without `X-Smart-Auth-Context`; the backend then
correctly redirected to login.

`assets/js/portal-context.js` now waits up to five seconds for
`navigator.serviceWorker.controller` after saving a newly issued tab context.
The login response is not treated as saved until the service worker controls
that client. If control does not arrive, the token is cleared from sessionStorage
and the worker mapping is removed, and the existing inline sign-in error is
shown. This retains server-side token validation and per-tab isolation.

Local verification after the change:

- `node --check` passed for `assets/js/portal-context.js` and
  `smart-campus-tab-auth-worker.js`.
- Student, Staff, Security, and Admin login pages each returned HTTP 200 and
  referenced the updated portal-context script version.
- The local worker returned HTTP 200 with `text/javascript` and includes the
  navigation-context handler.
- PHP lint passed for `api/auth/login.php` and `middleware/auth.php`.

A successful browser login and refresh still requires an authorized account;
no credentials were submitted during these checks. The browser automation host
was unavailable, so control timing and the post-login navigation were not
visually exercised in Chrome. The fix removes the identified first-navigation
race, but real credential login and multi-tab acceptance testing remain open.

## Student login after valid verification code follow-up (2026-12-04)

The Student login flow requires a one-time Gmail code after password validation.
On a correct code, `api/auth/student-verification.php` activated the pending
server-side tab context but returned `auth_context: null` and `auth_csrf: null`.
That prevented `assets/js/portal-context.js` from refreshing and confirming the
current tab's stored context before the verification page redirected to the
Student dashboard. If the worker mapping had not followed that navigation, the
dashboard saw no context header and sent the student back to login.

The verification endpoint now validates the pending tab's CSRF hash and returns
the already validated token and CSRF value after activating that same context.
The browser persists the active mapping and waits for service-worker control
before allowing the dashboard redirect. If persistence/control fails, the
verification response is surfaced as an error instead of navigating to a page
that will immediately redirect to login. No authentication check was removed.

Verification performed:

- PHP lint passed for `api/auth/student-verification.php`, `api/auth/login.php`,
  `middleware/auth.php`, `api/auth/context.php`, and
  `scripts/qa-portal-identity.php`.
- JavaScript syntax checks passed for `assets/js/portal-context.js` and
  `smart-campus-tab-auth-worker.js`.
- For each portal, repeated login-page GETs returned HTTP 200 with a CSRF token;
  blank-credential POSTs returned HTTP 422 and invalid-CSRF POSTs returned HTTP
  403.
- The worker returned HTTP 200 with `text/javascript`.
- The read-only database QA found required tables present and zero orphans in
  the checked relationships. No account, report, or verification record was
  created or modified by these checks.

A successful live Student login/OTP completion was not submitted, so the
post-OTP redirect is corrected by code inspection and syntax/route checks but
has not been confirmed end to end in a browser. Historical Apache logs also
contain Student verification-email delivery failures. SMTP configuration is
present in the local environment and a separate live delivery report records a
successful test email, but a fresh Student login code delivery was not tested
in this pass. Do not bypass the existing email or Campus Security verification
requirements.

## Continuous forensic follow-up (2026-12-04)

### Request path findings

- A Student password is not the final login step. `api/auth/login.php` requires a
  `LOGIN` email challenge after account eligibility checks, and only
  `api/auth/student-verification.php` changes the server-side tab context from
  `PENDING` to `ACTIVE` after a valid code.
- On successful OTP completion, the endpoint previously returned null context
  fields. This is repaired above: it now validates the pending context CSRF hash
  and returns the same context credentials; the frontend waits for context
  persistence and service-worker control before following the dashboard URL.
- The common session initializer is `app_session_start()` in
  `includes/functions.php`, called from `includes/bootstrap.php`. It is not a
  PHP-session identity architecture: PHP sessions keep anonymous form state;
  protected identity comes from the server-validated `auth_contexts` row.
- Local configuration uses `APP_ENV=local` and
  `APP_PUBLIC_URL=http://localhost/smart-campus`. The Student session cookie
  observed from XAMPP has path `/smart-campus`, HttpOnly, and SameSite=Lax.
- The current local database read-only QA reports all required tables present
  and zero orphan rows in the checked relationships.

### Diagnostic evidence and limits

- Apache's latest recorded Student login verification-email failures are from
  2026-12-04 11:57, 11:58, and 12:44 (Asia/Manila). The log file has not been
  updated since 12:44, so it contains no evidence of a login attempt after the
  OTP handoff changes. Earlier SMTP test documentation records a successful
  delivery, but no new verification email was sent during this pass.
- Current local HTTP checks: all four login pages returned HTTP 200 twice;
  fresh-CSRF blank submissions returned HTTP 422; invalid-CSRF submissions
  returned HTTP 403. The worker returned HTTP 200 with `text/javascript`.
- No valid password or OTP was submitted. Thus credential authentication,
  actual email delivery for the account, OTP completion, dashboard refresh,
  and authenticated student feature workflows remain unverified end to end.
  No student, report, image, claim, or message records were changed.
- The browser inspection service could not provide a verifiable Chrome URL in
  the prior attempt, so DevTools Network and Console evidence remain unavailable.
