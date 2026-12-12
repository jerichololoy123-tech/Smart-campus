<?php
/** Disposable-clone end-to-end test. Refuses every database except smart_campus_workflow_test7_20261121. */
if (($argv[1] ?? '') === 'dispatch') {
    $job = json_decode(base64_decode((string)($argv[2] ?? ''), true) ?: '', true);
    if (!is_array($job)) { fwrite(STDERR, "invalid dispatch job\n"); exit(2); }
    $_GET = array_merge(['portal' => $job['portal']], is_array($job['get'] ?? null) ? $job['get'] : []);
    $_SERVER['SCRIPT_NAME'] = '/smart-campus/' . $job['route'];
    $_SERVER['REQUEST_METHOD'] = strtoupper((string)($job['method'] ?? 'POST'));
    require __DIR__ . '/../includes/bootstrap.php';
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'smart_campus_workflow_test_20261204'
        || APP_ENV !== 'local') {
        fwrite(STDERR, "Refusing to dispatch outside the named local disposable database.\n");
        exit(2);
    }
    $contextPortal = tab_auth_normalize_portal((string)$job['portal']);
    $contextToken = bin2hex(random_bytes(32));
    $contextCsrf = bin2hex(random_bytes(32));
    $contextInsert = $pdo->prepare(
        "INSERT INTO auth_contexts
            (user_id, portal, token_hash, csrf_hash, auth_state, created_at, last_used_at, expires_at)
         VALUES (?, ?, ?, ?, 'ACTIVE', NOW(), NOW(), DATE_ADD(NOW(), INTERVAL 1 HOUR))"
    );
    $contextInsert->execute([
        (int)$job['user_id'],
        $contextPortal,
        hash('sha256', $contextToken),
        hash('sha256', $contextCsrf),
    ]);
    $_SERVER['HTTP_X_SMART_AUTH_CONTEXT'] = $contextToken;
    $_SESSION['authenticated_user_id'] = (int)$job['user_id'];
    $_SESSION['authenticated_role'] = $job['portal'];
    $_SESSION['authenticated_at'] = time();
    $_SESSION['authenticated_last_seen'] = time();
    $_SESSION['portal'] = $job['portal'];
    if ($job['portal'] === 'student') $_SESSION['student_email_verified_user_id'] = (int)$job['user_id'];
    $_POST = $job['payload']; $_POST['csrf_token'] = csrf_token();
    ob_start();
    register_shutdown_function(static function (): void {
        $body = ob_get_clean();
        echo $body . "\n__HTTP_STATUS__" . http_response_code();
    });
    require APP_ROOT . '/' . $job['route'];
    exit(0);
}
ob_start(); require __DIR__ . '/../includes/bootstrap.php'; ob_end_clean();
$expectedDb = 'smart_campus_workflow_test_20261204';
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $expectedDb || APP_ENV !== 'local') {
    fwrite(STDERR, "Refusing to run outside the named local disposable database.\n"); exit(2);
}
function check(bool $ok, string $name): void { echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL; if (!$ok) throw new RuntimeException($name); }
function callApi(string $route, string $portal, int $userId, array $payload, ?int $expectedStatus = 200): array {
    $job = base64_encode(json_encode(compact('route','portal','userId','payload'), JSON_THROW_ON_ERROR));
    $job = base64_encode(json_encode(['route'=>$route,'portal'=>$portal,'user_id'=>$userId,'payload'=>$payload], JSON_THROW_ON_ERROR));
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' dispatch ' . escapeshellarg($job);
    $proc = proc_open($command, [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, dirname(__DIR__));
    fclose($pipes[0]); $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); $code=proc_close($proc);
    $json=json_decode($out,true);
    if (!is_array($json) || http_response_code() === false) { /* Response code is process-local; JSON is authoritative below. */ }
    if (!preg_match('/\n__HTTP_STATUS__(\d+)\s*$/', $out, $statusMatch)) {
        throw new RuntimeException(
            'API response omitted its HTTP status. stdout=' . trim($out)
            . ' stderr=' . trim($err)
        );
    }
    $actualStatus=(int)$statusMatch[1]; $out=preg_replace('/\n__HTTP_STATUS__\d+\s*$/','',$out);
    $json=json_decode($out,true);
    if ($err !== '') error_log(trim($err));
    if (!is_array($json)) throw new RuntimeException('API returned non-JSON: ' . trim($out));
    if ($actualStatus !== $expectedStatus) throw new RuntimeException($route . ': expected HTTP ' . $expectedStatus . ', got ' . $actualStatus . ' (' . ($json['error'] ?? 'no error') . ')');
    return $json;
}
function roleId(PDO $pdo, string $role): int { $s=$pdo->prepare('SELECT role_id FROM roles WHERE role_name=?');$s->execute([$role]);return (int)$s->fetchColumn(); }
function createAccount(PDO $pdo, string $role, string $suffix): int {
    $n=bin2hex(random_bytes(3)); $username='qa_workflow_'.$suffix.'_'.$n; $email=$username.'@example.invalid';
    $s=$pdo->prepare("INSERT INTO users(username,display_name,email,password_hash,role_id,status,email_verified_at,password_changed_at) VALUES(?,?,?,?,?,'ACTIVE',NOW(),NOW())");
    $s->execute([$username,ucfirst($suffix).' QA',$email,password_hash(bin2hex(random_bytes(20)),PASSWORD_DEFAULT),roleId($pdo,$role)]);
    return (int)$pdo->lastInsertId();
}
$studentId=createAccount($pdo,'student','claimant'); $finderId=createAccount($pdo,'student','finder'); $finder2Id=createAccount($pdo,'student','finder2'); $competitorId=createAccount($pdo,'student','competitor'); $officeA=createAccount($pdo,'staff','officea'); $officeB=createAccount($pdo,'security','officeb'); $security=createAccount($pdo,'security','security'); $admin=createAccount($pdo,'admin','admin');
$pdo->prepare("INSERT INTO students(user_id,student_number,first_name,last_name,status,registration_approval_status,security_account_status) VALUES(?,?,?,?,'ENROLLED','APPROVED','APPROVED')")->execute([$studentId,'QA-'.strtoupper(bin2hex(random_bytes(4))),'Test','Claimant']);
$studentNumberStmt=$pdo->prepare('SELECT student_number FROM students WHERE user_id=?');
$studentNumberStmt->execute([$studentId]); $studentNumber=(string)$studentNumberStmt->fetchColumn();
$pdo->prepare("INSERT INTO students(user_id,student_number,first_name,last_name,status,registration_approval_status,security_account_status) VALUES(?,?,?,?,'ENROLLED','APPROVED','APPROVED')")->execute([$finderId,'QA-'.strtoupper(bin2hex(random_bytes(4))),'Test','Finder']);
$pdo->prepare("INSERT INTO students(user_id,student_number,first_name,last_name,status,registration_approval_status,security_account_status) VALUES(?,?,?,?,'ENROLLED','APPROVED','APPROVED')")->execute([$finder2Id,'QA-'.strtoupper(bin2hex(random_bytes(4))),'Test','SecondFinder']);
$pdo->prepare("INSERT INTO students(user_id,student_number,first_name,last_name,status,registration_approval_status,security_account_status) VALUES(?,?,?,?,'ENROLLED','APPROVED','APPROVED')")->execute([$competitorId,'QA-'.strtoupper(bin2hex(random_bytes(4))),'Test','Competitor']);
$pdo->prepare("INSERT INTO student_id_verifications(student_id,verification_status,verification_method,verified_at) SELECT student_id,'VERIFIED','QA_WORKFLOW',NOW() FROM students WHERE user_id IN (?,?,?,?)")
    ->execute([$studentId,$finderId,$finder2Id,$competitorId]);
