<?php
/** Campus Security places or clears an operational/security hold on a real handover task. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['staff','security'];
require_once __DIR__ . '/../../middleware/role.php';
if ($U = current_user()) {
}
require_method('POST');
$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();
$claimId = filter_var($in['claim_id'] ?? null, FILTER_VALIDATE_INT);
$action = strtoupper(trim((string)($in['action'] ?? '')));
$reason = trim((string)($in['reason'] ?? ''));
if (!$claimId || $claimId < 1 || !in_array($action, ['HOLD','RESUME'], true)
    || mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
    json_response(['ok'=>false,'error'=>'Choose an action and enter a reason between 5 and 255 characters.'], 422);
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("SELECT ht.task_id,ht.status AS task_status,ht.received_at,c.status AS claim_status,c.admin_approval_status,
            c.claimant_user_id,i.name AS item_name,i.reference_code
        FROM handover_tasks ht JOIN claims c ON c.claim_id=ht.claim_id
        JOIN items i ON i.item_id=ht.item_id
        WHERE ht.claim_id=? FOR UPDATE");
    $stmt->execute([$claimId]);
    $task = $stmt->fetch();
    if (!$task) {
        $pdo->rollBack();
        json_response(['ok'=>false,'error'=>'No handover task exists for this claim.'],404);
    }
    if ($task['claim_status'] !== 'READY_FOR_RELEASE' || !in_array($task['admin_approval_status'], ['APPROVED','NOT_REQUIRED'], true)
        || in_array($task['task_status'], ['COMPLETED','CANCELLED'], true)) {
        $pdo->rollBack();
        json_response(['ok'=>false,'error'=>'A hold cannot change a completed or inactive handover.'],409);
    }
    if (($action === 'HOLD' && $task['task_status'] === 'ON_HOLD')
        || ($action === 'RESUME' && $task['task_status'] !== 'ON_HOLD')) {
        $pdo->rollBack();
        json_response(['ok'=>false,'error'=>$action === 'HOLD' ? 'This handover is already on hold.' : 'This handover is not on hold.'],409);
    }

    if ($action === 'HOLD') {
        $pdo->prepare("UPDATE handover_tasks SET status='ON_HOLD' WHERE task_id=?")
            ->execute([$task['task_id']]);
        $newStatus = 'ON_HOLD';
        $studentText = $U['role_name']==='admin'
            ? 'An administrator placed this return on hold. Contact Campus Security for next steps before visiting.'
            : 'Campus Security temporarily paused this return. Contact Campus Security for next steps before visiting.';
    } else {
        $ready = $pdo->prepare("SELECT status FROM collection_requests
            WHERE task_id=? AND status IN ('REQUESTED','ACCEPTED','READY_FOR_ARRIVAL','ARRIVED','UNDER_VERIFICATION')
            ORDER BY request_id DESC LIMIT 1 FOR UPDATE");
        $ready->execute([$task['task_id']]);
        $requestStatus = $ready->fetchColumn();
        $newStatus = $requestStatus === 'UNDER_VERIFICATION' ? 'IN_COLLECTION'
            : (in_array($requestStatus,['ACCEPTED','READY_FOR_ARRIVAL','ARRIVED'],true) ? 'READY_FOR_COLLECTION' : 'AWAITING_COLLECTION');
        $pdo->prepare('UPDATE handover_tasks SET status=? WHERE task_id=?')
            ->execute([$newStatus,$task['task_id']]);
        $officeName=$U['role_name']==='admin'?'the administrator':'Campus Security';
        $studentText = in_array($newStatus,['READY_FOR_COLLECTION','IN_COLLECTION'],true)
            ? $officeName . ' resumed your return request. Please visit the Lost & Found Office and present your active campus ID. No appointment is required.'
            : $officeName . ' resumed your return request. Campus Security will continue preparing the item and notify you when it is ready.';
    }
    $eventPrefix=$U['role_name']==='admin'?'ADMIN':'OFFICE_B';
    record_claim_history((int)$claimId, $eventPrefix . '_' . $action, $task['task_status'], $newStatus, $reason);
    audit('HANDOVER_' . $action, 'claim', (int)$claimId, $task['task_status'], $newStatus);
    notify((int)$task['claimant_user_id'], 'HANDOVER_' . $action,
        $action === 'HOLD' ? 'Return temporarily paused' : 'Return process resumed',
        $studentText, APP_URL . '/student/my-claims.php#claim-' . (int)$claimId);
    notify_role('security', 'HANDOVER_' . $action, $action === 'HOLD' ? 'Handover placed on hold' : 'Handover resumed',
        claim_reference((int)$claimId) . ' for ' . $task['item_name'] . ' (' . $task['reference_code'] . '). ' . $reason,
        APP_URL . '/office-a/claims.php?status=READY_FOR_RELEASE');
    notify_role('admin', 'HANDOVER_' . $action, $action === 'HOLD' ? 'Handover placed on hold' : 'Handover resumed',
        claim_reference((int)$claimId) . ' for ' . $task['item_name'] . ' (' . $task['reference_code'] . '). ' . $reason,
        APP_URL . '/admin/return-schedule.php');
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('handover/hold: ' . $ex->getMessage());
    json_response(['ok'=>false,'error'=>'The handover status could not be updated.'],500);
}
json_response(['ok'=>true,'message'=>$action === 'HOLD' ? 'Handover placed on hold.' : 'Handover resumed.']);
