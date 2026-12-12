<?php
/** Isolated end-to-end checks for public lost reporters and linked messaging. */
$expectedDb = 'smart_campus_workflow_test7_20261121';

if (($argv[1] ?? '') === 'dispatch') {
    $job = json_decode(base64_decode((string)($argv[2] ?? ''), true) ?: '', true);
    if (!is_array($job)) { fwrite(STDERR, "invalid dispatch job\n"); exit(2); }
    $_GET = array_merge(['portal' => $job['portal']], $job['query'] ?? []);
    $_SERVER['SCRIPT_NAME'] = '/smart-campus/' . $job['route'];
    $_SERVER['REQUEST_METHOD'] = $job['method'] ?? 'POST';
    require __DIR__ . '/../includes/bootstrap.php';
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $expectedDb || APP_ENV !== 'local') {
        fwrite(STDERR, "Refusing to dispatch outside the named local QA database.\n");
        exit(2);
    }
    $_SESSION['authenticated'] = true;
    $_SESSION['user_id'] = (int)$job['user_id'];
    $_SESSION['portal'] = $job['portal'];
    $_SESSION['role'] = $job['role'];
    if ($job['portal'] === 'student') {
        $_SESSION['student_email_verified_user_id'] = (int)$job['user_id'];
    }
    if ($job['method'] === 'POST') {
        $_POST = $job['payload'];
        $_POST['csrf_token'] = csrf_token();
    }
    ob_start();
    register_shutdown_function(static function (): void {
        $status = http_response_code();
        echo ob_get_clean() . "\n__HTTP_STATUS__" . ($status === false ? 200 : $status);
    });
    require APP_ROOT . '/' . $job['route'];
    exit(0);
}

ob_start();
require __DIR__ . '/../includes/bootstrap.php';
ob_end_clean();
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $expectedDb || APP_ENV !== 'local') {
    fwrite(STDERR, "Refusing to run outside the named local QA database.\n");
    exit(2);
}

function check(bool $ok, string $description): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $description . PHP_EOL;
    if (!$ok) throw new RuntimeException($description);
}

function roleId(PDO $pdo, string $role): int {
    $stmt = $pdo->prepare('SELECT role_id FROM roles WHERE role_name=?');
    $stmt->execute([$role]);
    return (int)$stmt->fetchColumn();
}

function createAccount(PDO $pdo, string $role, string $name, string $suffix): int {
    $username = 'qa_reporter_' . $name . '_' . $suffix;
    $stmt = $pdo->prepare(
        "INSERT INTO users
            (username,display_name,email,password_hash,role_id,status,email_verified_at,password_changed_at)
         VALUES (?,?,?,?,?,'ACTIVE',NOW(),NOW())"
    );
    $stmt->execute([
        $username, 'QA ' . ucfirst($name), $username . '@example.invalid',
        password_hash(bin2hex(random_bytes(20)), PASSWORD_DEFAULT), roleId($pdo, $role),
    ]);
    return (int)$pdo->lastInsertId();
}

function callApi(
    string $route,
    string $portal,
    string $role,
    int $userId,
    array $data = [],
    string $method = 'POST',
    int $expectedStatus = 200
): array {
    $job = base64_encode(json_encode([
        'route' => $route,
        'portal' => $portal,
        'role' => $role,
        'user_id' => $userId,
        'method' => $method,
        'payload' => $method === 'POST' ? $data : [],
        'query' => $method === 'GET' ? $data : [],
    ], JSON_THROW_ON_ERROR));
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__)
        . ' dispatch ' . escapeshellarg($job);
    $proc = proc_open($command, [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, dirname(__DIR__));
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    if (!preg_match('/\n__HTTP_STATUS__(\d+)\s*$/', $output, $matches)) {
        throw new RuntimeException('API response omitted its HTTP status: ' . trim($error));
    }
    $status = (int)$matches[1];
    $body = preg_replace('/\n__HTTP_STATUS__\d+\s*$/', '', $output);
    $json = json_decode($body, true);
    if (!is_array($json)) throw new RuntimeException('API returned non-JSON: ' . trim($body));
    if ($status !== $expectedStatus) {
        throw new RuntimeException($route . ' returned HTTP ' . $status . ', expected ' . $expectedStatus
            . ': ' . ($json['error'] ?? 'no error'));
    }
    if ($status >= 400) $json['_http_status'] = $status;
    return $json;
}

function callPage(string $route, string $portal, string $role, int $userId, array $query): string {
    $job = base64_encode(json_encode([
        'route' => $route,
        'portal' => $portal,
        'role' => $role,
        'user_id' => $userId,
        'method' => 'GET',
        'query' => $query,
        'payload' => [],
    ], JSON_THROW_ON_ERROR));
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__)
        . ' dispatch ' . escapeshellarg($job);
    $proc = proc_open($command, [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, dirname(__DIR__));
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    if (!preg_match('/\n__HTTP_STATUS__(\d+)\s*$/', $output, $matches)) {
        throw new RuntimeException($route . ' omitted its HTTP status: ' . trim($error));
    }
    if ((int)$matches[1] !== 200) {
        throw new RuntimeException($route . ' returned HTTP ' . $matches[1] . ': ' . trim($error));
    }
    return (string)preg_replace('/\n__HTTP_STATUS__\d+\s*$/', '', $output);
}

