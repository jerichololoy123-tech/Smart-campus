# Master Authentication and Approval Workflow Report

## Root causes

- Previous repairs incorrectly transferred Student account approval to Campus Security.
- A later workflow revision clarified that Admin registration approval must not be a second student-access requirement.
- The login gate still contained Security-account status checks.
- Security Student ID page contained account-approval controls.
- Admin user management had not consistently exposed the registration approval actions.

## Current student access workflow

1. Registration creates a student with email pending and `registration_approval_status=PENDING`.
2. Email verification is a separate process.
3. Campus Security verifies or rejects the Student ID.
4. Admin registration-review tools remain available. Pending/approved review is not a Student Portal prerequisite; an explicit registration rejection remains an account denial.
5. Student Portal access requires:
   - Email verified
   - Student ID verified
   - Active user account and enrolled student record that is not explicitly rejected

## Files modified

- `api/auth/login.php`
- `api/auth/register.php`
- `api/auth/student-verification.php`
- `api/admin/manage.php`
- `api/students/id-verification.php`
- `admin/users.php`
- `staff/student-id-verification.php`
- `student-status.php`
- `includes/functions.php`

## Database findings

- `students.registration_approval_status` remains as Admin registration-review metadata. Pending/approved review does not gate Student Portal access; explicit rejection remains a denial.
- The previous live snapshot recorded 15 pending registrations; the database was not re-read during this change.
- The historical `security_account_status` columns remain in the database from the earlier workflow but are no longer used as active account gates.
- Existing student, verification, notification, and audit records are preserved.

## Role permissions

Live role-permission inspection confirms:

- `security` has `identity.verify`.
- `staff` does not have `identity.verify`.
- `admin` does not have `identity.verify`.
- `student` does not have `identity.verify`.

## Admin approval

Admin User Management now:

- Displays registration approval status.
- Shows pending students.
- Provides Approve Account and Reject actions.
- Reject requires a reason.
- Uses server-side Admin role checks.

## Security verification

Security Student ID page now contains only Student ID verification/rejection actions.

Security account approval UI and endpoint logic were removed.

## Login restrictions

Login and shared session checks require:

1. Correct password and student role.
2. Active account and enrolled student record.
3. Verified email.
4. Student ID verified by Campus Security.

An eligible student must complete a fresh `LOGIN`-purpose email verification challenge before reaching the Student Dashboard. Admin registration approval is not an additional access prerequisite.

## Tests performed

- Nine focused eligibility-state smoke cases passed, including Admin-review PENDING and explicit rejection behavior.
- PHP syntax checks passed for all five modified PHP files.
- Local login page returned HTTP 200; anonymous direct dashboard access redirected to student login.
- PHP syntax checks passed for changed login, registration, Admin, Security, and status files.
- Live Admin and Security route checks returned login redirects for unauthenticated requests.
- Live permission inspection confirmed Security is the only role with `identity.verify`.
- Live database found 15 pending registrations.

## Tests not performed

- Live Admin approve/reject browser test.
- Live Security verify/reject browser test.
- Live wrong-role direct API test.
- Live email delivery and OTP submission.
- Live Student Dashboard session test.
- Real multi-tab account isolation test.
- Fresh live database read; the PHP CLI lacks the PDO MySQL driver and no MySQL client was available.

## Backups

- Source backup: `backup/master-workflow-restored-source-20261202-165921.zip`
- Database backup: `backup/master-workflow-restored-20261202-165921.sql`
