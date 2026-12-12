# Smart Campus Test Results

Run date: 2026-12-06 (Asia/Manila)  
Environment: local XAMPP/PHP and local Apache/MySQL. No production request or mutation was made.

## Passed

- PHP lint: 180 application PHP source files, zero syntax errors (XAMPP PHP 8.2.12).
- JavaScript syntax: `node --check assets/js/app.js` passed (Node v24.19.0).
- Read-only database QA: connected to local `smart_campus`; all configured required tables present; six orphan checks returned zero; claim withdrawal status check present.
- Local HTTP: homepage 200; login 200; CSS 200; main JavaScript 200.
- Anonymous access: Student, Office A, Campus Security, and Admin dashboards redirected to their matching login context.
- CSRF initialization: returned 200 with each explicit portal parameter (student, staff, security, admin). Missing portal context returned 400 as designed.
- Protected API samples returned 401 without authentication.
- Direct upload-root request returned 403.
- Authentication role-to-portal matrix: 16 of 16 rollback-only cases passed.
- Login form session-cookie/CSRF path: empty submissions reached credential validation and returned 422 in all four portal contexts.
- Rollback-only API route checks: matching contexts returned 200; wrong-portal valid contexts returned 403; missing/invalid and expired contexts returned 401; invalid CSRF returned 403.
- Unsupported method checks against public login/CSRF APIs returned JSON 405; no application source emitted 501.
- Local login cookie attributes: host-only, `/smart-campus` path, HttpOnly, SameSite=Lax. Production Secure behavior is source-configured but was not exercised under Hostinger HTTPS.
- Changed PHP middleware lint and both `portal-context.js` and `app.js` Node syntax checks passed.

## Failed

- No product test failed in the checks above. One initial diagnostic command had a quoting error and was rerun successfully; it did not change project state.

## Not performed

- Hostinger error-log inspection, PHP 8.3/extension verification, production DB/TLS connection, live schema comparison, and production HTTP route testing.
- Authenticated student/Office A/Office B/Admin workflows, SMTP delivery/OTP, production session persistence, and multi-device/multi-browser tests.
- Upload and retrieval through desktop/Android/iOS, actual gallery picker behavior, claim evidence privacy, or live photo authorization.
- Complete API/button coverage, concurrency, performance/load testing, security penetration testing, and full schema-to-query migration validation.
- Database backup/restore rehearsal, production file backup, and deployment/rollback rehearsal.
- Real credential login, authenticated feature mutations, and actual desktop/mobile browser Network traces.

## Production blockers

The production 500 has not been reproduced or tied to Hostinger logs. Hostinger configuration, files, logs, dependencies, storage, SMTP, and production database were not verified. Do not use this local test report as evidence of a successful deployment.
