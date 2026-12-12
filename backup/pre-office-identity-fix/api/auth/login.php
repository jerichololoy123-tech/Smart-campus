<?php
/** POST /api/auth/login.php — authenticate and start a session. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);

$identifier = trim((string)($in['identifier'] ?? ''));
$password   = (string)($in['password'] ?? '');
$portalContext = app_portal_context();
$returnUrl  = is_string($in['return_url'] ?? null) ? $in['return_url'] : null;
$ip         = $_SERVER['REMOTE_ADDR'] ?? null;

$expectedRoles = match ($portalContext) {
    'student' => ['student'],
    'office_b' => ['staff'],
    'office_a' => ['office_a', 'admin'],
    'admin' => ['admin'],
    default => null,
};
if ($expectedRoles === null) {
    json_response(['ok' => false, 'error' => 'Choose a valid portal before signing in.'], 400);
}

if ($identifier === '' || $password === '') {
    json_response(['ok' => false, 'error' => 'Enter your Student ID Number or email address and password.'], 422);
}
if (mb_strlen($identifier) > 120 || strlen($password) > 4096) {
    json_response(['ok' => false, 'error' => 'Enter your Student ID Number or email address and password.'], 422);
}

$isEmail = filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false;
$lookupIdentifier = $isEmail ? strtolower($identifier) : strtoupper($identifier);

/* Rate limit: too many failures for this identifier locks it briefly. */
$maxAttempts = (int)setting('login_max_attempts', '5');
$lockMinutes = (int)setting('login_lockout_minutes', '15');
$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM login_attempts
      WHERE identifier = ? AND success = 0 AND attempted_at > DATE_SUB(NOW(), INTERVAL ? MINUTE)"
);
$stmt->execute([$lookupIdentifier, $lockMinutes]);
if ((int)$stmt->fetchColumn() >= $maxAttempts) {
    audit('LOGIN_LOCKED', 'user', null, null, $lookupIdentifier);
    json_response(['ok' => false,
        'error' => "Too many failed attempts. Wait $lockMinutes minutes or reset your password."], 429);
}

$record = function (?int $userId, bool $success) use ($pdo, $lookupIdentifier, $ip) {
    $pdo->prepare("INSERT INTO login_attempts (user_id, identifier, success, ip_address) VALUES (?,?,?,?)")
        ->execute([$userId, $lookupIdentifier, $success ? 1 : 0, $ip]);
};

$sql = $isEmail
    ? "SELECT u.user_id, u.email, u.password_hash, u.status, r.role_name, s.student_id
         FROM users u
         JOIN roles r ON r.role_id = u.role_id
         LEFT JOIN students s ON s.user_id = u.user_id
        WHERE LOWER(u.email) = ?
          AND r.role_name IN ('student', 'admin', 'staff', 'office_a')
        LIMIT 1"
    : "SELECT u.user_id, u.email, u.password_hash, u.status, r.role_name, s.student_id
         FROM students s
         JOIN users u ON u.user_id = s.user_id
         JOIN roles r ON r.role_id = u.role_id
        WHERE s.student_number = ?
          AND r.role_name = 'student'
        LIMIT 1";
$stmt = $pdo->prepare($sql);
$stmt->execute([$lookupIdentifier]);
$user = $stmt->fetch();

/* One generic message for unknown account and wrong password. */
if (!$user || !password_verify($password, $user['password_hash'])) {
    $record($user['user_id'] ?? null, false);
    json_response(['ok' => false, 'error' => 'That Student ID Number or email address and password do not match.'], 401);
}
if ($user['status'] !== 'ACTIVE') {
    $record((int)$user['user_id'], false);
    json_response(['ok' => false, 'error' => 'This account is not active. Contact the Lost & Found desk.'], 403);
}
$roleName = normalize_role_name((string)$user['role_name']);
if (!in_array($roleName, $expectedRoles, true)) {
    $record((int)$user['user_id'], false);
    json_response(['ok' => false, 'error' => 'This account does not belong to the selected portal. Choose the correct portal and try again.'], 403);
}

