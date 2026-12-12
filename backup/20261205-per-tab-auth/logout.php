<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_method('POST');
require_csrf(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null);
$context = app_portal_context();
$tabContext = tab_auth_resolve();
$user = current_user();
if (!$tabContext || !tab_auth_revoke()) {
    app_authenticated_session_clear();
    header('Location: ' . portal_context_url(APP_URL . '/login.php', $context));
    exit;
}
if ($user) audit('LOGOUT', 'user', (int)$user['user_id']);
app_authenticated_session_clear();
$_SESSION = [];
if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', [
        'expires' => time() - 3600,
        'path' => defined('APP_URL') && APP_URL !== '' ? APP_URL : '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => APP_ENV === 'production',
    ]);
}
header('Location: ' . portal_context_url(APP_URL . '/login.php', $context) . '&tab_logout=1');
exit;
