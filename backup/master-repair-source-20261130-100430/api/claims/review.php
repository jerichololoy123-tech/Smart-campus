<?php
/** POST /api/claims/review.php — Staff assesses ownership evidence. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
require_once __DIR__ . '/../../middleware/role.php';
$U = current_user();
$isAdmin = false;
$adminAuthority = 'STAFF_ONLY';
if (!user_has_permission('claim.review')) {
    json_response(['ok' => false, 'error' => 'You do not have permission to review claims.'], 403);
}
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$reviewerLabel = $isAdmin ? 'Admin' : 'Staff';

$claimId = filter_var($in['claim_id'] ?? null, FILTER_VALIDATE_INT);
$decision = strtoupper(trim((string)($in['decision'] ?? '')));
$reason = trim((string)($in['reason'] ?? ''));
if (!$claimId || $claimId < 1
    || !in_array($decision, ['START_REVIEW', 'APPROVED', 'REJECTED', 'MORE_INFO'], true)) {
    json_response(['ok' => false, 'error' => 'Choose a valid claim and ownership decision.'], 422);
}
if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
    json_response(['ok' => false, 'error' => 'Enter a clear ownership note between 5 and 255 characters.'], 422);
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT c.*, i.item_id, i.kind, i.name AS item_name, i.reference_code,
                i.status AS item_status, fr.status AS found_status, fr.finder_user_id,
                fr.publicly_available_at, fr.review_status,
                EXISTS (SELECT 1 FROM custody_records cu
                         JOIN users receiver ON receiver.user_id=cu.received_by
                         JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
                         WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
                           AND receiver_role.role_name='staff')
                    AND (SELECT COUNT(*) FROM custody_records active_cu
                          WHERE active_cu.item_id=i.item_id AND active_cu.status='IN_CUSTODY')=1 AS in_custody
           FROM claims c
           JOIN found_reports fr ON fr.found_report_id=c.found_report_id
           JOIN items i ON i.item_id=fr.item_id
          WHERE c.claim_id=? FOR UPDATE"
    );
    $stmt->execute([$claimId]);
    $claim = $stmt->fetch();
    if (!$claim) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'That claim no longer exists.'], 404);
    }
    if (!in_array($claim['status'], ['PENDING', 'UNDER_REVIEW', 'MORE_INFO'], true)) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This claim is no longer available for Staff review.'], 409);
    }
    if ((int)$claim['claimant_user_id'] === (int)$U['user_id']) {
        $pdo->rollBack();
        audit('ACCESS_DENIED', 'claim', (int)$claimId, null, 'self-review attempt');
        json_response(['ok' => false, 'error' => 'You cannot decide your own claim.'], 403);
    }

    $oldStatus = (string)$claim['status'];
    if ($decision === 'APPROVED') {
        if ($claim['kind'] !== 'FOUND'
            || (int)$claim['claimant_user_id'] === (int)$claim['finder_user_id']
            || !in_array($claim['found_status'], ['OPEN', 'MATCHED'], true)
            || $claim['review_status'] !== 'VERIFIED'
            || !(int)$claim['in_custody']
            || !in_array($claim['item_status'], ['REPORTED','CLAIM_PENDING', 'UNDER_REVIEW', 'POSSIBLE_MATCH'], true)) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'This item is not eligible for approval. Confirm it is open for ownership claims and in authorized office custody.'], 409);
        }

        $matchCheck=$pdo->prepare(
            "SELECT 1 FROM claims c JOIN matches m ON m.match_id=c.match_id
             JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
             WHERE c.claim_id=? AND m.found_report_id=c.found_report_id
               AND m.status='CONFIRMED' AND lr.reporter_user_id=c.claimant_user_id"
        );
        $matchCheck->execute([$claimId]);
        if(!$matchCheck->fetchColumn()){
            $pdo->rollBack();
            json_response(['ok'=>false,'error'=>'Ownership approval requires a confirmed match belonging to this claimant.'],409);
        }

        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM claims
              WHERE found_report_id=? AND claim_id<>?
                AND status IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE')"
        );
        $stmt->execute([$claim['found_report_id'], $claimId]);
        if ((int)$stmt->fetchColumn() > 0) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Resolve other active claims for this item before approving one claimant.'], 409);
        }
    }

    if ($decision === 'START_REVIEW') {
        $newStatus = 'UNDER_REVIEW';
        $assessment = 'IN_REVIEW';
        $pdo->prepare(
            "UPDATE claims SET status=?, ownership_assessment=?, ownership_review_note=?,
                    ownership_reviewed_by=?, ownership_reviewed_at=NOW(),
                    review_started_at=COALESCE(review_started_at,NOW()),
                    decision_reason=NULL, reviewed_by=NULL, reviewed_at=NULL
              WHERE claim_id=?"
        )->execute([$newStatus, $assessment, $reason, $U['user_id'], $claimId]);
    } else {
        $newStatus = $decision === 'APPROVED'
            ? 'READY_FOR_RELEASE'
            : ($decision === 'MORE_INFO' ? 'MORE_INFO' : 'REJECTED');
        $assessment = $decision === 'APPROVED'
            ? 'SUFFICIENT'
            : ($decision === 'MORE_INFO' ? 'MORE_INFO' : 'INSUFFICIENT');
        $pdo->prepare(
            "UPDATE claims SET status=?, ownership_assessment=?, ownership_review_note=?,
                    admin_approval_status=CASE WHEN ?='APPROVED' THEN 'NOT_REQUIRED' ELSE admin_approval_status END,
                    admin_approved_by=CASE WHEN ?='APPROVED' THEN NULL ELSE admin_approved_by END,
                    admin_approved_at=CASE WHEN ?='APPROVED' THEN NULL ELSE admin_approved_at END,
                    admin_decision_reason=CASE WHEN ?='APPROVED' THEN NULL ELSE admin_decision_reason END,
                    ownership_reviewed_by=?, ownership_reviewed_at=NOW(),
                    review_started_at=COALESCE(review_started_at,NOW()),
                    decision_reason=?, reviewed_by=?, reviewed_at=NOW()
              WHERE claim_id=?"
        )->execute([$newStatus, $assessment, $reason, $decision, $decision, $decision, $decision, $U['user_id'], $reason, $U['user_id'], $claimId]);
        if ($decision === 'APPROVED') {
            // Ownership approval advances directly to Security processing.
            $pdo->prepare("UPDATE items SET status='CLAIM_PENDING' WHERE item_id=?")
                ->execute([$claim['item_id']]);
            $pdo->prepare(
                "UPDATE lost_reports lr
                   JOIN matches m ON m.lost_report_id=lr.lost_report_id
                   JOIN claims c ON c.match_id=m.match_id
                    SET lr.recovery_status='OWNERSHIP_CONFIRMED',
                        lr.matching_status='MATCH_CONFIRMED'
                  WHERE c.claim_id=?"
            )->execute([$claimId]);
            $pdo->prepare(
                "INSERT INTO handover_tasks (claim_id,item_id,claimant_user_id,created_by,status)
                 VALUES (?,?,?,?, 'AWAITING_COLLECTION')
                 ON DUPLICATE KEY UPDATE claim_id=VALUES(claim_id)"
            )->execute([$claimId, $claim['item_id'], $claim['claimant_user_id'], $U['user_id']]);
            $taskStmt = $pdo->prepare('SELECT task_id FROM handover_tasks WHERE claim_id=?');
            $taskStmt->execute([$claimId]);
            $taskId = (int)$taskStmt->fetchColumn();
            $handoverEvent = $pdo->prepare("SELECT 1 FROM claim_history WHERE claim_id=? AND event_type='HANDOVER_CREATED' LIMIT 1");
            $handoverEvent->execute([$claimId]);
            if (!$handoverEvent->fetchColumn()) {
                record_claim_history((int)$claimId, 'HANDOVER_CREATED', null, 'AWAITING_COLLECTION',
                    'Handover task HO-' . str_pad((string)$taskId, 6, '0', STR_PAD_LEFT) . ' created for Staff and Security processing.');
            }
        } elseif ($decision === 'REJECTED') {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM claims WHERE found_report_id=? AND claim_id<>?
                  AND status IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE')"
            );
            $stmt->execute([$claim['found_report_id'], $claimId]);
            if ((int)$stmt->fetchColumn() === 0) {
                $pdo->prepare(
                    "UPDATE items SET status='UNDER_REVIEW'
                      WHERE item_id=? AND status='CLAIM_PENDING'"
                )->execute([$claim['item_id']]);
            }
        }
    }

    $reviewEvent = ($isAdmin ? 'ADMIN_OVERRIDE_' : 'OFFICE_A_') . $decision;
    record_claim_history((int)$claimId, $reviewEvent, $oldStatus, $newStatus, $reason);
    audit(($isAdmin ? 'ADMIN_CLAIM_OVERRIDE_' : 'CLAIM_') . $decision, 'claim', (int)$claimId, $oldStatus, $newStatus);

    if ($decision === 'APPROVED') {
        notify((int)$claim['claimant_user_id'], 'STAFF_OWNERSHIP_APPROVED', $reviewerLabel . ' approved your ownership claim',
            $reason . ' Your claim is now ready for Campus Security to prepare walk-in collection.',
            APP_URL . '/student/my-claims.php');
        notify_role('security','HANDOVER_READY',$reviewerLabel . ' approved a claim',
            claim_reference((int)$claimId).' for '.$claim['item_name'].' is ready for Security processing.',
            APP_URL.'/staff/release.php?view=awaiting');
    } elseif ($decision === 'REJECTED') {
        notify((int)$claim['claimant_user_id'], 'CLAIM_REJECTED', 'Your claim was not approved',
            $reviewerLabel . ' could not verify ownership. ' . $reason,
            APP_URL . '/student/my-claims.php#claim-' . (int)$claimId);
        notify_role('admin','CLAIM_REJECTED',$reviewerLabel . ' rejected an ownership claim',
            claim_reference((int)$claimId).' for '.$claim['item_name'].' was rejected. '.$reason,
            APP_URL.'/admin/claims-monitor.php?status=REJECTED');
    } elseif ($decision === 'MORE_INFO') {
        notify((int)$claim['claimant_user_id'], 'CLAIM_MORE_INFO', 'More ownership information is needed',
            $reason, APP_URL . '/student/my-claims.php#claim-' . (int)$claimId);
    } else {
        notify((int)$claim['claimant_user_id'], 'CLAIM_UNDER_REVIEW', 'Your claim is under review',
            'Staff has started reviewing the ownership information you submitted.',
            APP_URL . '/student/my-claims.php#claim-' . (int)$claimId);
    }
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('claims/review: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => 'The ownership decision could not be saved. Try again.'], 500);
}

$messages = [
    'START_REVIEW' => 'Ownership review started.',
    'APPROVED' => 'Ownership approved. The claim is ready for Campus Security processing.',
    'REJECTED' => 'Claim rejected and the student was told why.',
    'MORE_INFO' => 'The student was asked for more ownership information.',
];
json_response(['ok' => true, 'message' => $messages[$decision]]);
