# Smart Campus Authentication and Portal Access Audit

Date: 2026-12-04 (Asia/Manila)

## Summary

The four portals use one server-side authorization system with a separate opaque authentication context for each browser tab. The common sources of login bounce were in context selection and the handoff to the service worker, rather than four independent role/database failures. Those earlier repairs are present in the current workspace. This audit found and fixed two additional shared-page context mismatches and updated the student verification script URL so browsers fetch the current handoff code.

The checks below confirm login pages, CSRF handling, anonymous redirects, API error formats, PHP session configuration under Apache, database integrity checks, and the role/context simulation. Real password login, Student email OTP, and authenticated browser workflows remain **NOT TESTED** because no role credentials or OTP inbox were supplied.

## Root causes and repairs

1. **Session files could expire before the application's timeout.** XAMPP's shared PHP session directory used a 24-minute GC lifetime while the app allowed a 30-minute idle timeout and a 12-hour absolute context. PHP garbage collection and other local applications could remove the file early. `app_session_start()` now uses the private `runtime/sessions` directory locally, configures a 43,500-second GC lifetime, and enforces expiration through the app's server-side checks. Apache confirmed the directory is writable.
2. **Login forms could report an expired CSRF token when Fetch omitted `Referer`.** API portal selection previously fell back to `public`, which selected a different anonymous CSRF session. When no same-origin referrer exists, the explicit `portal` query now selects only that portal's anonymous session. Identity still comes from the validated tab context.
3. **A successful login could navigate before the service worker controlled the page.** The browser stored the context, but the dashboard navigation could happen before the worker attached it. The current `assets/js/portal-context.js` waits for control before it reports the context saved and permits navigation.
4. **A correct Student login code could activate the server context but lose it in the browser handoff.** The verification endpoint now validates and returns the pending tab token and CSRF value after activation; the client persists the active context before following the dashboard redirect. `student-verify.php` now cache-busts this script to avoid using a stale cached version.
5. **Two explicitly shared pages selected their portal from the URL directory instead of the validated `portal` query/referrer.** That could deny Staff A/Admin access to the student profile viewer and Staff A access to the shared notifications page. `app_portal_context()` and `portal_context_from_referrer()` now preserve the declared shared roles for those two routes. The duplicate Staff entry in the profile viewer's role list was removed.

The Staff, Security, and Admin bounce reports share causes 1–3 above; no separate bad role record or database lookup failure appeared in this audit. Student access also has the additional OTP handoff in cause 4. Wrong-role requests with a valid context are handled as authorization failures, not mislabeled as expired sessions.

## Authentication and session design

- The PHP session cookie holds anonymous CSRF and short-lived form state. Apache reports the `files` handler, strict mode enabled, cookies-only enabled, auto-start disabled, and an app-specific writable save path. Local cookies are portal-named (`SC_STUDENT`, `SC_STAFF`, `SC_SECURITY`, `SC_ADMIN`), scoped to `/smart-campus`, HttpOnly, and SameSite=Lax. Secure is false for the configured local HTTP URL; production configuration requires HTTPS.
- Authenticated identity is a fresh random per-tab token issued by `tab_auth_create()`. The database stores its hash in `auth_contexts`; every protected request resolves that record and checks account status, role/portal match, expiry, password-change time, and Student eligibility where applicable. The browser keeps the opaque token per tab and the service worker attaches it to same-origin PHP requests. The browser value does not replace server-side authentication.
- `session_regenerate_id()` is not used as the login identity transition because the PHP session is shared by tabs and is not the authenticated identity store. Each login instead creates a new server-backed tab context. Rotating the shared PHP cookie would affect other tabs without improving the tab-token identity boundary.
- Logout revokes only the current tab's context. Protected pages set no-store headers. The role guard is applied on portal pages and protected APIs.
- No schema or application data was changed. The existing `auth_contexts` migration is present in the live database. The role QA inserts contexts only inside a transaction and rolls each one back.

## Role and route audit

