# Smart Campus theme system

The application uses one shared theme system for the Student, Office A, Office B/Security, and Admin portals. The light and dark palettes are CSS custom properties in `assets/css/style.css`, selected with `data-theme="light"` or `data-theme="dark"` on the document root.

## Preference behavior

- Authenticated portal pages read the saved account preference from `user_preferences`. The top-bar switch immediately applies Light or Dark and saves only the `theme` preference through the existing `/api/user-settings.php` endpoint. A failed save restores the prior theme and announces the result.
- Logged-out pages use `localStorage` key `smart-campus-theme`. Storage failures do not prevent switching for the current page.
- The `System` option in account settings follows `prefers-color-scheme`; its change listener only affects pages while that account preference is `system`.
- `assets/js/theme-init.js` runs synchronously before the stylesheet to select the first-paint theme. It honors explicit account preferences first, then a local logged-out choice, then the operating system with the configured default as a fallback.
- `assets/js/theme.js` owns the accessible switch control and emits `smartcampus:themechange`. Analytics charts update their colors in place in response to this event.

## Styling and accessibility

Shared component rules cover the portal shell, cards, tables, forms, dropdowns, dialogs, notifications, messaging, auth/recovery screens, and landing page. Native controls use the active `color-scheme`. Switch controls are keyboard operable, labeled, expose `aria-pressed`, and have a live status message. Theme transitions are limited to color and surface properties and respect reduced motion.

## Validation record

- **PASSED:** PHP syntax checks for the modified PHP files.
- **PASSED:** JavaScript syntax checks for theme initialization, switching, analytics, and account settings.
- **PASSED:** Read-only HTTP checks returned 200 for the public landing, login, registration, recovery, and sign-in verification pages; the shared theme initializer, controller, and stylesheet returned 200.
- **NOT FULLY VERIFIED:** Browser rendering across every route, all requested viewport widths, contrast measurements, chart data and tooltips, and repeated modal/dropdown interactions. The browser walkthrough could not proceed after the computer-use runtime reported new user input in the browser window. Do not interpret the shared CSS architecture as proof that every route/component has been visually checked.

## Dark contrast repair follow-up — 2026-11-17

### Root cause

The Student and Admin sidebar rules hard-coded inactive text to `#243B63` and derived active text from `--nemsu-navy`. The dark palette changed that token to the sidebar background color, while the dark component overrides changed backgrounds without overriding those portal-specific link colors. That left the labels and active item too dark to read. Other theme gaps included light-only form placeholders and announcement/avatar colors, plus chart datasets that did not reliably keep distinct colors when switching themes.

### Changes

- `assets/css/style.css` now defines shared light/dark component tokens for sidebar surfaces, navigation text/icons, active and hover states, inputs, table headers, row hover, focus rings, and notification rings. Portal-specific sidebar colors now use those tokens. Dark overrides correct announcements, status labels, avatar initials, toasts, buttons, filters, placeholders, and focus states.
- `assets/js/analytics.js` now uses the active theme palette when creating and recoloring charts. Multi-series bar charts keep one distinct color per series; single-series category charts use the full palette.
- `includes/header.php` exposes the authenticated account context to theme synchronization without changing auth/session behavior.
- `assets/js/theme.js` syncs theme changes to other tabs through a user-scoped `BroadcastChannel`. Logged-out tabs still synchronize from the existing local preference. System mode remains system mode across tabs.
- Existing account preference persistence, local preference fallback, synchronous first-paint initialization, role checks, and application workflows remain in place.

### Verification

- **PASS:** PHP lint on `includes/header.php` and `includes/denied.php`.
- **PASS:** JavaScript syntax checks on `assets/js/theme.js` and `assets/js/analytics.js`.
- **PASS:** CSS brace-balance check; local HTTP smoke checks returned 200 for the Admin portal login view and the shared stylesheet and theme/analytics scripts.
- **PASS:** Contrast calculations for the updated navigation, placeholders, buttons, notification dot, and semantic toast colors: all checked foreground/background pairs were at least 4.5:1. Sidebar inactive label measured 11.59:1, inactive icon 9.27:1, active/hover label 12.78:1, and unread dot 4.69:1.
- **NOT TESTED:** Post-change browser screenshots, the Admin sidebar at desktop and mobile widths, page-by-page rendering across all portals, cross-tab browser interaction, chart tooltips, and modal/dropdown state. The supplied prompt references an Admin screenshot, but no screenshot image was included with the pasted text. The existing signed-in browser was left unchanged.
- **NOT TESTED:** Full functional regression testing of reports, claims, custody, handover, admin actions, login/logout, and notifications. This change only modifies theme styling, theme synchronization, chart colors, and the authenticated document's theme channel identifier; no database records or business rules were modified.

### Readiness

The identified sidebar contrast defect is corrected in shared CSS and the focused code checks pass. Full visual acceptance is still **PARTIAL** until the four portals and responsive breakpoints are visually checked in a dedicated test session.
