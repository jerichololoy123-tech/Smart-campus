<?php
/** GET /api/auth/context.php — resolve the current browser-tab authentication context. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_method('GET');

$tab = tab_auth_resolve();
$user = current_user();
if (!$tab || !$user || ($tab['auth_state'] ?? 'ACTIVE') !== 'ACTIVE') {
    json_response([
        'ok' => false,
        'error' => 'This tab authentication context expired or was revoked.',
        'error_code' => 'TAB_CONTEXT_INVALID',
    ], 401);
}

json_response([
    'ok' => true,
    'context' => [
        'user_id' => (int)$user['user_id'],
        'role' => $user['role_name'],
        'portal' => $tab['portal'],
        'expires_at' => $tab['expires_at'],
    ],
]);
