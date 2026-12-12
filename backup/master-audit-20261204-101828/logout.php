<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_method('POST');
require_csrf(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null);
if (current_user()) {
    audit('LOGOUT', 'user', (int)$_SESSION['user_id']);
}
if (!empty($_SESSION['auth_context_id'])) {
    $pdo->prepare(
        "UPDATE auth_contexts SET revoked_at=COALESCE(revoked_at,NOW())
          WHERE context_id=? AND revoked_at IS NULL"
    )->execute([(int)$_SESSION['auth_context_id']]);
}
$context = app_portal_context();
app_session_destroy();
header('Location: ' . portal_context_url(APP_URL . '/login.php', $context));
exit;
