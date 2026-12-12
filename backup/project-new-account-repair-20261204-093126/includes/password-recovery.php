<?php
if (!defined('SMART_CAMPUS')) { http_response_code(403); exit('Forbidden'); }

function password_recovery_issue_code(
    PDO $pdo,
    string $email,
    string $ipAddress,
    ?array $previousRequest = null
): array {
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO password_reset_requests (ip_address) VALUES (?)')
            ->execute([$ipAddress]);

        $ipLimit = $pdo->prepare(
            'SELECT COUNT(*) FROM password_reset_requests
              WHERE ip_address = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)'
        );
        $ipLimit->execute([$ipAddress]);
        if ((int)$ipLimit->fetchColumn() > 5) {
            $pdo->commit();
            return ['status' => 'limited'];
        }

        if (isset($previousRequest['reset_id'], $previousRequest['user_id'])) {
            $accountQuery = $pdo->prepare(
                'SELECT u.user_id, u.email, role.role_name,
                        UNIX_TIMESTAMP(COALESCE(pr.resend_after,
                          DATE_ADD(pr.created_at, INTERVAL 60 SECOND))) AS resend_at
                   FROM password_resets pr
                   JOIN users u ON u.user_id = pr.user_id
                   JOIN roles role ON role.role_id = u.role_id
                  WHERE pr.reset_id = ? AND pr.user_id = ?
                    AND pr.used_at IS NULL
                    AND u.status = \'ACTIVE\'
                    AND role.role_name IN (\'student\', \'admin\', \'staff\', \'staff\')
                    AND (role.role_name <> \'student\' OR u.email_verified_at IS NOT NULL)
                  LIMIT 1 FOR UPDATE'
            );
            $accountQuery->execute([
                (int)$previousRequest['reset_id'],
                (int)$previousRequest['user_id'],
            ]);
            $account = $accountQuery->fetch();
            if (!$account || !in_array(
                normalize_role_name((string)$account['role_name']),
                ['student', 'admin', 'staff', 'staff'],
                true
            ) || normalize_role_name((string)$account['role_name'])
                !== ($previousRequest['role'] ?? null)) {
                $pdo->commit();
                return ['status' => 'unavailable'];
            }
            if ((int)$account['resend_at'] > time()) {
                $pdo->commit();
                return ['status' => 'limited'];
            }
        } else {
            $accountQuery = $pdo->prepare(
                'SELECT u.user_id, u.email, role.role_name
                   FROM users u
                   JOIN roles role ON role.role_id = u.role_id
                  WHERE LOWER(u.email) = ? AND u.status = \'ACTIVE\'
                     AND role.role_name IN (\'student\', \'admin\', \'staff\', \'staff\')
                     AND (role.role_name <> \'student\' OR u.email_verified_at IS NOT NULL)
                  LIMIT 1 FOR UPDATE'
            );
            $accountQuery->execute([strtolower($email)]);
            $account = $accountQuery->fetch();
        }

        if (!$account) {
            $pdo->commit();
            return ['status' => 'unavailable'];
        }

        $accountLimit = $pdo->prepare(
            'SELECT COUNT(*) FROM password_resets
              WHERE user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)'
        );
        $accountLimit->execute([(int)$account['user_id']]);
        if ((int)$accountLimit->fetchColumn() >= 3) {
            $pdo->commit();
            return ['status' => 'limited'];
        }

        $pdo->prepare(
            'UPDATE password_resets SET used_at = NOW()
              WHERE user_id = ? AND used_at IS NULL'
        )->execute([(int)$account['user_id']]);

        $code = password_recovery_code();
        $insert = $pdo->prepare(
            'INSERT INTO password_resets
               (user_id, token_hash, expires_at, attempt_count, verified_at, resend_after, ip_address)
             VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE), 0, NULL,
                     DATE_ADD(NOW(), INTERVAL 60 SECOND), ?)'
        );
        $insert->execute([
            (int)$account['user_id'],
            password_hash($code, PASSWORD_DEFAULT),
            $ipAddress,
        ]);
        $resetId = (int)$pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }

    try {
        send_password_recovery_code((string)$account['email'], $code);
    } catch (Throwable $exception) {
        $detail = str_replace(["\r", "\n"], ' ', $exception->getMessage());
        error_log('Password recovery email delivery failed for reset ID ' . $resetId . ': ' . $detail);
        try {
            $pdo->prepare(
                'UPDATE password_resets SET used_at = NOW()
                  WHERE reset_id = ? AND used_at IS NULL'
            )->execute([$resetId]);
        } catch (Throwable $databaseException) {
            error_log('Failed password recovery code could not be invalidated.');
        }
        return ['status' => 'mail_failed'];
    }

    return [
        'status' => 'sent',
        'reset_id' => $resetId,
        'user_id' => (int)$account['user_id'],
        'email' => (string)$account['email'],
        'role' => normalize_role_name((string)$account['role_name']),
        'expires_at' => time() + 600,
        'resend_at' => time() + 60,
    ];
}

