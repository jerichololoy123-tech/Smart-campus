# Smart Campus — Lost & Found and Student Identification System

A PHP 8 + MySQL application (HTML5, CSS3, vanilla JavaScript, PDO) that runs on XAMPP at
`http://localhost/smart-campus/` by default. The public URL, database connection, secrets, and upload
directory are environment-configurable for later hosting.

Integrated student identity, Lost & Found, campus-office, administration, and messaging workflows:

1. **Student Identification & Authentication** — users, roles, student records, campus IDs, staff-performed
   identity verification.
2. **Lost & Found Management** — lost reports, found items, a weighted matching engine, claims with ownership
   evidence, custody tracking and release transactions.

Everything displayed comes from MySQL. Every write is validated in PHP, authorized server-side, and audited.

---

## 1. Folder structure

```
smart-campus/
├── index.php                  Landing page (live counters + recent found items)
├── login.php  register.php  forgot-password.php  reset-password.php  logout.php
├── install.php                Admin-only, read-only setup checks
├── README.md
├── config/
│   └── database.php           PDO connection (exceptions, assoc fetch, no emulated prepares)
├── includes/
│   ├── bootstrap.php          Constants, session start + idle timeout, error logging, loads config/functions
│   ├── functions.php          Helpers: escaping, CSRF, auth, audit, notify, uploads, matching engine
│   ├── announcements.php      Scheduled publishing shared by the portals and CLI job
│   ├── header.php  footer.php Shared layout (role-aware sidebar, topbar, notification bell)
│   └── denied.php             403 page
├── middleware/
│   ├── auth.php               Requires a valid session
│   └── role.php               Requires $ALLOWED_ROLES
├── student/                   dashboard, reports, claims, notifications, announcements, profile
├── staff/                     Office B dashboard, release queue, claim details and verification,
│                              handover history and receipts; plus existing campus desk pages
├── office-a/                  Office A dashboard and Lost & Found inbox
├── admin/                     dashboard, reports, users, announcements, categories, locations,
│                              claims, analytics, audit-logs, settings
├── api/
│   ├── auth/      login, logout, me, register, password
│   ├── students/  verify, profile
│   ├── items/     search, custody, verify-release
│   ├── lost/      create
│   ├── found/     create
│   ├── matches/   list, review
│   ├── claims/    create, respond, review
│   ├── releases/  create
│   ├── notifications/ list
│   ├── announcements/ manage (Admin-only)
│   ├── reports/   dashboard, manage
│   ├── admin/     manage
│   └── files/     private evidence, message attachments, profile pictures and item photos
├── assets/
│   ├── css/style.css          Full design system (CSS variables, cards, tables, modals, responsive)
│   └── js/app.js              Forms via fetch, toasts, modals, filters, sorting, previews, mobile nav
├── scripts/
│   └── publish-announcements.php  CLI-only scheduled publishing job
├── uploads/
│   ├── items/                 Item photos blocked from direct access; served through item-photo.php
│   ├── evidence/              Private claim evidence (deny-all .htaccess)
│   ├── profiles/              Private student profile pictures (deny-all .htaccess)
│   └── .htaccess              PHP engine disabled in the whole uploads tree
└── database/
    ├── migrations/             Safe, additive updates for existing databases
    └── smart_campus.sql        Fresh-install schema + seed data
```

## 2. Source code

All source is in this folder — nothing is stubbed. There are no placeholder buttons: every control posts to a
real endpoint, and every number on every dashboard is a query result.

## 3. MySQL schema

`database/smart_campus.sql` creates the `smart_campus` database and its tables with foreign keys, unique
constraints and indexes:

`roles`, `permissions`, `role_permissions`, `users`, `email_verifications`, `email_verification_events`,
`students`, `campus_ids`, `identity_verifications`,
`categories`, `locations`, `items`, `item_photos`, `lost_reports`, `found_reports`, `matches`, `claims`,
`claim_history`, `claim_evidence`, `custody_records`, `release_transactions`, `student_conversations`,
`student_messages`, `conversations`, `conversation_participants`, `messages`, `message_receipts`,
`message_attachments`, `conversation_notes`, `conversation_events`, `user_blocks`, `item_verifications`,
`notifications`, `audit_logs`, `login_attempts`,
`password_resets`, `system_settings`, `file_metadata`, `announcements`, `announcement_reads`.

Student academic profiles use the existing `students` table. For existing installations, back up
the database and apply `database/migrations/20261024_student_academic_profile.sql` once. It adds
nullable section, department/college, and private profile-picture reference fields without changing
existing student records. Registration and the student profile save course, year level, section,
department, contact number, and optional profile picture. Student IDs and names remain read-only
to students; authorized administrators can correct academic fields in the Student Management view
at `/admin/users.php`. Profile pictures are served to their owner and authorized office accounts;
students can view a picture only when its owner has an active, non-anonymous found report.