$qaDocumentPaths = [];
foreach ([$studentId, $finderId, $finder2Id, $competitorId] as $documentUserId) {
    $documentReference = 'identifications/' . bin2hex(random_bytes(16)) . '.png';
    $documentPath = UPLOAD_PATH . DIRECTORY_SEPARATOR . 'identifications' . DIRECTORY_SEPARATOR
        . basename($documentReference);
    if (!is_dir(dirname($documentPath))) mkdir(dirname($documentPath), 0775, true);
    file_put_contents(
        $documentPath,
        base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true)
    );
    $qaDocumentPaths[] = $documentPath;
    $pdo->prepare(
        "INSERT INTO file_metadata
            (file_reference,original_name,mime_type,size_bytes,owner_user_id,visibility)
         VALUES (?, 'qa-document.png', 'image/png', 8, ?, 'PRIVATE')"
    )->execute([$documentReference, $documentUserId]);
    $documentInsert = $pdo->prepare(
        "INSERT INTO identification_documents
            (owner_user_id,subject_role,document_type,file_reference,original_name,mime_type,
             size_bytes,status,visibility,submitted_at,reviewed_at,is_current)
         VALUES (?, 'student', 'STUDENT_ID_FRONT', ?, 'qa-document.png', 'image/png',
                 8, 'VERIFIED', 'PRIVATE', NOW(), NOW(), 1)"
    );
    $documentInsert->execute([$documentUserId, $documentReference]);
}
$claimantStudentId=(int)$pdo->query('SELECT student_id FROM students WHERE user_id='.(int)$studentId)->fetchColumn();
$pdo->prepare("INSERT INTO campus_ids(student_id,id_number,issue_date,expiry_date,status) VALUES(?,?,CURDATE(),DATE_ADD(CURDATE(),INTERVAL 1 YEAR),'ACTIVE')")->execute([$claimantStudentId,'QA-ID-'.strtoupper(bin2hex(random_bytes(4)))]);
$category=(int)$pdo->query('SELECT category_id FROM categories WHERE is_active=1 ORDER BY category_id LIMIT 1')->fetchColumn();
$location=(int)$pdo->query('SELECT location_id FROM locations WHERE is_active=1 ORDER BY location_id LIMIT 1')->fetchColumn();
if (!$category || !$location) throw new RuntimeException('Clone lacks active reference data.');
$now=date('Y-m-d\TH:i');
$lostKey=bin2hex(random_bytes(16)); $duplicateKey=bin2hex(random_bytes(16));
$lostPayload=['category_id'=>$category,'name'=>'QA black wallet','description'=>'Black wallet with stitched star inside.','lost_at'=>$now,'location_id'=>$location,'submission_key'=>$lostKey,'confirm_duplicate'=>'1'];
$lost=callApi('api/lost/create.php','student',$studentId,$lostPayload);
check(!empty($lost['ok']),'Student creates lost report through API');
$lostRetry=callApi('api/lost/create.php','student',$studentId,$lostPayload);
check(!empty($lostRetry['already_submitted']) && $lostRetry['reference']===$lost['reference'],'Retrying the same request returns the saved report without a duplicate');
$duplicatePayload=['category_id'=>$category,'name'=>'QA black wallet','description'=>'Black wallet with stitched star inside.','lost_at'=>$now,'location_id'=>$location,'submission_key'=>$duplicateKey,'confirm_duplicate'=>'1'];
$lostDuplicate=callApi('api/lost/create.php','student',$studentId,$duplicatePayload,409);
check(!empty($lostDuplicate['duplicate_warning']) && count($lostDuplicate['existing_reports'])===1,'Duplicate lost report shows an existing-report warning');
$duplicatePayload['confirm_similar']='1';
$lostSeparate=callApi('api/lost/create.php','student',$studentId,$duplicatePayload);
check(!empty($lostSeparate['ok']) && $lostSeparate['reference'],'Confirmed separate lost report is preserved');
$found=callApi('api/found/create.php','student',$finderId,['category_id'=>$category,'name'=>'QA black wallet','description'=>'Black wallet with stitched star inside.','found_at'=>$now,'location_id'=>$location,'physical_possession'=>'HAS_ITEM','unique_marks'=>'QA hidden star stitching']);
check(!empty($found['ok']),'Student creates found report through API');
$foundDuplicate=callApi('api/found/create.php','student',$finderId,['category_id'=>$category,'name'=>'QA black wallet','description'=>'Black wallet with stitched star inside.','found_at'=>$now,'location_id'=>$location,'physical_possession'=>'HAS_ITEM']);
check(!empty($foundDuplicate['ok']) && $foundDuplicate['reference'],'Duplicate found report submission is preserved for review');
$duplicateFound=callApi('api/found/create.php','student',$finder2Id,['category_id'=>$category,'name'=>'QA black wallet','description'=>'Black wallet with stitched star inside.','found_at'=>$now,'location_id'=>$location,'physical_possession'=>'HAS_ITEM','unique_marks'=>'QA hidden star stitching']);
check(!empty($duplicateFound['ok']),'Second student can submit a separate possible duplicate found report');
$duplicateRow=$pdo->prepare(
    "SELECT d.duplicate_id,d.first_found_report_id,d.second_found_report_id
       FROM found_report_duplicates d
       JOIN found_reports first_report ON first_report.found_report_id=d.first_found_report_id
       JOIN items first_item ON first_item.item_id=first_report.item_id
       JOIN found_reports second_report ON second_report.found_report_id=d.second_found_report_id
       JOIN items second_item ON second_item.item_id=second_report.item_id
      WHERE d.status='POSSIBLE_DUPLICATE'
        AND first_item.reference_code=? AND second_item.reference_code=?
      ORDER BY d.duplicate_id DESC LIMIT 1"
);
$duplicateRow->execute([$found['reference'],$duplicateFound['reference']]);$duplicate=$duplicateRow->fetch();
check(!empty($duplicate),'Duplicate found reports create a review record');
$itemStmt=$pdo->prepare('SELECT i.item_id,fr.found_report_id FROM items i JOIN found_reports fr ON fr.item_id=i.item_id WHERE i.reference_code=?');$itemStmt->execute([$found['reference']]);$item=$itemStmt->fetch();
$merge=callApi('api/found/duplicates.php','office_a',$officeA,['duplicate_id'=>(int)$duplicate['duplicate_id'],'decision'=>'SAME_ITEM','note'=>'Both reports have the same hidden identifying stitching and found details.']);
check(!empty($merge['ok']),'Office A can confirm the found reports refer to one physical item');
$canonical=$pdo->prepare("SELECT fr1.item_id AS first_item_id,fr2.item_id AS second_item_id,fr1.canonical_item_id,fr2.canonical_item_id,fr2.duplicate_status FROM found_reports fr1 JOIN found_reports fr2 ON fr2.found_report_id=? WHERE fr1.found_report_id=?");
$canonical->execute([(int)$duplicate['second_found_report_id'],(int)$duplicate['first_found_report_id']]);$canonicalRow=$canonical->fetch();
check($canonicalRow && (int)$canonicalRow['first_item_id']=== (int)$canonicalRow['second_item_id'] && (int)$canonicalRow['canonical_item_id']===(int)$canonicalRow['first_item_id'] && $canonicalRow['duplicate_status']==='CONFIRMED_DUPLICATE','Duplicate merge uses one canonical item while preserving both reports');
$receipt=callApi('api/items/custody.php','office_a',$officeA,['action'=>'receive','item_id'=>(int)$item['item_id'],'storage_place'=>'QA locked cabinet']);
check(!empty($receipt['ok']),'Office A records physical receipt');
$doubleReceipt=callApi('api/items/custody.php','office_a',$officeA,['action'=>'receive','item_id'=>(int)$item['item_id']],409);
check(empty($doubleReceipt['ok']),'Duplicate receipt is blocked');
$notice=$pdo->prepare("SELECT COUNT(*) FROM notifications WHERE recipient_user_id=? AND type='FOUND_ITEM_RECEIVED'");$notice->execute([$finderId]);check((int)$notice->fetchColumn()===1,'Finder receives receipt notification exactly once');
callApi('api/items/custody.php','office_a',$officeA,['action'=>'status','item_id'=>(int)$item['item_id'],'status'=>'UNDER_REVIEW','reason'=>'Received for verified office review.']);
callApi('api/found/review.php','office_a',$officeA,['action'=>'verify_found','report_id'=>(int)$item['found_report_id'],'notes'=>'QA report verified after physical receipt.']);
callApi('api/items/custody.php','office_a',$officeA,['action'=>'publish','item_id'=>(int)$item['item_id']]);
$lostRow=$pdo->prepare('SELECT lr.lost_report_id FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id WHERE i.reference_code=?');
$lostRow->execute([$lost['reference']]);$lostReportId=(int)$lostRow->fetchColumn();
$matchRow=$pdo->prepare('SELECT match_id,status,score FROM matches WHERE lost_report_id=? AND found_report_id=?');
$matchRow->execute([$lostReportId,(int)$item['found_report_id']]);$match=$matchRow->fetch();
check(!empty($match),'Matching engine creates the lost/found possible match');
check((int)$match['score']>0 && (int)$match['score']<=100,'Matching score is a bounded percentage');
$multipleMatches=$pdo->prepare("SELECT COUNT(*) FROM matches WHERE found_report_id=? AND status<>'REJECTED'");
$multipleMatches->execute([(int)$item['found_report_id']]);
check((int)$multipleMatches->fetchColumn()>=2,'One found report can match multiple distinct lost reports');
$possibleNotice=$pdo->prepare("SELECT COUNT(*) FROM notifications WHERE recipient_user_id=? AND type='POSSIBLE_MATCH'");
$possibleNotice->execute([$studentId]);
check((int)$possibleNotice->fetchColumn()>0,'Possible-match notification is persisted for the reporting student');
$matchAudit=$pdo->prepare("SELECT COUNT(*) FROM audit_logs WHERE entity_type='match' AND entity_id=? AND action='MATCH_CREATED'");
$matchAudit->execute([(int)$match['match_id']]);
check((int)$matchAudit->fetchColumn()>0,'Automatic match generation is audited');

