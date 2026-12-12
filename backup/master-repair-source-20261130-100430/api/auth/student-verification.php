<?php
/** POST /api/auth/student-verification.php — verify or resend a student sign-in code. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once APP_ROOT . '/includes/email-verification.php';
require_method('POST');

$input = request_input();
require_csrf(is_string($input['csrf_token'] ?? null) ? $input['csrf_token'] : null);

if (empty($_SESSION['student_verification_pending'])
    || empty($_SESSION['pending_user_id'])
    || !is_string($_SESSION['student_verification_token'] ?? null)) {
    json_response(['ok' => false, 'error' => 'Your verification session expired. Sign in again.'], 401);
}

$userId = (int)$_SESSION['pending_user_id'];
$challengeToken = $_SESSION['student_verification_token'];
$ip = $_SERVER['REMOTE_ADDR'] ?? null;
$ip = is_string($ip) ? $ip : null;
$action = (string)($input['action'] ?? '');

if ($action === 'resend') {
    try {
        $challenge = issue_student_email_code($pdo, $userId, $challengeToken, $ip);
        json_response([
            'ok' => true,
            'message' => 'A new verification code was sent to ' . $challenge['masked_email'] . '.',
            'masked_email' => $challenge['masked_email'],
            'expires_at' => $challenge['expires_at'],
            'resend_available_at' => $challenge['resend_available_at'],
        ]);
    } catch (StudentEmailVerificationException $exception) {
        json_response([
            'ok' => false,
            'error' => $exception->getMessage(),
            'retry_after' => $exception->retryAfterSeconds,
        ], $exception->httpStatus);
    } catch (Throwable $exception) {
        error_log('Student verification code resend failed for user ID ' . $userId . '.');
        json_response(['ok' => false, 'error' => 'The verification request could not be completed. Please try again.'], 500);
    }
}

if ($action !== 'verify') {
    json_response(['ok' => false, 'error' => 'Choose a valid verification action.'], 422);
}

$code = is_string($input['code'] ?? null) ? $input['code'] : '';
try {
    $key = student_email_verification_key();
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        "SELECT u.user_id, u.password_changed_at, s.student_number, s.first_name, s.last_name
           FROM users u JOIN roles r ON r.role_id = u.role_id
           JOIN students s ON s.user_id = u.user_id
          WHERE u.user_id = ? AND u.status = 'ACTIVE' AND r.role_name = 'student'
          FOR UPDATE"
    );
    $stmt->execute([$userId]);
    $verifiedStudent = $stmt->fetch();
    if (!$verifiedStudent) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This student account is not available. Sign in again.'], 403);
    }

    $stmt = $pdo->prepare(
        "SELECT verification_id, code_hash, attempt_count, UNIX_TIMESTAMP(expires_at) AS expires_at
           FROM email_verifications
          WHERE user_id = ? AND challenge_hash = ? AND session_hash = ?
            AND used_at IS NULL AND revoked_at IS NULL
          ORDER BY verification_id DESC LIMIT 1
          FOR UPDATE"
    );
    $stmt->execute([
        $userId,
        hash('sha256', $challengeToken),
        hash('sha256', session_id()),
    ]);
    $verification = $stmt->fetch();
    if (!$verification) {
        $pdo->commit();
        json_response([
            'ok' => false,
            'error' => 'This code is no longer valid. Request a new code to continue.',
            'expired' => true,
        ], 410);
    }

    $verificationId = (int)$verification['verification_id'];
    if ((int)$verification['expires_at'] <= time()) {
        $pdo->prepare('UPDATE email_verifications SET revoked_at = NOW() WHERE verification_id = ?')
            ->execute([$verificationId]);
        $pdo->commit();
        json_response(['ok' => false, 'error' => 'Your verification code expired. Request a new code.', 'expired' => true], 410);
    }
    if ((int)$verification['attempt_count'] >= 5) {
        $pdo->prepare('UPDATE email_verifications SET revoked_at = NOW() WHERE verification_id = ?')
            ->execute([$verificationId]);
        $pdo->commit();
        json_response(['ok' => false, 'error' => 'Too many attempts. Request a new code after the resend limit allows it.'], 429);
    }

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM email_verification_events
          WHERE user_id = ? AND event_type = 'CODE_FAILED'
            AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)"
    );
    $stmt->execute([$userId]);
    if ((int)$stmt->fetchColumn() >= 15) {
        student_verification_event($pdo, $userId, $verificationId, 'RATE_LIMITED', $ip);
        $pdo->commit();
        json_response(['ok' => false, 'error' => 'Too many verification attempts. Try again in 15 minutes.'], 429);
    }

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM email_verification_events
          WHERE ip_address = ? AND event_type = 'CODE_FAILED'
            AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)"
    );
    $stmt->execute([$ip]);
    if ((int)$stmt->fetchColumn() >= 30) {
        student_verification_event($pdo, $userId, $verificationId, 'RATE_LIMITED', $ip);
        $pdo->commit();
        json_response(['ok' => false, 'error' => 'Too many verification attempts. Try again in 15 minutes.'], 429);
    }

    $formatValid = preg_match('/\A[0-9]{6}\z/', $code) === 1;
    $codeValid = $formatValid
        && hash_equals((string)$verification['code_hash'], hash_hmac('sha256', $code, $key));
    if (!$codeValid) {
        $attempts = (int)$verification['attempt_count'] + 1;
        $pdo->prepare(
            'UPDATE email_verifications
                SET attempt_count = ?, revoked_at = IF(? >= 5, NOW(), revoked_at)
              WHERE verification_id = ?'
        )->execute([$attempts, $attempts, $verificationId]);
        student_verification_event($pdo, $userId, $verificationId, 'CODE_FAILED', $ip);
        $pdo->commit();
        json_response([
            'ok' => false,
            'error' => $attempts >= 5
                ? 'Too many attempts. Request a new code after the resend limit allows it.'
                : 'That code is not valid. Check it and try again.',
            'attempts_remaining' => max(0, 5 - $attempts),
        ], $attempts >= 5 ? 429 : 422);
    }

    $stmt = $pdo->prepare(
        'UPDATE email_verifications SET used_at = NOW()
          WHERE verification_id = ? AND used_at IS NULL AND revoked_at IS NULL'
    );
    $stmt->execute([$verificationId]);
    if ($stmt->rowCount() !== 1) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This code has already been used. Request a new code.'], 409);
    }
    $pdo->prepare(
        'UPDATE users SET email_verified_at = NOW(), last_login_at = NOW() WHERE user_id = ?'
    )->execute([$userId]);
    student_verification_event($pdo, $userId, $verificationId, 'CODE_VERIFIED', $ip);
    audit('LOGIN', 'user', $userId, null, 'student email verified', $userId);
    notify($userId, 'EMAIL_VERIFIED', 'Email address verified',
        'Your email address has been verified and your Smart Campus account is ready to use.',
        APP_URL . '/student/notifications.php');
    notify_role('admin', 'STUDENT_EMAIL_VERIFIED', 'Student email verified',
        $verifiedStudent['first_name'] . ' ' . $verifiedStudent['last_name'] .
        ' (' . $verifiedStudent['student_number'] . ') verified their account email.',
        APP_URL . '/admin/users.php');
    $pdo->commit();

    $returnUrl = safe_return_url(
        is_string($_SESSION['post_login_return'] ?? null) ? $_SESSION['post_login_return'] : null,
        'student'
    );
    session_regenerate_id(true);
    $_SESSION['authenticated'] = true;
    $_SESSION['user_id'] = $userId;
    $_SESSION['role'] = 'student';
    $_SESSION['portal'] = 'student';
    $_SESSION['auth_password_changed_at'] = $verifiedStudent['password_changed_at'];
    $_SESSION['login_time'] = time();
    $_SESSION['student_email_verified_user_id'] = $userId;
    $_SESSION['login_time'] = time();
    $_SESSION['last_seen'] = time();
    unset(
        $_SESSION['pending_user_id'], $_SESSION['pending_student_id'],
        $_SESSION['pending_user_email'], $_SESSION['student_verification_pending'],
        $_SESSION['student_verification_token'], $_SESSION['post_login_return'],
        $_SESSION['csrf_token'], $_SESSION['reauth_required'], $_SESSION['session_expired']
    );
    csrf_token();
    if (!empty($_SESSION['remember_me_pending'])) issue_portal_remember_token($userId, 'student');
    else clear_portal_remember_token('student');
    unset($_SESSION['remember_me_pending']);
    json_response([
        'ok' => true,
        'message' => 'Your email is verified. You are signed in.',
        'redirect' => $returnUrl ?? dashboard_url('student'),
    ]);
} catch (StudentEmailVerificationException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_response(['ok' => false, 'error' => $exception->getMessage()], $exception->httpStatus);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Student email verification failed for user ID ' . $userId . '.');
    json_response(['ok' => false, 'error' => 'Verification could not be completed. Please try again.'], 500);
}
