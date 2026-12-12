<?php
/** Disposable-clone test for registration, recipient discovery, messaging, notifications and access. */
$expectedDb = 'smart_campus_messaging_test_20261121';

if (($argv[1] ?? '') === 'dispatch') {
    $job = json_decode(base64_decode((string)($argv[2] ?? ''), true) ?: '', true);
    if (!is_array($job)) { fwrite(STDERR, "invalid dispatch job\n"); exit(2); }
    $_GET['portal'] = $job['portal'];
    if (($job['method'] ?? 'POST') === 'GET') {
        foreach (($job['query'] ?? []) as $key => $value) $_GET[$key] = $value;
    }
    $_SERVER['SCRIPT_NAME'] = '/smart-campus/' . $job['route'];
    $_SERVER['REQUEST_METHOD'] = $job['method'] ?? 'POST';
    require __DIR__ . '/../includes/bootstrap.php';
    $_SESSION['authenticated'] = true;
    $_SESSION['user_id'] = (int)$job['user_id'];
    $_SESSION['portal'] = $job['portal'];
    $_SESSION['role'] = $job['role'];
    if ($job['portal'] === 'student') $_SESSION['student_email_verified_user_id'] = (int)$job['user_id'];
    if (($job['method'] ?? 'POST') === 'POST') {
        $_POST = $job['payload']; $_POST['csrf_token'] = csrf_token();
    }
    ob_start();
    register_shutdown_function(static function (): void {
        $body = ob_get_clean();
        echo $body . "\n__HTTP_STATUS__" . http_response_code();
    });
    require APP_ROOT . '/' . $job['route'];
    exit(0);
}

ob_start(); require __DIR__ . '/../includes/bootstrap.php'; ob_end_clean();
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $expectedDb || APP_ENV !== 'local') {
    fwrite(STDERR, "Refusing to run outside the named local disposable database.\n"); exit(2);
}

function check(bool $ok, string $name): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    if (!$ok) throw new RuntimeException($name);
}

function callApi(string $route, string $portal, string $role, int $userId, array $payload = [], string $method = 'POST'): array {
    $job = base64_encode(json_encode([
        'route' => $route,
        'portal' => $portal,
        'role' => $role,
        'user_id' => $userId,
        'payload' => $payload,
        'query' => $payload,
        'method' => $method,
    ], JSON_THROW_ON_ERROR));
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' dispatch ' . escapeshellarg($job);
    $proc = proc_open($command, [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, dirname(__DIR__));
    fclose($pipes[0]); $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); proc_close($proc);
    if (!preg_match('/\n__HTTP_STATUS__(\d+)\s*$/', $out, $statusMatch)) {
        throw new RuntimeException('API response omitted HTTP status.');
    }
    $status=(int)$statusMatch[1]; $out=preg_replace('/\n__HTTP_STATUS__\d+\s*$/','',$out);
    $json=json_decode($out,true);
    if (!is_array($json)) throw new RuntimeException('API returned non-JSON: '.trim($out).' '.$err);
    if ($status >= 400) $json['_http_status']=$status;
    return $json;
}

function roleId(PDO $pdo, string $role): int {
    $stmt=$pdo->prepare('SELECT role_id FROM roles WHERE role_name=?'); $stmt->execute([$role]); return (int)$stmt->fetchColumn();
}

