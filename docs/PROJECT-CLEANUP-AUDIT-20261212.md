# Smart Campus Project Cleanup Audit

**Audit date:** 2026-12-12  
**Scope:** Non-destructive local inventory, selected configuration/security review, syntax checks, local HTTP access checks, and read-only database smoke checks.

## Status and scope limits

This is a scoped audit, not a claim that every source file and authenticated workflow has been manually reviewed. PHP files were syntax-checked, but the full application was not line-by-line reviewed. No authenticated portal workflows or Hostinger production deployment were tested.

Two local configuration files were changed:

- [`../.htaccess`](../.htaccess): block direct HTTP access to root-level MySQL data-file names after local probes returned HTTP 200.
- [`../.gitignore`](../.gitignore): exclude private uploads, recovery copies, local database files, and browser cookies while retaining `backup/.htaccess`.

The earlier collation correction in [`../includes/header.php`](../includes/header.php) remains present. No database schema or records were changed. No files were removed, moved, or quarantined.

## Project audit summary

- The existing portal structure is present: `admin`, `api`, `assets`, `config`, `database`, `includes`, `middleware`, `office-a`, `staff`, and `student`.
- Shared bootstrap, database, mail, and upload access controls were inspected. The PHP mail configuration references the bundled PHPMailer fallback; the bundled library is not an unused duplicate.
- PHP syntax validation passed for 255 application and bundled PHP files outside backup/runtime trees.
- JavaScript syntax validation passed for 14 JavaScript files.
- Exact-content comparison found no duplicate groups among 347 source/config/asset files. This does not detect semantically duplicated functions or styles.
- Searches found only expected localhost defaults in the database/bootstrap configuration, with no `var_dump`, `print_r`, `phpinfo`, or legacy `mysql_*` calls in the inspected portal PHP areas.
- A Git repository is not initialized at the workspace root, so no Git history, staged files, or repository diff could be reviewed.

## Cleanup classification

### A. Safe to remove

None established. No files were removed.

### B. Keep — required or currently relied upon

- Portal, API, shared include, middleware, configuration, and asset directories: active application structure.
- `database/`: schema and migrations; protected from direct HTTP access.
- `scripts/`: contains migration, deployment, scheduled-task, and QA utilities.
- `PHPMailer-master/`: loaded by [`../config/mail.php`](../config/mail.php) when Composer autoload is unavailable.
- `runtime/`: contains application session storage; session data was not inspected or deleted.
- `uploads/`: contains user-upload categories and has deny-all access protection in [`../uploads/.htaccess`](../uploads/.htaccess).
- `docs/`: contains deployment, workflow, and audit records. Historical reports were treated as context, not as fresh test results.
- `.vscode/`: retained; no runtime dependency or safe removal reason was established.

### C. Review before removal

- `backup/`: 5,582 files were counted, but contents were not opened or assessed for recoverability or personal data. Preserve it; it has an access-control file at `backup/.htaccess`.
- `recovery-backup-20261124-132755/`: empty at audit time. Preserve until its purpose and separate recovery coverage are confirmed.
- `uploads/`: 61 files were counted across private upload categories. Contents were not opened; preserve all user data.
- Root `ibdata1`, `ib_logfile0`, and `ib_logfile1`: likely local MySQL data files. Their contents were not read, moved, or deleted.
- `debug.log` and `login.cookies`: contents were not opened. Direct HTTP access returned 403; preserve/rotate only through an approved retention process.
- `image/`: two images were counted; references were not exhaustively traced. Do not remove based on filename search alone.
- `.vscode/settings.json` and historical report files: retain until the owner confirms they are no longer useful.

## Files removed, moved, or reorganized

None.

## Code and assets

- **PHP:** 255 files passed `php -l`. The shared header also has zero PHP language-server diagnostics. No broad PHP refactor was made.
- **JavaScript:** 14 files passed `node --check`. No JavaScript was removed or rewritten.
- **CSS/HTML:** no styling, markup, or visual changes were made. A complete selector/accessibility/browser review remains outstanding.
- **Duplicates:** no byte-identical duplicates were found in the 347-file source/config/asset hash scan. No logical duplicate-function or duplicate-selector claim is made.
- **Paths:** the application’s localhost defaults are in configuration/bootstrap code; no other hardcoded localhost references were found in the searched PHP/JS/CSS portal directories.