function password_recovery_record(PDO $pdo, array $recovery, bool $requireVerified = false): ?array {
    if (empty($recovery['reset_id']) || empty($recovery['user_id'])
        || !in_array($recovery['role'] ?? null, ['student', 'admin', 'staff', 'staff'], true)) {
        return null;
    }

    $verifiedClause = $requireVerified ? 'AND pr.verified_at IS NOT NULL' : '';
    $stmt = $pdo->prepare(
        "SELECT pr.reset_id, pr.user_id, pr.token_hash, pr.attempt_count, pr.verified_at,
                UNIX_TIMESTAMP(pr.expires_at) AS expires_at,
                UNIX_TIMESTAMP(COALESCE(pr.resend_after,
                  DATE_ADD(pr.created_at, INTERVAL 60 SECOND))) AS resend_at,
                u.email, role.role_name
           FROM password_resets pr
           JOIN users u ON u.user_id = pr.user_id
           JOIN roles role ON role.role_id = u.role_id
          WHERE pr.reset_id = ? AND pr.user_id = ?
            AND pr.used_at IS NULL AND pr.expires_at > NOW()
            AND u.status = 'ACTIVE' AND role.role_name = ?
              AND (role.role_name <> \'student\' OR u.email_verified_at IS NOT NULL)
            $verifiedClause
          LIMIT 1"
    );
    $stmt->execute([
        (int)$recovery['reset_id'],
        (int)$recovery['user_id'],
        $recovery['role'],
    ]);
    return $stmt->fetch() ?: null;
}

function password_recovery_mask_email(string $email): string {
    $parts = explode('@', $email, 2);
    if (count($parts) !== 2) return 'your registered email';
    $local = $parts[0];
    $visible = substr($local, 0, 1);
    return $visible . str_repeat('*', max(2, min(8, strlen($local) - 1))) . '@' . $parts[1];
}

$loginUrl = portal_context_url(APP_URL . '/login.php', app_portal_context());
$success = !empty($_SESSION['password_recovery_success']);
unset($_SESSION['password_recovery_success']);
$recovery = $_SESSION['password_recovery'] ?? null;
$state = $success ? 'success' : (
    is_array($recovery) && in_array($recovery['step'] ?? null, ['code', 'password'], true)
        ? $recovery['step']
        : 'email'
);
$error = null;
$message = null;
$codeExpiresAt = 0;
$resendAt = 0;

if ($state === 'password') {
    try {
        if (!is_array($recovery) || !password_recovery_record($pdo, $recovery, true)) {
            unset($_SESSION['password_recovery']);
            $recovery = null;
            $state = 'email';
            $error = 'Your verification expired. Request a new code to continue.';
        }
    } catch (Throwable $exception) {
        error_log('Password recovery request could not be validated.');
        $error = 'We could not verify your recovery session. Try again later.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$success) {
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session token expired. Reload the page and try again.';
    } elseif ($action === 'send_code' || $action === 'resend_code') {
        $email = $action === 'send_code'
            ? strtolower(trim((string)($_POST['email'] ?? '')))
            : (string)($recovery['email'] ?? '');
        $previousRequest = $action === 'resend_code' && is_array($recovery)
            ? $recovery
            : null;

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address.';
        } elseif (!smtp_ready()) {
            $error = 'Password recovery email is unavailable. Please try again later.';
        } else {
            $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';
            if (!is_string($ipAddress) || filter_var($ipAddress, FILTER_VALIDATE_IP) === false) {
                $error = 'The recovery request could not be completed. Please try again later.';
            } else {
                try {
                    $issued = password_recovery_issue_code(
                        $pdo,
                        $email,
                        $ipAddress,
                        $previousRequest
                    );
                    if ($issued['status'] === 'mail_failed') {
                        $error = 'We could not send the verification email. Please try again later.';
                        $state = 'email';
                        unset($_SESSION['password_recovery']);
                        $recovery = null;
                    } else {
                        $recovery = [
                            'step' => 'code',
                            'email' => $issued['email'] ?? $email,
                            'role' => $issued['role'] ?? null,
                            'reset_id' => $issued['reset_id'] ?? null,
                            'user_id' => $issued['user_id'] ?? null,
                            'attempts' => 0,
                            'expires_at' => $issued['expires_at'] ?? time() + 600,
                            'resend_at' => $issued['resend_at'] ?? time() + 60,
                        ];
                        if ($action === 'resend_code' && $issued['status'] === 'limited'
                            && is_array($previousRequest) && !empty($previousRequest['reset_id'])) {
                            $recovery = $previousRequest;
                            $error = 'Please wait before requesting another verification code.';
                        } else {
                            $_SESSION['password_recovery'] = $recovery;
                        }
                        $state = 'code';
                        if ($action === 'resend_code' && $issued['status'] === 'limited'
                            && is_array($previousRequest) && !empty($previousRequest['reset_id'])) {
                            $message = null;
                        } else {
                            $message = 'If an eligible account matches this email, a verification code will arrive shortly.';
                        }
                        if ($action === 'resend_code' && $issued['status'] === 'sent') {
                            $message = 'If an eligible account matches this email, a new verification code will arrive shortly.';
                        }
                    }
                } catch (Throwable $exception) {
                    $detail = str_replace(["\r", "\n"], ' ', $exception->getMessage());
                    error_log('Password recovery code could not be issued: ' . $detail);
                    $error = 'The recovery request could not be completed. Please try again later.';
                }
            }
        }
    } elseif ($action === 'verify_code') {
        if (!is_array($recovery) || $state !== 'code') {
            $error = 'Start a new recovery request.';
        } else {
            $digits = $_POST['otp'] ?? [];
            $code = '';
            if (is_array($digits)) {
                foreach ($digits as $digit) {
                    if (!is_string($digit)) {
                        $code = '';
                        break;
                    }
                    $code .= $digit;
                }
            }
            if (!preg_match('/^\d{6}$/D', $code)) {
                $error = 'Enter all 6 digits of your verification code.';
            } elseif (empty($recovery['reset_id']) || empty($recovery['user_id'])) {
                $recovery['attempts'] = (int)($recovery['attempts'] ?? 0) + 1;
                $_SESSION['password_recovery'] = $recovery;
                $error = 'That verification code is incorrect or expired. Check it and try again.';
            } else {
                try {
                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare(
                        'SELECT pr.token_hash, pr.attempt_count, pr.verified_at, pr.used_at,
                                            UNIX_TIMESTAMP(pr.expires_at) AS expires_at,
                                            u.status, role.role_name
                           FROM password_resets pr
                           JOIN users u ON u.user_id = pr.user_id
                           JOIN roles role ON role.role_id = u.role_id
                          WHERE pr.reset_id = ? AND pr.user_id = ?
                            AND (role.role_name <> \'student\' OR u.email_verified_at IS NOT NULL)
                          LIMIT 1 FOR UPDATE'
                    );
                    $stmt->execute([
                        (int)$recovery['reset_id'],
                        (int)$recovery['user_id'],
                    ]);
                    $record = $stmt->fetch();
                    if (!$record || $record['status'] !== 'ACTIVE'
                        || normalize_role_name((string)$record['role_name']) !== ($recovery['role'] ?? null)
                        || $record['used_at'] !== null
                        || (int)$record['expires_at'] <= time()) {
                        $pdo->rollBack();
                        $error = 'That verification code is invalid or expired. Request a new code to continue.';
                    } elseif ((int)$record['attempt_count'] >= 5) {
                        $pdo->rollBack();
                        $error = 'Too many attempts. Request a new code to continue.';
                    } elseif (!password_verify($code, (string)$record['token_hash'])) {
                        $attempts = (int)$record['attempt_count'] + 1;
                        $pdo->prepare(
                            'UPDATE password_resets
                                SET attempt_count = ?, used_at = IF(? >= 5, NOW(), used_at)
                              WHERE reset_id = ? AND used_at IS NULL'
                        )->execute([$attempts, $attempts, (int)$recovery['reset_id']]);
                        $pdo->commit();
                        $error = $attempts >= 5
                            ? 'Too many attempts. Request a new code to continue.'
                            : 'That verification code is incorrect. Check it and try again.';
                    } else {
                        $pdo->prepare(
                            'UPDATE password_resets SET verified_at = NOW() WHERE reset_id = ?'
                        )->execute([(int)$recovery['reset_id']]);
                        $pdo->commit();
                        $recovery['step'] = 'password';
                        $recovery['verified_at'] = time();
                        unset($recovery['attempts']);
                        $_SESSION['password_recovery'] = $recovery;
                        $state = 'password';
                        $message = 'Email verified. You can now choose a new password.';
                    }
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    $detail = str_replace(["\r", "\n"], ' ', $exception->getMessage());
                    error_log('Password recovery code verification failed: ' . $detail);
                    $error = 'The verification request could not be completed. Please try again.';
                }
            }
        }
    } elseif ($action === 'change_email') {
        if (is_array($recovery) && !empty($recovery['reset_id'])) {
            $pdo->prepare(
                'UPDATE password_resets SET used_at = NOW()
                  WHERE reset_id = ? AND user_id = ? AND used_at IS NULL'
            )->execute([(int)$recovery['reset_id'], (int)$recovery['user_id']]);
        }
        unset($_SESSION['password_recovery']);
        $recovery = null;
        $state = 'email';
    } elseif ($action === 'reset_password') {
        if (!is_array($recovery) || $state !== 'password') {
            $error = 'Verify your email again before changing the password.';
        } else {
            $password = (string)($_POST['password'] ?? '');
            $confirm = (string)($_POST['password_confirm'] ?? '');
            if ($passwordError = password_policy_error($password)) {
                $error = $passwordError;
            } elseif ($password !== $confirm) {
                $error = 'The passwords do not match.';
            } else {
                try {
                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare(
                        'SELECT pr.user_id, pr.verified_at, u.status, u.email, role.role_name
                           FROM password_resets pr
                           JOIN users u ON u.user_id = pr.user_id
                           JOIN roles role ON role.role_id = u.role_id
                          WHERE pr.reset_id = ? AND pr.user_id = ?
                            AND pr.used_at IS NULL AND pr.expires_at > NOW()
                            AND pr.verified_at IS NOT NULL
                            AND u.status = \'ACTIVE\' AND role.role_name = ?
                            AND (role.role_name <> \'student\' OR u.email_verified_at IS NOT NULL)
                          LIMIT 1 FOR UPDATE'
                    );
                    $stmt->execute([
                        (int)$recovery['reset_id'],
                        (int)$recovery['user_id'],
                        $recovery['role'],
                    ]);
                    $verified = $stmt->fetch();
                    if (!$verified) {
                        throw new DomainException('The verified recovery request expired.');
                    }

                    $userId = (int)$verified['user_id'];
                    $pdo->prepare('UPDATE users SET password_hash = ?, password_changed_at=NOW() WHERE user_id = ? AND status = \'ACTIVE\'')
                        ->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
                    revoke_user_remember_tokens($userId);
                    $pdo->prepare(
                        'UPDATE password_resets SET used_at = NOW()
                          WHERE user_id = ? AND used_at IS NULL'
                    )->execute([$userId]);
                    audit('PASSWORD_RESET', 'user', $userId, null, null, $userId);
                    notify($userId, 'PASSWORD_CHANGED', 'Password changed',
                        'Your Smart Campus account password was changed successfully.');
                    $pdo->commit();

                    try {
                        send_password_changed_notice((string)$verified['email']);
                    } catch (Throwable $mailException) {
                        $detail = str_replace(["\r", "\n"], ' ', $mailException->getMessage());
                        error_log('Password reset security email could not be sent for user ID '
                            . $userId . ': ' . $detail);
                    }
                    unset($_SESSION['password_recovery']);
                    $_SESSION['password_recovery_success'] = true;
                    header('Location: ' . portal_context_url(APP_URL . '/forgot-password.php', app_portal_context()));
                    exit;
                } catch (DomainException $exception) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    unset($_SESSION['password_recovery']);
                    $recovery = null;
                    $state = 'email';
                    $error = 'Your verification expired. Request a new code to continue.';
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    $detail = str_replace(["\r", "\n"], ' ', $exception->getMessage());
                    error_log('Password recovery update failed: ' . $detail);
                    $error = 'The password could not be updated. Please try again.';
                }
            }
        }
    }
}

if ($state === 'code' && is_array($recovery)) {
    if (!empty($recovery['reset_id']) && !empty($recovery['user_id'])) {
        try {
            $activeRecord = password_recovery_record($pdo, $recovery);
            if ($activeRecord) {
                $codeExpiresAt = (int)$activeRecord['expires_at'];
                $resendAt = (int)$activeRecord['resend_at'];
            } else {
                $resendAt = (int)($recovery['resend_at'] ?? 0);
                $codeExpiresAt = (int)($recovery['expires_at'] ?? 0);
            }
        } catch (Throwable $exception) {
            error_log('Password recovery status could not be loaded.');
            $error = $error ?? 'Recovery status is temporarily unavailable. Please refresh the page.';
        }
    } else {
        $codeExpiresAt = (int)($recovery['expires_at'] ?? 0);
        $resendAt = (int)($recovery['resend_at'] ?? 0);
    }
}
