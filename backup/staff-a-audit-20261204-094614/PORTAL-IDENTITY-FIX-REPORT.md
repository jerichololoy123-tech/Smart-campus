# Office Portal Identity and Login Fix

**Date:** 2026-11-16 (Asia/Manila)  
**Result:** Portal role matching and separation are implemented. A real Office A sign-in remains unverified because the local database has no active Office A account.

## Root cause

The login API mapped the Office A selection to both `office_a` and `admin`. The shared session guard repeated that fallback, and the shared header displayed an Admin as Office A whenever the URL carried the Office A portal context. As a result, the application accepted an Admin identity in the Office A portal and rendered a mismatched portal identity.

The database already has separate `student`, `staff`, `office_a`, and `admin` roles, so no new account or role table was needed. The current database contains one active Admin account, one active `staff` account, seven active students, and no active `office_a` account. The staff role is the existing Campus Security/Office B assignment; there is no separate staff-office assignment table.

## Changes made

- Login now requires an exact mapping: `student` → Student Portal, `office_a` → Lost & Found Office, `staff` → Campus Security Office, and `admin` → System Administration. A mismatch returns HTTP 403 with a portal-specific message and does not redirect the account to another portal.
- Session checks now require the database role to match the selected portal exactly. Admin is no longer accepted as Office A, and Office A, Office B, Admin, and Student sessions remain separate.
- The login selector and helper descriptions use the requested portal names. Shared headers show the portal name and the corresponding role label: Office A Staff, Office B Staff, or System Administrator. Names continue to come from the account record; no names are hard-coded.
- Office A claim review, report review, and private claim-evidence access require the Office A role. Office B dashboard, match review, and reporting actions require the Office B `staff` role. Admin no longer has links into the Office B desk pages or Office A claim review.
- User Management cannot assign the Admin role, change the designated Admin account’s role, or disable that account. The current administrator account and password hash were not changed.
- Office A accounts are now included in email-based password recovery.
- Added `database/migrations/20261116_admin_role_separation.sql` and aligned fresh-install role permissions. The migration removes six Office A/Office B/student operational permissions from the Admin role. It leaves system administration, reporting, and messaging permissions intact.
- Applied that permission migration to the local `smart_campus` database after confirming the pre-migration dump existed. The migration changed only `role_permissions`; it did not modify account rows or password hashes. A post-migration dump is at `backup/pre-office-identity-fix/smart_campus-20261116-post-role-separation.sql`.
- Added `scripts/qa-portal-identity.php`, a CLI-only, read-only guard probe, and expanded `scripts/qa-readonly.php` to report account role counts and permission assignments.

## Verification

- PHP lint: **118 files passed, 0 failed**.
- JavaScript syntax: **5 files passed, 0 failed**.
- Read-only role guard simulations passed for Admin in Admin, Office B staff in Office B, and Student in Student. The probes denied Admin in Office A and Office B, and denied Office B staff in Office A and Admin.
- The Office A probe returned `NO_ACTIVE_ACCOUNT`; there is no active Office A account to authenticate or use for an Office A allowed-path test.
- Login pages returned HTTP 200 for all four portal selections. The expected Office A, Office B, and Admin helper descriptions were present in the rendered HTML.
- Unauthenticated protected dashboard routes returned HTTP 302 to login. The Office A claim-review, Office B release-verification, and Admin management APIs returned HTTP 401 when unauthenticated.
- Post-migration database check: one active Admin, one active Office B staff account, no Office A accounts, seven active students; zero orphan rows in the six checked relationships. Admin permissions now exclude claim review, identity verification, item management/release, match review, and report/claim creation. Office A and Office B retain their own assigned operational permissions.
- The live database still reports the separate claim-withdrawal migration as unapplied; this portal fix did not apply it.

These guard simulations do not test passwords or constitute real authenticated browser logins. The Office B account credentials were not provided, and no Office A account exists, so the actual login form, identity header under a real account, and role-specific UI workflows remain unverified. No test accounts were created and no credentials or password hashes were read or reset.

## Database and backup notes

The pre-migration database dump is `backup/pre-security-audit/smart_campus-20261116.sql`; the post-migration dump is in `backup/pre-office-identity-fix/`. Both were generated with MariaDB 10.4.32 `mysqldump`; neither dump has been restored into an isolated database.

Before source edits, 20 of the primary authentication, header, portal, and user-management files were copied into `backup/pre-office-identity-fix/`; the project also has earlier snapshots under `backup/pre-crud/`, `backup/pre-mobile-optimization/`, and `backup/pre-content-organization/`. This was not a byte-for-byte backup of the complete project immediately before editing. No uploaded files were changed.

The audit-log count moved from 640 in the previous system audit to 654 in the final read-only check. The role migration does not write audit rows, and the QA probes do not call login/logout or mutate records. The newer audit rows include ordinary login/logout and notification-read events; their source cannot be attributed from this review.

## Files changed

- Authentication and identity: `login.php`, `api/auth/login.php`, `includes/functions.php`, `includes/header.php`, `includes/user-settings-content.php`.
- Office A and shared Office A views: `office-a/dashboard.php`, `office-a/settings.php`, `office-a/messages.php`, `admin/claims.php`, `admin/reports.php`, `admin/dashboard.php`, `admin/users.php`, `includes/messaging-workspace.php`, `index.php`.
- Office B and backend authorization: `staff/dashboard.php`, `staff/activity.php`, `staff/reports.php`, `staff/lost-reports.php`, `staff/notifications.php`, `staff/messages.php`, `staff/matches.php`, `staff/profile.php`, `staff/claims.php`, `staff/claim-details.php`, `staff/found-items.php`, `api/claims/review.php`, `api/reports/manage.php`, `api/matches/review.php`, `api/lost/create.php`, `api/found/create.php`, `api/files/evidence.php`, `includes/password-recovery.php`.
- Role permissions and diagnostics: `database/smart_campus.sql`, `database/migrations/20261116_admin_role_separation.sql`, `scripts/qa-readonly.php`, `scripts/qa-portal-identity.php`, and this report.
- Setup documentation: `README.md`.

## Remaining requirement

Provision a real Lost & Found Office staff account through the approved account-provisioning process. Then test real Office A and Office B credentials, wrong-portal selection, session identity, Admin role-change rejection, and role-specific workflows in a browser. Do not create an Office A user solely to make this report appear complete.
