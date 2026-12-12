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

    if ($__user['role_name'] === 'student') {
        $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        $statusPage = str_ends_with($scriptName, '/student-status.php');
        $accountState = student_portal_access_state($__user);
        if (!$statusPage && $accountState !== 'ELIGIBLE') {
            audit('STUDENT_PORTAL_ACCESS_BLOCKED', 'student',
                (int)($__user['student_id'] ?? 0), null, $accountState);
            if ($__isApi) {
                json_response([
                    'ok' => false,
                    'error' => 'This Student Portal feature is unavailable until your account verification is approved.',
                    'error_code' => 'STUDENT_VERIFICATION_REQUIRED',
                    'account_state' => $accountState,
                ], 403);
            }
            header('Location: ' . APP_URL . '/student-status.php');
            exit;
        }
    }
    http_response_code(403);
    require APP_ROOT . '/includes/denied.php';
    exit;
}
