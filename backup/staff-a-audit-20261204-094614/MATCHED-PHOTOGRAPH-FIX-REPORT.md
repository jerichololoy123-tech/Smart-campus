# Matched Found-Item Photograph Fix

## Root cause

Matching records are connected through `matches` -> `found_reports` ->
`items` -> `item_photos`. The matching and found-item pages could locate the
correct Found Report, but several image queries additionally required matching
`file_metadata.visibility='PUBLIC'` records.

That metadata join could remove an otherwise valid `item_photos.file_reference`
from the result, especially for older or incomplete metadata records. The
database relationship in `item_photos` is already sufficient to identify the
original report photograph.

## Fix

- Matching list responses now include separate lost and found photograph
  references and URLs.
- Student Dashboard and My Reports now retrieve the Found Report photograph
  through `fi.item_id`.
- Browse Found Items no longer depends on `file_metadata.visibility` to return
  the photograph reference.
- Student Item Details no longer depends on `file_metadata.visibility`.
- Found item search no longer depends on `file_metadata.visibility`.
- The item-photo endpoint now:
  - Serves public found photographs even when optional file metadata is missing.
  - Preserves private/owner/staff authorization checks.
  - Infers the image MIME type from the stored extension when metadata is absent.
  - Returns a clear `Photograph unavailable` response and logs the missing file.
- JavaScript search cards replace failed image requests with "Photograph
  unavailable" instead of falsely using "No item photo available".

## Database fields used

- `matches.lost_report_id`
- `matches.found_report_id`
- `lost_reports.item_id`
- `found_reports.item_id`
- `items.item_id`
- `item_photos.item_id`
- `item_photos.file_reference`
- `item_photos.visibility`
- `item_photos.photo_id`

The original photograph remains in `item_photos`; match creation does not
create or replace a photograph record.

## Modified files

- `includes/functions.php`
- `api/files/item-photo.php`
- `api/items/search.php`
- `api/matches/list.php`
- `student/browse.php`
- `student/item.php`
- `student/dashboard.php`
- `student/my-reports.php`

## Verification

Passed:

- PHP syntax checks for every modified PHP file.
- Confirmed matching SQL no longer requires public `file_metadata` to obtain a
  found-item photograph.
- Confirmed the item-photo endpoint has file-existence validation and logging.

Not claimed as passed:

- Live verification of a real existing match because the PHP CLI in this
  environment does not have the MySQL PDO driver; browser/login testing is
  required for the existing database record.