Existing installations must back up `smart_campus` and apply
`database/migrations/20261112_student_reporter_profiles_chat.sql` once before deploying the matching
profile and chat changes. It adds opt-in anonymity to found reports and creates the report-linked
student conversation/message tables. Existing reports default to anonymous because no public-identity
preference was recorded for them. Fresh installations use the updated `database/smart_campus.sql`.
The found-report submitter is always taken from the authenticated account; the form explains that new
reports show the student name and permitted academic details unless anonymity is selected. Anonymity
only hides identity from other students, not from authorized staff and administrators.

For existing installations, back up `smart_campus` and apply
`database/migrations/20261114_campus_messaging.sql` once after the earlier student-chat migration.
This additive migration creates office/support conversations, participants, messages, receipts,
private attachments, internal notes, events, and blocks, and copies existing student conversations
and messages while retaining the legacy tables. It does not delete users, reports, claims, or messages.
It adds an `office_a` role for separately provisioned Lost & Found accounts. Existing `admin` accounts
remain System Administration accounts; provision Office A staff separately. Fresh installations use the updated
`database/smart_campus.sql`.

The shared messaging workspace supports student-to-student messages, Office A, Office B, and Admin
Support; authorized staff inboxes; internal staff coordination and notes; case-linked threads;
read/delivery receipts; notifications; and private JPG, PNG, WEBP, and PDF attachments (8 MB maximum).
System Administrators see Admin Support and staff-coordination threads they participate in; Office A
and Office B conversation content is available to an administrator only when explicitly assigned,
and that access is recorded in the audit log.
Student conversations are participant-only and are never included in staff inboxes. Evidence and
attachments are delivered through authorization-checked endpoints, not public file URLs.
The messages workspace presents role-scoped conversation filters, server-side search across permitted
message history, private participant avatars with initials fallback, and a recipient dialog. The
student portal's Students filter is a paginated contact directory, separate from the conversation
list; it searches names, programs, and year levels without exposing student numbers or contact details.
Student office filters show the actual Office A, Office B, and Admin Support channels, while authorized
staff can use a paginated Staff directory to message active colleagues. The shared list also provides
a manual refresh control for both conversations and directories.
Student directory contacts must have an active account, the messaging permission, an enrolled student
profile, and a verified sign-in email, and must not be blocked by either party. Email verification is a
login requirement, not proof of official enrollment. Starting a chat reuses the pair's existing conversation when available.
Conversation avatars require participant access; directory avatars are available only to an authorized
student viewing an eligible, unblocked contact. Staff-directory avatars require both sender and recipient
messaging permissions and are limited to active colleagues with an authorized staff role. All avatar files remain private.
Once new conversations exist, do not roll back by dropping these tables; restore the pre-migration
database backup together with the matching previous application version if a rollback is required.

For an existing messaging installation, back up `smart_campus` and apply
`database/migrations/20261114_message_edit_delete.sql` once after
`database/migrations/20261114_campus_messaging.sql` and before deploying the matching application
files. It adds edit timestamps, soft-delete metadata, and an append-only edit-history table; it does
not remove messages or attachments. Fresh installations already have the matching schema in
`database/smart_campus.sql`. Users may edit or remove their own non-case-linked messages for
15 minutes by default. Messages with attachments can be removed but not edited; case-linked messages
cannot be changed. "Remove for You" hides a message only for the current participant and is not
limited by the edit/unsend window. Messages removed for everyone remain in the database for audit
while their attachment downloads are blocked. Set `MESSAGE_EDIT_WINDOW_MINUTES` from `0` to `1440`
to configure the edit and unsend window; `0` disables editing and removal for everyone, but does not
disable "Remove for You." Do not apply this migration to a database that already has
these columns and table. If rollback is needed, restore the pre-migration database backup together
with the matching previous application version; do not drop the history table after messages are edited.
This migration was validated on an isolated schema and applied to the local `smart_campus` database
on 2026-11-14 after fresh project and database backups. For other installations, validate it on a
restored staging copy before applying it to their live database.

For existing messaging installations, back up `smart_campus` and apply
`database/migrations/20261114_message_visibility.sql` once after
`database/migrations/20261114_message_edit_delete.sql`. It adds participant-specific message hiding
for "Remove for You" without deleting or rewriting messages. Conversation previews and message
history require this table, so apply the migration before deploying the matching application files.
Fresh installations already include the table. The migration was applied to the local `smart_campus`
database on 2026-11-14 after project and database backups; do not apply it again to that database.

For existing messaging installations, back up `smart_campus` and apply
`database/migrations/20261117_message_idempotency.sql` once before deploying the matching message API.
It adds a nullable per-sender request identifier with a unique constraint so retried sends cannot
create duplicate message records. Existing messages keep a NULL identifier. Fresh installations
include the column and index in `database/smart_campus.sql`.

