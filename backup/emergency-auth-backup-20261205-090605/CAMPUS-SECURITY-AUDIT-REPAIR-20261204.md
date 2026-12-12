# Campus Security (Staff B) Audit and Repair Report

Date: 2026-12-04

## A. Dashboard Repairs

Corrected the Campus Security dashboard count definitions in `includes/functions.php`.

- Pending Security reviews now use email-verified student accounts with Student ID status `PENDING` or `REQUIRES_REVIEW`.
- Pending Student ID verification now counts email-verified students with no verification row or `PENDING` status.
- Verified Student IDs count official `VERIFIED` records.
- Approved student accounts now mean active, enrolled students with a verified Student ID.
- Rejected student accounts count rejected registration records or rejected Student ID records without changing role responsibilities.
- Approvals completed today now use `student_id_verifications.verified_at`.
- Walk-in/verification count includes active `READY_FOR_ARRIVAL`, `ARRIVED`, and `UNDER_VERIFICATION` requests.
- Completed in 30 days now counts actual `release_transactions` instead of mixing releases, transfer receipts, and arrival events.

Live verification counts:

- Registered students: 15
- Pending reviews: 3
- Pending Student IDs: 3
- Verified Student IDs: 11
- Approved accounts: 11
- Rejected accounts: 0
- Approved handovers awaiting Security: 0
- Ready for collection: 0
- Walk-ins/verification: 0
- Completed releases in 30 days: 7

## B. Student ID Verification

The existing Campus Security Student ID page and API were inspected and retained:

- Campus Security has the only Student ID verify/reject controls.
- Email verification is required before manual Student ID processing.
- Active and enrolled account status is required.
- Duplicate or invalid Student IDs are prevented or sent for record review.
- Rejection requires a 5–255 character reason.
- Verification and rejection timestamps, authorized users, and audit history are retained.
- The result is synchronized to the Student Portal and Staff A read-only status pages.

## C. Found Item Reports and Transfers

The existing Security found-item workflow was preserved:

- Security can register a found item.
- Temporary custody requires explicit physical custody confirmation.
- A single transfer is unique per found report.
- Security transfer remains pending until Staff A records physical receipt.
- Office A custody is not represented by report submission alone.

No process, role, or status transition was changed.

## D. Handover and Walk-ins

The existing handover APIs and pages remain intact:

- Staff A-approved claims enter the Security handover queue.
- Campus Security receives the handover.
- Walk-in arrival and verification use server-side status transitions.
- Staff A retains identity/item verification and release responsibilities.

## E. Messaging and Notifications

- Unread Security messages use the authenticated office/inbox scope.
- Message receipts prevent duplicate unread counts.
- Messaging remains role/office-key scoped.
- Existing notification recipient, role, and link logic was preserved.

## F. Database

No tables or records were deleted or rewritten.

The live database was checked for:

- Student/user relationships
- Student ID verification relationships
- Security transfer uniqueness
- Release timestamps
- Walk-in request status
- Message inbox scope

## G. Files Changed

- `includes/functions.php`
  - Corrected Security dashboard metric definitions.

No workflow or schema files were changed.

## H. Backups

Project backup:

- `backup/security-audit-20261204-100126`

Database backup:

- `backup/smart-campus-security-pre-20261204-100126.sql`

## I. Testing

| Check | Status | Evidence |
|---|---|---|
| PHP syntax | PASS | Security dashboard, Student ID, found-item, transfer, walk-in, appointment, and release PHP passed `php -l` |
| PHP diagnostics | PASS for modified Security pages | No diagnostics in Student ID and found-item pages |
| Protected routes | PASS | Security routes redirect unauthenticated users |
| Live dashboard counts | PASS | Counts queried directly from MySQL |
| Student ID server authorization | PASS | Security role and permission checks exist in the API |
| Found transfer uniqueness | PASS | Live `security_transfers` table has unique report constraint |
| Authenticated verification actions | NOT TESTED | Requires approved Campus Security test session |
| Rejected Student verification | NOT TESTED | Requires Campus Security test session and approved test student |
| Found-item transfer mutation | NOT TESTED | Requires authenticated Campus Security test session |
| Walk-in arrival mutation | NOT TESTED | Requires authenticated student, Security, and Staff A sessions |
| Physical release | NOT TESTED | Requires complete approved claim and role-specific sessions |
| Three-account registration lifecycle | NOT TESTED | Requires approved Gmail/SMTP test delivery |

## J. Remaining Issues

- External SMTP delivery must be tested with real approved Gmail accounts.
- Interactive security verification and handover mutations require role-specific test accounts.
- No fake students or verification decisions were created.
