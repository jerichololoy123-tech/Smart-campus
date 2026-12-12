# Mobile Responsiveness Audit and Repair Report

Date: 2026-12-04

## A. Files Inspected

- Shared application header and sidebar
- Shared CSS and JavaScript
- Student registration, profile, lost/found reports, report editing, and claim evidence
- Shared account profile settings
- Staff A and Campus Security found-item forms
- Admin announcement cover upload
- Public registration/login/help routes

## B. Existing Mobile Compatibility

The project already had:

- A fixed sidebar drawer at widths below 901px
- A navigation toggle
- Escape and scrim drawer closing
- Responsive table-to-card conversion below 600px
- 44px mobile button targets
- 16px mobile form text to reduce iOS zoom
- Safe-area padding
- Accessible modal focus trapping

## C. Problems and Fixes

### Camera and gallery compatibility

Added `capture="environment"` to existing image file inputs for:

- Student registration profile picture
- Student lost-report photo
- Student found-report photo
- Student report replacement photo
- Student profile picture
- Student claim evidence
- Shared account profile picture
- Staff A found-item photo
- Campus Security found-item photo
- Admin announcement cover

This requests rear-camera capture where a browser supports it while preserving normal gallery selection.

### Small-screen layout

Added mobile CSS rules for:

- Single-column dashboard, form, and filter grids
- Full-width form controls and file inputs
- 44px file and form control targets
- Wrapped modal/card actions
- Maximum-width responsive images and previews
- Maximum-width topbar controls at 320px
- Ellipsis for a 320px navigation brand label
- Consistent safe-width topbar behavior

### No workflow changes

No Lost & Found statuses, role permissions, database fields, or submission endpoints were changed.

## D. Files Modified

- `assets/css/style.css`
- `assets/js/app.js` was inspected; no change was required
- `register.php`
- `account.php`
- `student/report-lost.php`
- `student/report-found.php`
- `student/edit-report.php`
- `student/profile.php`
- `student/item.php`
- `student/my-claims.php`
- `office-a/found-items.php`
- `staff/found-items.php`
- `admin/announcements.php`

## E. Testing

### Browser viewport tests

Registration page was loaded in Playwright with viewport sizes:

| Viewport | Horizontal overflow |
|---|---|
| 320 x 568 | PASS |
| 375 x 667 | PASS |
| 390 x 844 | PASS |
| 430 x 932 | PASS |
| 768 x 1024 | PASS |
| 1366 x 768 | PASS |
| 1920 x 1080 | PASS |

The 320px submit button was 44px high.

### Syntax and route tests

- Modified PHP files: PASS
- Shared JavaScript syntax: PASS
- PHP language diagnostics: PASS for inspected modified files
- Public registration route: HTTP 200
- Login route: HTTP 200
- Help and protected dashboards: protected routes correctly redirected unauthenticated requests

## F. Remaining Manual Tests

Authenticated mobile testing still requires role-specific test accounts:

- Student report and claim submissions
- Staff A custody and claims
- Campus Security Student-ID and handover actions
- Admin account and announcement controls
- Drawer behavior inside authenticated sessions
- Camera capture on physical Android/iPhone devices
- Landscape orientation mutations

No fake accounts or database records were created.
