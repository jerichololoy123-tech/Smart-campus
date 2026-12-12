<?php
/** Students may cancel a walk-in request before arrival; legacy appointments are read-only history. */
require_once __DIR__.'/../../includes/bootstrap.php';
require_once __DIR__.'/../../middleware/auth.php';
$ALLOWED_ROLES=['student'];
require_once __DIR__.'/../../middleware/role.php';
require_method('POST');
$in=request_input();require_csrf($in['csrf_token']??null);$U=current_user();
$claimId=filter_var($in['claim_id']??0,FILTER_VALIDATE_INT);
$requestId=filter_var($in['request_id']??0,FILTER_VALIDATE_INT);
$appointmentId=filter_var($in['appointment_id']??0,FILTER_VALIDATE_INT);
$reason=trim((string)($in['reason']??''));
if(!$claimId||$claimId<1||(($requestId>0)==($appointmentId>0))||mb_strlen($reason)<5||mb_strlen($reason)>255){json_response(['ok'=>false,'error'=>'Select one walk-in request and enter a cancellation reason of at least five characters.'],422);}
if($appointmentId>0)json_response(['ok'=>false,'error'=>'Historical appointments are read-only. Contact Campus Security if you need help with an old appointment record.'],410);
try{
    $pdo->beginTransaction();
    $q=$pdo->prepare("SELECT cr.request_id,cr.task_id,cr.status,ht.status AS handover_status,c.claimant_user_id,c.status AS claim_status,c.admin_approval_status FROM collection_requests cr JOIN handover_tasks ht ON ht.task_id=cr.task_id JOIN claims c ON c.claim_id=ht.claim_id WHERE cr.request_id=? AND c.claim_id=? AND c.claimant_user_id=? FOR UPDATE");
    $q->execute([$requestId,$claimId,(int)$U['user_id']]);$r=$q->fetch();
    if(!$r){$pdo->rollBack();json_response(['ok'=>false,'error'=>'That walk-in request is not yours.'],404);}
    if($r['claim_status']!=='READY_FOR_RELEASE'||!in_array($r['admin_approval_status'],['APPROVED','NOT_REQUIRED'],true)||!in_array($r['status'],['REQUESTED','ACCEPTED','READY_FOR_ARRIVAL'],true)||!in_array($r['handover_status'],['READY_FOR_COLLECTION','IN_COLLECTION'],true)){$pdo->rollBack();json_response(['ok'=>false,'error'=>'This walk-in request can no longer be cancelled. Contact Campus Security for assistance.'],409);}
    $pdo->prepare("UPDATE collection_requests SET status='CANCELLED',reason=? WHERE request_id=?")->execute([$reason,$requestId]);
    record_claim_history((int)$claimId,'STUDENT_WALK_IN_CANCELLED',$r['status'],'CANCELLED',$reason);
    audit('STUDENT_WALK_IN_CANCELLED','collection_request',(int)$requestId,$r['status'],'CANCELLED: '.$reason);
    notify((int)$U['user_id'],'STUDENT_WALK_IN_CANCELLED','Walk-in request cancelled','Your walk-in collection record was cancelled. The approved item remains available for Campus Security processing. Reason: '.$reason,APP_URL.'/student/my-claims.php#claim-'.$claimId);
    notify_role('security','STUDENT_WALK_IN_CANCELLED','Student cancelled a walk-in request',claim_reference((int)$claimId).' cancelled its walk-in request. '.$reason,APP_URL.'/staff/walk-ins.php');
    notify_role('admin','STUDENT_WALK_IN_CANCELLED','Student cancelled a walk-in request',claim_reference((int)$claimId).' cancelled its walk-in request. '.$reason,APP_URL.'/admin/claim-details.php?claim_id='.$claimId);
    $pdo->commit();json_response(['ok'=>true,'message'=>'Walk-in request cancelled. The existing approval and handover history were kept.']);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('collection/cancel: '.$e->getMessage());json_response(['ok'=>false,'error'=>'The walk-in request could not be cancelled. Refresh and try again.'],500);}