$triggerToken=strtoupper(bin2hex(random_bytes(3)));
$triggerLost=callApi('api/lost/create.php','student',$competitorId,[
    'category_id'=>$category,'name'=>'aide '.$triggerToken,
    'description'=>'qzx '.$triggerToken.' brt',
    'lost_at'=>$now,'location_id'=>$location,'submission_key'=>bin2hex(random_bytes(16)),'confirm_duplicate'=>'1'
]);
$triggerLostRow=$pdo->prepare(
    "SELECT lr.lost_report_id,i.item_id FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id WHERE i.reference_code=?"
);
$triggerLostRow->execute([$triggerLost['reference']]);$triggerLostRecord=$triggerLostRow->fetch();
$pdo->prepare("UPDATE items SET status='UNCLAIMED' WHERE item_id=?")->execute([(int)$triggerLostRecord['item_id']]);
$triggerFound=callApi('api/found/create.php','student',$finder2Id,[
    'category_id'=>$category,'name'=>'AIDE   '.$triggerToken,
    'description'=>'plm '.$triggerToken.' vwx',
    'found_at'=>$now,'location_id'=>$location,'physical_possession'=>'HAS_ITEM'
]);
$triggerFoundRow=$pdo->prepare(
    "SELECT fr.found_report_id FROM found_reports fr JOIN items i ON i.item_id=fr.item_id WHERE i.reference_code=?"
);
$triggerFoundRow->execute([$triggerFound['reference']]);$triggerFoundId=(int)$triggerFoundRow->fetchColumn();
$triggerPair=$pdo->prepare('SELECT match_id,status,score FROM matches WHERE lost_report_id=? AND found_report_id=?');
$triggerPair->execute([(int)$triggerLostRecord['lost_report_id'],$triggerFoundId]);
check(!$triggerPair->fetch(),'Ineligible Lost Report is not matched when the Found Report is filed');
$pdo->prepare("UPDATE items SET status='REPORTED' WHERE item_id=?")->execute([(int)$triggerLostRecord['item_id']]);
$verification=callApi('api/found/review.php','office_a',$officeA,[
    'report_id'=>$triggerFoundId,'action'=>'verify_found'
]);
$triggerPair->execute([(int)$triggerLostRecord['lost_report_id'],$triggerFoundId]);
$triggerMatch=$triggerPair->fetch();
check(!empty($verification['ok']) && $triggerMatch && $triggerMatch['status']==='POSSIBLE',
    'Verifying a Found Report generates a candidate for newly eligible Lost Reports');
