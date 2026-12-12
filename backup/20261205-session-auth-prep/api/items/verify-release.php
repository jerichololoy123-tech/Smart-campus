<?php
/** POST /api/items/verify-release.php — record Campus Security's physical item inspection. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['security'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();
if (($U['role_name'] ?? '') !== 'security' || !user_has_permission('item.release')) {
    json_response(['ok' => false, 'error' => 'Only an authorized Campus Security officer can verify release items.'], 403);
}
$claimId = filter_var($in['claim_id'] ?? null, FILTER_VALIDATE_INT);
$result = strtoupper(trim((string)($in['result'] ?? '')));
$reason = trim((string)($in['reason'] ?? ''));
$notes = trim((string)($in['notes'] ?? ''));
$checks = [
    'item_present' => ($in['item_present'] ?? '') === '1',
    'description_matches' => ($in['description_matches'] ?? '') === '1',
    'appearance_matches' => ($in['appearance_matches'] ?? '') === '1',
    'identifying_marks_match' => ($in['identifying_marks_match'] ?? '') === '1',
    'ready_for_release' => ($in['ready_for_release'] ?? '') === '1',
];

if (!$claimId || $claimId < 1 || !in_array($result, ['VERIFIED','FAILED'], true)
    || mb_strlen($reason) > 255 || mb_strlen($notes) > 255) {
    json_response(['ok' => false, 'error' => 'Provide a valid claim, outcome, and notes.'], 422);
}
if ($result === 'VERIFIED' && in_array(false, $checks, true)) {
    json_response(['ok' => false, 'error' => 'All physical item checks must pass before verification.'], 422);
}
if ($result === 'FAILED' && mb_strlen($reason) < 5) {
    json_response(['ok' => false, 'error' => 'Explain the item mismatch in at least 5 characters.'], 422);
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT c.claim_id, c.status, c.admin_approval_status, c.claimant_user_id, c.ownership_assessment,
                fr.found_report_id, fr.status AS found_status, fr.finder_user_id,
                i.item_id, i.kind, i.name AS item_name, i.reference_code, i.status AS item_status,
                s.first_name, s.last_name,
                ht.task_id, ht.status AS handover_status,
                cr.request_id, cr.status AS collection_status, cr.arrived_at, cr.assigned_officer_user_id,
                arrival_role.role_name AS arrival_role, assigned_role.role_name AS assigned_role,
                (SELECT COUNT(*) FROM custody_records cu
                  WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY') AS active_custody_count,
                (SELECT COUNT(*) FROM custody_records cu
                   JOIN users receiver ON receiver.user_id=cu.received_by
                   JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
                  WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
                    AND receiver_role.role_name='staff') AS office_custody_count
           FROM claims c
           JOIN found_reports fr ON fr.found_report_id=c.found_report_id
           JOIN items i ON i.item_id=fr.item_id
           JOIN students s ON s.user_id=c.claimant_user_id
           JOIN handover_tasks ht ON ht.claim_id=c.claim_id AND ht.item_id=i.item_id
           LEFT JOIN collection_requests cr
             ON cr.request_id=(SELECT MAX(cx.request_id) FROM collection_requests cx WHERE cx.task_id=ht.task_id)
           LEFT JOIN users arrival_user ON arrival_user.user_id=cr.arrived_by
           LEFT JOIN roles arrival_role ON arrival_role.role_id=arrival_user.role_id
           LEFT JOIN users assigned_user ON assigned_user.user_id=cr.assigned_officer_user_id
           LEFT JOIN roles assigned_role ON assigned_role.role_id=assigned_user.role_id
          WHERE c.claim_id=? FOR UPDATE"
    );
    $stmt->execute([$claimId]);
    $claim = $stmt->fetch();
    if (!$claim) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'That claim no longer exists.'], 404);
    }
    if (!in_array($claim['status'], ['APPROVED','READY_FOR_RELEASE'], true)
        || !in_array($claim['admin_approval_status'], ['APPROVED','NOT_REQUIRED'], true)
        || $claim['kind'] !== 'FOUND'
        || (int)$claim['claimant_user_id'] === (int)$claim['finder_user_id']
        || $claim['item_status'] !== 'READY_FOR_RELEASE'
        || !in_array($claim['found_status'], ['OPEN','MATCHED'], true)
        || $claim['ownership_assessment'] !== 'SUFFICIENT') {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Only a valid Office A-approved claim can receive an item inspection.'], 409);
    }
    if (!$claim['arrived_at']
        || !in_array($claim['collection_status'], ['ARRIVED','UNDER_VERIFICATION'], true)
        || $claim['arrival_role'] !== 'security'
        || !in_array($claim['handover_status'], ['READY_FOR_COLLECTION','IN_COLLECTION'], true)) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'A Campus Security arrival record is required before inspecting the item.'], 409);
    }
    if ($claim['assigned_role'] === 'security'
        && (int)$claim['assigned_officer_user_id'] !== (int)$U['user_id']) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This handover is assigned to another Campus Security officer.'], 403);
    }
    if ((int)$claim['active_custody_count'] !== 1 || (int)$claim['office_custody_count'] !== 1) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'The item must be in exactly one active Staff A custody record before inspection.'], 409);
    }
    if ($claim['collection_status'] === 'ARRIVED' || $claim['handover_status'] === 'READY_FOR_COLLECTION') {
        $pdo->prepare("UPDATE collection_requests SET status='UNDER_VERIFICATION' WHERE request_id=? AND status='ARRIVED'")
            ->execute([$claim['request_id']]);
        $pdo->prepare("UPDATE handover_tasks SET status='IN_COLLECTION' WHERE task_id=? AND status='READY_FOR_COLLECTION'")
            ->execute([$claim['task_id']]);
    }
    $previousStmt = $pdo->prepare(
        "SELECT item_verification_id FROM item_verifications
          WHERE claim_id=? AND verifier_user_id=? AND result=?
            AND item_present=? AND description_matches=? AND appearance_matches=?
            AND identifying_marks_match=? AND ready_for_release=?
            AND COALESCE(reason,'')=? AND COALESCE(notes,'')=?
          ORDER BY verified_at DESC, item_verification_id DESC LIMIT 1"
    );
    $previousStmt->execute([
        $claimId, $U['user_id'], $result,
        (int)$checks['item_present'], (int)$checks['description_matches'],
        (int)$checks['appearance_matches'], (int)$checks['identifying_marks_match'],
        (int)$checks['ready_for_release'], $reason, $notes,
    ]);
    $previousId = $previousStmt->fetchColumn();
    if ($previousId) {
        $pdo->rollBack();
        json_response([
            'ok' => true,
            'message' => 'That physical item inspection has already been recorded.',
            'verification_id' => (int)$previousId,
            'result' => $result,
        ]);
    }
    $pdo->prepare(
        "INSERT INTO item_verifications
            (claim_id,item_id,verifier_user_id,result,item_present,description_matches,
             appearance_matches,identifying_marks_match,ready_for_release,reason,notes)
         VALUES (?,?,?,?,?,?,?,?,?,?,?)"
    )->execute([
        $claimId, $claim['item_id'], $U['user_id'], $result,
        (int)$checks['item_present'], (int)$checks['description_matches'],
        (int)$checks['appearance_matches'], (int)$checks['identifying_marks_match'],
        (int)$checks['ready_for_release'], $reason ?: null, $notes ?: null,
    ]);
    $verificationId = (int)$pdo->lastInsertId();
    record_claim_history($claimId, 'SECURITY_ITEM_' . $result, $claim['status'], $claim['status'],
        ($reason ? 'Reason: ' . $reason . '. ' : '') . ($notes ?: 'Physical item inspection recorded.'));
    if ($result === 'VERIFIED') {
        notify_return_ready_for_collection((int)$claimId);
    }
    audit('ITEM_' . $result, 'claim', $claimId, null, 'verification#' . $verificationId);
    notify((int)$claim['claimant_user_id'],
        $result === 'VERIFIED' ? 'ITEM_VERIFIED' : 'ITEM_VERIFICATION_FAILED',
        $result === 'VERIFIED' ? 'Item inspection completed' : 'Item inspection needs attention',
        $result === 'VERIFIED'
            ? 'The physical item for ' . claim_reference((int)$claimId) . ' was verified by Campus Security.'
            : 'Campus Security could not verify the physical item for ' . claim_reference((int)$claimId) . '. Please contact the Lost & Found Office.',
        APP_URL . '/student/my-claims.php#claim-' . (int)$claimId);
    if ($result === 'FAILED') {
        notify_role('staff', 'SECURITY_ITEM_VERIFICATION_FAILED', 'Physical item check needs review',
            claim_reference((int)$claimId) . ' for ' . $claim['item_name'] . ' (' . $claim['reference_code'] . ') could not be verified. Follow up before any handover.',
            APP_URL . '/staff/release.php');
        notify_role('admin', 'SECURITY_ITEM_VERIFICATION_FAILED', 'Campus Security item check failed',
            claim_reference((int)$claimId) . ' for ' . $claim['item_name'] . ' (' . $claim['reference_code'] . '): ' . $reason,
            APP_URL . '/admin/claims-monitor.php?status=READY_FOR_RELEASE');
    }
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('items/verify-release: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => 'The item inspection could not be recorded.'], 500);
}

json_response([
    'ok' => true,
    'message' => $result === 'VERIFIED'
        ? 'Item inspection verified for ' . $claim['item_name'] . '.'
        : 'Item mismatch recorded. The item remains unreleased.',
    'verification_id' => $verificationId,
    'result' => $result,
]);
