<?php
/** A student withdraws an eligible claim without deleting its history. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$user = current_user();
$claimId = filter_var($in['claim_id'] ?? null, FILTER_VALIDATE_INT);
if (!$claimId || $claimId < 1) json_response(['ok' => false, 'error' => 'Choose a valid claim.'], 422);

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT c.claim_id, c.status, c.found_report_id, c.claimant_user_id,
                i.item_id, i.status AS item_status
           FROM claims c
           JOIN found_reports fr ON fr.found_report_id=c.found_report_id
           JOIN items i ON i.item_id=fr.item_id
          WHERE c.claim_id=? FOR UPDATE"
    );
    $stmt->execute([$claimId]);
    $claim = $stmt->fetch();
    if (!$claim || (int)$claim['claimant_user_id'] !== (int)$user['user_id']) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'That claim could not be found.'], 404);
    }
    if (!in_array($claim['status'], ['PENDING', 'UNDER_REVIEW', 'MORE_INFO'], true)) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This claim can no longer be withdrawn. Contact Staff if you need help.'], 409);
    }
    $oldStatus = (string)$claim['status'];
    $update = $pdo->prepare(
        "UPDATE claims SET status='WITHDRAWN' WHERE claim_id=? AND status IN ('PENDING','UNDER_REVIEW','MORE_INFO')"
    );
    $update->execute([$claimId]);
    if ($update->rowCount() !== 1) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'The claim changed while you were withdrawing it. Refresh and try again.'], 409);
    }
    record_claim_history((int)$claimId, 'STUDENT_CLAIM_WITHDRAWN', $oldStatus, 'WITHDRAWN', 'Withdrawn by the claimant.');
    audit('CLAIM_WITHDRAWN', 'claim', (int)$claimId, $oldStatus, 'WITHDRAWN');

    $active = $pdo->prepare(
        "SELECT COUNT(*) FROM claims
          WHERE found_report_id=? AND status IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE')"
    );
    $active->execute([(int)$claim['found_report_id']]);
    if ((int)$active->fetchColumn() === 0 && $claim['item_status'] === 'CLAIM_PENDING') {
        $matches = $pdo->prepare("SELECT 1 FROM matches WHERE found_report_id=? AND status IN ('POSSIBLE','CONFIRMED') LIMIT 1");
        $matches->execute([(int)$claim['found_report_id']]);
        $nextItemStatus = $matches->fetchColumn() ? 'POSSIBLE_MATCH' : 'UNDER_REVIEW';
        $pdo->prepare("UPDATE items SET status=? WHERE item_id=? AND status='CLAIM_PENDING'")
            ->execute([$nextItemStatus, (int)$claim['item_id']]);
    }
    notify((int)$user['user_id'], 'CLAIM_WITHDRAWN', 'Ownership claim withdrawn',
        'Your claim was withdrawn. The claim history remains available in your account.',
        APP_URL . '/student/my-claims.php#claim-' . (int)$claimId);
    notify_role('staff', 'CLAIM_WITHDRAWN', 'Student withdrew an ownership claim',
        display_name($user) . ' withdrew claim #' . (int)$claimId . '.', APP_URL . '/office-a/claims.php');
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('claims/withdraw: ' . $exception->getMessage());
    json_response(['ok' => false, 'error' => 'The claim could not be withdrawn. Please try again.'], 500);
}

json_response(['ok' => true, 'message' => 'Claim withdrawn. The claim history has been retained.']);
