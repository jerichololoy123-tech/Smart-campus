<?php
/** GET /api/auth/me.php — the signed-in user, from the session only. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$u = current_user();
json_response(['ok' => true, 'user' => [
    'user_id'        => (int)$u['user_id'],
    'name'           => display_name($u),
    'email'          => $u['email'],
    'role'           => $u['role_name'],
    'student_number' => $u['student_number'],
    'student_id_verified' => $u['role_name'] === 'student'
        && ($u['student_id_verification_status'] ?? '') === 'VERIFIED',
    'student_id_verification_status' => $u['role_name'] === 'student'
        ? ($u['student_id_verification_status'] ?? 'PENDING') : null,
    'student_id_verification_method' => $u['role_name'] === 'student'
        ? ($u['student_id_verification_method'] ?? null) : null,
    'student_id_rejection_reason' => $u['role_name'] === 'student'
        ? ($u['student_id_rejection_reason'] ?? null) : null,
    'student_account_verification_status' => $u['role_name'] === 'student'
        ? student_portal_access_state($u) : null,
    'program'        => $u['program'],
    'year_level'     => $u['year_level'],
    'unread'         => unread_notification_count((int)$u['user_id'], (string)$u['role_name']),
]]);