check((int)$triggerMatch['score']>0 && (int)$triggerMatch['score']<=100,
    'Normalized candidate score is a bounded percentage');
$triggerNotice=$pdo->prepare("SELECT COUNT(*) FROM notifications WHERE recipient_user_id=? AND type='POSSIBLE_MATCH'");
$triggerNotice->execute([$competitorId]);
$triggerNoticeCount=(int)$triggerNotice->fetchColumn();
check($triggerNoticeCount>0,'Verification-triggered candidate notifies the correct Lost Report owner');
$pdo->prepare("UPDATE items SET name='unrelated object',description='No shared identifying details are recorded.' WHERE item_id=(SELECT item_id FROM found_reports WHERE found_report_id=?)")
    ->execute([$triggerFoundId]);
$refreshCreated=run_matching_for_found($triggerFoundId);
$triggerPair->execute([(int)$triggerLostRecord['lost_report_id'],$triggerFoundId]);
$refreshedTriggerMatch=$triggerPair->fetch();
$triggerNotice->execute([$competitorId]);
check($refreshCreated===0 && $refreshedTriggerMatch && $refreshedTriggerMatch['status']==='POSSIBLE'
    && (int)$refreshedTriggerMatch['score']<(int)$triggerMatch['score']
    && (int)$triggerNotice->fetchColumn()===$triggerNoticeCount,
    'Refreshing a proposed candidate updates its score without duplicating notifications');
