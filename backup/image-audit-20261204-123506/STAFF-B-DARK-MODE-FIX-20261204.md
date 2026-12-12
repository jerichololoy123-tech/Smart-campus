# Staff B Dark Mode Fix

Date: 2026-12-04

## Root cause

The Staff B role is `security`, but `/api/user-settings.php` only allowed `student`, `staff`, and `admin`.

As a result:

- Staff B could see dark-mode theme changes temporarily.
- Saving the preference through `/api/user-settings.php` was rejected with a role/authorization error.
- The theme script restored the previous preference after the failed save.

## Fix

- Added `security` to the `/api/user-settings.php` role guard.
- Added `security` to the notification-category and settings role handling.
- Added `security` to email-change account settings handling in the shared settings content.
- Removed a duplicate unreachable `staff` notification-category branch.
- Preserved the existing Staff B theme initialization and shared CSS.

## Files changed

- `api/user-settings.php`
- `includes/functions.php`
- `api/account/email-change.php`
- `includes/user-settings-content.php`

## Testing

- PHP syntax: PASS
- User-settings API diagnostics: PASS
- Staff B login route: PASS
- Staff B settings route redirects unauthenticated users correctly
- Authenticated dark-mode save: NOT TESTED because no Staff B session credentials were available