$suffix = bin2hex(random_bytes(4));
$ownerId = createAccount($pdo, 'student', 'owner', $suffix);
$senderId = createAccount($pdo, 'student', 'sender', $suffix);
$outsiderId = createAccount($pdo, 'student', 'outsider', $suffix);
$officeAId = createAccount($pdo, 'office_a', 'officea', $suffix);
$staffId = createAccount($pdo, 'staff', 'staff', $suffix);
$adminId = createAccount($pdo, 'admin', 'admin', $suffix);

$studentInsert = $pdo->prepare(
    "INSERT INTO students(user_id,student_number,first_name,last_name,program,year_level,status)
     VALUES(?,?,?,?,?,2,'ENROLLED')"
);
$ownerNumber = 'QA-OWNER-' . $suffix;
$studentInsert->execute([$ownerId, $ownerNumber, 'Reporter', 'Owner', 'BS Information Technology']);
$ownerStudentId = (int)$pdo->lastInsertId();
$studentInsert->execute([$senderId, 'QA-SENDER-' . $suffix, 'Contact', 'Student', 'BS Computer Science']);
$senderStudentId = (int)$pdo->lastInsertId();
$studentInsert->execute([$outsiderId, 'QA-OUTSIDER-' . $suffix, 'Outside', 'Student', 'BSIT']);

$categoryId = (int)$pdo->query(
    'SELECT category_id FROM categories WHERE is_active=1 ORDER BY category_id LIMIT 1'
)->fetchColumn();
$locationId = (int)$pdo->query(
    'SELECT location_id FROM locations WHERE is_active=1 ORDER BY location_id LIMIT 1'
)->fetchColumn();
if ($categoryId < 1 || $locationId < 1) throw new RuntimeException('QA database lacks active reference data.');

$registeredStudentNumber = 'QAREG-' . $suffix;
$registeredEmail = 'qa-new-' . $suffix . '@gmail.com';
$registrationData = [
    'student_number' => $registeredStudentNumber,
    'email' => $registeredEmail,
    'first_name' => 'New',
    'last_name' => 'Registration',
    'program' => 'BS Computer Science',
    'year_level' => '2',
    'password' => 'QA_Student!2026',
    'password_confirm' => 'QA_Student!2026',
    'agree' => '1',
];
$registration = callApi('api/auth/register.php', 'public', 'student', 0, $registrationData);
$registeredStmt = $pdo->prepare(
    "SELECT u.user_id, s.student_id, s.status, s.program, s.year_level
       FROM users u JOIN students s ON s.user_id=u.user_id
      WHERE s.student_number=? AND u.email=?"
);
$registeredStmt->execute([$registeredStudentNumber, $registeredEmail]);
$registeredStudent = $registeredStmt->fetch();
check(!empty($registration['ok']) && $registeredStudent
    && $registeredStudent['status'] === 'ENROLLED'
    && $registeredStudent['program'] === 'BS Computer Science'
    && (int)$registeredStudent['year_level'] === 2,
    'New registration creates one enrolled student row linked to its generated account ID');
$newStudentId = (int)$registeredStudent['student_id'];
$newUserId = (int)$registeredStudent['user_id'];
$duplicateRegistration = callApi('api/auth/register.php', 'public', 'student', 0, $registrationData, 'POST', 409);
$registeredCountStmt = $pdo->prepare('SELECT COUNT(*) FROM students WHERE user_id=?');
$registeredCountStmt->execute([$newUserId]);
check(($duplicateRegistration['_http_status'] ?? 0) === 409
    && (int)$registeredCountStmt->fetchColumn() === 1,
    'Duplicate registration cannot create a second student relationship');
$pdo->prepare('UPDATE users SET email_verified_at=NOW() WHERE user_id=?')->execute([$newUserId]);
$profileUpdate = callApi('api/students/profile.php', 'student', 'student', $newUserId, [
    'email' => $registeredEmail,
    'program' => 'BS Information Systems',
    'year_level' => '4',
    'section' => 'QA-SECTION',
    'department' => 'College of Computing',
]);
check(!empty($profileUpdate['ok']), 'A newly registered student can update their profile through the existing API');