Profile pictures for Office A, Office B, and Admin accounts use the nullable
`users.profile_picture` reference. Existing student pictures remain in
`students.profile_picture` and continue to use the private student-picture endpoint. For existing
installations, back up the project, upload directory, and database, then apply
`database/migrations/20261114_account_profile_pictures.sql` once before deploying the matching
application files. The shared authenticated account page can update an account's own picture and
password; private avatar delivery is restricted to that signed-in account. Fresh installations
include the column in `database/smart_campus.sql`.

Found-item publication uses `database/migrations/20261030_found_item_publication.sql` on existing
installations. Back up `smart_campus`, then apply this migration once before deploying the matching
PHP changes; it adds a nullable publication timestamp and leaves every existing report unpublished
until Office B reviews and confirms physical custody. On a fresh install, the column is already in
`database/smart_campus.sql`. Staff / Office B actions are: confirm the physical item was received,
mark it under review, then explicitly make it available. System Administration can review reports,
but only Office A handles ownership decisions and only Campus Security performs custody or publication
actions. Browse, item details, claims, matching, and photo
delivery all require that published state and active custody; student submissions alone never
publish an item. Photos are kept private until publication and are served through the authorized
`/api/files/item-photo.php` endpoint.

Found reports can also store an optional exact campus spot in `found_reports.place_detail`.
Existing installations should back up `smart_campus` and apply
`database/migrations/20261030_found_report_place_detail.sql` once before deploying the matching
PHP changes; it adds one nullable `VARCHAR(160)` column and does not alter existing reports.

For an existing installation, first back up the database, then import
`database/migrations/20261004_announcements.sql` into `smart_campus` using phpMyAdmin or the MySQL
client. It creates only the two announcement tables if they do not already exist and does not drop
or rewrite existing records. Do not re-import the full `smart_campus.sql` into an existing database:
that fresh-install schema intentionally resets its tables. Roll back only if announcement records
can be discarded: drop `announcement_reads` first, then `announcements`.

The claim verification and return workflow migration is
`database/migrations/20261015_claim_workflow.sql`. Back up the database, then import this file
once into `smart_campus` using phpMyAdmin or the MySQL client before deploying the matching PHP
changes. It extends the claim status enum and adds identity/ownership review fields plus
`claim_history`; existing claim and release rows are retained, and the legacy identity flag is
copied into the new verification status. Do not re-import this migration. If rollback is required,
restore the pre-migration backup together with the previous application version; do not drop the
new fields or history table if they contain workflow records.
Office A starts and records the ownership assessment. Approval requires sufficient evidence and an
available item in active custody, then moves the claim to `READY_FOR_RELEASE`; approval does not
perform identity verification or hand over the item. Rejection and requests for more information
include a recorded reason. A student can respond to `MORE_INFO` with additional notes and a private
image; the claim returns to `UNDER_REVIEW` and preserves earlier evidence and history.

Claim office responsibilities use distinct existing roles: `office_a` is the Lost & Found Office
(ownership review, approval and rejection), `staff` is the Campus Security Office (approved-claim queue,
in-person identity and item verification, and physical handover), and `admin` is reserved for System
Administration. Login, session checks, page gates, and API gates require the selected portal and database
role to match. The active deployment retains its existing database role-permission rows; do not apply
`database/migrations/20261030_claim_office_role_separation.sql` to that shared database without
reviewing and explicitly approving its permission changes. Claim references shown to users are stable
labels derived from the existing claim ID (`CLM-000001`); no extra claim table or reference column is
required.

For existing installations, back up `smart_campus` and apply
`database/migrations/20261116_admin_role_separation.sql` once before deploying the separated portal
permissions. It removes operational report, claim, identity, item, and match permissions from the Admin
role without changing users, account roles, or password hashes. The current local database has this
migration applied.

Office B item checks and explicit identity checklist results are stored as verification history. On
existing installations, back up `smart_campus` and apply
`database/migrations/20261030_office_b_item_verification.sql` once before deploying these changes.
The migration adds checklist columns to identity-verification records, creates append-only
`item_verifications`, gives staff the existing `identity.verify` permission, and adds a unique
handover-per-item index after checking existing records for duplicates. The Campus Security dashboard,
approved-claim processing page, handover history, and printable receipt reuse the shared portal layout,
session, notification, claim-history, audit, and database infrastructure.

Student sign-in email verification uses
`database/migrations/20261024_student_email_verification.sql` for existing installations. Back up
the database, then apply this additive migration once before deploying the matching PHP changes.
It adds an email-verification timestamp and stores only keyed code hashes, expiration/use state,
and rate-limit event metadata; it does not modify existing accounts or claims. For a fresh install,
the full schema already includes these changes.