callApi('api/matches/review.php','office_a',$officeA,['match_id'=>(int)$triggerMatch['match_id'],'decision'=>'START_REVIEW']);
$triggerState=$pdo->prepare('SELECT status,review_started_at FROM matches WHERE match_id=?');
$triggerState->execute([(int)$triggerMatch['match_id']]);$triggerReview=$triggerState->fetch();
check($triggerReview && $triggerReview['status']==='UNDER_REVIEW' && $triggerReview['review_started_at'],
    'Staff A can start review and the state persists');
callApi('api/matches/review.php','office_a',$officeA,[
    'match_id'=>(int)$triggerMatch['match_id'],'decision'=>'REQUEST_INFORMATION',
    'reason'=>'Please provide one private identifying detail for comparison.'
]);
$triggerInfo=$pdo->prepare('SELECT status,review_notes FROM matches WHERE match_id=?');
$triggerInfo->execute([(int)$triggerMatch['match_id']]);$triggerInfoState=$triggerInfo->fetch();
$infoNotice=$pdo->prepare("SELECT COUNT(*) FROM notifications WHERE recipient_user_id=? AND type='MATCH_INFORMATION_REQUESTED'");
$infoNotice->execute([$competitorId]);
check($triggerInfoState && $triggerInfoState['status']==='UNDER_REVIEW'
    && $triggerInfoState['review_notes']==='Please provide one private identifying detail for comparison.'
    && (int)$infoNotice->fetchColumn()>0,'Request Information saves review notes and notifies the Lost Report owner');
