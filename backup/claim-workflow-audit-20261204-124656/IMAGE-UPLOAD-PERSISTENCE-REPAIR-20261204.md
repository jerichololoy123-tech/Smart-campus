# Image Upload and Persistence Repair Report

Date: 2026-12-04

## Audit result

The live database and upload tree were healthy:

- 20 item-photo records
- 28 file metadata records
- 0 item photos missing metadata
- 0 item photos missing their item record
- 0 upload metadata entries missing physical files
- 0 absolute stored image paths

Therefore, this was not a broad missing-file/database corruption issue. The repair focused on clipboard/paste fallback and stale browser caching.

## Fixes implemented

### Clipboard and dropped images

- Pasted/dropped files are now retained as a pending image file when `DataTransfer` is unavailable.
- FormData submission appends that pending file only when the browser cannot assign it to `input.files`.
- Existing `DataTransfer` and file-picker behavior remains preserved.
- Clear/remove actions clear pending pasted files.

### Upload confirmation

- `store_upload()` now verifies that the moved image exists, is readable, and has a nonzero size before accepting it.

### Cache behavior

- Item photos now use `no-store` and `no-cache`.
- Claim evidence now uses `no-store` and `no-cache`.
- Profile and account avatars already use `no-store`.

## Files changed

- `assets/js/app.js`
- `includes/functions.php`
- `api/files/item-photo.php`
- `api/files/evidence.php`

## Files inspected

- Lost and Found create APIs
- Edit report API
- Item photo and evidence endpoints
- Profile and account avatar endpoints
- Upload storage directories
- Item/photo/file metadata tables

## Testing

- JavaScript syntax: PASS
- PHP syntax: PASS
- PHP item-photo diagnostics: PASS
- Live item-photo metadata integrity: PASS
- Live physical upload file integrity: PASS
- Unauthorized item/evidence endpoint protection: PASS
- Authenticated browser upload: NOT TESTED because no role-specific approved test account was used
- Physical mobile camera/paste testing: NOT TESTED
