<?php
require_once __DIR__.'/../../includes/bootstrap.php';
require_once __DIR__.'/../../middleware/auth.php';
$ALLOWED_ROLES=['staff'];
require_once __DIR__.'/../../middleware/role.php';
require_once APP_ROOT.'/includes/collection-scheduling.php';
require_method('POST');
$in=request_input();
require_csrf($in['csrf_token']??null);
$U=current_user();
$claimId=filter_var($in['claim_id']??0,FILTER_VALIDATE_INT);
$notes=trim((string)($in['notes']??''));
if(!$claimId||$claimId<1||mb_strlen($notes)>255){
    json_response(['ok'=>false,'error'=>'Select a valid handover and keep the note under 255 characters.'],422);
}
try{
    $pdo->beginTransaction();
    $q=$pdo->prepare(
        "SELECT ht.*,c.status AS claim_status,c.admin_approval_status,c.claimant_user_id,c.collection_priority,c.ownership_assessment,
                i.item_id,i.name AS item_name,i.reference_code,i.status AS item_status,
                fr.found_report_id,fr.item_id AS found_item_id,fr.status AS found_status,
                (SELECT COUNT(*) FROM custody_records cu
                   JOIN users ru ON ru.user_id=cu.received_by
                   JOIN roles rr ON rr.role_id=ru.role_id
                  WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY' AND rr.role_name='staff') AS office_custody,
                (SELECT COUNT(*) FROM custody_records cu
                  WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY') AS total_custody,
                EXISTS(SELECT 1 FROM release_transactions rt
                        WHERE rt.claim_id=c.claim_id OR rt.item_id=i.item_id) AS released
           FROM handover_tasks ht
           JOIN claims c ON c.claim_id=ht.claim_id
           JOIN items i ON i.item_id=ht.item_id
           JOIN found_reports fr ON fr.found_report_id=c.found_report_id
          WHERE c.claim_id=? FOR UPDATE"
    );
    $q->execute([$claimId]);
    $h=$q->fetch();
    if(!$h){$pdo->rollBack();json_response(['ok'=>false,'error'=>'The handover record no longer exists.'],404);}
    if((int)$h['claimant_user_id']<(1)){$pdo->rollBack();json_response(['ok'=>false,'error'=>'The handover is not associated with a valid student.'],409);}
    if((int)$h['item_id']!==(int)$h['found_item_id']){$pdo->rollBack();json_response(['ok'=>false,'error'=>'The handover item does not match the approved Found Report. Ask Staff A to reconcile the handover record.'],409);}
    if($h['claim_status']!=='READY_FOR_RELEASE'){
        $pdo->rollBack();json_response(['ok'=>false,'error'=>'Ownership claim is not in READY_FOR_RELEASE status. Staff A must approve or verify ownership first.'],409);
    }
    if($h['ownership_assessment']!=='SUFFICIENT'){
        $pdo->rollBack();json_response(['ok'=>false,'error'=>'Ownership evidence is not sufficient. Staff A must verify ownership before collection.'],409);
    }
    if(!in_array($h['admin_approval_status'],['APPROVED','NOT_REQUIRED'],true)){
        $pdo->rollBack();json_response(['ok'=>false,'error'=>'This claim is not cleared for Staff A handover processing.'],409);
    }
    if($h['status']!=='AWAITING_COLLECTION'){
        $pdo->rollBack();json_response(['ok'=>false,'error'=>'Handover status is '.$h['status'].'; expected AWAITING_COLLECTION.'],409);
    }
    if(!in_array($h['found_status'],['OPEN','MATCHED'],true)){
        $pdo->rollBack();json_response(['ok'=>false,'error'=>'Found Report status is '.$h['found_status'].'; it is no longer available for collection.'],409);
    }
    if(!(int)$h['office_custody']){
        $pdo->rollBack();json_response(['ok'=>false,'error'=>'The physical item has not been received by Staff A in active custody.'],409);
    }
    if((int)$h['total_custody']!==1){
        $pdo->rollBack();json_response(['ok'=>false,'error'=>'Expected exactly one active custody record, found '.$h['total_custody'].'.'],409);
    }
    if(!in_array($h['item_status'],['CLAIM_PENDING','READY_FOR_RELEASE'],true)){
        $pdo->rollBack();json_response(['ok'=>false,'error'=>'Item status is '.$h['item_status'].'; it must be available for claim handover.'],409);
    }
    if((int)$h['released']){
        $pdo->rollBack();json_response(['ok'=>false,'error'=>'This item or claim already has a release transaction.'],409);
    }
    if(in_array($h['status'],['ON_HOLD','CANCELLED','COMPLETED','IN_COLLECTION'],true)
        || in_array($h['admin_approval_status'],['ON_HOLD','CANCELLED','RETURNED_FOR_CLARIFICATION'],true)){
        $pdo->rollBack();json_response(['ok'=>false,'error'=>'The handover is on hold, cancelled, returned for clarification, or already in progress.'],409);
    }

    $active=$pdo->prepare(
        "SELECT request_id,status FROM collection_requests
          WHERE task_id=? AND status IN ('REQUESTED','ACCEPTED','READY_FOR_ARRIVAL','ARRIVED','UNDER_VERIFICATION')
          ORDER BY request_id DESC LIMIT 1 FOR UPDATE"
    );
    $active->execute([$h['task_id']]);
    $existing=$active->fetch();
    if($existing&&in_array($existing['status'],['READY_FOR_ARRIVAL','ARRIVED','UNDER_VERIFICATION'],true)){
        $pdo->rollBack();
        json_response(['ok'=>false,'error'=>'This handover already has an active walk-in record.'],409);
    }

    $custody=$pdo->prepare(
        "SELECT cu.custody_id,cu.received_at,cu.storage_place,cu.received_by
           FROM custody_records cu
           JOIN users receiver ON receiver.user_id=cu.received_by
           JOIN roles rr ON rr.role_id=receiver.role_id
          WHERE cu.item_id=? AND cu.status='IN_CUSTODY' AND rr.role_name='staff'
          ORDER BY cu.custody_id DESC LIMIT 1 FOR UPDATE"
    );
    $custody->execute([$h['item_id']]);
    $custodyRow=$custody->fetch();
    if(!$custodyRow){
        $pdo->rollBack();
        json_response(['ok'=>false,'error'=>'No active Staff A custody record exists for this item.'],409);
    }
    if(trim((string)$custodyRow['storage_place'])===''){
        $pdo->rollBack();
        json_response(['ok'=>false,'error'=>'The active Staff A custody record has no storage location. Record the item’s Lost & Found Office storage location before marking it ready.'],409);
    }

    $pdo->prepare(
        "UPDATE handover_tasks
            SET status='READY_FOR_COLLECTION',received_by=?,received_at=COALESCE(received_at,?)
          WHERE task_id=?"
    )->execute([(int)$custodyRow['received_by'],$custodyRow['received_at'],$h['task_id']]);
    $pdo->prepare("UPDATE items SET status='READY_FOR_RELEASE' WHERE item_id=?")
        ->execute([$h['item_id']]);

    $location=(string)$pdo->query("SELECT collection_location FROM collection_settings WHERE settings_id=1")->fetchColumn();
    if($location==='') $location='Lost & Found Office';
    $code='WI-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
    if($existing){
        $requestId=(int)$existing['request_id'];
        $codeStmt=$pdo->prepare("SELECT request_code FROM collection_requests WHERE request_id=?");
        $codeStmt->execute([$requestId]);
        $code=(string)$codeStmt->fetchColumn();
        $pdo->prepare(
            "UPDATE collection_requests
                SET status='READY_FOR_ARRIVAL',location=?,instructions=?,accepted_by=?,accepted_at=NOW(),reason=NULL
              WHERE request_id=?"
        )->execute([$location,'Please visit the Lost & Found Office and present your active campus ID. No appointment is required.',(int)$U['user_id'],$requestId]);
    }else{
        $pdo->prepare(
            "INSERT INTO collection_requests
                (request_code,task_id,claimant_user_id,collection_priority,status,location,instructions,accepted_by,accepted_at)
             VALUES(?,?,?,?,'READY_FOR_ARRIVAL',?,?,?,NOW())"
        )->execute([
            $code,$h['task_id'],$h['claimant_user_id'],$h['collection_priority'],$location,
            'Please visit the Lost & Found Office and present your active campus ID. No appointment is required.',(int)$U['user_id']
        ]);
        $requestId=(int)$pdo->lastInsertId();
    }

    record_claim_history(
        (int)$claimId,'READY_FOR_COLLECTION','AWAITING_COLLECTION','READY_FOR_COLLECTION',
        'Staff A confirmed the approved item is in office custody and marked it Ready for Collection. Request '.$code.'.'
    );
    audit('COLLECTION_MARKED_READY','collection_request',$requestId,'AWAITING_COLLECTION','READY_FOR_COLLECTION');
    notify(
        (int)$h['claimant_user_id'],'READY_FOR_COLLECTION','Your item is Ready for Collection',
        $h['item_name'].' ('.$h['reference_code'].') is ready for collection. Please coordinate with the Lost & Found Office and bring your active campus ID. No appointment is required.',
        APP_URL.'/student/my-claims.php#claim-'.$claimId
    );
    notify_role(
        'security','READY_FOR_COLLECTION','Item Ready for Collection',
        claim_reference((int)$claimId).' for '.$h['item_name'].' is ready for student arrival and handover checks.',
        APP_URL.'/staff/walk-ins.php'
    );
    $pdo->commit();
    json_response(['ok'=>true,'message'=>'Item marked Ready for Collection. The student was notified to coordinate with the Lost & Found Office.']);
}catch(Throwable $e){
    if($pdo->inTransaction())$pdo->rollBack();
    error_log('collection/mark-ready: '.$e->getMessage());
    json_response(['ok'=>false,'error'=>'The item could not be marked ready.'],500);
}
