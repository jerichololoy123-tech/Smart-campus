<?php
/** POST /api/auth/login.php — validate credentials and start the appropriate portal auth flow. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_method('POST');

$in = request_input();
$loginCsrf = is_string($_COOKIE['SC_LOGIN_CSRF'] ?? null) ? (string)$_COOKIE['SC_LOGIN_CSRF'] : '';
$submittedCsrf = is_string($in['csrf_token'] ?? null) ? (string)$in['csrf_token'] : '';
if (!preg_match('/\A[a-f0-9]{64}\z/', $loginCsrf)
    || !hash_equals($loginCsrf, $submittedCsrf)) {
    json_response(['ok' => false, 'error' => 'Your session token expired. Refresh the page and try again.'], 403);
}
unset(
    $_SESSION['student_onboarding_user_id'], $_SESSION['student_onboarding_expires_at'],
    $_SESSION['pending_user_id'], $_SESSION['pending_student_id'],
    $_SESSION['pending_user_email'], $_SESSION['student_verification_pending'],
    $_SESSION['student_verification_token'], $_SESSION['remember_me_pending'],
    $_SESSION['pending_login_identifier'], $_SESSION['post_login_return']
);

$identifier = trim((string)($in['identifier'] ?? ''));
$password   = (string)($in['password'] ?? '');
$rememberMe = ($in['remember_me'] ?? '') === '1';
$portalContext = app_portal_context();
if ($portalContext === 'staff') $portalContext = 'staff';
if ($portalContext === 'security') $portalContext = 'security';
$submittedPortal = $in['portal'] ?? null;
if ($submittedPortal !== null) {
    if (!is_string($submittedPortal)
        || !in_array($submittedPortal, ['student', 'staff', 'security', 'office_a', 'office_b', 'admin'], true)) {
        json_response(['ok' => false, 'error' => 'Choose a valid portal before signing in.'], 400);
    }
    if ($submittedPortal === 'staff') $submittedPortal = 'staff';
    if ($submittedPortal === 'security') $submittedPortal = 'security';
    if ($submittedPortal === 'office_a') $submittedPortal = 'staff';
    if ($submittedPortal === 'office_b') $submittedPortal = 'security';
    if ($submittedPortal !== $portalContext) {
        json_response(['ok' => false, 'error' => 'The selected portal changed. Refresh the page and try again.'], 400);
    }
}
$returnUrl  = is_string($in['return_url'] ?? null) ? $in['return_url'] : null;
$ip         = $_SERVER['REMOTE_ADDR'] ?? null;

$expectedRoles = match ($portalContext) {
    'student' => ['student'],
    'security' => ['security'],
    'staff' => ['staff'],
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

$identifier = trim($identifier);
$isEmail = filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false;
$lookupIdentifier = $isEmail
    ? strtolower($identifier)
    : strtoupper(trim($identifier));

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
    ? "SELECT u.user_id, u.email, u.password_hash, u.status, u.password_changed_at, u.email_verified_at,
              r.role_name, s.student_id, s.status AS student_status,s.registration_approval_status,
              siv.verification_status AS student_id_verification_status,
              siv.rejection_reason AS student_id_rejection_reason
         FROM users u
         JOIN roles r ON r.role_id = u.role_id
         LEFT JOIN students s ON s.user_id = u.user_id
         LEFT JOIN student_id_verifications siv ON siv.student_id = s.student_id
        WHERE LOWER(u.email) = ?
          AND r.role_name IN ('student', 'admin', 'staff', 'security')
        LIMIT 1"
    : "SELECT u.user_id, u.email, u.password_hash, u.status, u.password_changed_at, u.email_verified_at,
              r.role_name, s.student_id, s.status AS student_status,s.registration_approval_status,
              siv.verification_status AS student_id_verification_status,
              siv.rejection_reason AS student_id_rejection_reason
         FROM students s
         JOIN users u ON u.user_id = s.user_id
         JOIN roles r ON r.role_id = u.role_id
         LEFT JOIN student_id_verifications siv ON siv.student_id = s.student_id
        WHERE UPPER(TRIM(s.student_number)) = ?
          AND r.role_name = 'student'
        LIMIT 1";
$stmt = $pdo->prepare($sql);
$stmt->execute([$lookupIdentifier]);
$matches = $stmt->fetchAll(PDO::FETCH_ASSOC);
$user = count($matches) === 1 ? $matches[0] : null;
$roleName = $user ? normalize_role_name((string)$user['role_name']) : null;

/* One generic message for unknown account and wrong password. */
if (!$user || !password_verify($password, $user['password_hash'])) {
    $record($user['user_id'] ?? null, false);
    json_response(['ok' => false, 'error' => 'Incorrect Student ID/email or password. Please try again.'], 401);
}
if ($roleName !== 'student' && $user['status'] !== 'ACTIVE') {
    $record((int)$user['user_id'], false);
    json_response(['ok' => false, 'error' => 'This account is not active. Contact the Lost & Found desk.'], 403);
}
$roleName = normalize_role_name((string)$user['role_name']);
if (!in_array($roleName, $expectedRoles, true)) {
    audit('LOGIN_PORTAL_MISMATCH', 'user', (int)$user['user_id'], null, [
        'selected_portal' => $portalContext,
        'account_role' => $roleName,
    ]);
    $portalName = match ($portalContext) {
        'student' => 'Student Portal',
        'staff' => 'Staff Portal',
        'security' => 'Campus Security Portal',
        'admin' => 'System Administration',
        default => 'selected portal',
    };
    json_response(['ok' => false,
        'error' => "You selected {$portalName}, but this account is not authorized for {$portalName} access. Select the correct portal or contact the system administrator."], 403);
}