callApi('api/matches/review.php','office_a',$officeA,[
    'match_id'=>(int)$triggerMatch['match_id'],'decision'=>'REJECTED',
    'reason'=>'The reported distinguishing details do not match.'
]);
$triggerState->execute([(int)$triggerMatch['match_id']]);$triggerRejected=$triggerState->fetch();
check($triggerRejected && $triggerRejected['status']==='REJECTED','Staff A can reject a candidate and the decision persists');
$triggerLostStatus=$pdo->prepare('SELECT status FROM lost_reports WHERE lost_report_id=?');
$triggerLostStatus->execute([(int)$triggerLostRecord['lost_report_id']]);
check($triggerLostStatus->fetchColumn()==='OPEN','Rejecting the last candidate reopens the Lost Report');
$rerunCount=run_matching_for_found($triggerFoundId);
$triggerPair->execute([(int)$triggerLostRecord['lost_report_id'],$triggerFoundId]);
$triggerAfterRefresh=$triggerPair->fetch();
check($rerunCount===0 && $triggerAfterRefresh && $triggerAfterRefresh['status']==='REJECTED',
    'Refreshing candidates neither duplicates nor overwrites a rejected decision');

callApi('api/matches/review.php','office_a',$officeA,['match_id'=>(int)$match['match_id'],'decision'=>'CONFIRMED']);
$claim=callApi('api/claims/create.php','student',$studentId,['found_report_id'=>(int)$item['found_report_id'],'match_id'=>(int)$match['match_id'],'evidence_notes'=>'I can identify the hidden stitched star and describe the wallet contents.','claim_declaration'=>'1']);
check(!empty($claim['ok']),'Student submits ownership claim');
$claimState=$pdo->prepare('SELECT status FROM claims WHERE claim_id=?');$claimState->execute([(int)$claim['claim_id']]);
check($claimState->fetchColumn()==='PENDING','A matching score alone does not approve or release an item');
$officeClaimNotice=$pdo->prepare("SELECT COUNT(*) FROM notifications WHERE recipient_user_id=? AND type='NEW_CLAIM'");
$officeClaimNotice->execute([$officeA]);
check((int)$officeClaimNotice->fetchColumn()>0,'Office A receives a persistent new-claim notification');
$studentReviewDenied=callApi('api/claims/review.php','student',$studentId,['claim_id'=>(int)$claim['claim_id'],'decision'=>'APPROVED','reason'=>'Attempted self-approval in QA.'],403);
check(empty($studentReviewDenied['ok']),'Student cannot approve an ownership claim');
$competingClaim=callApi('api/claims/create.php','student',$competitorId,['found_report_id'=>(int)$item['found_report_id'],'evidence_notes'=>'Competing claimant can identify the item details and supporting ownership evidence.','claim_declaration'=>'1'],409);
check(empty($competingClaim['ok']),'A student without a confirmed match on their own Lost Report cannot claim the item');
$invalidClaim=callApi('api/claims/create.php','student',$finderId,['found_report_id'=>(int)$item['found_report_id'],'evidence_notes'=>'no','claim_declaration'=>'1'],422);
check(empty($invalidClaim['ok']),'Insufficient ownership evidence is rejected');
callApi('api/claims/review.php','office_a',$officeA,['claim_id'=>(int)$claim['claim_id'],'decision'=>'START_REVIEW','reason'=>'Reviewing the ownership details.']);
callApi('api/claims/review.php','office_a',$officeA,['claim_id'=>(int)$claim['claim_id'],'decision'=>'MORE_INFO','reason'=>'Provide a purchase receipt or serial number for the item.']);
$evidenceResponse=callApi('api/claims/respond.php','student',$studentId,['claim_id'=>(int)$claim['claim_id'],'evidence_notes'=>'The wallet purchase receipt shows the exact serial and the stitched star identifying mark.']);
check(!empty($evidenceResponse['ok']),'Student can respond with additional evidence and reopen the claim for review');
callApi('api/claims/review.php','office_a',$officeA,['claim_id'=>(int)$claim['claim_id'],'decision'=>'APPROVED','reason'=>'The private identifying detail matches.']);
$again=callApi('api/claims/review.php','office_a',$officeA,['claim_id'=>(int)$claim['claim_id'],'decision'=>'APPROVED','reason'=>'Repeated approval check.'],409);check(empty($again['ok']),'Duplicate approval is rejected');
$task=$pdo->prepare('SELECT task_id FROM handover_tasks WHERE claim_id=?');$task->execute([(int)$claim['claim_id']]);$taskId=(int)$task->fetchColumn();$count=$pdo->prepare('SELECT COUNT(*) FROM handover_tasks WHERE claim_id=?');$count->execute([(int)$claim['claim_id']]);check((int)$count->fetchColumn()===1,'Approval creates exactly one handover task');
$adminDecision=$pdo->prepare("SELECT admin_approval_status,admin_approved_by FROM claims WHERE claim_id=?");$adminDecision->execute([(int)$claim['claim_id']]);$adminDecisionRow=$adminDecision->fetch();
check($adminDecisionRow && $adminDecisionRow['admin_approval_status']==='NOT_REQUIRED' && $adminDecisionRow['admin_approved_by']===null,'Staff approval does not add an Admin approval stage');
$adminApprovalAttempt=callApi('api/admin/next-stage-approval.php','admin',$admin,['claim_id'=>(int)$claim['claim_id'],'action'=>'APPROVE','reason'=>'QA confirms Admin is not an ordinary claim approver.'],410);
check(empty($adminApprovalAttempt['ok']),'The deprecated Admin claim-approval route cannot change ordinary claim status');
$premature=callApi('api/releases/create.php','office_b',$officeB,['claim_id'=>(int)$claim['claim_id'],'student_acknowledged'=>'1','physical_handover_confirmed'=>'1'],409);check(empty($premature['ok']),'Release remains blocked until required identity and item verification is complete');
callApi('api/handover/appointment.php','office_b',$officeB,['claim_id'=>(int)$claim['claim_id'],'action'=>'RECEIVE'],200);
callApi('api/collection/mark-ready.php','office_a',$officeA,['claim_id'=>(int)$claim['claim_id'],'notes'=>'QA item custody confirmed.']);
$request=$pdo->prepare("SELECT request_id FROM collection_requests cr JOIN handover_tasks ht ON ht.task_id=cr.task_id WHERE ht.claim_id=? ORDER BY cr.request_id DESC LIMIT 1");
$request->execute([(int)$claim['claim_id']]); $requestId=(int)$request->fetchColumn();
$arrivalDenied=callApi('api/collection/walkin-action.php','office_a',$officeA,['request_id'=>$requestId,'action'=>'ARRIVED','reason'=>''],403);
check(empty($arrivalDenied['ok']),'Staff A cannot record the student arrival');
callApi('api/collection/walkin-action.php','security',$security,['request_id'=>$requestId,'action'=>'ARRIVED','reason'=>'']);
callApi('api/students/verify.php','office_b',$officeB,['claim_id'=>(int)$claim['claim_id'],'student_number'=>$studentNumber,'method'=>'CAMPUS_ID_IN_PERSON','result'=>'VERIFIED','reason'=>'In-person ID checks passed.','physical_id_present'=>'1','name_matches'=>'1','student_id_matches'=>'1','claimant_matches'=>'1']);
callApi('api/items/verify-release.php','office_b',$officeB,['claim_id'=>(int)$claim['claim_id'],'result'=>'VERIFIED','reason'=>'','item_present'=>'1','description_matches'=>'1','appearance_matches'=>'1','identifying_marks_match'=>'1','ready_for_release'=>'1']);
$release=callApi('api/releases/create.php','office_b',$officeB,['claim_id'=>(int)$claim['claim_id'],'student_acknowledged'=>'1','physical_handover_confirmed'=>'1','remarks'=>'QA handover complete']);
check(!empty($release['ok']),'Office B completes verified handover');
$dupRelease=callApi('api/releases/create.php','office_b',$officeB,['claim_id'=>(int)$claim['claim_id'],'student_acknowledged'=>'1','physical_handover_confirmed'=>'1'],409);check(empty($dupRelease['ok']),'Duplicate release is blocked');
$state=$pdo->prepare("SELECT c.status,i.status AS item_status,ht.status AS task_status,rt.release_id,cu.status AS custody_status FROM claims c JOIN found_reports fr ON fr.found_report_id=c.found_report_id JOIN items i ON i.item_id=fr.item_id JOIN handover_tasks ht ON ht.claim_id=c.claim_id JOIN release_transactions rt ON rt.claim_id=c.claim_id JOIN custody_records cu ON cu.item_id=i.item_id WHERE c.claim_id=?");$state->execute([(int)$claim['claim_id']]);$final=$state->fetch();
check($final && $final['status']==='COMPLETED' && $final['item_status']==='RELEASED' && $final['task_status']==='COMPLETED' && $final['custody_status']==='RELEASED','Claim, inventory, custody and handover finish consistently');
$verificationCount=$pdo->prepare('SELECT (SELECT COUNT(*) FROM identity_verifications WHERE claim_id=? AND result=\'VERIFIED\') + (SELECT COUNT(*) FROM item_verifications WHERE claim_id=? AND result=\'VERIFIED\')');
$verificationCount->execute([(int)$claim['claim_id'],(int)$claim['claim_id']]);
check((int)$verificationCount->fetchColumn()===2,'Office B identity and physical-item verification records are persisted');
$releaseCount=$pdo->prepare('SELECT COUNT(*) FROM release_transactions WHERE item_id=?');$releaseCount->execute([(int)$item['item_id']]);
check((int)$releaseCount->fetchColumn()===1,'Exactly one successful release transaction exists for the physical item');
$lostState=$pdo->prepare("SELECT lr.status,lr.resolution_method,lr.resolution_date FROM lost_reports lr JOIN matches m ON m.lost_report_id=lr.lost_report_id WHERE m.found_report_id=? AND m.status='CONFIRMED' AND lr.reporter_user_id=? ORDER BY lr.lost_report_id DESC LIMIT 1");
$lostState->execute([(int)$item['found_report_id'],$studentId]);$lostFinal=$lostState->fetch();
check($lostFinal && $lostFinal['status']==='RESOLVED' && $lostFinal['resolution_method']==='ITEM_RETURNED' && $lostFinal['resolution_date'], 'Successful handover resolves the linked lost report with a recovery record');
$supportingState=$pdo->prepare("SELECT fr.status,fr.resolution_method,ril.link_role FROM found_reports fr JOIN report_item_links ril ON ril.report_type='FOUND' AND ril.report_id=fr.found_report_id WHERE fr.found_report_id=?");
$supportingState->execute([(int)$duplicate['second_found_report_id']]);$supporting=$supportingState->fetch();
check($supporting && $supporting['link_role']==='SUPPORTING' && $supporting['status']==='RESOLVED' && $supporting['resolution_method']==='LINKED_TO_EXISTING_ITEM','Supporting found report remains preserved and is marked linked to the existing item');
$selfLost=callApi('api/lost/create.php','student',$studentId,['category_id'=>$category,'name'=>'QA self recovered item','description'=>'A personal recovery test item.','lost_at'=>date('Y-m-d\TH:i'),'location_id'=>$location,'submission_key'=>bin2hex(random_bytes(16)),'confirm_duplicate'=>'1']);
$selfId=$pdo->prepare("SELECT lr.lost_report_id FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id WHERE i.reference_code=?");$selfId->execute([$selfLost['reference']]);$selfLostId=(int)$selfId->fetchColumn();
$selfRecovery=callApi('api/lost/self-recovery.php','student',$studentId,['lost_report_id'=>$selfLostId,'confirmation'=>'1','recovered_at'=>date('Y-m-d\TH:i'),'where_found'=>'My locker','notes'=>'Confirmed physically in hand.']);
check(!empty($selfRecovery['ok']),'Student can record a conflict-free self-recovery');
$selfState=$pdo->prepare("SELECT status,resolution_method FROM lost_reports WHERE lost_report_id=?");$selfState->execute([$selfLostId]);$selfFinal=$selfState->fetch();
check($selfFinal && $selfFinal['status']==='RESOLVED' && $selfFinal['resolution_method']==='SELF_RECOVERED','Self-recovery preserves the report and records the resolution method');
$denied=callApi('api/claims/review.php','office_b',$officeB,['claim_id'=>(int)$claim['claim_id'],'decision'=>'APPROVED','reason'=>'Permission check attempt.'],403);check(empty($denied['ok']),'Office B cannot approve ownership claims');
foreach ($qaDocumentPaths as $qaDocumentPath) {
    if (is_file($qaDocumentPath)) unlink($qaDocumentPath);
}
echo "SUMMARY lost_report={$lost['reference']} found_report={$found['reference']} claim={$claim['claim_id']} task={$taskId} release={$release['release_id']}\n";



