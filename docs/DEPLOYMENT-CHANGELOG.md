# Smart Campus Deployment Changelog

Audit date: 2026-12-06 (Asia/Manila)

## Deployment status

**Not deployed.** This audit did not write to Hostinger, change production settings, or alter production records. No production backup was created in this audit, and no migration was run.

## Local application changes in the current work sequence

These previously authorized, local-only repairs are present in the workspace and have per-file backups. They remain pending selected deployment and device verification.

| File(s) | Change and reason | Database migration | Rollback |
|---|---|---|---|
| `account.php`; `admin/announcements.php`; `office-a/found-items.php`; `register.php`; `staff/found-items.php`; `student/edit-report.php`; `student/item.php`; `student/my-claims.php`; `student/profile.php`; `student/report-found.php`; `student/report-lost.php` | Removed mobile `capture="environment"` hints that could force camera-first selection. | None | Restore matching files from `backup/mobile-file-picker-repair-20261206/`. |
| `assets/js/app.js`; `assets/css/style.css`; `includes/user-settings-content.php`; `register.php`; `admin/announcements.php`; `account.php`; `student/profile.php`; `student/item.php`; `student/my-claims.php` | Added selected-filename, preview, and clear UI where missing; treated PDF evidence as a filename instead of an image preview; allowed long names to wrap. | None | Restore corresponding backups from `backup/mobile-file-picker-repair-20261206/`. |
| `assets/css/style.css` | Mobile browse-card shrink/wrapping and narrow filter button layout fix. | None | Restore `backup/mobile-image-repair-20261206/assets/css/style.css`. |
| `SMART-CAMPUS-COMPLETE-MOBILE-RESPONSIVENESS-AND-REPAIR-REPORT.md`; `SMART-CAMPUS-MOBILE-FILE-UPLOAD-REPAIR-REPORT.md` | Documented local findings, changes, and device/production limitations. | None | Revert the report files if desired; prior source backups are retained. |

Some files appear in both repair sets; deploy each workspace file once after review.

## Current audit deliverables

Added six audit documents under `docs/`. These report files do not change application behavior and require no rollback beyond deleting the documents.

## HTTP 401/501 follow-up repair

| File | Change and reason | Database migration | Rollback |
|---|---|---|---|
| `middleware/auth.php` | For a valid tab auth context sent to the wrong portal, return JSON 403 with `PORTAL_CONTEXT_MISMATCH` instead of the misleading API 401 used for missing/expired contexts. This aligns the API with the existing page authorization behavior and preserves denial. | None | Restore `backup/http-401-501-repair-20261206/middleware/auth.php`. |
| `docs/HTTP-401-501-INVESTIGATION-REPORT.md`; this test report | Documented local request tracing, tests, and unresolved Hostinger 501 evidence. | None | Revert the report edits/files if desired. |

## Deployment prerequisites

Before deployment, verify Hostinger account/document-root details, capture the actual failed request/response (including URL, method, status, response headers/body, and console CORS errors), create and validate a restorable production backup, compare the remote app against the local tree, confirm PHP/extensions and private storage paths, and agree on an authenticated deployment method. The available SFTP extension was previously found to store credentials unencrypted and lacked sync/exclusion support; a safe deployment session was not established. No upload has been made.
