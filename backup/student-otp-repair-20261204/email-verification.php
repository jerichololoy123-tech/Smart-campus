<?php
declare(strict_types=1);

if (!defined('SMART_CAMPUS')) { http_response_code(403); exit('Forbidden'); }

require_once APP_ROOT . '/config/mail.php';

final class StudentEmailVerificationException extends RuntimeException {
    public int $httpStatus;
    public int $retryAfterSeconds;

    public function __construct(string $message, int $httpStatus = 400, int $retryAfterSeconds = 0) {
        parent::__construct($message);
        $this->httpStatus = $httpStatus;
        $this->retryAfterSeconds = $retryAfterSeconds;
    }
}

function student_email_verification_key(): string {
    $key = getenv('EMAIL_VERIFICATION_KEY') ?: '';
    if (strlen($key) < 32) {
        throw new StudentEmailVerificationException(
            'Student email verification is not configured. Contact the administrator.',
            503
        );
    }
    return $key;
}

function student_verification_mask_email(string $email): string {
    $parts = explode('@', $email, 2);
    if (count($parts) !== 2) return 'your registered email address';
    $local = $parts[0];
    $maskedLocal = $local === '' ? '***' : mb_substr($local, 0, 1) . '***';
    return $maskedLocal . '@' . $parts[1];
}

function student_verification_event(
    PDO $pdo,
    int $userId,
    ?int $verificationId,
    string $eventType,
    ?string $ip
): void {
    $stmt = $pdo->prepare(
        'INSERT INTO email_verification_events (user_id, verification_id, event_type, ip_address)
         VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$userId, $verificationId, $eventType, $ip]);
}

function issue_student_email_code(PDO $pdo, int $userId, string $challengeToken, ?string $ip, string $challengeType = 'EMAIL'): array {
    if (!preg_match('/\A[0-9a-f]{64}\z/', $challengeToken)) {
        throw new StudentEmailVerificationException('Your sign-in session expired. Sign in again.', 401);
    }
    if (!smtp_ready()) {
        throw new StudentEmailVerificationException(
            'Email delivery is unavailable because the SMTP service is not configured. Contact the system administrator.',
            503,
            60
        );
    }
    $sessionHash = hash('sha256', session_id());
    $challengeHash = hash('sha256', $challengeToken);
    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $codeHash = password_hash($code, PASSWORD_BCRYPT);

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "SELECT u.email
               FROM users u JOIN roles r ON r.role_id = u.role_id
              WHERE u.user_id = ? AND u.status = 'ACTIVE' AND r.role_name = 'student'
              FOR UPDATE"
        );
        $stmt->execute([$userId]);
        $email = $stmt->fetchColumn();
        if (!is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $pdo->rollBack();
            throw new StudentEmailVerificationException(
                'The account does not have a valid registered email address. Contact the administrator.',
                422
            );
        }

        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM email_verification_events
              WHERE user_id = ? AND event_type = 'CODE_REQUESTED'
                AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)"
        );
        $stmt->execute([$userId]);
        $accountRequests = (int)$stmt->fetchColumn();
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM email_verification_events
              WHERE ip_address = ? AND event_type = 'CODE_REQUESTED'
                AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)"
        );
        $stmt->execute([$ip]);
        $ipRequests = (int)$stmt->fetchColumn();
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM email_verification_events
              WHERE user_id = ? AND event_type = 'CODE_REQUESTED'
                AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND)"
        );
        $stmt->execute([$userId]);
        $cooldown = (int)$stmt->fetchColumn() > 0;

        if ($accountRequests >= 5 || $ipRequests >= 20) {
            student_verification_event($pdo, $userId, null, 'RATE_LIMITED', $ip);
            $pdo->commit();
            throw new StudentEmailVerificationException(
                'Too many code requests. Please try again in 15 minutes.',
                429,
                900
            );
        }
        if ($cooldown) {
            student_verification_event($pdo, $userId, null, 'RATE_LIMITED', $ip);
            $pdo->commit();
            throw new StudentEmailVerificationException(
                'Please wait at least 60 seconds before requesting another code.',
                429,
                60
            );
        }

        student_verification_event($pdo, $userId, null, 'CODE_REQUESTED', $ip);
        $stmt = $pdo->prepare(
            'INSERT INTO email_verifications
                (user_id, code_hash, challenge_hash, challenge_type, email_address, session_hash, ip_address, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 5 MINUTE))'
        );
        $stmt->execute([$userId, $codeHash, $challengeHash, $challengeType, $email, $sessionHash, $ip]);
        $verificationId = (int)$pdo->lastInsertId();

        try {
            if ($challengeType === 'LOGIN') {
                send_login_authentication_code($email, $code);
            } else {
                send_authentication_code($email, $code);
            }
        } catch (Throwable $exception) {
            $pdo->prepare('UPDATE email_verifications SET revoked_at = NOW() WHERE verification_id = ?')
                ->execute([$verificationId]);
            student_verification_event($pdo, $userId, $verificationId, 'SEND_FAILED', $ip);
            $pdo->commit();
            $technical = trim($exception->getMessage());
            error_log('Student verification email delivery failed for user ID ' . $userId
                . '; exception=' . get_class($exception)
                . '; detail=' . preg_replace('/[\r\n]+/', ' ', $technical));
            $lower = strtolower($technical);
            $message = 'The verification email could not be delivered. Please try again later.';
            if (str_contains($lower, 'authentication') || str_contains($lower, 'username')
                || str_contains($lower, 'password') || str_contains($lower, '535')) {
                $message = 'The email service could not authenticate. Please contact the system administrator.';
            } elseif (str_contains($lower, 'timed out') || str_contains($lower, 'timeout')
                || str_contains($lower, 'connection')) {
                $message = 'We could not connect to the email service. Please try again later.';
            } elseif (str_contains($lower, 'tls') || str_contains($lower, 'ssl')
                || str_contains($lower, 'certificate')) {
                $message = 'The email service connection is unavailable because of a secure-connection configuration problem.';
            }
            throw new StudentEmailVerificationException(
                $message,
                503,
                60
            );
        }

        $pdo->prepare(
            'UPDATE email_verifications SET revoked_at=NOW()
              WHERE user_id=? AND challenge_type=? AND verification_id<>?
                AND used_at IS NULL AND revoked_at IS NULL'
        )->execute([$userId, $challengeType, $verificationId]);

        student_verification_event($pdo, $userId, $verificationId, 'CODE_SENT', $ip);
        $stmt = $pdo->prepare(
            'SELECT UNIX_TIMESTAMP(expires_at) AS expires_at FROM email_verifications WHERE verification_id = ?'
        );
        $stmt->execute([$verificationId]);
        $expiresAt = (int)$stmt->fetchColumn();
        $pdo->commit();
        return [
            'masked_email' => student_verification_mask_email($email),
            'expires_at' => $expiresAt,
            'resend_available_at' => time() + 60,
        ];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}
