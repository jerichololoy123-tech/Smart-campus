# Smart Campus Hostinger Production Deployment

## Before Upload

1. Create a full database backup in Hostinger phpMyAdmin before importing.
2. Use a new production Hostinger MySQL database and application database user.
3. Do not use the local root account or local database password online.
4. Generate new SMTP and email-verification secrets.
5. Create the private upload and session directories outside `public_html`.
6. Upload only the deployment package, never `.env`, `backup/`, `runtime/`, or database dump files.

## Local Database Export

The prepared export is:

`backup/smart_campus_hostinger_predeploy_20261212.sql`

It includes live table data, indexes, routines, triggers, events, and hex-encoded binary values.
The earlier migration state is included. Apply no migration that the production schema already contains.

The database backup and project backup directory are protected by `backup/.htaccess` and root `RewriteRule` protection.

## Upload Layout

Recommended layout:

```text
/home/<hostinger-user>/
  public_html/
    smart-campus/
      application files
  private-storage/
    smart-campus/
      uploads/
      sessions/
```

Set the private directories to `0700` or the strongest Hostinger-supported private permission. Upload files do not need to be directly writable by Apache beyond the PHP process.

## Required Production Environment

Create `.env` outside the package workflow or upload it only through Hostinger File Manager with correct permissions. Use `.env.production.example` as the field reference.

Required values:

```text
APP_ENV=production
APP_PUBLIC_URL=https://your-domain.example/smart-campus
APP_UPLOAD_DIR=/home/<hostinger-user>/private-storage/smart-campus/uploads
APP_SESSION_DIR=/home/<hostinger-user>/private-storage/smart-campus/sessions

DB_HOST=<Hostinger MySQL host>
DB_PORT=3306
DB_NAME=<Hostinger database name>
DB_USER=<Hostinger database user>
DB_PASSWORD=<unique production password>
DB_SSL_CA=
DB_SSL_VERIFY_SERVER_CERT=true

SMTP_HOST=<SMTP host>
SMTP_PORT=465
SMTP_SECURE=ssl
SMTP_USERNAME=<SMTP username>
SMTP_PASSWORD=<SMTP app password>
SMTP_FROM_NAME=Smart Campus
SMTP_FROM_EMAIL=<authorized sender>
SMTP_DEBUG=0
EMAIL_VERIFICATION_KEY=<new random secret>
```

If Hostinger uses a local database hostname rather than a remote TLS hostname, leave `DB_SSL_CA` empty. Remote Hostinger database connections require Hostinger's provided CA certificate and verified TLS.

Do not copy the local `.env`; it contains local credentials and must never be deployed.

## Hostinger PHP Configuration

Use PHP 8.0 or newer. Confirm:

- `pdo_mysql`
- `fileinfo`
- `openssl`
- `mbstring`
- `gd`

Set production upload limits to cover:

- Upload size according to `upload_size_limit_mb()`
- `post_max_size` above the largest multipart request
- `memory_limit` above image decode requirements
- `max_execution_time` sufficient for uploads and SMTP

Enable HTTPS in Hostinger and add a Hostinger SSL certificate.

## Database Import

1. Create or open the production MySQL database.
2. In phpMyAdmin, select the database.
3. Import `smart_campus_hostinger_predeploy_20261212.sql`.
4. Do not use the schema-only creation script when importing into an existing database.
5. Verify table counts and that no existing table was dropped.
6. Update the `.env` database values.

For an existing production database, restore the production backup first and apply only migration files that are demonstrably missing. Do not re-import the full schema over existing records.

## Application Upload

Upload the contents of the deployment package into `public_html/smart-campus` or the selected Hostinger subdirectory.

Do not upload:

- `.env`
- `.env.*` except a separately created production `.env`
- `backup/`
- `runtime/`
- `database/` SQL or migration files
- `scripts/`
- `vendor/` unless Composer dependencies are being managed on the server
- `debug.log`
- XAMPP/MySQL log files

The application will work in a subdirectory because `APP_PUBLIC_URL` provides `APP_URL` base-path handling.

## Post-Upload Verification

Run the deployment checker through SSH or CLI:

```text
php scripts/deployment-readiness.php
```

Then test:

1. HTTPS homepage and redirects.
2. Login and logout for Student, Staff A, Campus Security, and Administrator.
3. Registration and email verification.
4. Student ID and COR uploads.
5. Private document viewing by the owner and authorized reviewer.
6. Lost/found reports, claims, custody, and release.
7. Messaging and notifications.
8. Dashboard statistics and search.
9. Mobile and desktop layout.

## Rollback

1. Restore the previous application files.
2. Restore the previous production database backup.
3. Restore the previous `.env` and private storage directory.
4. Confirm HTTPS, sessions, uploads, and login before reopening the site.
