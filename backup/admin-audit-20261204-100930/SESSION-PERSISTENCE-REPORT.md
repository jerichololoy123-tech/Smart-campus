# Session Persistence Repair Report

## Root cause

The application configured a 30-minute idle timeout, but the XAMPP PHP installation used a shared session directory with `session.gc_maxlifetime=1440` seconds (24 minutes). PHP garbage collection could therefore remove a still-valid application session before the application's own idle timeout. Other local PHP applications shared that directory and could also run garbage collection using shorter settings.

The application already centralized session startup and used portal-specific cookie names. Those role boundaries and authorization checks are preserved.

## Changes

- `app_session_start()` now selects a Smart Campus-only session directory, configures PHP garbage collection to retain files through the application's 12-hour absolute lifetime plus a buffer, and keeps the configured inactivity and absolute expiration checks.
- Local development uses `runtime/sessions`. Its contents are ignored by Git and Apache denies direct HTTP access.
- Production requires `APP_SESSION_DIR` to point to a writable absolute directory outside the application web root. The example and setup guidance are updated.
- On first use, a valid existing portal session ID is copied from PHP's previous session directory when its legacy file is present, allowing the existing session to continue through the storage change. The old file is left in place for PHP's existing cleanup.
- The PHP session cookie remains a browser-session cookie (`0`), with path `/`, HttpOnly, SameSite=Lax, and Secure when production or HTTPS is active. The existing “Keep me signed in” option issues a separate rotating remember token valid for 30 days. Closing/reopening the browser was not tested in this run.

## Verification

- PHP 8.2 lint: `includes/functions.php` passed.
- PHP CLI bootstrap: reported the expected `SC_ADMIN` cookie name, app-specific `runtime/sessions` path, 43,500-second PHP GC lifetime, browser-session cookie lifetime, HttpOnly, SameSite=Lax, and Secure disabled for local HTTP.
- Local Apache login-page requests for student, Office A, Office B, admin, and public portal contexts returned HTTP 200 on two consecutive requests. Each maintained its same portal session cookie and HttpOnly flag.
- Local Apache response for `/runtime/sessions/` was HTTP 403.
- An isolated copy of the saved database snapshot was restored under the authorized QA database name. Temporary QA identities and PHP sessions were created only there, and a separate local PHP server used that clone and a dedicated session directory. All 19 protected-page checks across the four portals returned HTTP 200 on two consecutive requests with the same portal session; the tested routes were Student dashboard, reports, browse, claims, notifications; Office A dashboard, lost reports, found items, custody; Office B dashboard, claims, custody, handover history, identity verification; and Admin dashboard, users, reports, audit logs, settings.
- The disposable database, temporary QA identities, session files, and test server were removed after the checks. A follow-up check confirmed the QA database is absent; the live `smart_campus` database was not changed by the refresh run.
- The existing read-only role-identity harness passed all 16 role/portal combinations (four roles across four portal contexts). Unauthenticated `/api/auth/me.php` returned HTTP 401 with JSON content. Shared authenticated JavaScript fetch helpers use `credentials: "same-origin"` and distinguish 401 from other failures.
- Credential login, student OTP delivery, logout/regression workflows, cross-role HTTP denial, and browser-close/reopen behavior were not verified in this resumed run. The previous QA addendum records authenticated login for all four roles in a disposable clone; that is historical evidence, not a result of this refresh run. The cross-role check in this resumed run was inconclusive after the isolated HTTP harness encountered a network error, so it is not marked as passed here. No credentials or session IDs were included in the report.

## Deployment note

Set `APP_SESSION_DIR` in production to an absolute, writable location outside the public document root before deploying. Production deployment was not performed or verified in this local run.