$registeredLostName = 'QA Registered Lost Item ' . $suffix;
$registeredLost = callApi('api/lost/create.php', 'student', 'student', $newUserId, [
    'category_id' => (string)$categoryId,
    'name' => $registeredLostName,
    'description' => 'A unique QA item description for this newly registered student.',
    'lost_at' => date('Y-m-d H:i:s'),
    'location_id' => (string)$locationId,
]);
$registeredFoundName = 'QA Registered Found Item ' . $suffix;
$registeredFound = callApi('api/found/create.php', 'student', 'student', $newUserId, [
    'category_id' => (string)$categoryId,
    'name' => $registeredFoundName,
    'description' => 'A unique QA description for an item found by the new account.',
    'found_at' => date('Y-m-d H:i:s'),
    'location_id' => (string)$locationId,
    'physical_possession' => 'DOES_NOT_HAVE',
    'anonymous_reporter' => '0',
]);
$registeredReportsStmt = $pdo->prepare(
    "SELECT lr.lost_report_id, fr.found_report_id, lost_item.created_by AS lost_created_by,
            found_item.created_by AS found_created_by, lr.reporter_user_id, fr.finder_user_id
       FROM lost_reports lr
       JOIN items lost_item ON lost_item.item_id=lr.item_id AND lost_item.name=?
       JOIN found_reports fr ON fr.finder_user_id=lr.reporter_user_id
       JOIN items found_item ON found_item.item_id=fr.item_id AND found_item.name=?
      WHERE lr.reporter_user_id=?
      ORDER BY lr.lost_report_id DESC, fr.found_report_id DESC LIMIT 1"
);
$registeredReportsStmt->execute([$registeredLostName, $registeredFoundName, $newUserId]);
$registeredReports = $registeredReportsStmt->fetch();
check(!empty($registeredLost['ok']) && !empty($registeredFound['ok'])
    && $registeredReports
    && (int)$registeredReports['reporter_user_id'] === $newUserId
    && (int)$registeredReports['finder_user_id'] === $newUserId
    && (int)$registeredReports['lost_created_by'] === $newUserId
    && (int)$registeredReports['found_created_by'] === $newUserId,
    'Newly registered account creates lost and found reports under its own account ID');
$registeredLostReportId = (int)$registeredReports['lost_report_id'];
$registeredFoundReportId = (int)$registeredReports['found_report_id'];
$pdo->prepare(
    "UPDATE found_reports SET publicly_available_at=NOW() WHERE found_report_id=?"
)->execute([$registeredFoundReportId]);
$pdo->prepare(
    "UPDATE items SET status='POSSIBLE_MATCH' WHERE item_id=(SELECT item_id FROM found_reports WHERE found_report_id=?)"
)->execute([$registeredFoundReportId]);
$registeredReporterPage = callPage('student/item.php', 'student', 'student', $senderId, [
    'found' => $registeredFoundReportId,
]);
$registeredStudentNumber = strtoupper($registeredStudentNumber);
check(str_contains($registeredReporterPage, 'New Registration')
    && str_contains($registeredReporterPage, 'BS Information Systems')
    && str_contains($registeredReporterPage, 'Year 4')
    && str_contains($registeredReporterPage, 'Student Number ' . $registeredStudentNumber)
    && str_contains($registeredReporterPage, '>NR</span>'),
    'Other students see the current reporter identity, updated course/year, full student number, and initials');
$registeredProfilePage = callPage('student/profile-view.php', 'student', 'student', $senderId, [
    'student_id' => $newStudentId,
]);
check(str_contains($registeredProfilePage, 'New Registration')
    && str_contains($registeredProfilePage, 'BS Information Systems')
    && str_contains($registeredProfilePage, 'Year 4')
    && str_contains($registeredProfilePage, $registeredStudentNumber),
    'Public profile navigation resolves the newly registered reporter, not the viewer');
$registeredConversation = callApi('api/chat/conversations.php', 'student', 'student', $senderId, [
    'action' => 'start', 'conversation_type' => 'STUDENT',
    'found_report_id' => $registeredFoundReportId,
]);
$registeredConversationId = (int)($registeredConversation['conversation_id'] ?? 0);
$registeredParticipantsStmt = $pdo->prepare(
    'SELECT user_id FROM conversation_participants WHERE conversation_id=? ORDER BY user_id'
);
$registeredParticipantsStmt->execute([$registeredConversationId]);
$registeredParticipants = array_map('intval', $registeredParticipantsStmt->fetchAll(PDO::FETCH_COLUMN));
$expectedRegisteredParticipants = [$senderId, $newUserId];
sort($expectedRegisteredParticipants);
check($registeredConversationId > 0 && $registeredParticipants === $expectedRegisteredParticipants
    && (int)$registeredConversation['existing'] === 0,
    'An existing student can start a report-linked conversation with the newly registered account');
$registeredMessage = callApi('api/chat/messages.php', 'student', 'student', $senderId, [
    'action' => 'send', 'conversation_id' => $registeredConversationId,
    'message' => 'A QA message to the newly registered reporter.',
]);
$registeredReply = callApi('api/chat/messages.php', 'student', 'student', $newUserId, [
    'action' => 'send', 'conversation_id' => $registeredConversationId,
    'message' => 'A QA reply from the newly registered reporter.',
]);
$registeredNoticeStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM notifications
      WHERE recipient_user_id=? AND type='MESSAGE_RECEIVED' AND conversation_id=?"
);
$registeredNoticeStmt->execute([$newUserId, $registeredConversationId]);
check(!empty($registeredMessage['message_id']) && !empty($registeredReply['message_id'])
    && (int)$registeredNoticeStmt->fetchColumn() >= 1,
    'The new account can send and receive messages and gets a persisted notification');

