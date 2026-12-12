<?php
/** POST /api/auth/logout.php */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_method('POST');
$in = request_input();
$context = app_portal_context();
$tabUser = tab_auth_resolve();
require_csrf($in['csrf_token'] ?? $in['tab_csrf'] ?? null);
if ($tabUser) {
    audit('LOGOUT','user',(int)$tabUser['user_id']);
    tab_auth_revoke();
    clear_portal_remember_token($context);
} elseif (current_user()) {
    audit('LOGOUT','user',(int)$_SESSION['user_id']);
}
if (!$tabUser && !empty($_SESSION['auth_context_id'])) {
    $contextId = (int)$_SESSION['auth_context_id'];
    $pdo->prepare(
        "UPDATE auth_contexts SET revoked_at=COALESCE(revoked_at,NOW())
          WHERE context_id=? AND revoked_at IS NULL"
    )->execute([$contextId]);
}
if (!$tabUser) app_session_destroy();
json_response([
    'ok' => true,
    'message' => 'Signed out.',
    'redirect' => portal_context_url(APP_URL . '/login.php', $context),
]);