/*
 * A PHP portal cookie is shared by every tab in the browser. Until full-page
 * requests carry a tab context (the current tab token only covers fetch calls),
 * refuse a different account here rather than silently replacing the identity
 * used by already-open pages in this portal.
 */
$sharedPortalUserId = ($_SESSION['authenticated'] ?? false) === true
    ? (int)($_SESSION['user_id'] ?? 0)
    : 0;
if ($sharedPortalUserId > 0 && $sharedPortalUserId !== (int)$user['user_id']) {
    audit('LOGIN_SHARED_PORTAL_SESSION_CONFLICT', 'user', (int)$user['user_id'], null, [
        'portal' => $portalContext,
        'active_user_id' => $sharedPortalUserId,
    ], (int)$user['user_id']);
    json_response([
        'ok' => false,
        'error' => 'Another account is already signed in to this portal in this browser. Signing in here would replace the account in your other tabs. Sign out of the portal first, or use a separate browser profile for the other account.',
        'error_code' => 'SHARED_PORTAL_SESSION_CONFLICT',
    ], 409);
}

/* Student sessions require a valid account, verified email, and Security-verified ID. */
if ($roleName === 'student') {
    if (empty($user['student_id'])) {
        json_response(['ok' => false,
            'error' => 'This student account has no student profile. Contact the administrator.'], 403);
    }

    $accessState = student_portal_access_state([
        'account_status' => $user['status'],
        'student_status' => $user['student_status'],
        'registration_approval_status' => $user['registration_approval_status'],
        'email_verified_at' => $user['email_verified_at'],
        'student_id_verification_status' => $user['student_id_verification_status'],
    ]);
    if ($accessState === 'ACCOUNT_SUSPENDED') {
        json_response(['ok' => false,
            'error' => 'Your account is currently suspended. Please contact the university office for assistance.',
            'account_state' => $accessState], 403);
    }
    if ($accessState === 'ACCOUNT_REJECTED') {
        json_response(['ok' => false,
            'error' => 'Your student registration was rejected. Please contact the university office for assistance.',
            'account_state' => $accessState], 403);
    }
    if ($accessState === 'ACCOUNT_NOT_ACTIVE') {
        json_response(['ok' => false,
            'error' => 'Your account is not active. Please contact the university office for assistance.',
            'account_state' => $accessState], 403);
    }
    if ($accessState === 'EMAIL_NOT_VERIFIED') {
        require_once APP_ROOT . '/includes/email-verification.php';
        $challengeToken = bin2hex(random_bytes(32));
        try {
            issue_student_email_code(
                $pdo,
                (int)$user['user_id'],
                $challengeToken,
                is_string($ip) ? $ip : null,
                'EMAIL'
            );
        } catch (StudentEmailVerificationException $exception) {
            json_response(['ok' => false, 'error' => $exception->getMessage()], $exception->httpStatus);
        } catch (Throwable $exception) {
            error_log('Student registration email verification issuance failed for user ID ' . (int)$user['user_id'] . '.');
            json_response(['ok' => false,
                'error' => 'We could not send your verification code. Please try again later.'], 503);
        }
        clear_portal_remember_token('student');
        $_SESSION['pending_user_id'] = (int)$user['user_id'];
        $_SESSION['pending_student_id'] = (int)$user['student_id'];
        $_SESSION['student_verification_pending'] = true;
        $_SESSION['student_verification_token'] = $challengeToken;
        $_SESSION['post_login_return'] = dashboard_url('student');
        session_regenerate_id(true);
        csrf_token();
        $tabContext = tab_auth_create((int)$user['user_id'], 'student', 15 * 60, $challengeToken, (int)$user['student_id']);
        $_SESSION['auth_context_id'] = $tabContext['context_id'];
        json_response([
            'ok' => true,
            'message' => 'A six-digit registration verification code was sent to your registered email.',
            'redirect' => portal_context_url(APP_URL . '/student-verify.php', 'student'),
            'auth_context' => $tabContext['token'],
            'auth_csrf' => $tabContext['csrf'],
            'auth_portal' => 'student',
            'auth_state' => 'PENDING',
            'account_state' => 'EMAIL_NOT_VERIFIED',
        ]);
    }
    if ($accessState === 'SECURITY_STUDENT_ID_REJECTED') {
        json_response(['ok' => false,
            'error' => 'Your Student ID verification was rejected. Please contact the Campus Security Office for assistance.',
            'account_state' => $accessState], 403);
    }
    if ($accessState === 'SECURITY_STUDENT_ID_PENDING') {
        json_response(['ok' => false,
            'error' => 'Your Student ID is still awaiting verification by Campus Security. Please wait until your account has been verified.',
            'account_state' => $accessState], 403);
    }
    if ($accessState !== 'ELIGIBLE') {
        error_log('Student login denied because an unrecognized access state was returned for user ID ' . (int)$user['user_id'] . '.');
        json_response(['ok' => false,
            'error' => 'Your account could not be verified for Student Portal access. Please contact the university office.',
            'account_state' => 'ACCOUNT_NOT_ACTIVE'], 403);
    }

    require_once APP_ROOT . '/includes/email-verification.php';
    $challengeToken = bin2hex(random_bytes(32));
    try {
        issue_student_email_code(
            $pdo,
            (int)$user['user_id'],
            $challengeToken,
            is_string($ip) ? $ip : null,
            'LOGIN'
        );
    } catch (StudentEmailVerificationException $exception) {
        $message = $exception->getMessage();
        json_response([
            'ok' => false,
            'error' => $message,
            'retry_after' => $exception->retryAfterSeconds,
        ], $exception->httpStatus);
    } catch (Throwable $exception) {
        error_log('Student login verification email failed for user ID ' . (int)$user['user_id'] . '.');
        json_response([
            'ok' => false,
            'error' => 'We could not send your verification code right now. Please try again later.',
        ], 503);
    }

    $_SESSION['pending_user_id'] = (int)$user['user_id'];
    $_SESSION['pending_student_id'] = (int)$user['student_id'];
    $_SESSION['student_verification_pending'] = true;
    $_SESSION['student_verification_token'] = $challengeToken;
    $_SESSION['post_login_return'] = safe_return_url($returnUrl, 'student') ?? dashboard_url('student');
    session_regenerate_id(true);
    csrf_token();
    $tabContext = tab_auth_create(
        (int)$user['user_id'],
        'student',
        15 * 60,
        $challengeToken,
        (int)$user['student_id']
    );
    if (!isset($_SESSION['pending_login_preferences']) || !is_array($_SESSION['pending_login_preferences'])) {
        $_SESSION['pending_login_preferences'] = [];
    }
    foreach ($_SESSION['pending_login_preferences'] as $contextId => $preference) {
        if (!is_array($preference) || (int)($preference['created_at'] ?? 0) < time() - 15 * 60) {
            unset($_SESSION['pending_login_preferences'][$contextId]);
        }
    }
    $_SESSION['pending_login_preferences'][(string)$tabContext['context_id']] = [
        'user_id' => (int)$user['user_id'],
        'remember_me' => $rememberMe,
        'created_at' => time(),
    ];
    $_SESSION['auth_context_id'] = $tabContext['context_id'];
    json_response([
        'ok' => true,
        'message' => 'A new sign-in verification code was sent to your registered Gmail address.',
        'redirect' => portal_context_url(APP_URL . '/student-verify.php', 'student'),
        'auth_context' => $tabContext['token'],
        'auth_csrf' => $tabContext['csrf'],
        'auth_portal' => 'student',
        'auth_state' => 'PENDING',
        'account_state' => 'LOGIN_VERIFICATION_REQUIRED',
    ]);
}

