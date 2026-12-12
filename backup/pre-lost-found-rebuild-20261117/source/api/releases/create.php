<?php
/** POST /api/releases/create.php — Office B records a completed physical handover. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();
$claimId = filter_var($in['claim_id'] ?? null, FILTER_VALIDATE_INT);
$remarks = trim((string)($in['remarks'] ?? ''));
if (!$claimId || $claimId < 1 || mb_strlen($remarks) > 255) {
    json_response(['ok' => false, 'error' => 'Choose a valid claim and keep remarks under 255 characters.'], 422);
}
if (($in['student_acknowledged'] ?? '') !== '1') {
    json_response(['ok' => false, 'error' => 'Record the student acknowledgement of the handover.'], 422);
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT c.claim_id, c.status AS claim_status, c.claimant_user_id, c.match_id,
                c.ownership_assessment, c.identity_verified, c.identity_verification_status,
                fr.found_report_id, fr.status AS found_status, fr.finder_user_id,
                i.item_id, i.kind, i.name AS item_name, i.reference_code, i.status AS item_status,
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
                           AND receiver_role.role_name IN ('office_a','admin')) AS in_custody
           FROM claims c
           JOIN found_reports fr ON fr.found_report_id=c.found_report_id
           JOIN items i ON i.item_id=fr.item_id
           JOIN students s ON s.user_id=c.claimant_user_id
          WHERE c.claim_id=? FOR UPDATE"
    );
    $stmt->execute([$claimId]);
    $claim = $stmt->fetch();
    if (!$claim) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'That claim no longer exists.'], 404);
    }

    $taskStmt = $pdo->prepare("SELECT task_id,status FROM handover_tasks WHERE claim_id=? FOR UPDATE");
    $taskStmt->execute([$claimId]);
    $handoverTask = $taskStmt->fetch();
    if (!$handoverTask || $handoverTask['status'] !== 'SCHEDULED') {
        $pdo->rollBack();
        json_response(['ok'=>false,'error'=>'Schedule or reschedule an Office B appointment before recording the handover.'],409);
    }

    $appointmentStmt = $pdo->prepare(
        "SELECT appointment_id FROM handover_appointments
          WHERE task_id=? AND status IN ('SCHEDULED','RESCHEDULED')
          ORDER BY appointment_id DESC LIMIT 1 FOR UPDATE"
    );
    $appointmentStmt->execute([$handoverTask['task_id']]);
    if (!$appointmentStmt->fetchColumn()) {
        $pdo->rollBack();
        json_response(['ok'=>false,'error'=>'This handover has no active appointment. Schedule one before release.'],409);
    }

    $stmt = $pdo->prepare(
        "SELECT iv.result, iv.physical_id_present, iv.name_matches,
                iv.student_id_matches, iv.claimant_matches
           FROM identity_verifications iv
           JOIN users u ON u.user_id=iv.verifier_user_id
           JOIN roles r ON r.role_id=u.role_id
          WHERE iv.claim_id=? AND r.role_name='staff'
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
          WHERE iv.claim_id=? AND r.role_name='staff'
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
        || $claim['ownership_assessment'] !== 'SUFFICIENT'
        || $claim['kind'] !== 'FOUND'
        || (int)$claim['claimant_user_id'] === (int)$claim['finder_user_id']
        || !in_array($claim['found_status'], ['OPEN', 'MATCHED'], true)
        || $claim['item_status'] !== 'READY_FOR_RELEASE'
        || !(int)$claim['in_custody']) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Only an Office A-approved item in authorized office custody can be handed over.'], 409);
    }
    if (!$identityOk || !$itemOk || $claim['student_status'] !== 'ENROLLED'
        || !(int)$claim['active_campus_id']
        || ($claim['campus_id_expiry'] && $claim['campus_id_expiry'] < date('Y-m-d'))) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Both Office B checklists and the active student ID must pass before handover.'], 409);
    }

    $stmt = $pdo->prepare("SELECT 1 FROM release_transactions WHERE claim_id=? OR item_id=? LIMIT 1");
    $stmt->execute([$claimId, $claim['item_id']]);
    if ($stmt->fetchColumn()) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'A handover is already recorded for this item.'], 409);
    }

    $custodyStmt = $pdo->prepare(
        "SELECT cu.custody_id, receiver_role.role_name
           FROM custody_records cu
           LEFT JOIN users receiver ON receiver.user_id=cu.received_by
           LEFT JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
          WHERE cu.item_id=? AND cu.status='IN_CUSTODY'
          FOR UPDATE"
    );
    $custodyStmt->execute([$claim['item_id']]);
    $activeCustody = $custodyStmt->fetchAll();
    if (count($activeCustody) !== 1
        || !in_array($activeCustody[0]['role_name'], ['office_a', 'admin'], true)) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Handover requires exactly one active authorized office custody record.'], 409);
    }

    $pdo->prepare(
        "INSERT INTO release_transactions
            (claim_id,item_id,student_id,staff_user_id,remarks,student_acknowledged)
         VALUES (?,?,?,?,?,1)"
    )->execute([
        $claimId, $claim['item_id'], $claim['student_id'], $U['user_id'], $remarks ?: null,
    ]);
    $releaseId = (int)$pdo->lastInsertId();

    $pdo->prepare("UPDATE items SET status='RELEASED' WHERE item_id=?")
        ->execute([$claim['item_id']]);
    $pdo->prepare("UPDATE found_reports SET status='RELEASED' WHERE found_report_id=?")
        ->execute([$claim['found_report_id']]);
    $custodyUpdate = $pdo->prepare(
        "UPDATE custody_records SET status='RELEASED', released_at=NOW()
          WHERE custody_id=? AND status='IN_CUSTODY'"
    );
    $custodyUpdate->execute([$activeCustody[0]['custody_id']]);
    if ($custodyUpdate->rowCount() !== 1) {
        throw new RuntimeException('The active custody record changed during handover.');
    }
    audit('CUSTODY_RELEASED', 'custody', (int)$activeCustody[0]['custody_id'], 'IN_CUSTODY', 'RELEASED');
    $pdo->prepare("UPDATE claims SET status='COMPLETED' WHERE claim_id=?")
        ->execute([$claimId]);
    $pdo->prepare("UPDATE handover_tasks SET status='COMPLETED',completed_at=NOW() WHERE task_id=?")
        ->execute([$handoverTask['task_id']]);
    $pdo->prepare("UPDATE handover_appointments SET status='COMPLETED' WHERE task_id=? AND status IN ('SCHEDULED','RESCHEDULED')")
        ->execute([$handoverTask['task_id']]);
    record_claim_history((int)$claimId, 'OFFICE_B_HANDOVER_COMPLETED', 'READY_FOR_RELEASE', 'COMPLETED',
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
            SET lr.status='CLOSED'
          WHERE m.found_report_id=? AND m.status='CONFIRMED'"
    )->execute([$claim['found_report_id']]);
    $pdo->prepare(
        "UPDATE items i
           JOIN lost_reports lr ON lr.item_id=i.item_id
           JOIN matches m ON m.lost_report_id=lr.lost_report_id
            SET i.status='RETURNED'
          WHERE m.found_report_id=? AND m.status='CONFIRMED'"
    )->execute([$claim['found_report_id']]);

    audit('ITEM_RELEASED', 'item', (int)$claim['item_id'], 'READY_FOR_RELEASE', 'COMPLETED');
    notify((int)$claim['claimant_user_id'], 'HANDOVER_COMPLETED', 'Item handed over',
        $claim['item_name'] . ' (' . $claim['reference_code'] . ') was handed over to you at the desk.',
        APP_URL . '/student/my-claims.php#claim-' . (int)$claimId);
    notify_role('admin', 'HANDOVER_COMPLETED', 'Office B completed a handover',
        claim_reference((int)$claimId) . ' for ' . $claim['item_name'] . ' (' . $claim['reference_code'] . ') was completed.',
        APP_URL . '/admin/claims.php?status=COMPLETED');
    notify_role('office_a', 'HANDOVER_COMPLETED', 'Office B completed a handover',
        claim_reference((int)$claimId) . ' for ' . $claim['item_name'] . ' (' . $claim['reference_code'] . ') was completed.',
        APP_URL . '/admin/claims.php?status=COMPLETED');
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
