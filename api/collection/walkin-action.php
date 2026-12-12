<?php
require_once __DIR__.'/../../includes/bootstrap.php';require_once __DIR__.'/../../middleware/auth.php';$ALLOWED_ROLES=['staff','security'];require_once __DIR__.'/../../middleware/role.php';
require_once APP_ROOT.'/includes/collection-scheduling.php';
require_method('POST');$in=request_input();require_csrf($in['csrf_token']??null);$U=current_user();
$requestId=filter_var($in['request_id']??0,FILTER_VALIDATE_INT);$action=strtoupper(trim((string)($in['action']??'')));$reason=trim((string)($in['reason']??''));
if(!$requestId||$requestId<1||!in_array($action,['ACCEPT','DECLINE','ARRIVED','START_VERIFICATION'],true)||mb_strlen($reason)>255||($action==='DECLINE'&&mb_strlen($reason)<5))json_response(['ok'=>false,'error'=>'Choose a valid walk-in action and provide a reason when declining.'],422);
if(in_array($action,['ACCEPT','DECLINE','ARRIVED'],true)&&$U['role_name']!=='security')json_response(['ok'=>false,'error'=>'Only Campus Security can manage walk-in arrival requests.'],403);
if(in_array($action,['ACCEPT','DECLINE','ARRIVED'],true)&&!user_has_permission('walkin.arrival.record'))json_response(['ok'=>false,'error'=>'You do not have permission to manage walk-in arrival requests.'],403);
if($action==='START_VERIFICATION' && $U['role_name']!=='security')json_response(['ok'=>false,'error'=>'Only Campus Security can start identity and item verification.'],403);
try{$pdo->beginTransaction();$q=$pdo->prepare("SELECT cr.*,ht.task_id,ht.status AS handover_status,ht.received_at,c.claim_id,c.status AS claim_status,c.admin_approval_status,i.status AS item_status,i.name AS item_name,fr.status AS found_status,assigned_role.role_name AS assigned_role,
 m.status AS match_status,lr.reporter_user_id AS match_owner_user_id,owner.status AS match_owner_account_status,owner_role.role_name AS match_owner_role,claimant.status AS claimant_account_status,claimant_role.role_name AS claimant_role,
 EXISTS(SELECT 1 FROM custody_records cu JOIN users receiver ON receiver.user_id=cu.received_by JOIN roles rr ON rr.role_id=receiver.role_id WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY' AND rr.role_name='staff') AS in_custody,
 EXISTS(SELECT 1 FROM release_transactions rt WHERE rt.claim_id=c.claim_id OR rt.item_id=i.item_id) AS released
 FROM collection_requests cr JOIN handover_tasks ht ON ht.task_id=cr.task_id JOIN claims c ON c.claim_id=ht.claim_id JOIN items i ON i.item_id=ht.item_id JOIN found_reports fr ON fr.found_report_id=c.found_report_id LEFT JOIN matches m ON m.match_id=c.match_id AND m.found_report_id=fr.found_report_id LEFT JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id LEFT JOIN users owner ON owner.user_id=lr.reporter_user_id LEFT JOIN roles owner_role ON owner_role.role_id=owner.role_id LEFT JOIN users claimant ON claimant.user_id=c.claimant_user_id LEFT JOIN roles claimant_role ON claimant_role.role_id=claimant.role_id LEFT JOIN users assigned_user ON assigned_user.user_id=cr.assigned_officer_user_id LEFT JOIN roles assigned_role ON assigned_role.role_id=assigned_user.role_id WHERE cr.request_id=? FOR UPDATE");$q->execute([$requestId]);$r=$q->fetch();
 if(!$r){$pdo->rollBack();json_response(['ok'=>false,'error'=>'Walk-in request not found.'],404);}
 if($action==='ARRIVED' && $r['arrived_at']){
  $pdo->rollBack();json_response(['ok'=>false,'error'=>'The student arrival has already been recorded.'],409);
 }
 if($action!=='DECLINE'&&($r['claim_status']!=='READY_FOR_RELEASE'||!in_array($r['admin_approval_status'],['APPROVED','NOT_REQUIRED'],true)||$r['match_status']!=='CONFIRMED'||(int)$r['match_owner_user_id']!==(int)$r['claimant_user_id']||$r['match_owner_account_status']!=='ACTIVE'||$r['match_owner_role']!=='student'||$r['claimant_account_status']!=='ACTIVE'||$r['claimant_role']!=='student'||empty($r['received_at'])||!in_array($r['handover_status'],['READY_FOR_COLLECTION','IN_COLLECTION'],true)||$r['item_status']!=='READY_FOR_RELEASE'||!in_array($r['found_status'],['OPEN','MATCHED'],true)||!(int)$r['in_custody']||(int)$r['released'])){$pdo->rollBack(); json_response(['ok'=>false,'error'=>'This walk-in is not authorized. Confirm the verified owner, Staff A custody, item readiness, and hold status.'],409);}
 if($r['assigned_officer_user_id']&&(int)$r['assigned_officer_user_id']!==(int)$U['user_id']
    &&(($U['role_name']==='staff'&&$r['assigned_role']==='staff')
      ||($U['role_name']==='security'&&$r['assigned_role']==='security'))){$pdo->rollBack();json_response(['ok'=>false,'error'=>'This request is assigned to another officer.'],403);}
 $map=[
  'ACCEPT'=>['expected'=>'REQUESTED','next'=>'ACCEPTED'],
  'DECLINE'=>['expected'=>'REQUESTED','next'=>'DECLINED'],
  'ARRIVED'=>['expected'=>'READY_FOR_ARRIVAL','next'=>'UNDER_VERIFICATION'],
  'START_VERIFICATION'=>['expected'=>'ARRIVED','next'=>'UNDER_VERIFICATION'],
 ];
 $transition=$map[$action];
 $expected=$transition['expected'];
 $next=$transition['next'];
 if($r['status']!==$expected){
  $pdo->rollBack();
  json_response(['ok'=>false,'error'=>'This walk-in request has changed. Refresh the queue and check its current status.'],409);
 }
 if($action==='ACCEPT'){[$isOpen,$closedReason]=collection_walkin_available($pdo,$requestId);if(!$isOpen){$pdo->rollBack();json_response(['ok'=>false,'error'=>$closedReason.' Decline the request with an explanation.'],409);}$pdo->prepare("UPDATE collection_requests SET status='ACCEPTED',accepted_by=?,accepted_at=NOW(),assigned_officer_user_id=? WHERE request_id=?")->execute([(int)$U['user_id'],(int)$U['user_id'],$requestId]);}
 elseif($action==='DECLINE')$pdo->prepare("UPDATE collection_requests SET status='DECLINED',reason=?,assigned_officer_user_id=? WHERE request_id=?")->execute([$reason,(int)$U['user_id'],$requestId]);
 else if($action==='ARRIVED'){
  $assignedOfficer = $r['assigned_officer_user_id'];
  $update=$pdo->prepare("UPDATE collection_requests SET status='UNDER_VERIFICATION',arrived_by=?,arrived_at=NOW(),assigned_officer_user_id=? WHERE request_id=? AND status='READY_FOR_ARRIVAL' AND arrived_at IS NULL");
  $update->execute([(int)$U['user_id'],$assignedOfficer,$requestId]);
  if($update->rowCount()!==1){
   $pdo->rollBack();json_response(['ok'=>false,'error'=>'The student arrival was already recorded or the walk-in changed.'],409);
  }
  $pdo->prepare("UPDATE handover_tasks SET status='IN_COLLECTION' WHERE task_id=? AND status='READY_FOR_COLLECTION'")->execute([$r['task_id']]);
 }
 else { $pdo->prepare("UPDATE collection_requests SET status='UNDER_VERIFICATION' WHERE request_id=?")->execute([$requestId]); $pdo->prepare("UPDATE handover_tasks SET status='IN_COLLECTION' WHERE task_id=?")->execute([$r['task_id']]); }
 $event='WALK_IN_'.$action;record_claim_history((int)$r['claim_id'],$event,$r['status'],$next,$reason?:'Walk-in request '.$r['request_code'].' updated.');audit($event,'collection_request',$requestId,$r['status'],$next.($reason?': '.$reason:''));
 $body=match($action){'ACCEPT'=>'Campus Security accepted walk-in request '.$r['request_code'].'. Please visit the Lost & Found Office and present your active campus ID. No appointment is required.','DECLINE'=>'Campus Security declined walk-in request '.$r['request_code'].'. Reason: '.$reason,'ARRIVED'=>'Campus Security recorded your arrival for '.$r['request_code'] .' and will verify your identity and the item.','START_VERIFICATION'=>'Campus Security started verification for '.$r['request_code'].'.'};
 notify((int)$r['claimant_user_id'],$event,'Collection status update',$body,APP_URL.'/student/my-claims.php?view=tracking#claim-'.$r['claim_id']);
 notify_role('admin',$event,'Walk-in request updated',$r['request_code'].' for '.$r['item_name'].' is now '.strtolower($next).'.',APP_URL.'/admin/return-schedule.php?view=all');
 if($action==='ARRIVED'){
  notify_role('staff','STUDENT_ARRIVED','Student arrived for collection',
   claim_reference((int)$r['claim_id']).' / '.$r['request_code'].' — The student is physically present. Verify the student ID and physical item in the Security handover queue.',
   APP_URL.'/staff/release.php');
 }
 $pdo->commit();json_response(['ok'=>true,'message'=>'Walk-in request '.$next.'.']);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('collection/walkin-action: '.$e->getMessage());json_response(['ok'=>false,'error'=>'Walk-in request could not be updated. Refresh and try again.'],500);}