unset(
    $_SESSION['pending_user_id'], $_SESSION['pending_student_id'],
    $_SESSION['pending_user_email'], $_SESSION['student_verification_pending'],
    $_SESSION['student_verification_token'],
    $_SESSION['student_onboarding_user_id'], $_SESSION['student_onboarding_expires_at']
);
if (($_SERVER['HTTP_X_SMART_TAB_LOGIN'] ?? '') !== '1') {
    clear_portal_remember_token($portalContext);
    session_regenerate_id(true);
    $_SESSION['authenticated'] = true;
    $_SESSION['user_id']   = (int)$user['user_id'];
    $_SESSION['role']      = $roleName;
    $_SESSION['portal']    = $portalContext;
    $_SESSION['auth_password_changed_at'] = $user['password_changed_at'];
    $_SESSION['login_time'] = time();
    $_SESSION['last_seen'] = time();
    unset($_SESSION['reauth_required'], $_SESSION['session_expired'], $_SESSION['remember_me_pending']);
    unset($_SESSION['csrf_token']);
    csrf_token();
}
else {
    clear_portal_remember_token($portalContext);
    session_regenerate_id(true);
    $_SESSION['authenticated'] = true;
    $_SESSION['user_id'] = (int)$user['user_id'];
    $_SESSION['role'] = $roleName;
    $_SESSION['portal'] = $portalContext;
    $_SESSION['auth_password_changed_at'] = $user['password_changed_at'];
    $_SESSION['login_time'] = time();
    $_SESSION['last_seen'] = time();
    unset($_SESSION['reauth_required'], $_SESSION['session_expired'], $_SESSION['remember_me_pending']);
    unset($_SESSION['csrf_token']);
    csrf_token();
}

$tabContext = tab_auth_create(
    (int)$user['user_id'],
    $roleName,
    $rememberMe ? 30 * 24 * 60 * 60 : null
);
$_SESSION['auth_context_id'] = $tabContext['context_id'];

$pdo->prepare("UPDATE users SET last_login_at = NOW() WHERE user_id = ?")->execute([$user['user_id']]);
$record((int)$user['user_id'], true);
audit('LOGIN', 'user', (int)$user['user_id'], null, $roleName, (int)$user['user_id']);
if ($rememberMe && (($_SERVER['HTTP_X_SMART_TAB_LOGIN'] ?? '') !== '1')) {
    issue_portal_remember_token((int)$user['user_id'], $portalContext);
}

json_response([
    'ok' => true,
    'message' => 'Signed in.',
    'redirect' => portal_context_url(
        safe_return_url($returnUrl, $roleName) ?? dashboard_url($roleName),
        $portalContext
    ),
    'auth_context' => $tabContext['token'],
    'auth_csrf' => $tabContext['csrf'],
    'auth_portal' => $tabContext['portal'],
    'auth_state' => 'ACTIVE',
]);
