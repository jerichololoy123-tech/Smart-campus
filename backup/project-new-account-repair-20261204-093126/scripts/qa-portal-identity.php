<?php
/** CLI-only, read-only simulation of the current_user portal-role guard. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$role = strtolower(trim((string)($argv[1] ?? '')));
$context = strtolower(trim((string)($argv[2] ?? '')));
$contexts = ['student', 'staff', 'security', 'admin'];
$roles = ['student', 'staff', 'security', 'admin'];
if (!in_array($role, $roles, true) || !in_array($context, $contexts, true)) {
    fwrite(STDERR, "Usage: php qa-portal-identity.php <student|staff|security|admin> <student|staff|security|admin>\n");
    exit(2);
}

$sessionDirectory = __DIR__ . '/.qa-session';
if (!is_dir($sessionDirectory) && !mkdir($sessionDirectory, 0700, true) && !is_dir($sessionDirectory)) {
    fwrite(STDERR, "Could not create the temporary session directory.\n");
    exit(2);
}
session_save_path($sessionDirectory);
$_GET['portal'] = $context;
$_SERVER['SCRIPT_NAME'] = match ($context) {
    'student' => '/smart-campus/student/qa-identity.php',
    'staff' => '/smart-campus/office-a/qa-identity.php',
    'security' => '/smart-campus/staff/qa-identity.php',
    'admin' => '/smart-campus/admin/qa-identity.php',
};

require_once __DIR__ . '/../includes/bootstrap.php';
$stmt = $pdo->prepare(
    "SELECT u.user_id FROM users u JOIN roles r ON r.role_id=u.role_id
      WHERE r.role_name=? AND u.status='ACTIVE' ORDER BY u.user_id LIMIT 1"
);
$stmt->execute([$role]);
$userId = $stmt->fetchColumn();
if ($userId === false) {
    echo json_encode(['role' => $role, 'portal' => $context, 'result' => 'NO_ACTIVE_ACCOUNT']);
    $sessionId = session_id();
    session_destroy();
    $sessionFile = $sessionDirectory . DIRECTORY_SEPARATOR . 'sess_' . $sessionId;
    if (is_file($sessionFile)) unlink($sessionFile);
    if (count(scandir($sessionDirectory) ?: []) <= 2) rmdir($sessionDirectory);
    exit(3);
}

// Simulate an already-authenticated session flag only to exercise the DB-backed role gate.
// This does not submit credentials, modify account rows, or persist any application data.
$_SESSION['authenticated'] = true;
$_SESSION['user_id'] = (int)$userId;
if ($role === 'student') {
    $_SESSION['student_email_verified_user_id'] = (int)$userId;
}
$user = current_user();
$allowed = ['student' => 'student', 'staff' => 'staff', 'security' => 'security', 'admin' => 'admin'];
$expectedAllowed = $allowed[$role] === $context;
$passed = $expectedAllowed ? ($user !== null) : ($user === null);
echo json_encode([
    'role' => $role,
    'portal' => $context,
    'result' => $passed ? 'PASS' : 'FAIL',
    'guard' => $user === null ? 'DENIED' : 'ALLOWED',
]);
echo PHP_EOL;
session_destroy();
$sessionFile = $sessionDirectory . DIRECTORY_SEPARATOR . 'sess_' . session_id();
if (is_file($sessionFile)) unlink($sessionFile);
if (count(scandir($sessionDirectory) ?: []) <= 2) rmdir($sessionDirectory);
exit($passed ? 0 : 1);
