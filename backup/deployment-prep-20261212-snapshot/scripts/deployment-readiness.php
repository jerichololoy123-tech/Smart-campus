<?php
/** CLI-only local/production deployment validation. It never prints secret values. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$envFile = $root . DIRECTORY_SEPARATOR . '.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;
        [$key, $value] = array_pad(explode('=', $line, 2), 2, '');
        $key = trim($key);
        if ($key !== '' && getenv($key) === false) {
            putenv($key . '=' . trim($value, "\"'"));
        }
    }
}

$failed = false;
$checks = [];
$check = static function (string $name, bool $passed, string $detail) use (&$checks, &$failed): void {
    $checks[] = ['name' => $name, 'passed' => $passed, 'detail' => $detail];
    if (!$passed) $failed = true;
};

$env = strtolower(trim((string)(getenv('APP_ENV') ?: 'local')));
$publicUrl = trim((string)(getenv('APP_PUBLIC_URL') ?: ''));
$urlParts = parse_url($publicUrl);
$check('Application environment', in_array($env, ['local','production'], true),
    'APP_ENV must be local or production.');
$check('Public URL', is_array($urlParts) && isset($urlParts['scheme'],$urlParts['host'])
    && in_array(strtolower((string)$urlParts['scheme']), ['http','https'], true),
    'APP_PUBLIC_URL must be an absolute HTTP or HTTPS URL.');
$check('HTTPS in production', $env !== 'production'
    || (is_array($urlParts) && strtolower((string)$urlParts['scheme']) === 'https'),
    'Production APP_PUBLIC_URL must use HTTPS.');

foreach (['pdo_mysql','fileinfo','openssl','mbstring','gd'] as $extension) {
    $isLocalFallback = $extension === 'mbstring' && $env !== 'production';
    $check('PHP extension: ' . $extension,
        $isLocalFallback || extension_loaded($extension),
        extension_loaded($extension)
            ? 'Available.'
            : ($isLocalFallback ? 'Missing locally; application fallback is active.' : 'Missing.'));
}
$check('PHP version', version_compare(PHP_VERSION, '8.0.0', '>='),
    'Detected PHP ' . PHP_VERSION . '.');

$dbHost = trim((string)(getenv('DB_HOST') ?: ''));
$dbName = trim((string)(getenv('DB_NAME') ?: ''));
$dbUser = trim((string)(getenv('DB_USER') ?: ''));
$dbPassword = (string)(getenv('DB_PASSWORD') ?: '');
$check('Database host configured', $dbHost !== '', 'DB_HOST is required.');
$check('Database name configured', $dbName !== '', 'DB_NAME is required.');
$check('Database user configured', $dbUser !== '', 'DB_USER is required.');
$check('Database password configured', $env !== 'production'
    || ($dbPassword !== '' && !str_contains(strtolower($dbPassword), 'replace')),
    $env === 'production'
        ? 'Production DB_PASSWORD must be set and must not be a placeholder.'
        : 'Local database password is optional in this readiness check.');

if ($env === 'production') {
    $uploadDirectory = trim((string)(getenv('APP_UPLOAD_DIR') ?: ''));
    $sessionDirectory = trim((string)(getenv('APP_SESSION_DIR') ?: ''));
    $check('Absolute production upload directory', str_starts_with($uploadDirectory, '/')
        || preg_match('/^[A-Za-z]:[\\\\\/]/', $uploadDirectory) === 1,
        'APP_UPLOAD_DIR must be an absolute writable directory outside the public application root.');
    $check('Absolute production session directory', str_starts_with($sessionDirectory, '/')
        || preg_match('/^[A-Za-z]:[\\\\\/]/', $sessionDirectory) === 1,
        'APP_SESSION_DIR must be an absolute writable private directory outside the public application root.');
}

$check('Production environment example exists', is_file($root . DIRECTORY_SEPARATOR . '.env.production.example'),
    'Protected production template is missing.');
$check('Private upload .htaccess exists', is_file($root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . '.htaccess'),
    'uploads/.htaccess is required.');
$check('Database directory is protected', is_file($root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . '.htaccess'),
    'database/.htaccess is required.');
$check('Backup directory is protected', is_file($root . DIRECTORY_SEPARATOR . 'backup' . DIRECTORY_SEPARATOR . '.htaccess'),
    'backup/.htaccess is required.');
$check('Composer dependencies configuration exists', is_file($root . DIRECTORY_SEPARATOR . 'composer.json'),
    'composer.json is required for optional Composer deployment.');

echo json_encode(['environment' => $env, 'checks' => $checks, 'failed' => $failed],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($failed ? 1 : 0);
