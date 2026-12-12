# Smart Campus Dashboard HTTP 500 Repair Log

**Date:** 2026-11-12 (Asia/Manila)  
**Runtime project:** `C:\Users\jeric\Desktop\hhh\htdocs\smart-campus`  
**Database:** `smart_campus`

## Original error and root cause

Apache's error log recorded:

```text
SQLSTATE[42S02]: Base table or view not found: 1146
Table 'smart_campus.student_messages' doesn't exist
```

The exception was raised by `includes/header.php` on line 8 while preparing
the unread-message count. `student/dashboard.php` includes the shared header
on line 38, so an authenticated dashboard request failed with HTTP 500.
The student messaging code had been deployed, but its required database
migration had not been applied.

## Backups

- Project copy: `C:\Users\jeric\Desktop\hhh\smart-campus-backups\smart-campus-before-repair-20261112-142851`
  - Verified 196 source files and 196 copied files.
- Database dump: `C:\Users\jeric\Desktop\hhh\smart-campus-backups\smart_campus_before_repair-20261112-143428.sql`
  - Verified non-empty (152,977 bytes) and contains 31 table definitions.

The prompt named `C:\xampp\htdocs\smart-campus`, but that project and its
Apache logs are not present there. The running Apache, PHP, and MySQL
installation is under `C:\Users\jeric\Desktop\hhh`.

## Investigation and repair

Inspected the dashboard, shared header/bootstrap/helpers, authentication
middleware, database connection, schema, migration, PHP/Apache configuration,
and active Apache logs.

Applied the existing migration
`database/migrations/20261112_student_reporter_profiles_chat.sql`. It adds
`found_reports.anonymous_reporter` with a default of `1` (historical reports
remain anonymous), and creates the `student_conversations` and
`student_messages` tables with their existing foreign-key relationships.
No application source files were changed, and no existing records were
deleted or updated.

Record counts before and after the migration were unchanged:

| Entity | Count |
|---|---:|
| Users | 6 |
| Students | 4 |
| Found reports | 8 |
| Lost reports | 5 |
| Claims | 7 |
| Claim history | 37 |
| Release transactions | 5 |

## Verification

- **PASSED** — Project backup exists and file-count verification succeeded.
- **PASSED** — Database backup exists, is non-empty, and has 31 table definitions.
- **PASSED** — Migration completed successfully; the anonymity column and both messaging tables exist.
- **PASSED** — Conversation/message foreign keys exist (3 and 2, respectively).
- **PASSED** — Existing user, student, found/lost report, claim, claim-history,
  and release-transaction counts are unchanged.
- **PASSED** — The header unread-message SQL executes against the migrated database.
- **PASSED** — PHP 8.2.12 syntax checks for the dashboard, shared header,
  bootstrap, authentication middleware, and database connection.
- **PASSED** — An unauthenticated dashboard request redirects to sign-in (HTTP 302).
- **NOT TESTED** — Authenticated student dashboard rendering: the browser remains
  on the sign-in page and no credentials were supplied.
- **NOT TESTED** — Office A, Office B, Admin, and cross-portal workflows.

The latest recorded HTTP 500 entries predate the migration. The post-migration
unauthenticated request confirms the login redirect but does not establish
that every authenticated dashboard component or portal works.

## Portal-session isolation follow-up

The shared `SMARTCAMPUSID` cookie and shared authentication keys caused sign-ins
in different portal tabs to replace one another. The active application now
selects a distinct HttpOnly session cookie for Student, Office A, Office B,
Admin, and unauthenticated public requests. The login endpoint checks that the
account's database role matches the selected portal, and portal context is
preserved through navigation, API requests, image URLs, and sign-in redirects.
Office A and Admin still share the existing `admin` role and permissions; this
change does not create separate accounts or access-control policies.

Sign out is now a POST protected by the portal's CSRF token. It destroys only
the current portal session. GET requests cannot sign a user out. Email
verification's cancel action uses the same protected flow. CSRF rejection now
uses HTTP 403; the previous custom 419 code was surfaced as HTTP 500 by this
Apache setup despite returning the intended JSON error body.

### Follow-up verification

- **PASSED** — PHP 8.2 syntax checks for the modified PHP files.
- **PASSED** — Node syntax check for `assets/js/portal-context.js`.
- **PASSED** — The existing authenticated Student dashboard rendered in the
  integrated browser, and opening an Admin dashboard without an Admin session
  redirected to the Admin sign-in page.
- **PASSED** — Unauthenticated Student, Office A, Office B, and Admin requests
  were observed to use distinct `SC_STUDENT`, `SC_OFFICE_A`, `SC_OFFICE_B`, and
  `SC_ADMIN` cookie names; the session cookies are `HttpOnly` and `SameSite=Lax`.
- **PASSED** — GET `/logout.php` returned HTTP 405.
- **PASSED** — A logout POST with an invalid CSRF token returned HTTP 403 and
  did not sign out a session.
- **PASSED** — A CSRF-protected POST to `/logout.php?portal=office_a` returned
  HTTP 302 and expired only `SC_OFFICE_A`.
- **NOT TESTED** — Signing in four distinct real accounts simultaneously.
  No credentials were provided, and Office A/Admin remain the same database role.
- **NOT TESTED** — Standalone Google Chrome console/network inspection and the
  full authenticated workflows of Office A, Office B, and Admin. The integrated
  browser checks do not substitute for those tests.
- **NOT TESTED** — Database changes; none were made for portal-session isolation.

### Browser compatibility follow-up

The authenticated Student Messages page had no horizontal overflow at viewport
widths 1920, 1366, 768, 390, or 360 pixels. A profile-picture request observed
during the browser check also exposed an unrelated PHP 500: the query in
`api/files/profile-picture.php` selected `student.status`, but the actual
`students` table stores this field as `s.status`. Corrected the alias and
confirmed the authenticated profile-picture request now returns HTTP 200.
No database changes were needed.
