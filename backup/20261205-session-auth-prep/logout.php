<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_method('POST');
require_csrf(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null);
$context = app_portal_context();
$tabContext = tab_auth_resolve();
$user = current_user();
if ($tabContext) tab_auth_revoke();
app_session_unbind_authenticated_user();
if (!$tabContext && tab_auth_resolve_pending_session() !== null) {
    tab_auth_revoke_pending_session();
}
if (!$user && !$tabContext) {
    header('Location: ' . portal_context_url(APP_URL . '/login.php', $context));
    exit;
}
if ($user) audit('LOGOUT', 'user', (int)$user['user_id']);
header('Location: ' . portal_context_url(APP_URL . '/login.php', $context) . '&tab_logout=1');
exit;
