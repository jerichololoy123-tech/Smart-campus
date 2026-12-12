<?php
/** POST /api/auth/student-verification.php — verify or resend a student verification code. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once APP_ROOT . '/includes/email-verification.php';
require_method('POST');

$input = request_input();
require_csrf(is_string($input['csrf_token'] ?? null) ? $input['csrf_token'] : null);

$tabContext = tab_auth_resolve();
if ($tabContext === null) {
    $tabContext = tab_auth_resolve_pending_session();
}
if ($tabContext === null
    || ($tabContext['auth_state'] ?? '') !== 'PENDING'
    || (int)($tabContext['pending_user_id'] ?? 0) < 1
    || !is_string($tabContext['pending_challenge_hash'] ?? null)) {
    json_response(['ok' => false, 'error' => 'Your verification session expired. Sign in again.'], 401);
}
$pendingUserId = (int)$tabContext['pending_user_id'];
$challengeTokenHash = (string)$tabContext['pending_challenge_hash'];
$authContextToken = is_string($_SERVER['HTTP_X_SMART_AUTH_CONTEXT'] ?? null)
    ? (string)$_SERVER['HTTP_X_SMART_AUTH_CONTEXT'] : '';
$authContextCsrf = is_string($_SERVER['HTTP_X_SMART_CSRF'] ?? null)
    ? (string)$_SERVER['HTTP_X_SMART_CSRF'] : '';
if ($authContextCsrf !== '') {
    if (!preg_match('/\A[a-f0-9]{64}\z/', $authContextCsrf)
        || !hash_equals((string)$tabContext['csrf_hash'], hash('sha256', $authContextCsrf))) {
        json_response(['ok' => false, 'error' => 'Your verification session expired. Sign in again.'], 403);
    }
} elseif (!is_array($_SESSION['pending_student_verification'] ?? null)) {
    json_response(['ok' => false, 'error' => 'Your verification session expired. Sign in again.'], 403);
}
$userId = $pendingUserId;
$loginContextId = (int)$tabContext['context_id'];
$pendingLoginPreferences = $_SESSION['pending_login_preferences'] ?? [];
$pendingLoginPreference = is_array($pendingLoginPreferences)
    ? ($pendingLoginPreferences[(string)$loginContextId] ?? null)
    : null;
$ip = $_SERVER['REMOTE_ADDR'] ?? null;
$ip = is_string($ip) ? $ip : null;
$action = (string)($input['action'] ?? '');

if ($action === 'status') {
    $stmt = $pdo->prepare(
        "SELECT u.email,ev.challenge_type,UNIX_TIMESTAMP(ev.expires_at) AS expires_at,UNIX_TIMESTAMP(ev.created_at) AS created_at
           FROM users u
           JOIN email_verifications ev ON ev.user_id=u.user_id
          WHERE u.user_id=? AND ev.challenge_hash=? 
          AND ev.used_at IS NULL AND ev.revoked_at IS NULL
          ORDER BY ev.verification_id DESC LIMIT 1"
    );
    $stmt->execute([$userId, $challengeTokenHash]);
    $challenge = $stmt->fetch();
    if (!$challenge) {
        json_response(['ok' => false, 'error' => 'This verification context expired. Sign in again.', 'expired' => true], 410);
    }
    json_response([
        'ok' => true,
        'masked_email' => student_verification_mask_email((string)$challenge['email']),
        'expires_at' => (int)$challenge['expires_at'],
        'resend_available_at' => (int)$challenge['created_at'] + 60,
    ]);
}

if ($action === 'resend') {
    try {
        $challengeType = 'EMAIL';
        $typeStmt = $pdo->prepare(
            'SELECT challenge_type FROM email_verifications
              WHERE user_id=? AND challenge_hash=? AND revoked_at IS NULL
              ORDER BY verification_id DESC LIMIT 1'
        );
        $typeStmt->execute([$userId, $challengeTokenHash]);
        $existingType = $typeStmt->fetchColumn();
        if (is_string($existingType) && in_array($existingType, ['EMAIL','LOGIN'], true)) {
            $challengeType = $existingType;
        }
        $challengeToken = bin2hex(random_bytes(32));
        $challenge = issue_student_email_code($pdo, $userId, $challengeToken, $ip, $challengeType);
        $challengeTokenHash = hash('sha256', $challengeToken);
        $pdo->prepare(
            "UPDATE auth_contexts
                SET pending_challenge_hash=?
              WHERE context_id=? AND auth_state='PENDING'"
        )->execute([$challengeTokenHash, $loginContextId]);
        if (is_array($_SESSION['pending_student_verification'] ?? null)
            && (int)($_SESSION['pending_student_verification']['context_id'] ?? 0) === $loginContextId) {
            $_SESSION['pending_student_verification']['challenge_hash'] = $challengeTokenHash;
            $_SESSION['pending_student_verification']['expires_at'] = time() + (15 * 60);
        }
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
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        "SELECT u.user_id,u.status AS account_status,u.email,u.password_changed_at,u.email_verified_at,
                s.student_id,s.student_number,s.first_name,s.last_name,s.status AS student_status,
                s.security_account_status,
                siv.verification_status AS student_id_verification_status
           FROM users u JOIN roles r ON r.role_id = u.role_id
           JOIN students s ON s.user_id = u.user_id
           LEFT JOIN student_id_verifications siv ON siv.student_id=s.student_id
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
        "SELECT verification_id, code_hash, challenge_type, email_address, attempt_count,
                UNIX_TIMESTAMP(expires_at) AS expires_at, used_at, revoked_at
           FROM email_verifications
          WHERE user_id = ? AND challenge_hash = ?
          ORDER BY verification_id DESC LIMIT 1
          FOR UPDATE"
    );
    $stmt->execute([$userId, $challengeTokenHash]);
    $verification = $stmt->fetch();
    if (!$verification) {
        $pdo->commit();
        json_response([
            'ok' => false,
            'error' => 'This code is no longer valid. Request a new code to continue.',
            'expired' => true,
        ], 410);
    }
    if ($verification['used_at'] !== null) {
        $pdo->commit();
        json_response([
            'ok' => false,
            'error' => 'This verification code has already been used. Please request a new code.',
            'used' => true,
        ], 409);
    }
    if ($verification['revoked_at'] !== null) {
        $pdo->commit();
        json_response([
            'ok' => false,
            'error' => 'This code is no longer valid. Request a new code to continue.',
            'expired' => true,
        ], 410);
    }

    $verificationId = (int)$verification['verification_id'];
    if (!in_array((string)$verification['challenge_type'], ['EMAIL','LOGIN'], true)) {
        $pdo->rollBack();
        json_response(['ok' => false,
            'error' => 'This verification code is not valid for this operation.',
            'expired' => false], 409);
    }
    if ($verification['challenge_type'] === 'EMAIL' && !empty($verifiedStudent['email_verified_at'])) {
        $pdo->commit();
        json_response([
            'ok' => true,
            'already_verified' => true,
            'message' => 'Your Gmail address has already been verified successfully.',
            'redirect' => portal_context_url(APP_URL . '/login.php', 'student'),
            'email_verified' => true,
            'auth_portal' => 'student',
            'auth_state' => 'PENDING',
        ]);
    }
    if ($verification['challenge_type'] === 'LOGIN'
        && (empty($verifiedStudent['email_verified_at'])
            || !is_array($pendingLoginPreference)
            || (int)($pendingLoginPreference['user_id'] ?? 0) !== $userId
            || !is_bool($pendingLoginPreference['remember_me'] ?? null)
            || (int)($pendingLoginPreference['created_at'] ?? 0) < time() - 15 * 60)) {
        $pdo->rollBack();
        json_response([
            'ok' => false,
            'error' => 'This sign-in verification session is no longer valid. Sign in again.',
        ], 401);
    }
    if (!is_string($verification['email_address'])
        || !hash_equals(strtolower(trim((string)$verification['email_address'])), strtolower(trim((string)$verifiedStudent['email'])))) {
        $pdo->rollBack();
        json_response(['ok' => false,
            'error' => 'This verification code belongs to a different email address.',
            'expired' => true], 409);
    }
    if ((int)$verification['expires_at'] <= time()) {
        $pdo->prepare('UPDATE email_verifications SET revoked_at = NOW() WHERE verification_id = ?')
            ->execute([$verificationId]);
        $pdo->commit();
        json_response(['ok' => false, 'error' => 'Your verification code has expired. Please request a new code.', 'expired' => true], 410);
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
    $storedCodeHash = rtrim((string)$verification['code_hash']);
    $codeValid = $formatValid && password_verify($code, $storedCodeHash);
    if (!$codeValid && $formatValid && preg_match('/\A[a-f0-9]{64}\z/', $storedCodeHash) === 1) {
        try {
            $legacyKey = student_email_verification_key();
            $codeValid = hash_equals($storedCodeHash, hash_hmac('sha256', $code, $legacyKey));
        } catch (StudentEmailVerificationException $exception) {
            $codeValid = false;
        }
    }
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
                ? 'Too many incorrect attempts. Please wait before trying again or request a new code.'
                : ($verification['challenge_type'] === 'LOGIN'
                    ? 'Incorrect verification code. Please try again.'
                    : 'The verification code you entered is incorrect. Please check your email and try again.'),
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

    if ($verification['challenge_type'] === 'LOGIN') {
        $eligibility = $pdo->prepare(
            "SELECT u.status AS account_status,s.status AS student_status,
                    s.security_account_status,u.email_verified_at,
                    siv.verification_status AS student_id_status
               FROM users u
               JOIN roles r ON r.role_id=u.role_id
               JOIN students s ON s.user_id=u.user_id
               LEFT JOIN student_id_verifications siv ON siv.student_id=s.student_id
              WHERE u.user_id=? AND r.role_name='student'
              FOR UPDATE"
        );
        $eligibility->execute([$userId]);
        $eligible = $eligibility->fetch();
        if (!$eligible || student_portal_access_state([
            'account_status' => $eligible['account_status'],
            'student_status' => $eligible['student_status'],
            'security_account_status' => $eligible['security_account_status'],
            'email_verified_at' => $eligible['email_verified_at'],
            'student_id_verification_status' => $eligible['student_id_status'],
            'required_document_status' => student_required_document_status($pdo, $userId),
        ]) !== 'ELIGIBLE') {
            $pdo->rollBack();
            json_response(['ok' => false,
                'error' => 'Your account no longer meets the requirements for Student Portal access.'], 403);
        }
        student_verification_event($pdo, $userId, $verificationId, 'CODE_VERIFIED', $ip);
        $pdo->prepare('UPDATE users SET last_login_at=NOW() WHERE user_id=?')->execute([$userId]);
        audit('LOGIN', 'user', $userId, null, 'student login verification completed', $userId);
        $activeTtl = !empty($pendingLoginPreference['remember_me']) ? 30 * 86400 : 12 * 3600;
        $activeContextId = $loginContextId;
        $contextUpdate = $pdo->prepare(
            "UPDATE auth_contexts SET auth_state='ACTIVE',pending_user_id=NULL,
                    pending_student_id=NULL,pending_challenge_hash=NULL,
                    expires_at=DATE_ADD(NOW(), INTERVAL ? SECOND),last_used_at=NOW()
              WHERE context_id=? AND auth_state='PENDING'"
        );
        $contextUpdate->execute([$activeTtl, $activeContextId]);
        if ($contextUpdate->rowCount() !== 1) {
            $pdo->rollBack();
            json_response([
                'ok' => false,
                'error' => 'Your sign-in session expired. Please sign in again.',
            ], 401);
        }
        $pdo->commit();

        $rememberMeFailed = false;

        unset($_SESSION['pending_login_preferences'][(string)$loginContextId]);
        if (empty($_SESSION['pending_login_preferences'])) {
            unset($_SESSION['pending_login_preferences']);
        }
        app_session_unbind_pending_student();
        app_session_bind_authenticated_user($userId, 'student', 'student');
        json_response([
            'ok' => true,
            'message' => $rememberMeFailed
                ? 'Your identity has been verified successfully and you are signed in, but this device could not be remembered for 30 days.'
                : 'Your identity has been verified successfully. Welcome to Smart Campus!',
            'redirect' => portal_context_url(APP_URL . '/student/dashboard.php', 'student'),
            'auth_context' => $authContextToken,
            'auth_csrf' => $authContextCsrf,
            'auth_portal' => 'student',
            'auth_state' => 'ACTIVE',
        ]);
    }
    $pdo->prepare(
        'UPDATE users SET email_verified_at = NOW() WHERE user_id = ?'
    )->execute([$userId]);
    $fullyEligible = student_portal_access_state([
        'account_status' => $verifiedStudent['account_status'],
        'student_status' => $verifiedStudent['student_status'],
        'security_account_status' => $verifiedStudent['security_account_status'],
        'email_verified_at' => 'VERIFIED',
        'student_id_verification_status' => $verifiedStudent['student_id_verification_status'],
        'required_document_status' => student_required_document_status($pdo, $userId),
    ]) === 'ELIGIBLE';
    student_verification_event($pdo, $userId, $verificationId, 'CODE_VERIFIED', $ip);
    audit('LOGIN', 'user', $userId, null, 'student email verified', $userId);
    if ($fullyEligible) {
        $contextUpdate = $pdo->prepare(
            "UPDATE auth_contexts SET auth_state='ACTIVE',pending_user_id=NULL,
                    pending_student_id=NULL,pending_challenge_hash=NULL,
                    expires_at=DATE_ADD(NOW(), INTERVAL 12 HOUR),last_used_at=NOW()
              WHERE context_id=? AND auth_state='PENDING'"
        );
        $contextUpdate->execute([$loginContextId]);
        if ($contextUpdate->rowCount() !== 1) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Your verification session expired. Sign in again.'], 401);
        }
        notify($userId, 'EMAIL_VERIFIED', 'Email address and account verified',
            'Your Gmail address and Student ID verification are complete. Your Student Portal is ready.',
            APP_URL . '/student/dashboard.php');
    } else {
        notify($userId, 'EMAIL_VERIFIED', 'Email address verified',
            'Your Gmail address has been successfully verified! Please wait for Campus Security to verify your Student ID before signing in.',
            APP_URL . '/login.php');
        notify_role('security', 'STUDENT_EMAIL_VERIFIED', 'Student email verified',
            $verifiedStudent['first_name'] . ' ' . $verifiedStudent['last_name'] .
            ' (' . $verifiedStudent['student_number'] . ') verified their account email and is awaiting Security review.',
            APP_URL . '/staff/student-id-verification.php');
    }
    $pdo->commit();

    if ($fullyEligible) {
        app_session_unbind_pending_student();
        app_session_bind_authenticated_user($userId, 'student', 'student');
        json_response([
            'ok' => true,
            'message' => 'Your Gmail address and Student ID have been verified. Welcome to Smart Campus!',
            'redirect' => portal_context_url(APP_URL . '/student/dashboard.php', 'student'),
            'email_verified' => true,
            'account_state' => 'ELIGIBLE',
            'auth_context' => $authContextToken,
            'auth_csrf' => $authContextCsrf,
            'auth_portal' => 'student',
            'auth_state' => 'ACTIVE',
        ]);
    }

    $pdo->prepare(
        "UPDATE auth_contexts SET auth_state='REVOKED',revoked_at=NOW(),
                pending_user_id=NULL,pending_student_id=NULL,pending_challenge_hash=NULL
          WHERE context_id=?"
    )->execute([$loginContextId]);
    json_response([
        'ok' => true,
        'message' => 'Your Gmail address has been successfully verified! Your registration is complete. Please wait for Campus Security Staff to verify your Student ID before signing in.',
        'redirect' => portal_context_url(APP_URL . '/login.php?waiting=security', 'student'),
        'email_verified' => true,
        'account_state' => 'EMAIL_VERIFIED_PENDING_SECURITY',
        'auth_portal' => 'public',
        'auth_state' => 'REVOKED',
    ]);
} catch (StudentEmailVerificationException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_response(['ok' => false, 'error' => $exception->getMessage()], $exception->httpStatus);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Student email verification failed for user ID ' . $userId . '.');
    json_response(['ok' => false, 'error' => 'Verification could not be completed. Please try again.'], 500);
}