$reference = 'LSTQA-' . $suffix;
$itemInsert = $pdo->prepare(
    "INSERT INTO items(reference_code,category_id,name,description,unique_marks,kind,status,created_by)
     VALUES(?,?,?,'Public test summary','QA-PRIVATE-MARK','LOST','REPORTED',?)"
);
$itemInsert->execute([$reference, $categoryId, 'QA Reporter Backpack ' . $suffix, $ownerId]);
$itemId = (int)$pdo->lastInsertId();
$reportInsert = $pdo->prepare(
    "INSERT INTO lost_reports(item_id,reporter_user_id,lost_at,location_id,status)
     VALUES(?,?,NOW(),?,'OPEN')"
);
$reportInsert->execute([$itemId, $ownerId, $locationId]);
$lostReportId = (int)$pdo->lastInsertId();

$lostResults = callApi('api/lost/search.php', 'student', 'student', $senderId, [
    'q' => $reference, 'page' => '1', 'sort' => 'newest',
], 'GET');
$lostCard = $lostResults['items'][0] ?? null;
check(is_array($lostCard) && (int)$lostCard['lost_report_id'] === $lostReportId,
    'Lost-item search returns the matching report');
check((int)$lostCard['reporter_student_id'] === $ownerStudentId
    && $lostCard['reporter_name'] === 'Reporter Owner'
    && $lostCard['reporter_program'] === 'BS Information Technology'
    && (int)$lostCard['reporter_year_level'] === 2,
    'Lost report uses the actual owner profile, program, and year');
check(!array_key_exists('reporter_user_id', $lostCard)
    && !array_key_exists('reporter_student_number', $lostCard)
    && !array_key_exists('email', $lostCard)
    && !array_key_exists('unique_marks', $lostCard)
    && str_ends_with((string)$lostCard['reporter_student_number_masked'], substr($ownerNumber, -3)),
    'Student response masks the student number and omits private contact and ownership data');
check((int)$lostCard['can_message_reporter'] === 1,
    'Eligible student sees the message-reporter action');
$lostItemPage = callPage('student/lost-item.php', 'student', 'student', $senderId, [
    'id' => $lostReportId,
]);
check(str_contains($lostItemPage, '<strong>Reporter Owner</strong>')
    && str_contains($lostItemPage, $ownerNumber)
    && str_contains($lostItemPage, 'View Student Profile')
    && str_contains($lostItemPage, 'Message Student')
    && !str_contains($lostItemPage, 'QA-PRIVATE-MARK')
    && !str_contains($lostItemPage, 'Public test summary'),
    'New lost-item details show the actual reporter while keeping private item evidence hidden');
$officeReportsPage = callPage('office-a/lost-reports.php', 'office_a', 'office_a', $officeAId, [
    'status' => 'OPEN',
]);
check(str_contains($officeReportsPage, 'Reporter Owner')
    && str_contains($officeReportsPage, 'Message Reporter')
    && str_contains($officeReportsPage, 'case_type=LOST_REPORT'),
    'Office A report page identifies and links to the correct reporter conversation');
$adminReportsPage = callPage('admin/reports.php', 'admin', 'admin', $adminId, [
    'type' => 'LOST', 'q' => $reference,
]);
check(str_contains($adminReportsPage, $reference)
    && str_contains($adminReportsPage, 'Message Reporter')
    && str_contains($adminReportsPage, 'BS Information Technology'),
    'Admin report page shows reporter profile data and the case-message action');
$profilePage = callPage('student/profile-view.php', 'student', 'student', $senderId, [
    'student_id' => (string)$ownerStudentId,
    'lost_report_id' => (string)$lostReportId,
]);
check(str_contains($profilePage, 'Reporter Owner')
    && str_contains($profilePage, 'student/chat.php?lost=' . $lostReportId)
    && str_contains($profilePage, $ownerNumber),
    'Student profile shows the linked reporter and actual student number');
$chatPage = callPage('student/chat.php', 'student', 'student', $senderId, [
    'lost' => (string)$lostReportId,
]);
check(str_contains($chatPage, 'data-lost-report-id="' . $lostReportId . '"')
    && str_contains($chatPage, 'Could you share a detail to help verify it?'),
    'Message Student opens the existing chat UI with an editable suggested draft');

$conversation = callApi('api/chat/conversations.php', 'student', 'student', $senderId, [
    'action' => 'start',
    'conversation_type' => 'STUDENT',
    'lost_report_id' => $lostReportId,
    'recipient_user_id' => $outsiderId,
]);
$conversationId = (int)($conversation['conversation_id'] ?? 0);
check($conversationId > 0, 'Student starts a conversation through the lost-report context');
$repeat = callApi('api/chat/conversations.php', 'student', 'student', $senderId, [
    'action' => 'start', 'conversation_type' => 'STUDENT', 'lost_report_id' => $lostReportId,
]);
check((int)($repeat['conversation_id'] ?? 0) === $conversationId && !empty($repeat['existing']),
    'Repeated message action reuses the same report-linked conversation');