Set `EMAIL_VERIFICATION_KEY` in the server-side `.env` file to a unique random value of at least
32 characters. Generate one with `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`; do not use
the empty example value or commit the real key. Configure working SMTP credentials in `.env` as
well. Student sign-in fails closed if the key or mail transport is unavailable; no demo code or
fallback recipient is used. A six-digit code expires after five minutes, is single-use, and is
limited to five attempts. Resends are limited to once per minute and five requests per account in
15 minutes, with additional IP-based limits.

Password recovery uses a separate four-digit email code. On an existing installation, make and
verify a database backup, then apply `database/migrations/20261101_password_reset_codes.sql` once
before deploying the matching recovery page and helper. The migration adds attempt/verification/
resend metadata and IP request limits; it retains existing reset rows and application data. Fresh
install schemas already include the new columns and `password_reset_requests` table. Configure
working SMTP credentials (`SMTP_HOST`, `SMTP_PORT`, `SMTP_SECURE`, `SMTP_USERNAME`,
`SMTP_PASSWORD`, and optionally `SMTP_FROM_EMAIL` / `SMTP_FROM_NAME`) in the server-side `.env`.
Recovery codes are stored as password hashes, expire after 10 minutes, allow five verification
attempts, and are single-use. Resends are delayed by one minute and account/IP request rates are
limited. The recovery page does not reveal whether an email belongs to an active account. Do not
deploy the new recovery code until the migration is applied; the unverified live-database backup
must be resolved before changing that database.

Admins manage drafts, publication, scheduling, expiry, priority, and archives at
`/admin/announcements.php`. Students see only published, currently eligible announcements at
`/student/announcements.php`; opening a detail page records a per-student read. Due scheduled
announcements are promoted when an announcements page is requested; for publication and important/
urgent notifications on time even when nobody visits the portal, schedule
`scripts/publish-announcements.php` to run once per minute with PHP CLI (Windows Task Scheduler or
cron). For the default XAMPP installation, the Task Scheduler action is:
`C:\xampp\php\php.exe C:\xampp\htdocs\smart-campus\scripts\publish-announcements.php`.
Important and urgent posts create existing in-app notifications for active student accounts; routine
posts do not.

Seed data: 4 roles, 14 permissions, 14 categories, 12 campus locations, 4 demo users, 2 student records with
campus IDs, and system settings (`match_threshold = 40`, `max_upload_mb = 4`, `login_max_attempts = 5`,
`login_lockout_minutes = 15`, `unclaimed_days = 90`).

## 4. XAMPP setup

### Authentication context schema

This version requires the `auth_contexts` table. Fresh installations include it in
`database/smart_campus.sql`. For an existing database, back it up, check whether the table exists, and only
if it is missing apply `database/migrations/20261130_auth_contexts.sql` to the existing Smart Campus
database before deploying the matching PHP and JavaScript files. Do not re-import the fresh-install SQL
into an existing database. Production must use the configured HTTPS `APP_PUBLIC_URL`; tab-aware PHP
navigation depends on the service worker, and browsers without service-worker or site-storage support
cannot retain an authenticated tab context.

1. Install XAMPP with PHP 8.0 or newer.
2. Copy the `smart-campus` folder to `C:\xampp\htdocs\smart-campus\`.
3. Start **Apache** and **MySQL** in the XAMPP control panel.
4. If `.env` does not already exist, copy `.env.example` to `.env`; never overwrite an existing private
   configuration. Keep `.env` private and set local MySQL/SMTP values there. The default `APP_PUBLIC_URL`
   is `http://localhost/smart-campus`.
5. Make sure the configured upload directory (default `uploads`) is writable. Keep `uploads/messages`,
   `uploads/evidence`, and `uploads/profiles` private; downloads go through authenticated endpoints.

### Environment configuration

