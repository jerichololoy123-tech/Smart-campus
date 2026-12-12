<?php
/** POST /api/auth/password.php — change your own password. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../config/mail.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();

$current = (string)($in['current_password'] ?? '');
$new     = (string)($in['new_password'] ?? '');
$confirm = (string)($in['confirm_password'] ?? '');

if ($current === '') json_response(['ok' => false, 'error' => 'Enter your current password.'], 422);
if ($passwordError = password_policy_error($new)) json_response(['ok' => false, 'error' => $passwordError], 422);
if ($new !== $confirm) json_response(['ok' => false, 'error' => 'The two new passwords do not match.'], 422);
if ($new === $current) json_response(['ok' => false, 'error' => 'Choose a password you have not used here before.'], 422);

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT password_hash, email FROM users WHERE user_id = ? AND status = 'ACTIVE' LIMIT 1 FOR UPDATE"
    );
    $stmt->execute([(int)$U['user_id']]);
    $account = $stmt->fetch();
    if (!$account || !password_verify($current, (string)$account['password_hash'])) {
        audit('PASSWORD_CHANGE_FAILED', 'user', (int)$U['user_id']);
        $pdo->commit();
        json_response(['ok' => false, 'error' => 'Your current password is not correct.'], 401);
    }

    $pdo->prepare("UPDATE users SET password_hash = ?, password_changed_at=NOW() WHERE user_id = ? AND status = 'ACTIVE'")
        ->execute([password_hash($new, PASSWORD_DEFAULT), (int)$U['user_id']]);
    revoke_user_remember_tokens((int)$U['user_id']);
    $pdo->prepare(
        'UPDATE password_resets SET used_at = NOW()
          WHERE user_id = ? AND used_at IS NULL'
    )->execute([(int)$U['user_id']]);
    audit('PASSWORD_CHANGED', 'user', (int)$U['user_id']);
    notify((int)$U['user_id'], 'PASSWORD_CHANGED', 'Password changed',
        'Your account password was changed successfully.');
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('auth/password: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => 'The password could not be updated. Try again.'], 500);
}
session_regenerate_id(true);
$freshPasswordChange = $pdo->prepare('SELECT password_changed_at FROM users WHERE user_id=?');
$freshPasswordChange->execute([(int)$U['user_id']]);
$_SESSION['auth_password_changed_at'] = $freshPasswordChange->fetchColumn();
$_SESSION['login_time'] = time();
try {
    send_password_changed_notice((string)$account['email']);
} catch (Throwable $mailException) {
    $detail = str_replace(["\r", "\n"], ' ', $mailException->getMessage());
    error_log('Password change security email could not be sent for user ID '
        . (int)$U['user_id'] . ': ' . $detail);
}

json_response(['ok' => true, 'message' => 'Password updated.']);