$participantsStmt = $pdo->prepare(
    'SELECT user_id FROM conversation_participants WHERE conversation_id=? ORDER BY user_id'
);
$participantsStmt->execute([$conversationId]);
$participants = array_map('intval', $participantsStmt->fetchAll(PDO::FETCH_COLUMN));
sort($participants);
$expectedParticipants = [$ownerId, $senderId];
sort($expectedParticipants);
check($participants === $expectedParticipants,
    'Recipient identity is derived from the report, not a submitted user ID');
$context = callApi('api/chat/messages.php', 'student', 'student', $senderId, [
    'conversation_id' => $conversationId,
], 'GET');
check(($context['conversation']['case']['case_type'] ?? '') === 'LOST_REPORT'
    && (int)($context['conversation']['case']['case_id'] ?? 0) === $lostReportId
    && ($context['conversation']['case']['reference_code'] ?? '') === $reference,
    'Conversation shows its linked item name, reference, and report status');

$selfConversation = callApi('api/chat/conversations.php', 'student', 'student', $ownerId, [
    'action' => 'start', 'conversation_type' => 'STUDENT', 'lost_report_id' => $lostReportId,
], 'POST', 404);
check(($selfConversation['_http_status'] ?? 0) === 404, 'Reporter cannot message themselves through their report');
$outsiderConversation = callApi('api/chat/messages.php', 'student', 'student', $outsiderId, [
    'conversation_id' => $conversationId,
], 'GET', 404);
check(($outsiderConversation['_http_status'] ?? 0) === 404,
    'Unrelated student cannot read the linked conversation');

$sent = callApi('api/chat/messages.php', 'student', 'student', $senderId, [
    'action' => 'send', 'conversation_id' => $conversationId,
    'message' => 'I may have found something similar. Could you confirm one detail?',
]);
check(!empty($sent['message_id']), 'Student message is persisted');
$reply = callApi('api/chat/messages.php', 'student', 'student', $ownerId, [
    'action' => 'send', 'conversation_id' => $conversationId,
    'message' => 'Please tell me where you saw it.',
]);
check(!empty($reply['message_id']), 'Reporter reply is persisted');
$messageCount = $pdo->prepare('SELECT COUNT(*) FROM messages WHERE conversation_id=?');
$messageCount->execute([$conversationId]);
check((int)$messageCount->fetchColumn() === 2, 'Both participants retain message history after refresh');
$notificationCount = $pdo->prepare(
    "SELECT COUNT(*) FROM notifications
      WHERE recipient_user_id=? AND type='MESSAGE_RECEIVED' AND conversation_id=?"
);
$notificationCount->execute([$ownerId, $conversationId]);
check((int)$notificationCount->fetchColumn() >= 1, 'Reporter receives a persisted message notification');

$officeConversation = callApi('api/chat/conversations.php', 'office_a', 'office_a', $officeAId, [
    'action' => 'start', 'conversation_type' => 'OFFICE_A',
    'case_type' => 'LOST_REPORT', 'case_id' => $lostReportId,
]);
$officeConversationId = (int)($officeConversation['conversation_id'] ?? 0);
check($officeConversationId > 0, 'Office A can open a conversation linked to the lost report');
$adminConversation = callApi('api/chat/conversations.php', 'admin', 'admin', $adminId, [
    'action' => 'start', 'conversation_type' => 'OFFICE_A',
    'case_type' => 'LOST_REPORT', 'case_id' => $lostReportId,
]);
check((int)($adminConversation['conversation_id'] ?? 0) === $officeConversationId,
    'Admin reuses the existing Office A report conversation');
$officeMessage = callApi('api/chat/messages.php', 'office_a', 'office_a', $officeAId, [
    'action' => 'send', 'conversation_id' => $officeConversationId,
    'message' => 'Office A is following up on your lost-item report.',
]);
check(!empty($officeMessage['message_id']), 'Office A can contact the reporter in Messages');
$officeRead = callApi('api/chat/messages.php', 'student', 'student', $ownerId, [
    'conversation_id' => $officeConversationId,
], 'GET');
check(count(array_filter($officeRead['messages'] ?? [], static fn(array $message): bool =>
    str_contains((string)$message['message_body'], 'Office A is following up'))) === 1,
    'Reporter can read the Office A case message');

$unpublishedReference = 'FNDQA-' . $suffix;
$foundItemInsert = $pdo->prepare(
    "INSERT INTO items(reference_code,category_id,name,description,kind,status,created_by)
     VALUES(?,?,?,'Unpublished QA report','FOUND','REPORTED',?)"
);
$foundItemInsert->execute([$unpublishedReference, $categoryId, 'QA Unpublished Found Item ' . $suffix, $ownerId]);
$unpublishedItemId = (int)$pdo->lastInsertId();
$foundReportInsert = $pdo->prepare(
    "INSERT INTO found_reports(item_id,finder_user_id,found_at,location_id,anonymous_reporter,status)
     VALUES(?,?,NOW(),?,0,'OPEN')"
);
$foundReportInsert->execute([$unpublishedItemId, $ownerId, $locationId]);
$unpublishedFoundId = (int)$pdo->lastInsertId();
$unpublishedResults = callApi('api/items/search.php', 'student', 'student', $senderId, [
    'q' => $unpublishedReference, 'page' => '1', 'sort' => 'newest',
], 'GET');
$unpublishedCard = $unpublishedResults['items'][0] ?? null;
check(is_array($unpublishedCard)
    && $unpublishedCard['reporter_student_id'] === null
    && $unpublishedCard['reporter_name'] === null
    && (int)$unpublishedCard['can_message_reporter'] === 0,
    'Unpublished found reports remain absent from the browse API until office publication');
