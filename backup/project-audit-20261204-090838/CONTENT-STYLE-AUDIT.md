# Smart Campus content and interface audit

## Scope and inspection record

Static source inspection covered the PHP page templates in all four portals, the shared navigation/header and helper copy, and the shared stylesheet. The inventory below records the pages included in the source scan. Dynamic database content and every possible validation/API response cannot be certified by a static template review.

- **Student portal (14):** `announcement.php`, `announcements.php`, `browse.php`, `chat.php`, `dashboard.php`, `item.php`, `my-claims.php`, `my-reports.php`, `notifications.php`, `profile-view.php`, `profile.php`, `report-found.php`, `report-lost.php`, `settings.php`.
- **Office A (3):** `dashboard.php`, `messages.php`, `settings.php`.
- **Office B (17):** `activity.php`, `claim-details.php`, `claims.php`, `custody.php`, `dashboard.php`, `found-items.php`, `handover-history.php`, `lost-reports.php`, `matches.php`, `messages.php`, `notifications.php`, `profile.php`, `receipt.php`, `release.php`, `reports.php`, `settings.php`, `verify-identity.php`.
- **Admin (12):** `analytics.php`, `announcements.php`, `audit-logs.php`, `categories.php`, `claims.php`, `dashboard.php`, `locations.php`, `messages.php`, `notifications.php`, `reports.php`, `settings.php`, `users.php`.
- **Shared UI:** `includes/header.php`, `includes/functions.php`, and `assets/css/style.css`.

## Standards applied

- Shared typography variables define page, section, card, body, label, table, and helper sizes with consistent heading/body line heights.
- UI language uses sentence case and direct action labels. US English spelling is used for the visible “Color” field.
- Use **lost-item report**, **found-item report**, **ownership claim**, **item in custody**, **identity verification**, **physical item verification**, **physical handover**, and **activity log** consistently where those concepts apply. A found-item report describes a submission; an item in custody means staff physically received and hold the item.
- Long prose remains left aligned and readable. Table contents wrap at word boundaries; reference IDs and dates can remain unbroken when needed.
- Cards and sections should keep a clear title, supporting copy, content, and action hierarchy. Content must be allowed to grow instead of being clipped by fixed heights.

## Issues corrected

- Removed arbitrary character-level wrapping from table body cells and gave the Admin report table explicit readable column minimums inside its horizontal scroll container. This addresses the source-level cause of the screenshot’s mid-word breaks and clipped columns.
- Added a descriptive caption and clearer column names, results heading, and details action to Admin report management.
- Standardized selected page titles, navigation names, status badge labels, claim/identity terminology, spelling, and sentence case across the reviewed templates.
- Replaced selected informal or vague text, including the student lost-report empty state and report-match explanation.
- Applied shared typography tokens to helper text and form labels.

## Verification checklist

| Check | Status | Evidence / limit |
|---|---|---|
| PHP page inventory and visible headings, labels, and actions | **PASSED** | Static source scan of all 46 portal PHP templates listed above. This does not include values supplied dynamically from the database. |
| Shared terminology and typography rules | **FIXED** | Shared navigation, status helper, templates, and stylesheet updated; changes verified by source inspection. |
| Admin report table wrapping and column sizing | **FIXED** | CSS and table markup updated and source-inspected. Screenshot/browser rendering was not available for confirmation. |
| Mobile, tablet, and desktop rendering at the requested widths | **BLOCKED** | Requires rendered browser QA at 320–1920 px; source inspection alone cannot prove there is no overflow. |
| Forms, modals, search, filters, CRUD, and navigation regression | **BLOCKED** | Requires a running PHP/database environment and interaction testing. PHP runtime was unavailable in this environment. |
| Dynamic API validation/error messages and database-generated copy | **NOT IMPLEMENTED** | These values are outside the reviewed static page text and require a separate runtime/data audit. |

## Remaining QA

Run the application with its PHP and database dependencies, then inspect representative authenticated views from each role at phone, tablet, laptop, and wide desktop widths. Exercise filters, modal actions, forms, navigation, and API success/error paths. Revisit any long database-provided names, announcements, or descriptions using realistic records.