/* Students complete the existing login with the separate verification page.
 * Staff and admin retain the direct session flow. */
if ($roleName === 'student') {
    require_once APP_ROOT . '/includes/email-verification.php';
    if (empty($user['student_id'])) {
        $record((int)$user['user_id'], false);
        json_response(['ok' => false, 'error' => 'This student account has no student profile. Contact the administrator.'], 403);
    }
    $_SESSION['post_login_return'] = portal_context_url(
        safe_return_url($returnUrl, 'student') ?? dashboard_url('student'),
        'student'
    );
    unset(
        $_SESSION['authenticated'], $_SESSION['user_id'], $_SESSION['role'],
        $_SESSION['student_email_verified_user_id'], $_SESSION['pending_user_id'],
        $_SESSION['pending_student_id'], $_SESSION['pending_user_email'],
        $_SESSION['student_verification_pending'], $_SESSION['student_verification_token']
    );
    session_regenerate_id(true);
    $_SESSION['pending_user_id'] = (int)$user['user_id'];
    $_SESSION['pending_student_id'] = (int)$user['student_id'];
    $_SESSION['student_verification_pending'] = true;
    $_SESSION['student_verification_token'] = bin2hex(random_bytes(32));
    unset($_SESSION['csrf_token']);
    csrf_token();
    try {
        issue_student_email_code(
            $pdo,
            (int)$user['user_id'],
            $_SESSION['student_verification_token'],
            is_string($ip) ? $ip : null
        );
    } catch (StudentEmailVerificationException $exception) {
        unset(
            $_SESSION['pending_user_id'], $_SESSION['pending_student_id'],
            $_SESSION['student_verification_pending'], $_SESSION['student_verification_token'],
            $_SESSION['post_login_return']
        );
        json_response(['ok' => false, 'error' => $exception->getMessage()], $exception->httpStatus);
    } catch (Throwable $exception) {
        error_log('Student sign-in code issuance failed for user ID ' . (int)$user['user_id'] . '.');
        unset(
            $_SESSION['pending_user_id'], $_SESSION['pending_student_id'],
            $_SESSION['student_verification_pending'], $_SESSION['student_verification_token'],
            $_SESSION['post_login_return']
        );
        json_response(['ok' => false, 'error' => 'The verification request could not be completed. Please try again.'], 500);
    }
    $record((int)$user['user_id'], true);
    audit('STUDENT_LOGIN_PENDING', 'user', (int)$user['user_id']);
    json_response([
        'ok' => true,
        'message' => 'Enter the six-digit verification code sent to your registered email.',
        'redirect' => portal_context_url(APP_URL . '/student-verify.php', 'student'),
    ]);
}

unset(
    $_SESSION['pending_user_id'], $_SESSION['pending_student_id'],
    $_SESSION['pending_user_email'], $_SESSION['student_verification_pending'],
    $_SESSION['student_verification_token'], $_SESSION['student_email_verified_user_id']
);
session_regenerate_id(true);
$_SESSION['authenticated'] = true;
$_SESSION['user_id']   = (int)$user['user_id'];
$_SESSION['role']      = $roleName;
$_SESSION['last_seen'] = time();
unset($_SESSION['csrf_token']);
csrf_token();

$pdo->prepare("UPDATE users SET last_login_at = NOW() WHERE user_id = ?")->execute([$user['user_id']]);
$record((int)$user['user_id'], true);
audit('LOGIN', 'user', (int)$user['user_id'], null, $roleName, (int)$user['user_id']);

json_response([
    'ok' => true,
    'message' => 'Signed in.',
    'redirect' => portal_context_url(
        safe_return_url($returnUrl, $roleName) ?? dashboard_url($roleName),
        $portalContext
    ),
]);
