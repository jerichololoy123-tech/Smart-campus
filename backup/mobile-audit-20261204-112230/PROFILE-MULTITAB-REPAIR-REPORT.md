# Profile Picture and Multi-Tab Authentication Repair Report

## Root causes

### Profile picture

- Profile upload support was partially implemented, but profile uploads were missing GIF support.
- The Student profile save path and account-picture endpoint already used server-side `$_FILES` and `store_upload`, but cache-busting and immediate avatar refresh were incomplete.
- Public and protected profile retrieval needed role-consistent authorization.
- Old profile files were deleted in profile replacement paths after database update in the core account endpoint, preserving the old file until commit.

### Multi-tab authentication

- `register.php` had an unconditional redirect for any active `current_user()` session.
- `login.php` had an active tab context redirect to an existing dashboard.
- The browser BroadcastChannel logic could redirect public-page behavior in the wrong tab context.

## Files modified

- `register.php`
- `login.php`
- `api/account/profile-picture.php`
- `api/students/profile.php`
- `api/auth/register.php`
- `api/files/profile-picture.php`
- `assets/js/app.js`
- `assets/js/portal-context.js`
- `includes/functions.php`

## Profile picture changes

- Added GIF support to profile uploads.
- Preserved the existing JPG, JPEG, PNG, and WEBP support.
- Existing server validation remains:
  - 4 MB default upload limit.
  - Actual MIME validation.
  - Extension validation.
  - Valid image dimension checks.
  - Unique random filenames.
  - Private profile references.
- Account and Student profile endpoints return cache-busted avatar URLs.
- Shared JavaScript refreshes `data-account-avatar` images after successful profile upload.
- Old images are deleted only after database commit in the dedicated account-picture endpoint.
- Student profile replacement deletes the previous file after database commit.
- Failed and uncommitted uploads are removed from disk and metadata cleanup is attempted.

## Multi-tab changes

- Registration no longer redirects based on any existing session.
- Public login no longer redirects an active tab context to a dashboard.
- Public/auth pages no longer participate in protected-page BroadcastChannel collision handling.
- Existing server-side tab context architecture remains intact.
- Logout still revokes the current auth context rather than all contexts.

## Database inspection

- Existing `students.profile_picture` is reused.
- Existing `users.profile_picture` is reused for non-student accounts.
- Existing `file_metadata` is reused for upload ownership and MIME information.
- `store_upload()` accepts an explicit owner user ID for profile uploads.
- No profile-picture migration was required.

## Backups

- Source/database backup: `backup/profile-tab-isolation-source-20261202-160738.zip`
- Database dump: `backup/profile-tab-isolation-20261202-160738.sql`

## Tests performed

- PHP syntax checks passed for registration, login, profile endpoints, avatar retrieval, and upload helpers.
- `register.php?portal=student` returned HTTP 200.
- `login.php?portal=student` returned HTTP 200.
- Unauthenticated `account-avatar.php` returned HTTP 401.
- Live database schema confirmed `students.profile_picture`, `users.profile_picture`, and `file_metadata`.

## Tests not performed

- Real JPG/PNG/WEBP/GIF upload and browser preview.
- Refresh and sign-out/sign-in image persistence.
- Replacement of an existing profile image.
- Invalid and oversized file browser tests.
- Two real students in separate Chrome tabs.
- Real logout isolation across tabs.
- Staff/Security/Admin tab isolation.

The browser and mailbox behaviors require live accounts and browser sessions and were not claimed as passing.