$unpublishedMessage = callApi('api/chat/conversations.php', 'student', 'student', $senderId, [
    'action' => 'start', 'conversation_type' => 'STUDENT',
    'found_report_id' => $unpublishedFoundId,
]);
$unpublishedConversationId = (int)($unpublishedMessage['conversation_id'] ?? 0);
$repeatUnpublishedMessage = callApi('api/chat/conversations.php', 'student', 'student', $senderId, [
    'action' => 'start', 'conversation_type' => 'STUDENT',
    'found_report_id' => $unpublishedFoundId,
]);
check($unpublishedConversationId > 0
    && (int)($repeatUnpublishedMessage['conversation_id'] ?? 0) === $unpublishedConversationId
    && !empty($repeatUnpublishedMessage['existing']),
    'Students can message a newly reported finder without a match and reuse the case conversation');
$unpublishedItemPage = callPage('student/item.php', 'student', 'student', $senderId, [
    'found' => $unpublishedFoundId,
]);
check(str_contains($unpublishedItemPage, '<strong>Reporter Owner</strong>')
    && str_contains($unpublishedItemPage, $ownerNumber)
    && str_contains($unpublishedItemPage, 'View Student Profile')
    && str_contains($unpublishedItemPage, 'Message Student')
    && str_contains($unpublishedItemPage, '>RO</span>')
    && !str_contains($unpublishedItemPage, 'Unpublished QA report')
    && !str_contains($unpublishedItemPage, 'hidden until the item is publicly available'),
    'New found-item details show the actual reporter immediately with initials and no private description');
$unpublishedProfilePage = callPage('student/profile-view.php', 'student', 'student', $senderId, [
    'student_id' => $ownerStudentId, 'found_report_id' => $unpublishedFoundId,
]);
check(str_contains($unpublishedProfilePage, 'Reporter Owner')
    && str_contains($unpublishedProfilePage, $ownerNumber)
    && str_contains($unpublishedProfilePage, 'Message Student')
    && !str_contains($unpublishedProfilePage, $registeredEmail),
    'New found-item profile link opens the actual reporter without exposing private contact details');
$unpublishedChatPage = callPage('student/chat.php', 'student', 'student', $senderId, [
    'found' => $unpublishedFoundId,
]);
check(str_contains($unpublishedChatPage, 'data-found-report-id="' . $unpublishedFoundId . '"'),
    'The found reporter conversation opens with its exact report identifier');
$anonymousReference = 'FNDANONQA-' . $suffix;
$foundItemInsert->execute([$anonymousReference, $categoryId, 'QA Anonymous Found Item ' . $suffix, $ownerId]);
$anonymousItemId = (int)$pdo->lastInsertId();
$anonymousReportInsert = $pdo->prepare(
    "INSERT INTO found_reports(item_id,finder_user_id,found_at,location_id,anonymous_reporter,status)
     VALUES(?,?,NOW(),?,1,'OPEN')"
);
$anonymousReportInsert->execute([$anonymousItemId, $ownerId, $locationId]);
$anonymousFoundId = (int)$pdo->lastInsertId();
$anonymousItemPage = callPage('student/item.php', 'student', 'student', $senderId, [
    'found' => $anonymousFoundId,
]);
check(str_contains($anonymousItemPage, 'Anonymous Student Reporter')
    && !str_contains($anonymousItemPage, '<strong>Reporter Owner</strong>')
    && !str_contains($anonymousItemPage, 'Message Student'),
    'A reporter who selected anonymity remains unidentified to other students');
$anonymousMessage = callApi('api/chat/conversations.php', 'student', 'student', $senderId, [
    'action' => 'start', 'conversation_type' => 'STUDENT',
    'found_report_id' => $anonymousFoundId,
], 'POST', 404);
check(($anonymousMessage['_http_status'] ?? 0) === 404,
    'Anonymous found reports cannot be used to discover or message the reporter');

$matchedReference = 'FNDMATCHQA-' . $suffix;
$foundItemInsert->execute([$matchedReference, $categoryId, 'QA Matched Found Item ' . $suffix, $senderId]);
$matchedItemId = (int)$pdo->lastInsertId();
$foundReportInsert->execute([$matchedItemId, $senderId, $locationId]);
$matchedFoundId = (int)$pdo->lastInsertId();
$matchInsert = $pdo->prepare(
    "INSERT INTO matches(lost_report_id,found_report_id,score,status)
     VALUES(?,?,75,'POSSIBLE')"
);
$matchInsert->execute([$lostReportId, $matchedFoundId]);
$matchId = (int)$pdo->lastInsertId();
$matchedItemPage = callPage('student/item.php', 'student', 'student', $ownerId, [
    'found' => $matchedFoundId, 'match' => $matchId,
]);
check(str_contains($matchedItemPage, 'Contact Student')
    && str_contains($matchedItemPage, 'View Student Profile')
    && str_contains($matchedItemPage, 'Message Student')
    && str_contains($matchedItemPage, '&amp;match=' . $matchId),
    'Matched found-item details link to the reporter profile and preserve the match context');