$suffix=bin2hex(random_bytes(4));
$adminUser=$pdo->prepare("INSERT INTO users(username,display_name,email,password_hash,role_id,status,email_verified_at,password_changed_at) VALUES(?,?,?,?,?,'ACTIVE',NOW(),NOW())");
$adminUser->execute(['qa_admin_'.$suffix,'QA Admin','qa-admin-'.$suffix.'@example.invalid',password_hash(bin2hex(random_bytes(20)),PASSWORD_DEFAULT),roleId($pdo,'admin')]);
$adminId=(int)$pdo->lastInsertId();
$officeA=$pdo->prepare("INSERT INTO users(username,display_name,email,password_hash,role_id,status,email_verified_at,password_changed_at) VALUES(?,?,?,?,?,'ACTIVE',NOW(),NOW())");
$officeA->execute(['qa_officea_'.$suffix,'QA Office A','qa-officea-'.$suffix.'@example.invalid',password_hash(bin2hex(random_bytes(20)),PASSWORD_DEFAULT),roleId($pdo,'office_a')]);
$officeAId=(int)$pdo->lastInsertId();
$staff=$pdo->prepare("INSERT INTO users(username,display_name,email,password_hash,role_id,status,email_verified_at,password_changed_at) VALUES(?,?,?,?,?,'ACTIVE',NOW(),NOW())");
$staff->execute(['qa_staff_'.$suffix,'QA Staff','qa-staff-'.$suffix.'@example.invalid',password_hash(bin2hex(random_bytes(20)),PASSWORD_DEFAULT),roleId($pdo,'staff')]);
$staffId=(int)$pdo->lastInsertId();
$otherStudent=$pdo->prepare("INSERT INTO users(username,display_name,email,password_hash,role_id,status,email_verified_at,password_changed_at) VALUES(?,?,?,?,?,'ACTIVE',NOW(),NOW())");
$otherStudent->execute(['qa_other_'.$suffix,'QA Other Student','qa-other-'.$suffix.'@gmail.com',password_hash(bin2hex(random_bytes(20)),PASSWORD_DEFAULT),roleId($pdo,'student')]);
$otherStudentId=(int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO students(user_id,student_number,first_name,last_name,program,year_level,status) VALUES(?,?,?,?,?,2,'ENROLLED')")
    ->execute([$otherStudentId,'QA-OTHER-'.$suffix,'Other','Student','BSIT']);
$thirdStudentUser=$pdo->prepare("INSERT INTO users(username,display_name,email,password_hash,role_id,status,email_verified_at,password_changed_at) VALUES(?,?,?,?,?,'ACTIVE',NOW(),NOW())");
$thirdStudentUser->execute(['qa_third_'.$suffix,'QA Third Student','qa-third-'.$suffix.'@gmail.com',password_hash(bin2hex(random_bytes(20)),PASSWORD_DEFAULT),roleId($pdo,'student')]);
$thirdUserId=(int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO students(user_id,student_number,first_name,last_name,program,year_level,status) VALUES(?,?,?,?,?,1,'ENROLLED')")
    ->execute([$thirdUserId,'QA-THIRD-'.$suffix,'Third','Student','BSIT']);

$studentNumber='REG-'.$suffix;
$registration=callApi('api/auth/register.php','public','student',0,[
    'student_number'=>$studentNumber,
    'email'=>'qa-new-'.$suffix.'@gmail.com',
    'first_name'=>'New',
    'last_name'=>'Registered',
    'program'=>'BS Information Technology',
    'year_level'=>'2',
    'section'=>'A',
    'department'=>'College of Engineering',
    'contact_number'=>'09123456789',
    'password'=>'QaNewStudent!2026',
    'password_confirm'=>'QaNewStudent!2026',
    'agree'=>'1',
]);
check(!empty($registration['ok']), 'New student registration API creates account');

$studentStmt=$pdo->prepare("SELECT u.user_id,s.student_id,s.student_number,s.first_name,s.last_name,u.display_name,u.status FROM users u JOIN students s ON s.user_id=u.user_id WHERE s.student_number=?");
$studentStmt->execute([$studentNumber]); $student=$studentStmt->fetch();
check(!empty($student), 'Registration creates linked student profile');
$studentId=(int)$student['user_id'];
$pdo->prepare("UPDATE users SET email_verified_at=NOW() WHERE user_id=?")->execute([$studentId]);

$studentRecord=$pdo->prepare("SELECT COUNT(*) FROM students WHERE user_id=? AND student_number=?");
$studentRecord->execute([$studentId,$studentNumber]);
check((int)$studentRecord->fetchColumn()===1,'No duplicate student profile is created');

$campusCount=$pdo->prepare("SELECT COUNT(*) FROM campus_ids ci JOIN students s ON s.student_id=ci.student_id WHERE s.user_id=?");
$campusCount->execute([$studentId]);
check((int)$campusCount->fetchColumn()===1,'Registration creates a campus ID');

$staffDirectory=callApi('api/chat/people.php','office_b','staff',$staffId,['scope'=>'student_directory','page'=>'1','per_page'=>'50'],'GET');
check(!empty($staffDirectory['people']) && count(array_filter($staffDirectory['people'],fn($p)=>(int)$p['user_id']===$studentId))===1,'Staff student-directory API includes the newly registered student');
$adminDirectory=callApi('api/chat/people.php','admin','admin',$adminId,['scope'=>'student_directory','page'=>'1','per_page'=>'50'],'GET');
check(!empty($adminDirectory['people']) && count(array_filter($adminDirectory['people'],fn($p)=>(int)$p['user_id']===$studentId))===1,'Admin student-directory API includes the newly registered student');

$support=callApi('api/chat/conversations.php','student','student',$studentId,[
    'action'=>'start','conversation_type'=>'OFFICE_A','category'=>'REGISTRATION',
    'subject'=>'New student account message','initial_message'=>'I am a newly registered student and need registration help.'
]);
check(!empty($support['conversation_id']), 'New student starts an Office A support conversation');
$conversationId=(int)$support['conversation_id'];

$adminList=callApi('api/chat/conversations.php','admin','admin',$adminId,[],'GET');
$adminSees=isset($adminList['conversations']) && count(array_filter($adminList['conversations'],fn($c)=>(int)$c['conversation_id']===$conversationId))===1;
check($adminSees,'Admin inbox sees unassigned Office A conversation');
$officeList=callApi('api/chat/conversations.php','office_a','office_a',$officeAId,[],'GET');
$officeSees=isset($officeList['conversations']) && count(array_filter($officeList['conversations'],fn($c)=>(int)$c['conversation_id']===$conversationId))===1;
check($officeSees,'Office A inbox sees the new student conversation');

$adminReply=callApi('api/chat/messages.php','admin','admin',$adminId,[
    'action'=>'send','conversation_id'=>$conversationId,'message'=>'Admin reply for the new student.'
]);
check(!empty($adminReply['message_id']), 'Admin reply is saved');
$studentMessages=callApi('api/chat/messages.php','student','student',$studentId,['conversation_id'=>$conversationId],'GET');
$studentReceived=isset($studentMessages['messages']) && count(array_filter($studentMessages['messages'],fn($m)=>str_contains((string)$m['message_body'],'Admin reply')))==1;
check($studentReceived,'New student receives persisted Admin reply');

$staffReply=callApi('api/chat/messages.php','office_a','office_a',$officeAId,[
    'action'=>'send','conversation_id'=>$conversationId,'message'=>'Office A staff reply.'
]);
check(!empty($staffReply['message_id']), 'Authorized Office A staff reply is saved');

$officeBSupport=callApi('api/chat/conversations.php','student','student',$studentId,[
    'action'=>'start','conversation_type'=>'OFFICE_B','category'=>'IDENTITY',
    'subject'=>'Campus Security identity help','initial_message'=>'I need help with my campus identity.'
]);
check(!empty($officeBSupport['conversation_id']), 'New student starts an Office B support conversation');
$officeBConversationId=(int)$officeBSupport['conversation_id'];
$officeBList=callApi('api/chat/conversations.php','office_b','staff',$staffId,[],'GET');
$officeBSees=isset($officeBList['conversations']) && count(array_filter($officeBList['conversations'],fn($c)=>(int)$c['conversation_id']===$officeBConversationId))===1;
check($officeBSees,'Campus Security staff inbox sees the new student conversation');
$officeBReply=callApi('api/chat/messages.php','office_b','staff',$staffId,[
    'action'=>'send','conversation_id'=>$officeBConversationId,'message'=>'Campus Security staff has replied.'
]);
check(!empty($officeBReply['message_id']), 'Campus Security staff reply is saved');
$officeBStudentMessages=callApi('api/chat/messages.php','student','student',$studentId,['conversation_id'=>$officeBConversationId],'GET');
$officeBReceived=isset($officeBStudentMessages['messages']) && count(array_filter($officeBStudentMessages['messages'],fn($m)=>str_contains((string)$m['message_body'],'Campus Security staff')))==1;
check($officeBReceived,'New student receives persisted Campus Security reply');

$unauthorized=callApi('api/chat/messages.php','student','student',$otherStudentId,['conversation_id'=>$conversationId],'GET');
check(!empty($unauthorized['_http_status']) && $unauthorized['_http_status']===404,'Unauthorized student cannot access the conversation');

$notifications=$pdo->prepare("SELECT COUNT(*) FROM notifications WHERE recipient_user_id=? AND type='MESSAGE_RECEIVED'");
$notifications->execute([$studentId]);
$studentNotificationCount=(int)$notifications->fetchColumn();
check($studentNotificationCount>=1,'Reply notifications persist for the student');

$registrationNotification=$pdo->prepare("SELECT COUNT(*) FROM notifications WHERE recipient_user_id=? AND type='ACCOUNT_REGISTERED'");
$registrationNotification->execute([$studentId]);
check((int)$registrationNotification->fetchColumn()===1,'Registration notification persists for the student');

$messagePersistence=$pdo->prepare("SELECT COUNT(*) FROM messages WHERE conversation_id=?");
$messagePersistence->execute([$conversationId]);
check((int)$messagePersistence->fetchColumn()>=2,'Student and Admin messages remain persisted');

$audit=$pdo->prepare("SELECT COUNT(*) FROM audit_logs WHERE action='USER_REGISTERED' AND entity_id=?");
$audit->execute([$studentId]);
check((int)$audit->fetchColumn()>=1,'Registration activity is recorded');

$categoryId=(int)$pdo->query("SELECT category_id FROM categories WHERE is_active=1 ORDER BY category_id LIMIT 1")->fetchColumn();
$locationId=(int)$pdo->query("SELECT location_id FROM locations WHERE is_active=1 ORDER BY location_id LIMIT 1")->fetchColumn();
if ($categoryId < 1 || $locationId < 1) throw new RuntimeException('QA database lacks active report reference data.');
$lostReference='LSTQA-'.$suffix;
$lostItem=$pdo->prepare(
    "INSERT INTO items(reference_code,category_id,name,description,unique_marks,kind,status,created_by)
     VALUES(?,?,?,'QA-only public summary','QA-PRIVATE-MARK','LOST','REPORTED',?)"
);
$lostItem->execute([$lostReference,$categoryId,'QA Lost Backpack '.$suffix,$studentId]);
$lostItemId=(int)$pdo->lastInsertId();
$lostReport=$pdo->prepare(
    "INSERT INTO lost_reports(item_id,reporter_user_id,lost_at,location_id,status)
     VALUES(?,?,NOW(),?,'OPEN')"
);
$lostReport->execute([$lostItemId,$studentId,$locationId]);
$lostReportId=(int)$pdo->lastInsertId();

$lostSearch=callApi('api/lost/search.php','student','student',$otherStudentId,[
    'q'=>$lostReference,'page'=>'1','sort'=>'newest'
],'GET');
$lostCard=$lostSearch['items'][0]??null;
check(is_array($lostCard) && (int)$lostCard['lost_report_id']===$lostReportId,
    'Lost-item search returns the matching public report');
check((int)$lostCard['reporter_student_id']===(int)$student['student_id']
    && $lostCard['reporter_name']==='New Registered'
    && $lostCard['reporter_program']==='BS Information Technology'
    && (int)$lostCard['reporter_year_level']===2,
    'Lost report card resolves its actual reporter profile');
check(!array_key_exists('reporter_user_id',$lostCard)
    && !array_key_exists('reporter_student_number',$lostCard)
    && !array_key_exists('email',$lostCard)
    && !array_key_exists('unique_marks',$lostCard)
    && str_ends_with((string)$lostCard['reporter_student_number_masked'],substr($studentNumber,-3)),
    'Public lost-report data masks student number and omits private fields');
check((int)$lostCard['can_message_reporter']===1,
    'Eligible student receives the message-reporter action');

$lostConversation=callApi('api/chat/conversations.php','student','student',$otherStudentId,[
    'action'=>'start','conversation_type'=>'STUDENT','lost_report_id'=>$lostReportId,
    'recipient_user_id'=>$thirdUserId
]);
check(!empty($lostConversation['conversation_id']),
    'Student starts a conversation through the lost-report context');
$lostConversationId=(int)$lostConversation['conversation_id'];
$repeatLostConversation=callApi('api/chat/conversations.php','student','student',$otherStudentId,[
    'action'=>'start','conversation_type'=>'STUDENT','lost_report_id'=>$lostReportId
]);
check((int)($repeatLostConversation['conversation_id']??0)===$lostConversationId
    && !empty($repeatLostConversation['existing']),
    'Repeated message action reuses the same report-linked conversation');
$lostParticipants=$pdo->prepare(
    "SELECT user_id FROM conversation_participants WHERE conversation_id=? ORDER BY user_id"
);
$lostParticipants->execute([$lostConversationId]);
$lostParticipantIds=array_map('intval',$lostParticipants->fetchAll(PDO::FETCH_COLUMN));
sort($lostParticipantIds);
$expectedLostParticipants=[$studentId,$otherStudentId];
sort($expectedLostParticipants);
check($lostParticipantIds===$expectedLostParticipants,
    'Backend derives the recipient from the report instead of trusting a submitted user ID');
$lostContext=$pdo->prepare(
    "SELECT lost_report_id,found_report_id FROM conversations WHERE conversation_id=?"
);
$lostContext->execute([$lostConversationId]);
$lostContextRow=$lostContext->fetch();
check((int)$lostContextRow['lost_report_id']===$lostReportId && $lostContextRow['found_report_id']===null,
    'Conversation is linked to the correct lost report');
$selfMessage=callApi('api/chat/conversations.php','student','student',$studentId,[
    'action'=>'start','conversation_type'=>'STUDENT','lost_report_id'=>$lostReportId
]);
check(($selfMessage['_http_status']??0)===404,
    'Reporter cannot open a self-addressed student conversation');

$studentMessage=callApi('api/chat/messages.php','student','student',$otherStudentId,[
    'action'=>'send','conversation_id'=>$lostConversationId,
    'message'=>'I may have found something similar. Can you confirm a detail?'
]);
check(!empty($studentMessage['message_id']),'Message about the lost item is saved');
$ownerMessages=callApi('api/chat/messages.php','student','student',$studentId,[
    'conversation_id'=>$lostConversationId
],'GET');
check(count(array_filter($ownerMessages['messages']??[],fn($m)=>str_contains(
    (string)$m['message_body'],'found something similar'
)))===1,'The actual lost-item reporter receives the message');
$ownerReply=callApi('api/chat/messages.php','student','student',$studentId,[
    'action'=>'send','conversation_id'=>$lostConversationId,'message'=>'Please tell me where you saw it.'
]);
check(!empty($ownerReply['message_id']),'Lost-item reporter can reply in the same conversation');
$senderMessages=callApi('api/chat/messages.php','student','student',$otherStudentId,[
    'conversation_id'=>$lostConversationId
],'GET');
check(count(array_filter($senderMessages['messages']??[],fn($m)=>str_contains(
    (string)$m['message_body'],'where you saw it'
)))===1,'The initiating student receives the persisted reply');
$outsider=callApi('api/chat/messages.php','student','student',$thirdUserId,[
    'conversation_id'=>$lostConversationId
],'GET');
check(($outsider['_http_status']??0)===404,
    'An unrelated account cannot access the student-to-student conversation');
$lostNotification=$pdo->prepare(
    "SELECT COUNT(*) FROM notifications WHERE recipient_user_id=? AND type='MESSAGE_RECEIVED' AND conversation_id=?"
);
$lostNotification->execute([$studentId,$lostConversationId]);
check((int)$lostNotification->fetchColumn()>=1,
    'Lost-item message notification is persisted for the reporter');
$lostMessages=$pdo->prepare("SELECT COUNT(*) FROM messages WHERE conversation_id=?");
$lostMessages->execute([$lostConversationId]);
check((int)$lostMessages->fetchColumn()===2,'Lost-item message history persists after reload');

$officeConversation=callApi('api/chat/conversations.php','office_a','office_a',$officeAId,[
    'action'=>'start','conversation_type'=>'OFFICE_A','case_type'=>'LOST_REPORT','case_id'=>$lostReportId
]);
check(!empty($officeConversation['conversation_id']),
    'Office A can open a case-linked reporter conversation');
$officeConversationId=(int)$officeConversation['conversation_id'];
$adminOfficeConversation=callApi('api/chat/conversations.php','admin','admin',$adminId,[
    'action'=>'start','conversation_type'=>'OFFICE_A','case_type'=>'LOST_REPORT','case_id'=>$lostReportId
]);
check((int)($adminOfficeConversation['conversation_id']??0)===$officeConversationId,
    'Admin reuses the existing Office A conversation for the report');
$officeMessage=callApi('api/chat/messages.php','office_a','office_a',$officeAId,[
    'action'=>'send','conversation_id'=>$officeConversationId,
    'message'=>'Office A is following up on your lost-item report.'
]);
check(!empty($officeMessage['message_id']),
    'Office A can message the reporter through the existing Messages module');
$officeRecipientMessages=callApi('api/chat/messages.php','student','student',$studentId,[
    'conversation_id'=>$officeConversationId
],'GET');
check(count(array_filter($officeRecipientMessages['messages']??[],fn($m)=>str_contains(
    (string)$m['message_body'],'Office A is following up'
)))===1,'Reporter can read the Office A case message');

echo "SUMMARY student_user={$studentId} student_id={$student['student_id']} "
    . "conversation={$conversationId} lost_report={$lostReportId} "
    . "student_case_conversation={$lostConversationId} office_case_conversation={$officeConversationId}\n";
