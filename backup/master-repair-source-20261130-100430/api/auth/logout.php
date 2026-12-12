<?php
/** POST /api/auth/logout.php */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_method('POST');
$in = request_input();
require_csrf($in['csrf_token'] ?? null);
if (current_user()) audit('LOGOUT', 'user', (int)$_SESSION['user_id']);
$context = app_portal_context();
app_session_destroy();
json_response([
    'ok' => true,
    'message' => 'Signed out.',
    'redirect' => portal_context_url(APP_URL . '/login.php', $context),
]);
