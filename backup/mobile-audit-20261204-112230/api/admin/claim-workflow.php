<?php
/** POST /api/admin/claim-workflow.php — controlled Admin oversight actions. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');
$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$user = current_user();
$claimId = filter_var($in['claim_id'] ?? 0, FILTER_VALIDATE_INT);
$action = strtoupper(trim((string)($in['action'] ?? '')));
$reason = trim((string)($in['reason'] ?? ''));
if (!$claimId || $claimId < 1 || !in_array($action, ['SET_PRIORITY','REQUEST_EXPEDITED_REVIEW'], true)) {
    json_response(['ok'=>false,'error'=>'Choose a valid claim action.'],422);
}
if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) json_response(['ok'=>false,'error'=>'Enter a reason between 5 and 255 characters.'],422);

try {
    $pdo->beginTransaction();
    $q=$pdo->prepare("SELECT c.*,i.item_id,i.kind,i.name AS item_name,i.status AS item_status,fr.status AS found_status,fr.finder_user_id,fr.publicly_available_at
        FROM claims c JOIN found_reports fr ON fr.found_report_id=c.found_report_id JOIN items i ON i.item_id=fr.item_id
        WHERE c.claim_id=? FOR UPDATE");
    $q->execute([$claimId]); $claim=$q->fetch();
    if (!$claim) { $pdo->rollBack(); json_response(['ok'=>false,'error'=>'Claim not found.'],404); }
    $ref=claim_reference((int)$claimId);

    if ($action === 'SET_PRIORITY') {
        $priority=strtoupper(trim((string)($in['priority'] ?? '')));
        if (!in_array($priority,['CRITICAL','EXPRESS','HIGH','NORMAL'],true)) { $pdo->rollBack(); json_response(['ok'=>false,'error'=>'Choose Critical, Express, High, or Normal.'],422); }
        $old=$claim['processing_priority'];
        if ($old === $priority) { $pdo->rollBack(); json_response(['ok'=>true,'message'=>'That processing priority is already set.']); }
        $pdo->prepare('UPDATE claims SET processing_priority=? WHERE claim_id=?')->execute([$priority,$claimId]);
        record_claim_history((int)$claimId,'ADMIN_PRIORITY_CHANGED',(string)$claim['status'],(string)$claim['status'],"Processing priority changed {$old} to {$priority}. Reason: {$reason}");
        audit('CLAIM_PRIORITY_CHANGED','claim',(int)$claimId,$old,$priority.'; reason: '.$reason);
        if (in_array($claim['status'],['PENDING','UNDER_REVIEW','MORE_INFO'],true)) {
            notify_role('staff','CLAIM_PRIORITY_CHANGED','Claim priority updated',$ref.' for '.$claim['item_name'].' is now '.$priority.'. '.$reason,APP_URL.'/office-a/claims.php?status=OPEN&processing='.$priority);
        }
        $pdo->commit(); json_response(['ok'=>true,'message'=>'Processing priority updated.']);
    }

    if ($action === 'REQUEST_EXPEDITED_REVIEW') {
        if (!in_array($claim['status'],['PENDING','UNDER_REVIEW','MORE_INFO'],true)) { $pdo->rollBack(); json_response(['ok'=>false,'error'=>'Only an undecided claim can be sent for expedited Staff review.'],409); }
        if ($claim['processing_priority'] !== 'CRITICAL' && $claim['processing_priority'] !== 'EXPRESS') {
            $pdo->prepare("UPDATE claims SET processing_priority='EXPRESS' WHERE claim_id=?")->execute([$claimId]);
            record_claim_history((int)$claimId,'ADMIN_EXPEDITED_REVIEW_REQUESTED',(string)$claim['status'],(string)$claim['status'],$reason);
            audit('CLAIM_EXPEDITED_REVIEW_REQUESTED','claim',(int)$claimId,$claim['processing_priority'],'EXPRESS; reason: '.$reason);
            notify_role('staff','CLAIM_EXPEDITED_REVIEW_REQUESTED','Priority review requested',$ref.' for '.$claim['item_name'].' needs expedited ownership review. '.$reason,APP_URL.'/office-a/claims.php?status=OPEN&processing=EXPRESS');
        }
        $pdo->commit(); json_response(['ok'=>true,'message'=>'Staff was notified and the claim is in its priority review queue.']);
    }

    $pdo->rollBack(); json_response(['ok'=>false,'error'=>'Ownership decisions belong to Staff A. Administrative Oversight handles exceptional cases only and does not authorize ordinary claim processing.'],403);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('admin/claim-workflow: ' . $e->getMessage());
    json_response(['ok'=>false,'error'=>'The claim action could not be completed. No change was saved.'],500);
}
