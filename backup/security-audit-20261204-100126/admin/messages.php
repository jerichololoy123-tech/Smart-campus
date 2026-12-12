<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../middleware/role.php';
if (!user_has_permission('messages.manage')) {
    http_response_code(403);
    require __DIR__ . '/../includes/denied.php';
    exit;
}
$U = current_user();
$PAGE_TITLE = 'Admin support inbox';
$MESSAGE_CHANNEL = 'admin';
$MESSAGE_TITLE = 'Admin Support Inbox';
$MESSAGE_DESCRIPTION = 'Manage support conversations only. Private student-to-student messages are not visible here.';
$MESSAGE_CAN_START = true;
$MESSAGE_CONVERSATION_ID = filter_var($_GET['conversation'] ?? 0, FILTER_VALIDATE_INT);
$MESSAGE_FOUND_REPORT_ID = 0;
$MESSAGE_LOST_REPORT_ID = 0;
$MESSAGE_RECIPIENT_USER_ID = 0;
$MESSAGE_CASE_TYPE = is_string($_GET['case_type'] ?? null) ? strtoupper($_GET['case_type']) : '';
$MESSAGE_CASE_ID = filter_var($_GET['case_id'] ?? 0, FILTER_VALIDATE_INT);
$MESSAGE_START_TYPE = in_array($MESSAGE_CASE_TYPE, ['LOST_REPORT', 'FOUND_REPORT', 'CLAIM'], true)
    && $MESSAGE_CASE_ID > 0 ? 'OFFICE_A' : '';
if ($MESSAGE_CONVERSATION_ID === false || $MESSAGE_CONVERSATION_ID < 0
    || $MESSAGE_CASE_ID === false || $MESSAGE_CASE_ID < 0
    || ($MESSAGE_CASE_TYPE !== '' && !in_array($MESSAGE_CASE_TYPE, ['LOST_REPORT', 'FOUND_REPORT', 'CLAIM'], true))
    || ($MESSAGE_CASE_TYPE !== '' && $MESSAGE_CASE_ID < 1)
    || ($MESSAGE_CASE_TYPE === '' && $MESSAGE_CASE_ID > 0)) {
    http_response_code(400);
    exit('Invalid conversation link.');
}
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/messaging-workspace.php';
require __DIR__ . '/../includes/footer.php';