- Database roles are `student`, `staff`, `security`, and `admin`; the active database has 15 Student, 1 Staff A, 2 Security, and 1 Admin account. The role permission sets preserve Student ID verification under Security.
- All 70 PHP files in the portal folders were checked for the shared auth gate: Student 19/19, Security (`staff/`) 20/20, Staff A (`office-a/`) 13 direct plus one guarded include, and Admin 17/17. `office-a/student-id-status.php` includes the guarded Staff A status page.
- The three API files without the usual middleware are intentional exceptions: the logout endpoint performs tab-token validation itself; two deprecated endpoints return HTTP 410 without mutating data.
- Shared route contexts now resolve as follows: `student/profile-view.php` permits `student`, `staff`, or `admin`; `admin/notifications.php` permits `staff` or `admin`. The server still validates the token's real role before rendering either page.
- The route inventory and source files scanned are listed in [AUTHENTICATION-AUDIT-FILE-INVENTORY-20261204.txt](AUTHENTICATION-AUDIT-FILE-INVENTORY-20261204.txt).

## Verification results

| Check | Status | Evidence |
|---|---|---|
| Active PHP syntax | PASS | 181 active PHP files linted with the XAMPP PHP 8.2 runtime; 0 syntax errors. |
| Active JavaScript syntax | PASS | 14 JavaScript files checked with Node; 0 syntax errors. |
| Login page and CSRF | PASS | Student, Staff, Security, and Admin login GETs returned 200 with CSRF forms. Empty-credential submissions with the corresponding token returned JSON 422; invalid CSRF returned JSON 403. |
| Unauthenticated portal pages | PASS | All four dashboards returned 302 to the matching portal login with a safe return path. Unknown tab tokens returned the expired-login redirect. |
| Unauthenticated APIs | PASS | Auth context, `/api/auth/me.php`, reports dashboard, and Admin API checks returned JSON 401 rather than login HTML. |
| Portal role matrix | PASS (simulation) | 16/16 role-to-portal cases passed using real active database roles and rollback-only test contexts. This does not test passwords or interactive HTTP authentication. |
| Shared route context | PASS | Nine targeted cases passed for default, explicit portal, same-origin referrer, and API referrer selection on the two shared pages. |
| Apache session configuration | PASS | Queried through the running Apache PHP handler: `apache2handler` PHP 8.2.12, files handler, strict/cookies-only mode, `/smart-campus` cookie path, HttpOnly, SameSite=Lax, GC 43,500 seconds, writable private app session directory. Temporary diagnostic endpoint was removed. |
| Database integrity smoke check | PASS | Required tables present; zero orphan rows in the checked student, report, claim, custody, and release relationships; role counts and permissions were read-only. |
| `.htaccess` and routing review | PASS | All 12 active `.htaccess` files were read. No rewrite rule was found that alters portal routing. Private session/config/database/uploads paths are denied or non-executable as configured. |
| Real password login for each portal | NOT TESTED | No approved credentials were supplied. |
| Student login email delivery and correct-code redirect | NOT TESTED | No Student test login or mailbox/OTP was used. |
| Authenticated dashboard refresh, feature navigation, and logout | NOT TESTED | Requires interactive sessions for the four roles. |
| Browser multi-tab, back/forward, and cross-role HTTP denial | NOT TESTED | The database-backed role simulation passed, but no real authenticated browser tokens were available for those HTTP scenarios. |
| Authenticated Staff/Security/Admin feature mutations | NOT TESTED | Requires role-specific test sessions; no records were changed. |

## Files changed in this audit

- `includes/functions.php` — resolve shared-page portal context from a validated query or same-origin referrer.
- `student/profile-view.php` — remove the duplicate Staff role entry.
- `student-verify.php` — cache-bust the portal-context client script.
- `.env.example` and two historical `.env.example` backup copies — replace a non-placeholder SMTP sample with a placeholder. The sample matched the local `.env` SMTP password. The active `.env` was left unchanged to avoid interrupting mail delivery; no matching copy remains in scanned text files or `.env` entries in ZIP backups. Treat that SMTP credential as exposed and rotate it at its provider, then update the local `.env`.
- Source snapshots are in `backup/auth-portal-context-pre-20261204/`; the SMTP sample in the backup copy is redacted.

No credentials, OTP values, session IDs, or SMTP password values are included in this report.
