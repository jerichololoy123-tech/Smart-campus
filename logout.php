<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_method('POST');
require_csrf(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null);
$context = app_portal_context();
$tabContext = tab_auth_resolve();
$pendingContext = tab_auth_resolve_pending_session();
$user = current_user();
if ($user) {
    tab_auth_revoke_user((int)$user['user_id']);
    audit('LOGOUT', 'user', (int)$user['user_id']);
} elseif ($tabContext) {
    tab_auth_revoke_user((int)$tabContext['user_id']);
}
if ($pendingContext) {
    tab_auth_revoke_pending_session();
}
app_session_destroy();
if (!$user && !$tabContext) {
    header('Location: ' . portal_context_url(APP_URL . '/login.php', $context));
    exit;
}
header('Location: ' . portal_context_url(APP_URL . '/login.php', $context) . '&tab_logout=1');
exit;
