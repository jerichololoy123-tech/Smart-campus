<?php
/** CLI-only checks for messaging office routing and Admin conversation privacy. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('SMART_CAMPUS', true);
require_once __DIR__ . '/../includes/messaging.php';

$checks = [
    'Staff A routes to office_a' => messaging_office_key_for_role('staff') === 'office_a',
    'Campus Security routes to office_b' => messaging_office_key_for_role('security') === 'office_b',
    'Staff A cannot open Security conversations' =>
        !messaging_office_conversation_allowed('staff', 'office_b', false, false),
    'Security can open Security conversations' =>
        messaging_office_conversation_allowed('security', 'office_b', false, false),
    'Security cannot open Staff A conversations' =>
        !messaging_office_conversation_allowed('security', 'office_a', false, false),
    'Admin cannot browse unassigned Staff A conversations' =>
        !messaging_office_conversation_allowed('admin', 'office_a', false, false),
    'Admin can open explicitly assigned Security conversations' =>
        messaging_office_conversation_allowed('admin', 'office_b', true, false),
    'Admin can open a support conversation they created' =>
        messaging_office_conversation_allowed('admin', 'office_a', false, true),
    'Admin support conversations remain available to Admin' =>
        messaging_office_conversation_allowed('admin', 'admin', false, false),
    'Admin cannot open Student-to-Student conversations through office access' =>
        !messaging_office_conversation_allowed('admin', 'internal', true, true),
];

$failed = false;
foreach ($checks as $description => $passed) {
    echo ($passed ? 'PASS ' : 'FAIL ') . $description . PHP_EOL;
    $failed = $failed || !$passed;
}
exit($failed ? 1 : 0);
