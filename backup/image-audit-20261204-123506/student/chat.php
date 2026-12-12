<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../middleware/role.php';
$U = current_user();
if (($U['student_status'] ?? null) !== 'ENROLLED' || (int)($U['student_id'] ?? 0) < 1) {
    http_response_code(403);
    exit('Student messaging is available to currently enrolled students only.');
}
if (!user_has_permission('messages.use')) {
    http_response_code(403);
    require __DIR__ . '/../includes/denied.php';
    exit;
}
$PAGE_TITLE = 'Messages';
$MESSAGE_CHANNEL = 'student';
$MESSAGE_TITLE = 'Messages';
$MESSAGE_DESCRIPTION = 'Message eligible students or contact a campus office. Official claims and handovers stay in their designated workflows.';
$MESSAGE_CAN_START = true;
$readId = static function (string $key): int|false {
    $value = $_GET[$key] ?? 0;
    return is_scalar($value) ? filter_var((string)$value, FILTER_VALIDATE_INT) : false;
};
$MESSAGE_CONVERSATION_ID = $readId('conversation');
$MESSAGE_FOUND_REPORT_ID = $readId('found');
$MESSAGE_MATCH_ID = $readId('match');
$MESSAGE_LOST_REPORT_ID = $readId('lost');
$MESSAGE_RECIPIENT_USER_ID = $readId('recipient');
$channel = is_string($_GET['channel'] ?? null) ? $_GET['channel'] : '';
$MESSAGE_START_TYPE = match ($channel) {
    'staff' => 'OFFICE_A',
    'security' => 'OFFICE_B',
    'admin_support' => 'ADMIN_SUPPORT',
    default => '',
};
$MESSAGE_CASE_TYPE = is_string($_GET['case_type'] ?? null) ? strtoupper($_GET['case_type']) : '';
$MESSAGE_CASE_ID = $readId('case_id');
if ($MESSAGE_CONVERSATION_ID === false || $MESSAGE_CONVERSATION_ID < 0
    || $MESSAGE_FOUND_REPORT_ID === false || $MESSAGE_FOUND_REPORT_ID < 0
|| $MESSAGE_MATCH_ID === false || $MESSAGE_MATCH_ID < 0
    || $MESSAGE_LOST_REPORT_ID === false || $MESSAGE_LOST_REPORT_ID < 0
    || ($MESSAGE_FOUND_REPORT_ID > 0 && $MESSAGE_LOST_REPORT_ID > 0)
|| ($MESSAGE_MATCH_ID > 0 && $MESSAGE_FOUND_REPORT_ID < 1)
    || $MESSAGE_RECIPIENT_USER_ID === false || $MESSAGE_RECIPIENT_USER_ID < 0
    || $MESSAGE_CASE_ID === false || $MESSAGE_CASE_ID < 0) {
    http_response_code(400);
    exit('Invalid conversation link.');
}
$MESSAGE_DRAFT = $MESSAGE_LOST_REPORT_ID > 0
    ? 'Hello! I may have found something similar to your lost item. Could you share a detail to help verify it?'
    : '';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/messaging-workspace.php';
require __DIR__ . '/../includes/footer.php';
