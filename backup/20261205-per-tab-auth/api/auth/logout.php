<?php
/** POST /api/auth/logout.php */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_method('POST');
$in = request_input();
$context = app_portal_context();
$tabUser = tab_auth_resolve();
require_csrf($in['csrf_token'] ?? $in['tab_csrf'] ?? null);
if (!$tabUser) {
    app_authenticated_session_clear();
    json_response(['ok' => false, 'error' => 'This tab is not signed in.', 'error_code' => 'TAB_CONTEXT_INVALID'], 401);
}
$user = current_user();
if (($tabUser['auth_state'] ?? '') === 'ACTIVE' && !$user) {
    json_response(['ok' => false, 'error' => 'This tab session has expired. Sign in again.', 'error_code' => 'TAB_CONTEXT_INVALID'], 401);
}
if (!tab_auth_revoke()) {
    json_response(['ok' => false, 'error' => 'This tab session has expired. Sign in again.', 'error_code' => 'TAB_CONTEXT_INVALID'], 401);
}
if ($user) audit('LOGOUT','user',(int)$user['user_id']);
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
json_response([
    'ok' => true,
    'message' => 'Signed out.',
    'redirect' => portal_context_url(APP_URL . '/login.php', $context),
]);
