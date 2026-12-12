# Multi-Tab Authentication Fix Report

## 1. Session collision cause

The application now uses independent PHP session cookies for the student, staff,
campus-security, and admin portals. The remaining route-level risks were that
an admin route could inherit a submitted `staff` or `admin` portal value instead
of always being treated as an admin route, and that campus-security remember
session restoration checked for a staff account instead of a security account.

## 2. Independent sessions

The portal session names remain:

- Student: `SC_STUDENT`
- Staff: `SC_STAFF`
- Campus Security: `SC_SECURITY`
- Admin: `SC_ADMIN`

Each portal uses its own browser cookie and PHP session data. Tabs of the same
portal share that cookie; tabs belonging to different portals have independent
cookies and authentication state. Logout destroys and expires only the selected
portal session and that portal's remember-token cookie.

## 3. Modified files

- `includes/functions.php`
  - Admin route context is now always `admin`.
  - Security remember-session restoration now requires the `security` role.
  - Portal session cookies use the application path, so cookies are available
    to all Smart Campus routes without crossing application boundaries.
- `middleware/auth.php`
  - Protected HTML pages now return no-store cache headers to prevent stale
    browser pages from bypassing portal authentication checks.

The existing centralized helpers in `includes/functions.php` continue to provide
portal context detection, session naming, session creation, timeout handling,
remember-token restoration, logout, role validation, CSRF protection, redirects,
and account validation.

## 4. Login and logout

- Login remains in `api/auth/login.php`.
- Logout remains in `logout.php` and `api/auth/logout.php`.
- Both logout paths call `app_session_destroy()`, which clears only the active
  portal's session and remember cookie.
- Login is role-checked against the selected portal and regenerates the active
  portal session ID after successful authentication.

## 5. AJAX and browser navigation

Protected API endpoints derive portal context from the same-origin referer and
the portal-scoped request parameter. Protected pages use the portal route as the
trusted server-side context. `portal-context.js` adds the correct portal context
to same-origin portal and API navigation.

Protected HTML responses use no-store cache headers. Back/Forward navigation
therefore re-enters server-side portal authentication instead of presenting an
authenticated stale response.

## 6. Verification performed

Passed:

- PHP syntax checks for `includes/functions.php` and `middleware/auth.php`.
- Live student login-page response returns `SC_STUDENT`.
- Live staff login-page response returns `SC_STAFF`.
- Live security login-page response returns `SC_SECURITY`.
- Live admin login-page response returns `SC_ADMIN`.
- Each separate portal cookie uses `/smart-campus`, HTTP-only, and SameSite=Lax.
- Unauthenticated requests to the student, staff, security, and admin dashboards
  redirect to their matching portal login URLs.

Not run without browser credentials:

- Signing in to four separate real accounts at the same time.
- Logging out each account in one tab and confirming the other three remain
  active.
- Full Back/Forward and session-expiration browser testing.
