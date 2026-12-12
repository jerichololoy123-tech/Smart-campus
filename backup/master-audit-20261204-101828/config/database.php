<?php
/**
 * Database connection (PDO).
 * Connection settings come from the environment loaded by includes/bootstrap.php.
 */
$host = trim((string)(getenv('DB_HOST') ?: '127.0.0.1'));
$port = filter_var(getenv('DB_PORT') ?: '3306', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 65535],
]);
$dbname = trim((string)(getenv('DB_NAME') ?: 'smart_campus'));
$username = (string)(getenv('DB_USER') ?: 'root');
$password = (string)(getenv('DB_PASSWORD') ?: '');
$sslCa = trim((string)(getenv('DB_SSL_CA') ?: ''));
$verifyServerCertificate = strtolower((string)(getenv('DB_SSL_VERIFY_SERVER_CERT') ?: 'true')) !== 'false';

try {
    if (APP_ENV === 'production'
        && (trim((string)getenv('DB_HOST')) === ''
            || trim((string)getenv('DB_NAME')) === ''
            || trim((string)getenv('DB_USER')) === ''
            || $password === '')) {
        throw new RuntimeException('Production database host, name, user, and password must be configured.');
    }
    if ($host === '' || $port === false || !preg_match('/^[A-Za-z0-9_]+$/', $dbname)) {
        throw new RuntimeException('Invalid database connection settings.');
    }
    if (APP_ENV === 'production'
        && !in_array(strtolower($host), ['localhost', '127.0.0.1', '::1'], true)
        && $sslCa === '') {
        throw new RuntimeException('DB_SSL_CA is required for a remote production database.');
    }
    if (APP_ENV === 'production'
        && !in_array(strtolower($host), ['localhost', '127.0.0.1', '::1'], true)
        && !$verifyServerCertificate) {
        throw new RuntimeException('Remote production database certificate verification cannot be disabled.');
    }
    if (APP_ENV === 'production'
        && !in_array(strtolower($host), ['localhost', '127.0.0.1', '::1'], true)
        && (!defined('PDO::MYSQL_ATTR_SSL_CA') || !defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT'))) {
        throw new RuntimeException('The PDO MySQL driver must support verified TLS for remote production databases.');
    }

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    if ($sslCa !== '') {
        if (!defined('PDO::MYSQL_ATTR_SSL_CA')) {
            throw new RuntimeException('The PDO MySQL driver does not support configured TLS.');
        }
        $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
        if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = $verifyServerCertificate;
        }
    }

    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        $options
    );
    // Appointment DATETIME values are stored as campus-local time (Asia/Manila).
    // Pin each session so NOW(), CURDATE(), and PHP schedule checks agree even
    // when the host machine itself uses UTC.
    $pdo->exec("SET time_zone = '+08:00'");
} catch (PDOException $e) {
    error_log('DB connection failed: ' . $e->getMessage());
    http_response_code(500);
    if (PHP_SAPI !== 'cli' && str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => 'A database error occurred.',
            'error_code' => 'DATABASE_UNAVAILABLE',
            'data' => [],
        ]);
        exit;
    }
    die("Database connection failed. Check the environment-specific database settings and make sure MySQL is running.");
} catch (RuntimeException $e) {
    error_log('DB configuration failed: ' . $e->getMessage());
    http_response_code(500);
    if (PHP_SAPI !== 'cli' && str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => 'A database configuration error occurred.',
            'error_code' => 'DATABASE_CONFIGURATION_ERROR',
            'data' => [],
        ]);
        exit;
    }
    die("Database connection configuration is invalid.");
}
