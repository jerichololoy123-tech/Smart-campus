# Smart Campus Production Readiness Report

Audit date: 2026-12-06 (Asia/Manila)  
Scope: local source and local XAMPP/`smart_campus` verification. Hostinger account inspection and deployment were not completed.

## Findings

| Area | Verified locally | Hostinger status |
|---|---|---|
| PHP | XAMPP PHP 8.2.12 was used. The project declares PHP `>=8.0`; 180 application PHP files passed `php -l`. | Actual PHP version and enabled extensions are unverified. The requested PHP 8.3 target was not confirmed. |
| Database | PDO MySQL connected to the local `smart_campus` database. Read-only QA found every required table and zero orphans among six checked relationships. | Production host, database name/user, credentials, TLS CA, and schema are unverified. No production connection was attempted. |
| Environment | Bootstrap loads `.env` with Dotenv when installed and has a fallback parser. Production mode requires HTTPS, an existing writable upload directory outside the app, and an absolute writable session directory outside the app. | `.env` was deliberately not read. Hostinger values and paths are unverified. `.env.production.example` contains placeholders and example paths; it is not deployable configuration. |
| Sessions | Local portal CSRF initialization works for student, staff, security, and admin contexts. Production bootstrap requires configured private session storage. | Hostinger path, permissions, persistence, and multi-device behavior are unverified. |
| Uploads | Local upload tree is protected by deny-all access and execution restrictions. Existing upload validation code remains in place. | Actual Hostinger storage path, permissions, private file reads, and image retrieval are unverified. |
| Dependencies | `composer.json` declares PHPMailer and Dotenv; no `composer.lock` or `vendor/autoload.php` exists locally. PHPMailer has a bundled source fallback in `config/mail.php`. | Hostinger dependency files and SMTP transport are unverified. |
| Web server | Local Apache served the homepage, login, CSS, and JavaScript. Root `.htaccess` denies `.env`, `login.cookies`, and selected secret/log/backup extensions and sets basic headers. | Hostinger Apache version/modules, document root, HTTPS, routing, and error logs are unverified. |

## Local readiness checks

- Homepage and login: HTTP 200.
- Student, Office A, Campus Security, and Admin protected dashboards: redirect to the corresponding portal login while anonymous.
- Portal-scoped CSRF endpoint: HTTP 200 for each of the four contexts.
- Anonymous protected API checks: HTTP 401.
- CSS and JavaScript assets: HTTP 200.
- Direct `/uploads/` access: HTTP 403.
- Local database integrity smoke check: required tables present; zero checked orphan references.

These results establish behavior only for the local XAMPP copy and local database.

## Deployment blockers

1. Hostinger application files, PHP version/extensions, production logs, document root, `.env` values, database schema, and storage permissions remain unverified.
2. The production example file contains placeholder database, SMTP, domain, and filesystem values. It must not be copied as-is.
3. The production database/TLS connection cannot be certified without the actual Hostinger connection requirements and certificate path.
4. A production backup and deployment artifact comparison have not been performed. No upload or deployment was made.
5. Composer lock/vendor availability on Hostinger and actual SMTP delivery remain unverified.
6. Real Android/iOS picker, authenticated browser workflows, multiple devices, and live image delivery have not been tested.
7. The reported Hostinger HTTP 401/501 requests were not captured. A local API role-mismatch status correction is pending deployment; the production 501 responding layer remains unknown.

## Recommendation

Do not characterize the current copy as production-ready yet. Complete a read-only Hostinger inventory, verify its PHP and filesystem settings, obtain a restorable production backup, and then stage and test a selected deployment without replacing the existing WordPress installation or production data.