$matchedChatPage = callPage('student/chat.php', 'student', 'student', $ownerId, [
    'found' => $matchedFoundId, 'match' => $matchId,
]);
check(str_contains($matchedChatPage, 'data-found-report-id="' . $matchedFoundId . '"')
    && str_contains($matchedChatPage, 'data-match-id="' . $matchId . '"'),
    'Messages receives distinct found-report and match identifiers from the item link');
$matchedProfilePage = callPage('student/profile-view.php', 'student', 'student', $ownerId, [
    'student_id' => $senderStudentId, 'found_report_id' => $matchedFoundId, 'match_id' => $matchId,
]);
check(str_contains($matchedProfilePage, 'Contact Student')
    && str_contains($matchedProfilePage, '>CS</span>')
    && str_contains($matchedProfilePage, 'Message Student'),
    'The exact match owner can view the reporter profile, initials fallback, and message link');
$matchedConversation = callApi('api/chat/conversations.php', 'student', 'student', $ownerId, [
    'action' => 'start', 'conversation_type' => 'STUDENT',
    'found_report_id' => $matchedFoundId, 'match_id' => $matchId,
]);
$matchedConversationId = (int)($matchedConversation['conversation_id'] ?? 0);
check($matchedConversationId > 0, 'The owner of the linked lost report can message the found reporter');
$repeatMatchedConversation = callApi('api/chat/conversations.php', 'student', 'student', $ownerId, [
    'action' => 'start', 'conversation_type' => 'STUDENT',
    'found_report_id' => $matchedFoundId, 'match_id' => $matchId,
]);
check((int)($repeatMatchedConversation['conversation_id'] ?? 0) === $matchedConversationId
    && !empty($repeatMatchedConversation['existing']),
    'Repeated matched-item contact reuses the same found-report conversation');
$unauthorizedMatchMessage = callApi('api/chat/conversations.php', 'student', 'student', $outsiderId, [
    'action' => 'start', 'conversation_type' => 'STUDENT',
    'found_report_id' => $matchedFoundId, 'match_id' => $matchId,
], 'POST', 404);
check(($unauthorizedMatchMessage['_http_status'] ?? 0) === 404,
    'An unrelated student cannot attach another student’s private match context');
$unmatchedStudentConversation = callApi('api/chat/conversations.php', 'student', 'student', $outsiderId, [
    'action' => 'start', 'conversation_type' => 'STUDENT',
    'found_report_id' => $matchedFoundId,
]);
check((int)($unmatchedStudentConversation['conversation_id'] ?? 0) > 0,
    'An enrolled student can contact a non-anonymous reporter without a possible match');
$matchedSend = callApi('api/chat/messages.php', 'student', 'student', $ownerId, [
    'action' => 'send', 'conversation_id' => $matchedConversationId,
    'message' => 'I am contacting you about the possible match for my lost report.',
]);
check(!empty($matchedSend['message_id']), 'The matched-case student can send a message');
$matchedReply = callApi('api/chat/messages.php', 'student', 'student', $senderId, [
    'action' => 'send', 'conversation_id' => $matchedConversationId,
    'message' => 'I can help verify the item through the office.',
]);
check(!empty($matchedReply['message_id']), 'The found reporter can reply in the matched-case conversation');
$matchedNotificationCount = $pdo->prepare(
    "SELECT COUNT(*) FROM notifications
      WHERE recipient_user_id=? AND type='MESSAGE_RECEIVED' AND conversation_id=?"
);
$matchedNotificationCount->execute([$senderId, $matchedConversationId]);
check((int)$matchedNotificationCount->fetchColumn() >= 1,
    'The found reporter receives a persisted notification for the matched-case message');
$helpPage = callPage('help.php', 'student', 'student', $ownerId, []);
check(str_contains($helpPage, 'A. Finding or reporting an item')
    && str_contains($helpPage, 'B. Understanding possible matches')
    && str_contains($helpPage, 'C. Understanding claim statuses')
    && str_contains($helpPage, 'D. Communication and messaging')
    && str_contains($helpPage, 'E. Item verification and ownership')
    && str_contains($helpPage, 'F. Privacy and security')
    && str_contains($helpPage, '/student/report-lost.php')
    && str_contains($helpPage, '/student/report-found.php')
    && str_contains($helpPage, '/student/browse-lost.php')
    && str_contains($helpPage, '/student/my-claims.php')
    && str_contains($helpPage, '/student/chat.php')
    && str_contains($helpPage, 'without waiting for a match or office publication'),
    'Help explains the implemented workflow and links to student actions');
$pdo->prepare("UPDATE students SET profile_picture=? WHERE user_id=?")
    ->execute(['profiles/' . str_repeat('a', 32) . '.png', $ownerId]);