`includes/bootstrap.php` loads `.env` when present. `.env.example` is the safe local template;
`.env.production.example` is a placeholder-only production template. Set the following in the hosting
environment (prefer the host's secret-variable panel over a `.env` file inside the document root):

- `APP_ENV=local` or `production`
- `APP_PUBLIC_URL` to the exact application URL, including any subdirectory
- `APP_UPLOAD_DIR` to a writable upload directory; use an absolute path outside the public document root
  for production (create it and grant the PHP process write access before starting the application)
- `APP_SESSION_DIR` to a dedicated writable session directory outside the public document root for
  production (create it and grant the PHP process write access before starting the application)
- `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASSWORD`
- `DB_SSL_CA` and `DB_SSL_VERIFY_SERVER_CERT=true` for a remote production MySQL server
- SMTP and `EMAIL_VERIFICATION_KEY` values required by the existing email-verification and recovery flows

Production configuration requires an HTTPS public URL, an explicit non-empty database password, and
existing writable upload and session directories outside the public application directory. Session cookies are marked Secure in production,
and remote production database connections require a CA and certificate verification. Never commit `.env`
or other `.env.*` files; `.gitignore` allows only the safe example templates. The root Apache rules deny
HTTP access to `.env` files.

### Backups and migration safety

Before any database migration, take a database dump and a separate copy of the project and upload files.
Keep backups outside the web root, restrict access, and encrypt them when moving or storing them off-device.
For default XAMPP, a PowerShell command that prompts for the MySQL password and writes a timestamped
database dump is:

```powershell
New-Item -ItemType Directory -Force -Path 'D:\smart-campus-backups' | Out-Null
$backup = Join-Path 'D:\smart-campus-backups' ("smart_campus-" + (Get-Date -Format yyyyMMdd-HHmmss) + '.sql')
$command = '""C:\xampp\mysql\bin\mysqldump.exe" --single-transaction --routines --triggers --events --default-character-set=utf8mb4 -u root -p smart_campus > "' + $backup + '""'
& $env:ComSpec /c $command
if ($LASTEXITCODE -ne 0) { throw "Database backup failed." }
```

Verify that the dump exists and is non-empty, then test-restoration into a separate database before relying
on it. Back up the project source and the configured upload directory separately; treat `.env` as a secret
and store it only in an encrypted/private backup. To restore, create a separate target database and import
the dump with phpMyAdmin or `mysql`, restore the matching project/upload files, then apply the target
environment's configuration. Do not import `database/smart_campus.sql` into an existing database; that
file is for fresh installations only. Existing databases receive only the documented additive migrations.

## 5. Database import

1. Open `http://localhost/phpmyadmin`.
2. For a fresh install only, create `smart_campus` (collation `utf8mb4_general_ci`) or let the schema create it.
3. For a fresh install only, select **Import**, choose `database/smart_campus.sql`, and run it. For an
   existing installation, retain the database and apply only the required migration files after a verified backup.
4. Open `http://localhost/smart-campus/install.php` as an administrator to review read-only environment checks.
   The page does not set or reset account passwords.
5. Open `http://localhost/smart-campus/`.

### Text encoding

Application source text and pages use UTF-8. The shared PHP bootstrap sets the response charset,
JSON responses declare UTF-8, and PDO connects with `utf8mb4`; the fresh-install schema uses an
`utf8mb4` database collation. Do not apply `utf8_encode`, `utf8_decode`, or blanket conversions to
database values. Existing records that appear corrupted must be backed up and reviewed field by
field before any data repair.

## 6. Demo accounts

| Email | Role | Password |
|---|---|---|
| `admin@demo.local` | Admin | Set a unique password before use |
| `staff@demo.local` | Staff | Set a unique password before use |
| `student@demo.local` | Student (2023-00145, Maria Santos) | Set a unique password before use |
| `student2@demo.local` | Student (2022-00871, Jose Reyes) | Set a unique password before use |

Students can sign in using their Student ID Number or registered email address. Admin and Staff continue
using their registered email. The server reads the account role and sends the user to the matching
dashboard; student sign-in completes the existing registered-email verification step. These are
development-only account names; provision unique passwords through a trusted administrative process before use or deployment. Student accounts must also have a
real, deliverable email address and configured SMTP plus `EMAIL_VERIFICATION_KEY` to complete sign-in;
the seeded `@demo.local` addresses cannot receive verification mail.

## 7. Testing instructions

**End-to-end happy path**

1. Log in as `student@demo.local` → *Report Lost Item* (e.g. category Electronics, "Black Acer laptop bag",
   Library, yesterday), then confirm its reference appears in *My Reports* and Admin → *Reports Management*.
2. Log in as a student and report a found item. Confirm it appears as pending in *My Reports* and Admin →
   *Reports Management*, but does not appear in Browse Found Items before staff action.
3. Ensure the physical item has actually reached the desk. Staff / Office B confirms receipt, marks the
   report under review, and makes it available. Admin → *Reports Management* shows the resulting status.
   Confirm it then
   appears in Browse Found Items and its public card does not expose private ownership marks.
4. Staff → *Match Review*: the engine produces a scored match (category 20, location 20, date proximity 20,
   brand/model 15, colour 10, keywords 15). Confirm it.
5. Student receives a *possible match* notification → opens the item → submits a claim with at least 20
   characters of ownership proof and optional private evidence.
6. Lost & Found Office → *Ownership Claims*: start review and assess ownership evidence, including notes.
   Request additional information if needed. Identity and item checks are performed later by Campus Security.
7. Office A approves only after sufficient ownership evidence. The claim becomes `READY_FOR_RELEASE` and
   appears in Campus Security Office → *Handover Queue*. Approval does not complete a handover.
8. If Office A marks the evidence insufficient or requests more information, the student sees the notes in
   *My Claims*, can add a written response and optional supporting image, and the claim returns to
   `UNDER_REVIEW` with prior evidence and decisions retained in its history.
9. Campus Security Office → *Handover Queue*: open the approved claim, record the in-person identity checklist and
   physical-item inspection. Any failed result blocks release and notifies Office A. After both checks pass,
   confirm the actual physical handover in the confirmation dialog. Only then does the claim become
   `COMPLETED`, the item become `RELEASED`, custody close, competing claims receive a closure reason, and
   the student and Office A receive notifications.
10. Use *Handover History* to search saved transactions and open or print their receipts.
11. Admin → *Audit Logs* and *Analytics* show the whole trail.

**Authentication** — choose Student, Office A, Office B, or Admin on the Login page. Students sign in
with their registered Student ID Number or email address; staff and administrators use their registered
email. The server verifies that the account's database role is valid for the selected portal. Authenticated
identity is held in a random, server-validated `auth_contexts` token scoped to the browser tab; the PHP
session cookie stores anonymous form state and CSRF tokens, not the authenticated user. Same-origin PHP
navigation and API requests receive the current tab token through the service worker or the fetch wrapper.
Tokens are kept in per-tab `sessionStorage` and a service-worker IndexedDB mapping, never in URLs or
`localStorage`. The service worker and site storage must be available (HTTPS in production; localhost is
secure for development). Sign out revokes only that tab's token. A newly opened tab signs in separately;
the server checks account status and role on every protected request. Office A uses `office_a`, Office B
uses `staff`, and System Administration uses `admin`. The Admin account cannot be promoted, demoted, or
disabled through User Management. Students complete the existing email-code verification. Wrong passwords
return a generic error, 5 failures trigger a 15-minute lockout, disabled accounts cannot log in, and
non-remembered contexts follow the configured idle timeout (30 minutes by default, up to the configured
limit). Selecting “Keep this tab signed in” gives that tab a maximum 30-day context lifetime. All four
database roles can recover passwords with an emailed single-use code and change their own password from
their portal settings.

**Authorization** — while logged in as a student, open `/staff/dashboard.php`, `/staff/release.php`,
`/admin/dashboard.php`, and `/admin/users.php`: each must deny access. Call `api/items/verify-release.php`,
`api/claims/review.php`, or `api/releases/create.php` as a role without that office authority: JSON 403.
System Administration and Lost & Found Office accounts must not access Campus Security custody or handover pages; Campus Security accounts must not submit
ownership decisions through `api/claims/review.php`.
The authenticated user ID and role are reloaded from the database using the tab context on protected
requests. Role names are normalized before matching, while page and API role gates remain server-side.

**Business rules to try breaking**

- Submit two active claims on the same item → blocked.
- Approve a claim before sufficient Office A ownership assessment → blocked.
- Record a handover before Office B identity and item verification both pass → blocked.
- Record a handover without confirming the physical transfer → blocked.
- Release an item twice → blocked ("already released").
- Approve a claim you filed yourself → blocked.
- Verify a student whose campus ID is expired or blocked → blocked with a reason.

**Security** — try `' OR 1=1 --` in login and search (prepared statements, no effect); put
`<script>alert(1)</script>` in an item description (escaped on output); post a form without the CSRF token
(rejected); upload a `.php` file renamed to `.jpg` (rejected by `finfo`/`getimagesize`, and the uploads tree
has the PHP engine disabled); request a private evidence file by URL while logged in as another student or
Office B (403 from `api/files/evidence.php`). Direct item-photo URLs under `uploads/items/` are denied; the
`api/files/item-photo.php` endpoint checks ownership/staff access or published status plus active custody
before streaming an image.

**UI** — check desktop (sidebar), tablet and mobile (drawer) widths; loading spinners, empty states, and
confirmation dialogs on destructive actions. Student, staff, and admin navigation includes a shared
notification center and help/guidelines page. The found-item browser should show a clear empty or retry state
when search returns no results or fails, and only renders safe public item fields. Admin → *Reports Management*
combines lost and found reports with search, filters, sorting, pagination and private authorized details.
Staff → *Found Items* and *Custody* provide physical receipt, review and publication controls.

## 8. Integration explanation

The link between the two subsystems is the **authenticated user ID**, never a student number typed into a
browser.

- `users` ⇄ `students` ⇄ `campus_ids` establish *who the person is*.
- Every `lost_reports.reporter_user_id`, `found_reports.finder_user_id` and `claims.claimant_user_id` is taken
  from `$_SESSION`, so a report or claim can never be filed on someone else's behalf.
- A claim has an Office A ownership decision and separate Office B identity and item checks.
  Identity attempts are stored in `identity_verifications`; append-only item inspections are stored in
  `item_verifications`; status changes and outcomes are retained in `claim_history`. Matching scores never
  grant any verification.
- Office A approval is not a handover. Physical transfer is a separate, explicitly confirmed transaction that
  completes the claim, updates the item, found report, custody record and any linked lost report, closes
  competing claims, then notifies and audits. An item is not considered returned merely because a claim was
  approved.

Identity is verified by Office B after Office A approval and before the physical pickup.

## 9. File-by-file explanation

**Core**

- `config/database.php` — PDO connection; exceptions on, associative fetch, emulated prepares off.
- `includes/bootstrap.php` — constants (`APP_ROOT`, `APP_URL`, `UPLOAD_PATH`), timezone, error logging to
  file rather than the screen, and app-specific PHP sessions with a 30-minute idle timeout. Session files
  are kept longer than the app's maximum session lifetime so PHP garbage collection cannot expire them early.
  Included by every page and API.
- `includes/functions.php` — the toolbox: `e()` output escaping, `csrf_token()`/`require_csrf()`,
  `current_user()`, `user_has_permission()`, `json_response()`, `request_input()`, `audit()`, `notify()` /
  `notify_role()`, `setting()`, `generate_reference_code()` (LST-/FND- codes), `store_upload()` (MIME +
  image check, random filename, `file_metadata` row), `score_pair()` and `run_matching_for_lost/found()`
  (the weighted engine), plus badge/date/photo view helpers.
- `includes/header.php` / `footer.php` — layout, role-aware sidebar, notification dropdown and polled unread counter.
- `middleware/auth.php` / `role.php` — session and role gates; they return JSON errors for `/api/` requests
  and the denial page for normal pages.

**Public pages** — `index.php` (hero, how it works, features, FAQ, live counters, recent found items),
`login.php` (role-aware Student ID or email/password login), `register.php` (student number, name, program,
year level, personal Gmail address, password), `forgot-password.php` (same-page email OTP recovery for all active roles),
`reset-password.php` (retired legacy link route), `logout.php`.
Student registration accepts only a valid, not-yet-registered `@gmail.com` address. Student verification
codes are sent to the address saved on that account.

**Student pages** — `dashboard.php` (quick actions and personal counters), `report-lost.php`,
`report-found.php`, `browse.php` (JS search/filter against `api/items/search.php`, public-safe fields only),
`item.php` (public-safe found-item details + official claim form), `profile-view.php` (permitted public
student profile and contribution summary), `chat.php` (student messaging and campus support),
`my-reports.php`, `my-claims.php`, `notifications.php`, `profile.php`, `settings.php`. Browse supports keyword, category,
location, date, photo, reporting-source,
custody, claim-eligibility, and sort filters; report status, office custody, and claim status are presented
separately. Ownership claims require a published report, exactly one active custody record held by an authorized
office account, and no approved claim or recorded release. Students also see their own possible-match suggestions.
Non-anonymous student reporters can link to their public profile and start a private conversation tied to the found
report. Anonymous reporters are hidden from other students. Messages persist, create notifications, show unread
counts, and refresh via controlled AJAX polling; sending is limited to 20 messages per minute and 2,000 characters
per message. Students can also start case-linked Office A, Office B, and Admin Support conversations. Attachments
are private, limited to JPG/PNG/WEBP/PDF and 8 MB, and served only after conversation authorization. Finder
contact details and private item-identification fields are not exposed.
(editable contact fields and own-account password change — student number, name and program are official identity fields).

**Staff pages** — `dashboard.php` (live Office B counts, approvals, security queue, handovers, notifications),
`release.php` (approved-claim queue and physical handover confirmation), `claim-details.php` (claimant and
item checks plus chronological history), `verify-identity.php`, `handover-history.php` (search, date filters
and pagination), `messages.php` (Office B inbox and internal coordination), `profile.php` (own-account security and password change), `settings.php`
(personal appearance, accessibility, and in-app notification preferences), and `receipt.php` (saved-transaction receipt).
Existing report, custody, and match pages remain in the shared staff portal.

**Office A pages** — `office-a/dashboard.php` provides the Lost & Found inbox and claim-review shortcuts;
`office-a/messages.php` is the Office A support inbox, and `office-a/settings.php` manages personal preferences.
`admin/claims.php` is shared with the Admin oversight
role and is permission-checked for claim review.

**Admin pages** — `dashboard.php`, `reports.php` (unified lost/found management), `users.php` (change role, enable/disable, block campus ID),
`messages.php` (Admin Support inbox), `categories.php`, `locations.php`, `claims.php` (oversight), `analytics.php`, `audit-logs.php`,
`settings.php` combines administrator personal preferences with validated, audited system configuration,
status and role information.

**Notifications** — reports, claims, verification, releases, and announcements use the shared `notifications`
table. Priority and recipient role are persisted; history and unread counts are scoped to both the
authenticated user and their current role. Message notifications reuse that table and link each message to
its sender, conversation, and message record; they show a short preview, the permitted private sender avatar,
and open the recipient's authorized conversation. Message notifications are routed to the assigned staff
member or the appropriate office inbox; student-to-student messages notify only the other participants.
Assignment, reassignment, resolution, reopening, escalation, and high-priority updates notify conversation
participants or the affected assignees. Reading a visible message range also marks its associated message
notifications read; opening the Messages page alone does not mark them read.

The shared header refreshes its latest five notifications and the unread-notification and unread-message
counts every 10 seconds while the page is visible. Notification counts and message receipt counts remain
separate. History provides search, category/priority/date filters, pagination, read/delete actions, and
related-record links. Admin dashboard counters include system-wide notification totals. Existing databases
must apply `database/migrations/20261101_notification_priority.sql` once; existing records are preserved and
tagged with each recipient's current role. Before deploying message-notification code to an existing database,
back it up and apply `database/migrations/20261114_message_notifications.sql` once after the campus-messaging
migration. It adds nullable sender/conversation/message references and indexes to the existing table without
rewriting or deleting notification records. Fresh installs use the updated schema.

Feature navigation uses a small, number-free red dot on each icon. Its state is derived from the signed-in
user's unread notification destinations, message receipts, and (for students) unread published announcements.
Opening a destination marks only that user's linked notifications read; opening an announcement records that
student's read state. New lost reports notify the staff and admin inboxes, newly published found items notify
enrolled students other than the submitting finder, and new claims notify both admin and Office A accounts.
These changes use the existing notification and read-state tables and require no database migration.

Personal settings are stored in `user_preferences` and `notification_preferences`. Existing databases
must be backed up and apply `database/migrations/20261114_user_settings.sql` once; this additive migration
preserves users, messages, and existing notifications. Appearance and accessibility preferences are
account-specific. Notification categories can mute noncritical in-app notices; security and account-access
alerts remain enabled. Administrators can set `system_settings.default_theme` and the 5–240-minute idle
session timeout; the theme setting is the fallback for accounts using the system theme.

The role model contains `student`, `staff` (Campus Security Office), `office_a` (Lost & Found Office), and
`admin` (System Administration). The messaging migration adds the distinct Office A role without changing existing
admin accounts or their assignments. System-wide administrative alerts continue to be delivered to active
`admin` accounts.

**APIs** — each one re-checks the session, the role, the CSRF token and every field, then responds with JSON.
The shared `auth/password` endpoint changes only the authenticated user's password after verifying the current
password; it is available from the Student profile, Admin settings, and Staff account-security page.
`auth/login|logout|me|register|password`, `students/verify|profile`, `lost/create`, `found/create`,
`items/search|custody|verify-release`, `matches/list|review`, `claims/create|review`, `releases/create`,
`notifications/list`, `chat/conversations|messages|manage|people`, `reports/dashboard`, `admin/manage`,
`files/evidence` and `files/message-attachment` (authorized private file streaming), `files/item-photo` (permission-checked item photos),
and `files/profile-picture` (role- and report-visibility-checked profile images).

**Assets** — `assets/css/style.css` is the complete design system built on the specified CSS variables
(`--primary #123B63`, `--accent #2563EB`, …) with cards, tables, badges, modals, toasts, skeletons, the
score meter, responsive breakpoints, reduced-motion and print rules. `assets/js/app.js` submits any
`.js-form` via `fetch` to its `data-endpoint`, handles `[data-post]` one-click actions with confirmation
dialogs, and drives toasts, modals, image previews, filtering, sorting and the mobile drawer.

## 10. Known limitations and future improvements

**Limitations**

- A configured SMTP transport is required for student email verification and password recovery.
- Production hosting configuration, database TLS settings, mail transport, and server permissions must be
  supplied and tested for the chosen host; public deployment has not been performed.
- One photo per item; no gallery or image resizing.
- Campus IDs have no QR/barcode scanning yet; identity checks are manual lookups by staff.
- Permissions are seeded and enforced, but there is no admin UI to edit the role→permission map.
- `unclaimed_days` is a setting, but expiry to `UNCLAIMED` is a manual staff action — there is no cron job.
- The matching engine uses simple token overlap, not stemming or fuzzy string distance.
- Local development may use HTTP; production configuration requires HTTPS and secure session cookies.
- Audit logs and the staff-only item register load a capped recent set; admin report management is paginated.

**Future improvements**

- Signed QR campus IDs scanned at the pickup counter.
- Email/SMS notification delivery with templates editable by admins.
- Fuzzy matching (Levenshtein/soundex) plus optional image similarity.
- Two-factor authentication for staff and admin accounts.
- Scheduled jobs for unclaimed-item expiry, storage reminders and digest emails.
- Exportable reports (CSV/PDF) and richer analytics charts.
- Photo gallery per item with thumbnails and EXIF stripping.

