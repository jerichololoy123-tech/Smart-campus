# Smart Campus System QA Report

**Assessment date:** 2026-11-16 (Asia/Manila)  
**Environment:** Windows, Apache 2.4.58, PHP 8.2.12, MariaDB 10.4.32, local XAMPP-style installation  
**Scope:** Source inspection, syntax checks, anonymous HTTP smoke tests, read-only live database checks, and targeted security hardening. No deployment was performed.

## Release decision

**NOT READY FOR PRODUCTION.** This assessment confirms useful baseline checks but does not establish end-to-end workflow readiness. Authenticated workflows, browser interaction, concurrent handover protection, and production deployment settings remain unverified. The local database also lacks the claim-withdrawal migration already present in the source tree.

## Work performed

- Inventoried the Student, Office A, Office B (staff), and Admin page trees, API endpoints, SQL schema/migrations, uploads, and shared PHP components.
- Ran PHP syntax checks on 117 first-party PHP files (excluding backup and bundled-library copies): **117 passed, 0 failed**.
- Ran JavaScript syntax checks on 5 application JS files: **5 passed, 0 failed**.
- Checked unauthenticated HTTP access for 47 portal page routes. All returned the expected login redirect or public-page response; no unexpected status was observed.
- Smoke-tested the home page and login page (200), protected student page (302), and protected APIs (`/api/auth/me.php`, claim withdrawal, and announcement management) (401 unauthenticated).
- Ran `scripts/qa-readonly.php` against the live local database. It performs read-only checks and uses a temporary session location.
- Created `backup/pre-security-audit/smart_campus-20261116.sql` (223,308 bytes) with a MariaDB 10.4.32 dump. The dump was not restored into a separate database, so restoreability is unverified.
- Preserved the pre-hardening `.htaccess`, `install.php`, and `README.md` in `backup/pre-security-audit/` before changing them. Existing project snapshots remain under `backup/`.
- Did not change live database records or apply migrations.

## Portal and workflow matrix

| Portal / area | Status | Evidence and limits |
|---|---|---|
| Student — routes/auth gate | PASSED | Anonymous page routes redirect or return public response; API auth probe returns 401. |
| Student — registration, profile, reports, claims, notifications | BLOCKED | No test credentials supplied; no authenticated create/update transaction was run. |
| Student — claim withdrawal | BLOCKED | Source endpoint exists, but current DB reports `claim_withdrawal_migration_applied: false`. |
| Office A — routes/auth gate | PASSED | Anonymous route sweep returned expected redirects/responses. |
| Office A — report review, physical receipt, inventory, claim review | BLOCKED | No authenticated workflow execution. |
| Office B / staff — routes/auth gate | PASSED | Anonymous route sweep returned expected redirects/responses. |
| Office B — identity/item verification and actual release | BLOCKED | No authenticated workflow execution or concurrency test. |
| Admin — routes/auth gate | PASSED | Anonymous route sweep returned expected redirects/responses. |
| Admin — users, roles, categories, locations, announcements, analytics | BLOCKED | No authenticated CRUD operations were performed. |
| All — PHP and JS syntax | PASSED | 117 PHP files and 5 JS files passed syntax checks. |
| All — database structure and selected relationships | PASSED | Required tables present; selected orphan checks all zero. This is not a full schema/constraint audit. |
| All — browser behavior, mobile layout, buttons/forms/modals | BLOCKED | No authenticated browser walkthrough or viewport testing performed. |
| All — performance/load/concurrency | BLOCKED | No representative performance or concurrent request testing performed. |

## Database observations

The live database name was `smart_campus`. The read-only diagnostic found no missing required tables. Selected record counts were: 9 users, 7 students, 6 lost reports, 9 found reports, 9 claims, 7 custody records, 5 release transactions, and 640 audit logs. Orphan counts were zero for the checked student-user, lost-report-item, found-report-item, claim-found-report, custody-item, and release-claim relationships.

The claim-withdrawal migration is **not applied**. Apply `database/migrations/20261116_claim_withdrawal.sql` only after a separately verified backup and planned maintenance procedure. The dump created during this review has not been restore-tested.

## Security findings and fixes

### SEC-01 — Private source and backup directories reachable over HTTP

- **Severity:** High
- **Observed before fix:** `config/database.php`, two sample files under `backup/`, and bundled PHPMailer source returned HTTP 200. PHP source execution did not reveal its contents, but these directories should not be web-accessible; backups can contain readable PHP, SQL data, or secrets.
- **Fix:** Added deny-all `.htaccess` rules to `config/`, `backup/`, `scripts/`, and `PHPMailer-master/`.
- **Retest:** Each probed URL returned HTTP 403. `database/smart_campus.sql`, `.env`, and the CLI diagnostic script also return 403.
- **Residual risk:** The protection relies on Apache honoring `.htaccess`/`AllowOverride`. Production must keep private files outside the document root and verify equivalent web-server rules.

### SEC-02 — Setup page reset demo passwords to a known value

