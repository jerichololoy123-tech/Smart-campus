<?php
/** POST /api/claims/respond.php — claimant submits requested ownership details. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();
$claimId = (int)($in['claim_id'] ?? 0);
$notes = trim((string)($in['evidence_notes'] ?? ''));
if ($claimId < 1 || mb_strlen($notes) < 20 || mb_strlen($notes) > 2000) {
    json_response(['ok' => false, 'error' => 'Provide 20 to 2,000 characters of ownership information.'], 422);
}

$uploadedEvidence = null;
try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT c.claim_id, c.status, c.claimant_user_id, c.found_report_id,
                i.item_id, i.reference_code, i.name AS item_name, i.status AS item_status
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
    if ((int)$claim['claimant_user_id'] !== (int)$U['user_id']) {
        $pdo->rollBack();
        audit('ACCESS_DENIED', 'claim', $claimId, null, 'claim response by non-owner');
        json_response(['ok' => false, 'error' => 'You can only respond to your own claim.'], 403);
    }
    if ($claim['status'] !== 'MORE_INFO'
        || in_array($claim['item_status'], ['READY_FOR_RELEASE','RELEASED','RETURNED','ARCHIVED'], true)) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This claim is not waiting for additional information.'], 409);
    }

    try {
        $uploadedEvidence = store_upload('evidence', 'evidence', 'PRIVATE');
    } catch (RuntimeException $ex) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => $ex->getMessage()], 422);
    }

    $pdo->prepare(
        "UPDATE claims SET evidence_notes=CONCAT_WS(CHAR(10,10), NULLIF(evidence_notes,''), ?),
                status='UNDER_REVIEW', decision_reason=NULL, reviewed_by=NULL, reviewed_at=NULL,
                ownership_assessment='NOT_REVIEWED', ownership_reviewed_by=NULL,
                ownership_reviewed_at=NULL, ownership_review_note=NULL
          WHERE claim_id=? AND claimant_user_id=? AND status='MORE_INFO'"
    )->execute([$notes, $claimId, $U['user_id']]);
    $pdo->prepare(
        "INSERT INTO claim_evidence (claim_id, type, notes) VALUES (?, 'NOTE', ?)"
    )->execute([$claimId, $notes]);
    if ($uploadedEvidence) {
        $pdo->prepare(
            "INSERT INTO claim_evidence (claim_id, type, file_reference, notes)
             VALUES (?, 'PHOTO', ?, 'Additional evidence submitted by claimant')"
        )->execute([$claimId, $uploadedEvidence]);
    }
    record_claim_history($claimId, 'STUDENT_INFORMATION_ADDED', 'MORE_INFO', 'UNDER_REVIEW', $notes);
    audit('CLAIM_INFORMATION_ADDED', 'claim', $claimId, 'MORE_INFO', 'UNDER_REVIEW');
    notify((int)$U['user_id'], 'CLAIM_INFORMATION_SUBMITTED', 'Additional information received',
        'Your additional ownership information for ' . claim_reference($claimId) . ' was received and returned to Staff for review.',
        APP_URL . '/student/my-claims.php#claim-' . $claimId);
    notify_role('admin', 'CLAIM_UPDATED', 'Claim information updated',
        display_name($U) . ' provided additional information for claim ' . claim_reference($claimId) .
            ' for ' . $claim['item_name'] . ' (' . $claim['reference_code'] . ').',
        APP_URL . '/admin/claims-monitor.php?status=UNDER_REVIEW');
    notify_role('staff', 'CLAIM_UPDATED', 'Claim information updated',
        display_name($U) . ' provided additional information for claim ' . claim_reference($claimId) .
            ' for ' . $claim['item_name'] . ' (' . $claim['reference_code'] . ').',
        APP_URL . '/office-a/claims.php?status=UNDER_REVIEW');
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($uploadedEvidence) {
        $uploadedPath = UPLOAD_PATH . '/' . $uploadedEvidence;
        if (is_file($uploadedPath) && !unlink($uploadedPath)) {
            error_log('claims/respond: could not remove uncommitted evidence image');
        }
    }
    error_log('claims/respond: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => 'Your information could not be saved. Try again.'], 500);
}

json_response(['ok' => true, 'message' => 'Additional information submitted. The claim is back under review.']);
