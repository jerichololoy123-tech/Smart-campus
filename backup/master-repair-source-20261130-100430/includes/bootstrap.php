<?php
/**
 * Single entry point for every page and API endpoint.
 * Loads configuration, the PDO connection, helpers and the session.
 */
declare(strict_types=1);

define('SMART_CAMPUS', true);
define('APP_ROOT', dirname(__DIR__));
define('APP_NAME', 'Smart Campus');

/* Load environment values once, before database or mail configuration. */
$autoload = APP_ROOT . '/vendor/autoload.php';
if (is_file($autoload)) require_once $autoload;
if (class_exists('Dotenv\\Dotenv')) {
	$dotenvClass = 'Dotenv\\Dotenv';
	$dotenvClass::createImmutable(APP_ROOT)->safeLoad();
} elseif (is_file(APP_ROOT . '/.env')) {
	foreach (file(APP_ROOT . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
		$line = trim($line);
		if ($line === '' || $line[0] === '#') continue;
		[$key, $value] = array_pad(explode('=', $line, 2), 2, '');
		$key = trim($key);
		$value = trim($value);
		if ($key !== '' && getenv($key) === false) {
			putenv($key . '=' . trim($value, "\\\"'"));
		}
	}
}

$appEnv = strtolower(trim((string)(getenv('APP_ENV') ?: 'local')));
if (!in_array($appEnv, ['local', 'production'], true)) {
	error_log('Invalid APP_ENV. Use local or production.');
	http_response_code(500);
	exit('Application configuration error.');
}
define('APP_ENV', $appEnv);

$publicUrl = rtrim(trim((string)(getenv('APP_PUBLIC_URL') ?: 'http://localhost/smart-campus')), '/');
$urlParts = parse_url($publicUrl);
if ($urlParts === false || !isset($urlParts['scheme'], $urlParts['host'])
	|| !in_array(strtolower($urlParts['scheme']), ['http', 'https'], true)
	|| ($appEnv === 'production' && strtolower($urlParts['scheme']) !== 'https')
	|| isset($urlParts['user']) || isset($urlParts['pass'])
	|| isset($urlParts['query']) || isset($urlParts['fragment'])) {
	error_log('APP_PUBLIC_URL must be an absolute URL without credentials, query, or fragment.');
	http_response_code(500);
	exit('Application configuration error.');
}
$basePath = rtrim((string)($urlParts['path'] ?? ''), '/');
define('APP_URL', $basePath);
define('APP_ORIGIN', $urlParts['scheme'] . '://' . $urlParts['host']
	. (isset($urlParts['port']) ? ':' . $urlParts['port'] : ''));

$uploadSetting = getenv('APP_UPLOAD_DIR');
$uploadDirectory = trim((string)($uploadSetting ?: 'uploads'));
$isAbsoluteUploadDirectory = str_starts_with($uploadDirectory, '/')
	|| str_starts_with($uploadDirectory, '\\\\')
	|| preg_match('/^[A-Za-z]:[\\\\\/]/', $uploadDirectory) === 1;
if (APP_ENV === 'production') {
	$rootDirectory = realpath(APP_ROOT);
	$resolvedUploadDirectory = realpath($uploadDirectory);
	if ($uploadSetting === false || trim((string)$uploadSetting) === ''
		|| !$isAbsoluteUploadDirectory || $rootDirectory === false
		|| $resolvedUploadDirectory === false || !is_dir($resolvedUploadDirectory)
		|| !is_writable($resolvedUploadDirectory)) {
		error_log('Production APP_UPLOAD_DIR must be an existing, writable absolute directory.');
		http_response_code(500);
		exit('Application storage configuration error.');
	}
	$rootPrefix = rtrim($rootDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
	if (strcasecmp(rtrim($resolvedUploadDirectory, DIRECTORY_SEPARATOR), rtrim($rootDirectory, DIRECTORY_SEPARATOR)) === 0
		|| strncasecmp($resolvedUploadDirectory, $rootPrefix, strlen($rootPrefix)) === 0) {
		error_log('Production APP_UPLOAD_DIR must be outside the public application directory.');
		http_response_code(500);
		exit('Application storage configuration error.');
	}
	$uploadDirectory = $resolvedUploadDirectory;
}
if (!$isAbsoluteUploadDirectory) {
	$uploadDirectory = APP_ROOT . DIRECTORY_SEPARATOR . $uploadDirectory;
}
define('UPLOAD_PATH', rtrim($uploadDirectory, '\\/'));

// Development: log errors, never print them.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('default_charset', 'UTF-8');
if (PHP_SAPI !== 'cli' && !headers_sent()) {
	header('Content-Type: text/html; charset=UTF-8');
}
error_reporting(E_ALL);
date_default_timezone_set('Asia/Manila');

require_once APP_ROOT . '/config/database.php';
require_once APP_ROOT . '/includes/functions.php';
require_once APP_ROOT . '/includes/messaging.php';

app_session_start();
