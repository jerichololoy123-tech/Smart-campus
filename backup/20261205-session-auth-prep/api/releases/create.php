<?php
/** POST /api/releases/create.php — Campus Security records a completed physical handover. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['security'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();
if (($U['role_name'] ?? '') !== 'security' || !user_has_permission('item.release')) {
    json_response(['ok' => false, 'error' => 'Only an authorized Campus Security officer can complete handovers.'], 403);
}
$claimId = filter_var($in['claim_id'] ?? null, FILTER_VALIDATE_INT);
$remarks = trim((string)($in['remarks'] ?? ''));
if (!$claimId || $claimId < 1 || mb_strlen($remarks) > 255) {
    json_response(['ok' => false, 'error' => 'Choose a valid claim and keep remarks under 255 characters.'], 422);
}
if (($in['student_acknowledged'] ?? '') !== '1') {
    json_response(['ok' => false, 'error' => 'Record the student acknowledgement of the handover.'], 422);
}
if (($in['physical_handover_confirmed'] ?? '') !== '1') {
    json_response(['ok' => false, 'error' => 'Confirm that the item was physically handed to the student before recording the release.'], 422);
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT c.claim_id, c.status AS claim_status, c.admin_approval_status, c.claimant_user_id, c.match_id,
                c.ownership_assessment, c.identity_verified, c.identity_verification_status,
                fr.found_report_id, fr.status AS found_status, fr.review_status, fr.finder_user_id,
                i.item_id, i.kind, i.name AS item_name, i.reference_code, i.status AS item_status,
                m.status AS match_status, lr.lost_report_id AS matched_lost_report_id,
                lr.reporter_user_id AS matched_owner_user_id, lr.status AS lost_status,
                owner.status AS matched_owner_account_status, owner_role.role_name AS matched_owner_role,
                s.student_id, s.first_name, s.last_name, s.student_number, s.status AS student_status,
                (SELECT ci.expiry_date FROM campus_ids ci
                  WHERE ci.student_id=s.student_id AND ci.status='ACTIVE'
                  ORDER BY ci.campus_id DESC LIMIT 1) AS campus_id_expiry,
                EXISTS (SELECT 1 FROM campus_ids ci
                         WHERE ci.student_id=s.student_id AND ci.status='ACTIVE') AS active_campus_id,
                EXISTS (SELECT 1 FROM custody_records cu
                         JOIN users receiver ON receiver.user_id=cu.received_by
                         JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
                         WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
                           AND receiver_role.role_name='staff') AS in_custody
           FROM claims c
           JOIN found_reports fr ON fr.found_report_id=c.found_report_id
           JOIN items i ON i.item_id=fr.item_id
           LEFT JOIN matches m ON m.match_id=c.match_id AND m.found_report_id=fr.found_report_id
           LEFT JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
           LEFT JOIN users owner ON owner.user_id=lr.reporter_user_id
           LEFT JOIN roles owner_role ON owner_role.role_id=owner.role_id
           JOIN students s ON s.user_id=c.claimant_user_id
          WHERE c.claim_id=? FOR UPDATE"
    );
    $stmt->execute([$claimId]);
    $claim = $stmt->fetch();
    if (!$claim) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'That claim no longer exists.'], 404);
    }

    $taskStmt = $pdo->prepare("SELECT task_id,item_id,received_by,status,received_at FROM handover_tasks WHERE claim_id=? FOR UPDATE");
    $taskStmt->execute([$claimId]);
    $handoverTask = $taskStmt->fetch();
    if (!$handoverTask || (int)$handoverTask['item_id'] !== (int)$claim['item_id']) {
        $pdo->rollBack();
        json_response(['ok'=>false,'error'=>'No valid handover task is linked to this claim and item.'],409);
    }
    $existingRelease = $pdo->prepare('SELECT 1 FROM release_transactions WHERE claim_id=? OR item_id=? LIMIT 1');
    $existingRelease->execute([$claimId, $claim['item_id']]);
    if ($claim['claim_status'] === 'COMPLETED' || $claim['claim_status'] === 'RELEASED'
        || $handoverTask['status'] === 'COMPLETED' || $existingRelease->fetchColumn()) {
        $pdo->rollBack();
        json_response(['ok'=>false,'error'=>'This handover is already completed and cannot be recorded again.'],409);
    }
    if (!in_array($claim['admin_approval_status'], ['APPROVED', 'NOT_REQUIRED'], true)
        || $claim['claim_status'] !== 'READY_FOR_RELEASE') {
        $pdo->rollBack();
        json_response(['ok'=>false,'error'=>'Staff A approval must be recorded before Security can complete the handover.'],409);
    }
    if ($handoverTask['status'] !== 'IN_COLLECTION' || !$handoverTask['received_at']) {
        $pdo->rollBack();
        json_response(['ok'=>false,'error'=>'Campus Security must record the student arrival and begin verification before completing the handover.'],409);
    }

    $arrivalStmt = $pdo->prepare(
        "SELECT cr.request_id,cr.arrived_at,cr.assigned_officer_user_id,
                arrival_role.role_name AS arrival_role,assigned_role.role_name AS assigned_role
           FROM collection_requests cr
           LEFT JOIN users arrival_user ON arrival_user.user_id=cr.arrived_by
           LEFT JOIN roles arrival_role ON arrival_role.role_id=arrival_user.role_id
           LEFT JOIN users assigned_user ON assigned_user.user_id=cr.assigned_officer_user_id
           LEFT JOIN roles assigned_role ON assigned_role.role_id=assigned_user.role_id
          WHERE cr.task_id=? AND cr.status='UNDER_VERIFICATION'
          ORDER BY cr.request_id DESC LIMIT 1 FOR UPDATE"
    );
    $arrivalStmt->execute([$handoverTask['task_id']]);
    $arrival = $arrivalStmt->fetch();
    if (!$arrival) {
        $pdo->rollBack();
        json_response(['ok'=>false,'error'=>'Staff A must record the student arrival and start verification before release.'],409);
    }
    if (!$arrival['arrived_at'] || $arrival['arrival_role'] !== 'security') {
        $pdo->rollBack();
        json_response(['ok'=>false,'error'=>'Campus Security must record the walk-in arrival before Staff A completes the return.'],409);
    }
    if ($arrival['assigned_role'] === 'security'
        && (int)$arrival['assigned_officer_user_id'] !== (int)$U['user_id']) {
        $pdo->rollBack();
        json_response(['ok'=>false,'error'=>'This handover is assigned to another Staff A officer.'],403);
    }

    $stmt = $pdo->prepare(
        "SELECT iv.result, iv.physical_id_present, iv.name_matches,
                iv.student_id_matches, iv.claimant_matches
           FROM identity_verifications iv
           JOIN users u ON u.user_id=iv.verifier_user_id
           JOIN roles r ON r.role_id=u.role_id
          WHERE iv.claim_id=? AND r.role_name='security'
          ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1"
    );
    $stmt->execute([$claimId]);
    $identity = $stmt->fetch();

    $stmt = $pdo->prepare(
        "SELECT iv.result, iv.item_present, iv.description_matches, iv.appearance_matches,
                iv.identifying_marks_match, iv.ready_for_release
           FROM item_verifications iv
           JOIN users u ON u.user_id=iv.verifier_user_id
           JOIN roles r ON r.role_id=u.role_id
          WHERE iv.claim_id=? AND r.role_name='security'
          ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1"
    );
    $stmt->execute([$claimId]);
    $itemCheck = $stmt->fetch();

    $identityOk = $identity && $identity['result'] === 'VERIFIED'
        && (int)$identity['physical_id_present'] === 1
        && (int)$identity['name_matches'] === 1
        && (int)$identity['student_id_matches'] === 1
        && (int)$identity['claimant_matches'] === 1
        && (int)$claim['identity_verified'] === 1
        && $claim['identity_verification_status'] === 'VERIFIED';
    $itemOk = $itemCheck && $itemCheck['result'] === 'VERIFIED'
        && (int)$itemCheck['item_present'] === 1
        && (int)$itemCheck['description_matches'] === 1
        && (int)$itemCheck['appearance_matches'] === 1
        && (int)$itemCheck['identifying_marks_match'] === 1
        && (int)$itemCheck['ready_for_release'] === 1;

    if ($claim['claim_status'] !== 'READY_FOR_RELEASE'
        || !in_array($claim['admin_approval_status'], ['APPROVED', 'NOT_REQUIRED'], true)
        || $claim['ownership_assessment'] !== 'SUFFICIENT'
        || $claim['kind'] !== 'FOUND'
        || (int)$claim['claimant_user_id'] === (int)$claim['finder_user_id']
        || $claim['review_status'] !== 'VERIFIED'
        || $claim['match_status'] !== 'CONFIRMED'
        || (int)$claim['matched_owner_user_id'] !== (int)$claim['claimant_user_id']
        || $claim['matched_owner_account_status'] !== 'ACTIVE'
        || $claim['matched_owner_role'] !== 'student'
        || !in_array($claim['lost_status'], ['OPEN','MATCHED'], true)
        || !in_array($claim['found_status'], ['OPEN', 'MATCHED'], true)
        || $claim['item_status'] !== 'READY_FOR_RELEASE'
        || !(int)$claim['in_custody']) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Only an Staff-approved item in authorized office custody can be handed over.'], 409);
    }
    $conflictStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM claims c
          JOIN found_reports fr ON fr.found_report_id=c.found_report_id
          WHERE fr.item_id=? AND c.claim_id<>?
            AND c.status IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE')
          FOR UPDATE"
    );
    $conflictStmt->execute([$claim['item_id'], $claimId]);
    if ((int)$conflictStmt->fetchColumn() > 0) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This item has competing claims. Release is blocked until Staff resolves all other claims.'], 409);
    }
    if (!$identityOk || !$itemOk || $claim['student_status'] !== 'ENROLLED'
        || !(int)$claim['active_campus_id']
        || ($claim['campus_id_expiry'] && $claim['campus_id_expiry'] < date('Y-m-d'))) {
        $pdo->rollBack();
        $missing = [];
        if (!$identityOk) $missing[] = 'Campus Security student ID verification has not passed';
        if (!$itemOk) $missing[] = 'Campus Security physical item verification has not passed';
        if ($claim['student_status'] !== 'ENROLLED' || !(int)$claim['active_campus_id']
            || ($claim['campus_id_expiry'] && $claim['campus_id_expiry'] < date('Y-m-d'))) {
            $missing[] = 'The student must be enrolled and have a current campus ID';
        }
        json_response(['ok' => false, 'error' => implode('. ', $missing) . '.'], 409);
    }

    $stmt = $pdo->prepare("SELECT 1 FROM release_transactions WHERE claim_id=? OR item_id=? LIMIT 1");
    $stmt->execute([$claimId, $claim['item_id']]);
    if ($stmt->fetchColumn()) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'A handover is already recorded for this item.'], 409);
    }

    $custodyStmt = $pdo->prepare(
        "SELECT cu.custody_id,cu.received_by,receiver_role.role_name
           FROM custody_records cu
           LEFT JOIN users receiver ON receiver.user_id=cu.received_by
           LEFT JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
          WHERE cu.item_id=? AND cu.status='IN_CUSTODY'
          FOR UPDATE"
    );
    $custodyStmt->execute([$claim['item_id']]);
    $activeCustody = $custodyStmt->fetchAll();
    if (count($activeCustody) !== 1
        || $activeCustody[0]['role_name'] !== 'staff') {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Handover requires exactly one active authorized office custody record.'], 409);
    }
    if ((int)$handoverTask['received_by'] !== (int)$activeCustody[0]['received_by']) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'The handover receipt must identify the Staff A employee who physically received the item.'], 409);
    }

    $lostStmt = $pdo->prepare(
        "SELECT COALESCE(
            (SELECT m.lost_report_id FROM matches m WHERE m.match_id=?),
            (SELECT m.lost_report_id FROM matches m WHERE m.found_report_id=? ORDER BY m.match_id DESC LIMIT 1)
        )"
    );
    $lostStmt->execute([(int)$claim['match_id'], (int)$claim['found_report_id']]);
    $lostReportId = (int)$lostStmt->fetchColumn();
    $foundStmt = $pdo->prepare("SELECT found_report_id FROM found_reports WHERE item_id=? ORDER BY found_report_id");
    $foundStmt->execute([$claim['item_id']]);
    $foundReportIds = implode(',', array_map('intval', $foundStmt->fetchAll(PDO::FETCH_COLUMN)));
    $identityAtStmt = $pdo->prepare("SELECT iv.verified_at FROM identity_verifications iv JOIN users u ON u.user_id=iv.verifier_user_id JOIN roles r ON r.role_id=u.role_id WHERE iv.claim_id=? AND iv.result='VERIFIED' AND r.role_name='security' ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1");
    $identityAtStmt->execute([$claimId]);
    $identityVerifiedAt = $identityAtStmt->fetchColumn() ?: null;
    $itemAtStmt = $pdo->prepare("SELECT iv.verified_at FROM item_verifications iv JOIN users u ON u.user_id=iv.verifier_user_id JOIN roles r ON r.role_id=u.role_id WHERE iv.claim_id=? AND iv.result='VERIFIED' AND r.role_name='security' ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1");
    $itemAtStmt->execute([$claimId]);
    $itemVerifiedAt = $itemAtStmt->fetchColumn() ?: null;
    $pdo->prepare(
        "INSERT INTO release_transactions
            (claim_id,item_id,lost_report_id,found_report_ids,identity_verified_at,physical_verified_at,
             student_id,staff_user_id,remarks,handover_notes,student_acknowledged,physical_handover_confirmed)
         VALUES (?,?,?,?,?,?,?,?,?,?,1,1)"
    )->execute([
        $claimId, $claim['item_id'], $lostReportId ?: null, $foundReportIds ?: null,
        $identityVerifiedAt, $itemVerifiedAt,
        $claim['student_id'], $U['user_id'], $remarks ?: null, $remarks ?: null,
    ]);
    $releaseId = (int)$pdo->lastInsertId();
    audit('SECURITY_HANDOVER_COMPLETED','release',$releaseId,null,[
        'claim_id'=>(int)$claimId,
        'claim_reference'=>claim_reference((int)$claimId),
        'found_report_id'=>(int)$claim['found_report_id'],
        'item_reference'=>$claim['reference_code'],
        'lost_report_id'=>(int)$claim['matched_lost_report_id'],
        'handover_task_id'=>(int)$handoverTask['task_id'],
        'receiving_user_id'=>(int)$claim['claimant_user_id'],
        'completing_security_user_id'=>(int)$U['user_id'],
    ]);

    $itemUpdate = $pdo->prepare("UPDATE items SET status='RELEASED' WHERE item_id=? AND status='READY_FOR_RELEASE'");
    $itemUpdate->execute([$claim['item_id']]);
    if ($itemUpdate->rowCount() !== 1) {
        throw new RuntimeException('The item was no longer ready for physical handover.');
    }
    $pdo->prepare(
        "UPDATE found_reports
            SET status='RELEASED', resolved_at=NOW(),
                resolution_method='ITEM_ACCEPTED_AND_RETURNED_TO_OWNER',
                resolution_note='The physical item was returned to the verified claimant.'
          WHERE found_report_id=?"
    )->execute([$claim['found_report_id']]);
    $pdo->prepare(
        "UPDATE found_reports fr
           JOIN report_item_links ril ON ril.report_type='FOUND' AND ril.report_id=fr.found_report_id
            SET fr.status='RESOLVED', fr.resolved_at=NOW(),
                fr.resolution_method='LINKED_TO_EXISTING_ITEM',
                fr.resolution_note='Linked supporting found report; the physical surrender was not attributed to this reporter.'
          WHERE fr.item_id=? AND ril.link_role='SUPPORTING'"
    )->execute([$claim['item_id']]);
    $custodyUpdate = $pdo->prepare(
        "UPDATE custody_records SET status='RELEASED', released_at=NOW()
          WHERE custody_id=? AND status='IN_CUSTODY'"
    );
    $custodyUpdate->execute([$activeCustody[0]['custody_id']]);
    if ($custodyUpdate->rowCount() !== 1) {
        throw new RuntimeException('The active custody record changed during handover.');
    }
    audit('CUSTODY_RELEASED', 'custody', (int)$activeCustody[0]['custody_id'], 'IN_CUSTODY', 'RELEASED');
    $claimUpdate = $pdo->prepare("UPDATE claims SET status='COMPLETED' WHERE claim_id=? AND status='READY_FOR_RELEASE'");
    $claimUpdate->execute([$claimId]);
    $taskUpdate = $pdo->prepare("UPDATE handover_tasks SET status='COMPLETED',completed_at=NOW() WHERE task_id=? AND status='IN_COLLECTION'");
    $taskUpdate->execute([$handoverTask['task_id']]);
    $collectionUpdate = $pdo->prepare("UPDATE collection_requests SET status='COMPLETED',completed_at=NOW() WHERE task_id=? AND status='UNDER_VERIFICATION'");
    $collectionUpdate->execute([$handoverTask['task_id']]);
    if ($claimUpdate->rowCount() !== 1 || $taskUpdate->rowCount() !== 1 || $collectionUpdate->rowCount() !== 1) {
        throw new RuntimeException('The claim, handover, or arrival state changed before completion.');
    }
    record_claim_history((int)$claimId, 'HANDOVER_COMPLETED', 'READY_FOR_RELEASE', 'COMPLETED',
        $remarks ?: 'Physical item handed to the verified claimant.');

    $stmt = $pdo->prepare(
        "SELECT claim_id, claimant_user_id, status FROM claims
          WHERE found_report_id=? AND claim_id<>?
            AND status IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE')
          FOR UPDATE"
    );
    $stmt->execute([$claim['found_report_id'], $claimId]);
    foreach ($stmt->fetchAll() as $otherClaim) {
        $pdo->prepare(
            "UPDATE claims SET status='REJECTED',
                    decision_reason='The item was handed over to another approved claimant.',
                    reviewed_by=?, reviewed_at=NOW()
              WHERE claim_id=?"
        )->execute([$U['user_id'], $otherClaim['claim_id']]);
        record_claim_history((int)$otherClaim['claim_id'], 'ITEM_HANDED_OVER_TO_ANOTHER_CLAIMANT',
            $otherClaim['status'], 'REJECTED', 'The item was handed over to another approved claimant.');
        notify((int)$otherClaim['claimant_user_id'], 'CLAIM_CLOSED_ITEM_RELEASED',
            'Claim closed because the item was released',
            'The item was handed over to another approved claimant. Contact the Lost & Found Office if you need help.',
            APP_URL . '/student/my-claims.php#claim-' . (int)$otherClaim['claim_id']);
    }

    $pdo->prepare(
        "UPDATE lost_reports lr
           JOIN matches m ON m.lost_report_id=lr.lost_report_id
            SET lr.status='RESOLVED',
                lr.resolution_method='ITEM_RETURNED',
                lr.resolution_date=NOW(),
                lr.resolution_note='Item physically handed to the verified claimant.',
                lr.recovery_status='RECOVERED',
                lr.recovery_date=NOW(),
                lr.matching_status='MATCH_CONFIRMED'
          WHERE m.found_report_id=? AND m.status='CONFIRMED'
            AND lr.reporter_user_id=?"
    )->execute([$claim['found_report_id'], $claim['claimant_user_id']]);
    $pdo->prepare(
        "UPDATE items i
           JOIN lost_reports lr ON lr.item_id=i.item_id
           JOIN matches m ON m.lost_report_id=lr.lost_report_id
            SET i.status='RELEASED'
          WHERE m.found_report_id=? AND m.status='CONFIRMED'
            AND lr.reporter_user_id=?"
    )->execute([$claim['found_report_id'], $claim['claimant_user_id']]);

    audit('ITEM_RELEASED', 'item', (int)$claim['item_id'], 'READY_FOR_RELEASE', 'COMPLETED');
    notify((int)$claim['claimant_user_id'], 'HANDOVER_COMPLETED', 'Item handed over',
        $claim['item_name'] . ' (' . $claim['reference_code'] . ') was handed over to you by Campus Security.',
        APP_URL . '/student/my-claims.php#claim-' . (int)$claimId);
    if(!empty($claim['finder_user_id'])&&(int)$claim['finder_user_id']!==(int)$claim['claimant_user_id']){
        notify((int)$claim['finder_user_id'],'FOUND_ITEM_RETURNED','Found item returned to its owner',
            $claim['item_name'].' ('.$claim['reference_code'].') was returned to its verified owner by Campus Security.',
            APP_URL.'/student/my-reports.php');
    }
    notify_role('admin', 'HANDOVER_COMPLETED', 'Campus Security completed a handover',
        claim_reference((int)$claimId) . ' for ' . $claim['item_name'] . ' (' . $claim['reference_code'] . ') was completed.',
        APP_URL . '/admin/claims-monitor.php?status=COMPLETED');
    notify_role('staff', 'HANDOVER_COMPLETED', 'Campus Security completed a handover',
        claim_reference((int)$claimId) . ' for ' . $claim['item_name'] . ' (' . $claim['reference_code'] . ') was completed.',
        APP_URL . '/office-a/release.php?status=COMPLETED');
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('releases/create: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => 'The handover could not be recorded.'], 500);
}

json_response([
    'ok' => true,
    'message' => $claim['item_name'] . ' handed over to ' . $claim['first_name'] . ' ' . $claim['last_name'] . '.',
    'release_id' => $releaseId,
]);