## Database findings

The existing `scripts/qa-readonly.php` was inspected and run only after confirming the effective database host was loopback. Its checks are SELECT-only:

- Required tables were present.
- The selected orphan-reference checks returned zero.
- The `WITHDRAWN` claim status was present.
- No migration or database write was performed.

Sensitive record counts and account details are intentionally omitted from this report. This check does not constitute a complete schema/index/transaction audit.

## Security findings and changes

### Root-level MySQL files were reachable over local HTTP

Before the change, HEAD probes to `/smart-campus/ibdata1` and `/smart-campus/ib_logfile0` returned HTTP 200. No file body was downloaded or read. The root [`../.htaccess`](../.htaccess) now denies `ibdataN` and `ib_logfileN` basenames. Retests returned HTTP 403 for `ibdata1`, `ib_logfile0`, and `ib_logfile1`.

The [`../.gitignore`](../.gitignore) now excludes these local database files, `login.cookies`, private upload contents, and backup/recovery contents while allowing the backup access-control file to remain eligible for version control.

Other read-only local HEAD checks returned HTTP 403 for `.env`, `debug.log`, `login.cookies`, and `database/smart_campus.sql`. The homepage returned HTTP 302 to the unauthenticated login flow.

The `.env` file was not opened or printed. No credential values are included in this report.

## Tests performed

| Check | Result | Scope |
|---|---|---|
| PHP syntax | Passed: 255 files | Application and bundled PHP; excludes backup/runtime trees |
| PHP language-server diagnostics | Passed: 0 problems | `includes/header.php` |
| JavaScript syntax | Passed: 14 files | Application JavaScript |
| Exact duplicate content scan | Passed: 0 duplicate groups | 347 selected source/config/asset files |
| Deployment readiness script | Passed | Local environment only; production readiness not established |
| Read-only database smoke test | Passed | Loopback database only; required tables and selected integrity checks |
| Local HTTP protection probes | Passed after change | Root MySQL data files, `.env`, logs/cookies, database SQL |
| Authenticated portal workflows | Not run | No authenticated browser walkthrough in this audit |
| Hostinger production | Not tested/deployed | No production access or Hostinger logs available |

The local PHP runtime was 8.2.35. The readiness check noted that `mbstring` is missing locally but the local fallback is active; production should enable the required extension. A local readiness pass is not proof of Hostinger compatibility.

## GitHub and deployment readiness

- `.gitignore` already excludes `.env`, log files, Composer vendor files, and runtime sessions; this audit added rules for private uploads, backups/recovery contents, MySQL files, and `login.cookies`.
- The workspace is not a Git repository. No staging, history, secret scan of tracked files, or diff review could be performed.
- Hostinger upload, remote DB connectivity/TLS, SMTP delivery, private storage permissions, production HTTPS, and production error logs were not tested.
- Do not upload `.env`, private uploads, local MySQL files, or database backups. Use the existing deployment guidance and verify the target package before deployment.

## Remaining work and risks

1. Perform authenticated Student, Office A, Campus Security, and Admin workflows using designated non-production accounts.
2. Verify notifications, claims, uploads, messaging, permissions, and dashboard behavior in a browser; avoid test writes against production accounts/data.
3. Verify Hostinger deployment, logs, HTTPS, private storage, PHP extensions/limits, DB connectivity, and SMTP with authorized access.
4. Review backup contents and restoreability before any backup cleanup. Keep the existing data untouched until a separate secure backup is confirmed.
5. Complete manual semantic review of PHP/JS/CSS/HTML usage, broken references, duplicate logic/selectors, permissions, and file access.
6. Confirm the new `.gitignore` rules in the intended Git repository before staging; this workspace has no repository to validate tracked-file behavior.

## Backup and recovery guidance

Do not delete or relocate `backup/`, recovery folders, `uploads/`, or the root MySQL files as part of this audit. Before any future cleanup or deployment, create a separate secure database and file backup and verify a restore in an isolated environment. The current audit did not create a backup or test a restore.
