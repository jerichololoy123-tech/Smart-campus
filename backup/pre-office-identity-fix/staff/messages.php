<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['staff', 'admin'];
require_once __DIR__ . '/../middleware/role.php';
if (!user_has_permission('messages.manage')) {
    http_response_code(403);
    require __DIR__ . '/../includes/denied.php';
    exit;
}
$U = current_user();
$PAGE_TITLE = 'Office B inbox';
$MESSAGE_CHANNEL = 'office_b';
$MESSAGE_TITLE = 'Office B — Campus Security Inbox';
$MESSAGE_DESCRIPTION = 'Handle identity-verification, collection, and handover questions without changing official case decisions here.';
$MESSAGE_CAN_START = true;
$MESSAGE_CONVERSATION_ID = filter_var($_GET['conversation'] ?? 0, FILTER_VALIDATE_INT);
$MESSAGE_FOUND_REPORT_ID = 0;
$MESSAGE_RECIPIENT_USER_ID = 0;
$MESSAGE_START_TYPE = '';
$MESSAGE_CASE_TYPE = '';
$MESSAGE_CASE_ID = 0;
if ($MESSAGE_CONVERSATION_ID === false || $MESSAGE_CONVERSATION_ID < 0) {
    http_response_code(400);
    exit('Invalid conversation link.');
}
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/messaging-workspace.php';
require __DIR__ . '/../includes/footer.php';
