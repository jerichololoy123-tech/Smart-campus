# System Administration Portal Audit and Repair Report

Date: 2026-12-04

## A. Dashboard

The Admin dashboard now uses live database queries for its primary totals:

- Students count actual Student-role student records.
- New students count Student accounts created within seven local/database days.
- Campus Security accounts count active Security-role accounts.
- Disabled accounts count `DISABLED` users.
- Items on record count active Lost/Found items, excluding closed archive states.
- Staff approved counts approved, ready-for-release, completed, and released claims.
- Rejected or cancelled counts rejected, withdrawn, and cancelled claims.
- Completed physical returns continues to count actual release transactions.

Live verified totals:

- Students: 15
- Campus Security accounts: 2
- Items on record: 34
- Staff approved claims: 12
- Rejected or cancelled claims: 4

Recently registered students now include pending and inactive account records rather than hiding them behind an active-account filter. The table includes Student-ID verification status.

## B. User Management

The User Management page now supports server-side filters for:

- Name, email, username, or Student ID search
- Account status
- Student year level
- Portal role
- Student-ID verification status

Existing account actions remain server-authorized:

- Staff account creation
- Student registration approval/rejection
- Account disable, suspend, and restore
- Role changes
- Campus ID status changes
- Audit logging

Administrator, Staff A, and Campus Security role separation remains unchanged.

## C. Admin Support

The existing Admin support inbox remains connected to the messaging workspace and is scoped separately from Student-to-Student and Staff-to-Staff conversations.

## D. Claims and Reports

Existing monitoring pages remain connected to:

- Shared claims
- Staff ownership decisions
- Campus Security handovers
- Walk-in records
- Release transactions
- Lost and Found report records

No workflow status or role responsibility was changed.

## E. Notifications and Settings

Existing role-scoped notifications, account notifications, audit logs, categories, locations, announcements, and system settings were preserved.

## F. Database

No schema, table, or record deletion was performed.

## G. Files Modified

- `admin/dashboard.php`
  - Corrected Student, active Security, active items, Staff-approved, and rejected/cancelled totals.
  - Added verification status to recently registered students.
  - Removed active-only filtering from recently registered students.
- `admin/users.php`
  - Added server-side account search.
  - Added account status filtering.
  - Added student year-level filtering.
  - Preserved verification, role, campus-ID, and account controls.
- `ADMIN-PORTAL-AUDIT-REPAIR-20261204.md`

## H. Backups

Project backup:

- `backup/admin-audit-20261204-100930`

Database backup:

- `backup/smart-campus-admin-pre-20261204-100930.sql`

## I. Testing

| Check | Status | Evidence |
|---|---|---|
| PHP syntax | PASS | Dashboard, User Management, and Admin API passed `php -l` |
| PHP diagnostics | PASS | Dashboard and User Management have no diagnostics |
| Live dashboard values | PASS | Direct MySQL verification |
| Protected Admin routes | PASS | Unauthenticated routes redirect to login |
| Account filtering logic | NOT TESTED | Requires authenticated Admin browser session |
| Staff account creation | NOT TESTED | Requires authorized Admin test session |
| Account disable/restore | NOT TESTED | Requires approved test account and Admin session |
| Support inbox | NOT TESTED | Requires role-specific authenticated conversations |
| New Student lifecycle | NOT TESTED | Requires SMTP and real approved test accounts |

## J. Remaining Issues

- Interactive Admin mutations require an authenticated Administrator account.
- SMTP, Gmail verification, and external role-lifecycle testing remain blocked by missing credentials.
- No fake users or operational records were created.
