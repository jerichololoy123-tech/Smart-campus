<?php
/**
 * Role gate. Usage:
 *   $ALLOWED_ROLES = ['staff','admin'];
 *   require_once __DIR__ . '/../middleware/auth.php';
 *   require_once __DIR__ . '/../middleware/role.php';
 */
if (!defined('SMART_CAMPUS')) { http_response_code(403); exit('Forbidden'); }

$ALLOWED_ROLES = $ALLOWED_ROLES ?? [];
$__user  = current_user();
$__isApi = str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/');

if ($ALLOWED_ROLES && !in_array($__user['role_name'], $ALLOWED_ROLES, true)) {
    audit('ACCESS_DENIED', 'page', null, null, $_SERVER['SCRIPT_NAME'] ?? '');
    if ($__isApi) {
        json_response(['ok' => false, 'error' => 'You do not have permission to do that.'], 403);
    }
    http_response_code(403);
    require APP_ROOT . '/includes/denied.php';
    exit;
}