- **Severity:** High
- **Observed before fix:** `install.php` set four seeded accounts to the hard-coded `Campus@2026` password. The password was also listed in README setup instructions. Any administrator able to invoke the page could reset those accounts to the known value.
- **Fix:** Replaced the mutating setup action with a read-only environment check; removed the documented shared password and updated setup guidance and schema comment.
- **Retest:** `install.php` passes PHP lint. Static search found no remaining `Campus@2026` or reset-button text in active setup/schema documentation.
- **Residual risk:** Seeded demo account hashes are placeholders and need secure provisioning; do not use demo account names/passwords in production.

### SEC-03 — Baseline browser security headers absent

- **Severity:** Medium
- **Observed before fix:** Login response did not include common framing, MIME-sniffing, referrer, or permissions headers.
- **Fix:** Added `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, and a restrictive `Permissions-Policy` in root `.htaccess`.
- **Retest:** All four headers are present on the login response.
- **Residual risk:** No Content Security Policy was added because existing pages use inline scripts/styles; build and test a nonce/hash-based policy before enabling one. HSTS must be configured only on the HTTPS production host.

## Other checks

- The login cookie observed on local HTTP is `HttpOnly` and `SameSite=Lax`. `Secure` is off on local HTTP by design; the session helper enables it for production or HTTPS. HTTPS deployment was not tested.
- Upload helpers enforce configured size limits, MIME/image validation, randomized filenames, metadata insertion, and cleanup on metadata failure. Upload abuse cases were not submitted during this review.
- Upload directories include rules disabling script execution and direct access to private evidence. The probe of `uploads/items/index.php` returns 403.
- SQL/API business logic was reviewed by source inspection, not exercised as real authenticated users. Transaction/locking code presence is not proof of race safety.
- No appointment table or appointment API/page was found in the inspected schema/API/staff portal. Appointment management is **NOT IMPLEMENTED** in this project snapshot.
- The local environment does not provide a configured automated application test suite; no browser-driven test runner was run.

## Changed files

- `.htaccess` — added baseline response security headers.
- `config/.htaccess`, `backup/.htaccess`, `scripts/.htaccess`, `PHPMailer-master/.htaccess` — deny web access to private/server-only trees.
- `install.php` — removed the known-password reset; retained read-only setup checks.
- `README.md` — documented read-only checks and removed the shared seeded-account password.
- `database/smart_campus.sql` — corrected the seeded-password placeholder comment.
- `scripts/qa-readonly.php` — read-only DB/schema/integrity diagnostic created for this assessment.
- `backup/pre-security-audit/` — pre-edit copies of `.htaccess`, `install.php`, and `README.md`, plus the current SQL dump.
- `SYSTEM-QA-REPORT.md` — this report.

No live database structure or record was modified in this assessment. No deployment was performed.

## Release checklist

- [x] PHP and JavaScript syntax checks pass.
- [x] Anonymous portal route and selected API access checks behave as expected.
- [x] Private-path exposure found, fixed, and HTTP-retested.
- [x] Known-password setup reset removed and linted.
- [x] Selected database integrity checks show no missing required tables or orphans.
- [ ] Restore-test the database dump in an isolated database.
- [ ] Apply and verify the claim-withdrawal migration on a backed-up target database.
- [ ] Run authenticated tests for each role, including registration, permissions, CRUD, notifications, and report/claim lifecycle.
- [ ] Verify Office A physical receipt and Office B identity/item verification and release end to end, including duplicate/concurrent release attempts.
- [ ] Complete browser interaction, responsive/mobile, accessibility, and performance checks.
- [ ] Confirm production HTTPS, secrets, upload storage outside document root, backup retention/restore, logging, and deployment rollback.
- [ ] Decide whether appointment management is required and implement it if so.

**Verdict: NOT READY FOR PRODUCTION.** Reassess after all unchecked release requirements are completed and retested.

---

## Supplemental verification — 2026-11-17 (Asia/Manila)

This addendum records checks performed after the 2026-11-16 review. They were read-only HTTP and syntax checks; no authenticated account was used and no database records were intentionally changed.

### Environment and evidence

- Local Apache 2.4.58 / PHP 8.2.12 answered `http://localhost/smart-campus/` requests.
- `login.php` returned HTTP 200. As it loads the application bootstrap, this also confirms the configured database connection was available for that request; it is not a schema or data-integrity audit.
- All four portal-specific login views returned HTTP 200: `student`, `office_a`, `office_b`, and `admin`.
- Student, Office A, Security/staff, and Admin page route sweep: **51 routes; 51 returned HTTP 302 to the unauthenticated login flow; 0 unexpected statuses**.
- `api/auth/me.php`, `api/claims/withdraw.php`, `api/admin/diagnostics.php`, and `api/announcements/manage.php` returned HTTP 401 without authentication.
- Public CSS and JavaScript assets returned HTTP 200. `node --check` passed for `assets/js/app.js` and `assets/js/login.js`.
- Private-path probes for `config/database.php`, an existing database dump under `backup/`, the CLI QA script, PHPMailer source, `.env`, and `login.cookies` returned HTTP 403.
- The login response included `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, and `Permissions-Policy` headers.
- Route sweep output was written to the host temporary directory (`smart-campus-anon-route-sweep.csv`), outside the project.

### Portal matrix update

| Portal / area | Current result | Evidence / limitation |
|---|---|---|
| Student | BLOCKED for authenticated functionality | Page routes redirect correctly without a session; no designated test credentials were supplied. |
| Office A | BLOCKED for authenticated functionality | Page routes redirect correctly without a session; report, receipt, inventory, and claim workflows were not exercised. |
| Office B / Security | BLOCKED for authenticated functionality | Page routes redirect correctly without a session; verification, appointment, and release workflows were not exercised. |
| Admin | BLOCKED for authenticated functionality | Page routes redirect correctly without a session; no administrative CRUD or role operations were attempted. |
| Anonymous route protection | PASSED | 51/51 portal pages returned HTTP 302. |
| Selected unauthenticated APIs | PASSED | Four selected protected API routes returned HTTP 401. This does not prove authorization for every endpoint or role. |
| Private path access | PASSED | Six sensitive-path probes returned HTTP 403. |
| JavaScript syntax | PASSED | `node --check` passed for the two application scripts. |
| Database | PARTIAL | Application bootstrap completed over HTTP; the read-only schema/orphan diagnostics were not rerun in this environment. The last database audit remains the 2026-11-16 result above. |
| Browser UI / responsive / reduced motion | BLOCKED | Computer-use inspection stopped before opening the page because Chrome’s current URL could not be identified confidently. No viewport measurements or interaction tests were performed. |
| PHP syntax | BLOCKED | PHP CLI execution was denied by Windows Application Control; no current PHP lint was completed. The prior 2026-11-16 lint result remains historical evidence only. |

### Remaining release blockers

- Authenticated tests still require designated test accounts for all four roles. Do not use production accounts or live workflows for test writes.
- No complete Student → Office A → Office B handover, failed-handover, duplicate-submit, or concurrency scenario was run.
- No browser walkthrough, responsive viewport sweep, accessibility audit, or performance/load test was completed.
- The last database diagnostic found the claim-withdrawal migration unapplied and no appointment management implementation in the inspected snapshot; neither finding was rechecked or changed in this supplemental run.
- The existing 2026-11-16 database dump has not been restore-tested. No new dump was created because this run did not perform database writes.
- The current system remains **NOT READY FOR PRODUCTION**. Anonymous access checks do not establish that authenticated workflows, role permissions, data integrity, or production configuration are correct.

### Isolated authenticated QA addendum — 2026-11-17 (Asia/Manila)

Authorized authenticated checks were completed in disposable database `smart_campus_test_20261117`; the live `smart_campus` database was not modified by these workflows. A fresh SQL dump was saved outside the web root at `C:\Users\jeric\Desktop\hhh\smart-campus-backups\smart_campus-pre-qa-20261117.sql` before creating the clone. The clone was restored from that dump and its required-table, selected orphan, and claim-withdrawal migration checks passed. Messaging idempotency smoke check passed.

- Created clone-only test identities for three students, Office A, Security/Office B, and reset the existing administrator password only in the clone. No passwords or hashes are recorded here. The active-role identity matrix passed all 16 allow/deny cases.
- Authenticated HTTP login passed for Student, Office A, Security/Office B, and the clone administrator. Student OTP was delivered to the loopback mail catcher; an invalid OTP was rejected, a valid OTP was accepted, and the test student's verified session reached the student dashboard.
- Student lost-report creation passed; it appeared in My Reports and an identical submission was rejected with HTTP 409. Student found-report creation passed; duplicate submission was rejected with HTTP 409.
- Office A custody receipt passed, duplicate receipt was rejected with HTTP 409, and the database showed an active custody record separate from the found-report entry.
- Publishing the test found report succeeded after custody and review. Claiming it from the same student who reported finding it was correctly rejected with HTTP 403. This is a negative guard result; a different-student claim through approval, Security verification, appointment and handover was not completed.
- No application source code was changed for this authenticated QA run. Existing project artifacts from earlier tasks were not part of these tests.


### Theme system implementation — 2026-11-17

Added a shared Light/Dark theme switcher and palette. It persists authenticated users' explicit Light/Dark choice through the existing user-preferences API and stores logged-out visitors' choice locally. System mode follows the browser/OS preference; synchronous initialization is included ahead of the shared stylesheet. Existing charts recolor in place on theme changes. Details and known limits are documented in `DARK-MODE-IMPLEMENTATION.md`.

- **PASSED:** PHP syntax checks on the changed PHP files.
- **PASSED:** JavaScript syntax checks on theme, analytics, and settings scripts.
- **PASSED:** Read-only HTTP checks returned 200 for landing, login, registration, recovery, verification, and shared theme asset routes.
- **BLOCKED:** Visual browser and viewport verification; the computer-use runtime detected new user input in the selected browser and stopped the walkthrough.
- **NOT VERIFIED:** Full route-by-route contrast, responsive checks at every requested width, all modal/dropdown states, and theme switching while authenticated. No claim is made that every page was visually checked.
