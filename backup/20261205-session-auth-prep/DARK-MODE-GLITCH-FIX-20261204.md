# Dark Mode Glitch Fix

Date: 2026-12-04

## Root causes

1. Staff B was not authorized to save theme preferences because the settings API allowed `student`, `staff`, and `admin`, but not `security`.
2. Theme changes remained transition-animated through every surface while the root theme, body class, icon, and preference state changed.
3. Settings preference loading could apply theme classes while theme scripts were also processing the change.

## Fixes

- Added `security` to shared user-settings API authorization.
- Added Staff B notification category support.
- Added a short `theme-switching` guard that disables transitions and animations during an actual theme change.
- Prevented duplicate root/theme application when the preference and effective theme have not changed.
- Cleared and reset the switching guard after 280ms.
- Applied the same switching guard when the Settings page loads saved preferences.
- Preserved account-scoped theme preference synchronization and BroadcastChannel updates.

## Files changed

- `api/user-settings.php`
- `includes/functions.php`
- `assets/js/theme.js`
- `assets/js/settings.js`
- `assets/css/style.css`

## Testing

- Theme JavaScript syntax: PASS
- Settings JavaScript syntax: PASS
- PHP syntax: PASS
- Public landing repeated-toggle test: PASS
- Root/body/icon state remained synchronized after repeated changes
- Authenticated Staff B save: NOT TESTED because no Staff B session credentials were available
