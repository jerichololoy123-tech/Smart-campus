<?php
/**
 * CLI-only, rollback-safe simulation of the current tab-token role guard.
 * Usage: php qa-portal-identity.php <student|staff|security|admin> <student|staff|security|admin>
 * No credentials are submitted and no database changes are committed.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$role = strtolower(trim((string)($argv[1] ?? '')));
$context = strtolower(trim((string)($argv[2] ?? '')));
$roles = ['student', 'staff', 'security', 'admin'];
if (!in_array($role, $roles, true) || !in_array($context, $roles, true)) {
    fwrite(STDERR, "Usage: php qa-portal-identity.php <student|staff|security|admin> <student|staff|security|admin>\n");
    exit(2);
}

$sessionDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'smart-campus-qa-' . bin2hex(random_bytes(8));
putenv('APP_SESSION_DIR=' . $sessionDirectory);
$_GET['portal'] = $context;
$_SERVER['SCRIPT_NAME'] = match ($context) {
    'student' => '/smart-campus/student/qa-identity.php',
    'staff' => '/smart-campus/office-a/qa-identity.php',
    'security' => '/smart-campus/staff/qa-identity.php',
    'admin' => '/smart-campus/admin/qa-identity.php',
};

require_once __DIR__ . '/../includes/bootstrap.php';

$sessionId = session_id();
register_shutdown_function(static function () use ($sessionDirectory, $sessionId): void {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    $sessionFile = $sessionDirectory . DIRECTORY_SEPARATOR . 'sess_' . $sessionId;
    if (is_file($sessionFile)) @unlink($sessionFile);
    if (is_dir($sessionDirectory)) @rmdir($sessionDirectory);
});

$pdo->beginTransaction();
try {
    if (!tab_auth_table_available()) {
        throw new RuntimeException('auth_contexts table is missing; apply database/migrations/20261130_auth_contexts.sql.');
    }

    if ($role === 'student') {
        $query = $pdo->prepare(
            "SELECT u.user_id
               FROM users u JOIN roles r ON r.role_id=u.role_id
               JOIN students s ON s.user_id=u.user_id
               JOIN student_id_verifications siv ON siv.student_id=s.student_id
              WHERE r.role_name='student' AND u.status='ACTIVE' AND s.status='ENROLLED'
                AND u.email_verified_at IS NOT NULL AND siv.verification_status='VERIFIED'
                AND COALESCE(s.registration_approval_status,'PENDING')<>'REJECTED'
              ORDER BY u.user_id LIMIT 1"
        );
    } else {
        $query = $pdo->prepare(
            'SELECT u.user_id FROM users u JOIN roles r ON r.role_id=u.role_id
              WHERE r.role_name=? AND u.status=\'ACTIVE\' ORDER BY u.user_id LIMIT 1'
        );
        $query->execute([$role]);
    }
    if ($role === 'student') $query->execute();
    $userId = $query->fetchColumn();
    if ($userId === false) {
        $pdo->rollBack();
        echo json_encode(['role' => $role, 'portal' => $context, 'result' => 'NO_ELIGIBLE_ACCOUNT']), PHP_EOL;
        exit(3);
    }

    $token = bin2hex(random_bytes(32));
    $csrf = bin2hex(random_bytes(32));
    $portal = tab_auth_normalize_portal($role);
    $insert = $pdo->prepare(
        "INSERT INTO auth_contexts
            (user_id,portal,token_hash,csrf_hash,auth_state,created_at,last_used_at,expires_at)
         VALUES (?,?,?,?, 'ACTIVE', NOW(), NOW(), DATE_ADD(NOW(), INTERVAL 1 HOUR))"
    );
    $insert->execute([(int)$userId, $portal, hash('sha256', $token), hash('sha256', $csrf)]);
    $_SERVER['HTTP_X_SMART_AUTH_CONTEXT'] = $token;

    $user = current_user();
    $shouldAllow = $role === $context;
    $allowed = $user !== null && ($user['role_name'] ?? null) === $role;
    $passed = $shouldAllow ? $allowed : !$allowed;
    $result = $passed ? 'PASS' : 'FAIL';

    $pdo->rollBack();
    echo json_encode([
        'role' => $role,
        'portal' => $context,
        'expected' => $shouldAllow ? 'ALLOW' : 'DENY',
        'actual' => $allowed ? 'ALLOW' : 'DENY',
        'result' => $result,
    ]), PHP_EOL;
    exit($passed ? 0 : 1);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Portal identity QA failed: ' . $exception->getMessage());
    fwrite(STDERR, "Portal identity QA failed; see the PHP error log.\n");
    exit(2);
} finally {
    $_SERVER['HTTP_X_SMART_AUTH_CONTEXT'] = '';
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    $sessionFile = $sessionDirectory . DIRECTORY_SEPARATOR . 'sess_' . $sessionId;
    if (is_file($sessionFile)) @unlink($sessionFile);
    if (is_dir($sessionDirectory)) @rmdir($sessionDirectory);
}