$helpWithAvatar = callPage('help.php', 'student', 'student', $ownerId, []);
check(str_contains($helpWithAvatar, '/api/files/account-avatar.php?portal=student'),
    'Help page account-avatar URL preserves the active student portal');
$pdo->prepare('UPDATE students SET profile_picture=NULL WHERE user_id=?')->execute([$ownerId]);
$originalReferer = $_SERVER['HTTP_REFERER'] ?? null;
$helpPortalContextsMatch = true;
foreach (['student', 'office_a', 'office_b', 'admin'] as $portal) {
    $_SERVER['HTTP_REFERER'] = APP_ORIGIN . APP_URL . '/help.php?portal=' . $portal;
    $helpPortalContextsMatch = $helpPortalContextsMatch && portal_context_from_referrer() === $portal;
}
check($helpPortalContextsMatch,
    'Shared-header avatar requests retain the student, Office A, Office B, and Admin contexts from Help');
if ($originalReferer === null) {
    unset($_SERVER['HTTP_REFERER']);
} else {
    $_SERVER['HTTP_REFERER'] = $originalReferer;
}

$claimInsert = $pdo->prepare(
    "INSERT INTO claims(found_report_id,claimant_user_id,status,admin_approval_status)
     VALUES(?,?,'READY_FOR_RELEASE','NOT_REQUIRED')"
);
$claimInsert->execute([$unpublishedFoundId, $senderId]);
$approvedClaimId = (int)$pdo->lastInsertId();
$staffConversation = callApi('api/chat/conversations.php', 'office_b', 'staff', $staffId, [
    'action' => 'start', 'conversation_type' => 'OFFICE_B',
    'case_type' => 'CLAIM', 'case_id' => $approvedClaimId,
]);
$staffConversationId = (int)($staffConversation['conversation_id'] ?? 0);
check($staffConversationId > 0, 'Office B can start a student conversation for a Staff-approved claim without Admin approval');
$staffMessagesPage = callPage('staff/messages.php', 'office_b', 'staff', $staffId, [
    'case_type' => 'CLAIM', 'case_id' => $approvedClaimId,
]);
check(str_contains($staffMessagesPage, 'data-start-type="OFFICE_B"')
    && str_contains($staffMessagesPage, 'data-case-type="CLAIM"')
    && str_contains($staffMessagesPage, 'data-case-id="' . $approvedClaimId . '"'),
    'Office B claim details open the claim-linked messaging workflow');
$staffRead = callApi('api/chat/messages.php', 'office_b', 'staff', $staffId, [
    'conversation_id' => $staffConversationId,
], 'GET');
check(($staffRead['conversation']['case']['case_type'] ?? '') === 'CLAIM'
    && ($staffRead['conversation']['case']['case_id'] ?? '') === 'CLM-' . str_pad((string)$approvedClaimId, 6, '0', STR_PAD_LEFT),
    'Office B can read the authorized claim conversation and its case context');
$officeARead = callApi('api/chat/messages.php', 'office_a', 'office_a', $officeAId, [
    'conversation_id' => $staffConversationId,
], 'GET', 404);
check(($officeARead['_http_status'] ?? 0) === 404,
    'Office A cannot read an Office B claim conversation');
$claimantConversation = callApi('api/chat/conversations.php', 'student', 'student', $senderId, [
    'action' => 'start', 'conversation_type' => 'OFFICE_B',
    'case_type' => 'CLAIM', 'case_id' => $approvedClaimId,
    'initial_message' => 'I am following up on the approved claim.',
]);
check((int)($claimantConversation['conversation_id'] ?? 0) === $staffConversationId
    && !empty($claimantConversation['existing']),
    'Claimant reuses the Office B claim conversation created by staff');
$officeAClaimConversation = callApi('api/chat/conversations.php', 'office_a', 'office_a', $officeAId, [
    'action' => 'start', 'conversation_type' => 'OFFICE_B',
    'case_type' => 'CLAIM', 'case_id' => $approvedClaimId,
], 'POST', 404);
check(($officeAClaimConversation['_http_status'] ?? 0) === 404,
    'Office A cannot open an Office B claim conversation');
$unapprovedClaimInsert = $pdo->prepare(
    "INSERT INTO claims(found_report_id,claimant_user_id,status,admin_approval_status)
     VALUES(?,?,'READY_FOR_RELEASE','AWAITING_APPROVAL')"
);
$unapprovedClaimInsert->execute([$unpublishedFoundId, $senderId]);
$unapprovedClaimId = (int)$pdo->lastInsertId();
$unapprovedStaffConversation = callApi('api/chat/conversations.php', 'office_b', 'staff', $staffId, [
    'action' => 'start', 'conversation_type' => 'OFFICE_B',
    'case_type' => 'CLAIM', 'case_id' => $unapprovedClaimId,
], 'POST', 404);
check(($unapprovedStaffConversation['_http_status'] ?? 0) === 404,
    'Office B cannot process a historical claim awaiting manual reconciliation');

echo "SUMMARY lost_report={$lostReportId} student_conversation={$conversationId}"
    . " office_conversation={$officeConversationId} staff_conversation={$staffConversationId}\n";
