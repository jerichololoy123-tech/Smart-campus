<?php
/** POST /api/found/transfer.php - Security submits a found item transfer to Staff. */
require_once __DIR__.'/../../includes/bootstrap.php';
require_once __DIR__.'/../../middleware/auth.php';
$ALLOWED_ROLES=['security'];
require_once __DIR__.'/../../middleware/role.php';
require_method('POST');
$in=request_input();require_csrf($in['csrf_token']??null);
$U=current_user();
$foundReportId=filter_var($in['found_report_id']??null,FILTER_VALIDATE_INT);
$temporaryLocation=trim((string)($in['temporary_location']??''));
$notes=trim((string)($in['notes']??''));
if(!$foundReportId||$foundReportId<1||$temporaryLocation===''||mb_strlen($temporaryLocation)>160||mb_strlen($notes)>255){
  json_response(['ok'=>false,'error'=>'Choose a valid found report and provide valid transfer details.'],422);
}
if(($in['physical_custody_confirmed']??'')!=='1'){
  json_response(['ok'=>false,'error'=>'Confirm that Campus Security physically has the item before recording temporary custody.'],422);
}
try{
  $pdo->beginTransaction();
  $stmt=$pdo->prepare("SELECT fr.found_report_id,fr.finder_user_id,fr.status AS found_status,i.item_id,i.name,i.reference_code,i.status AS item_status
    FROM found_reports fr JOIN items i ON i.item_id=fr.item_id
    WHERE fr.found_report_id=? AND fr.status IN ('OPEN','MATCHED') AND i.kind='FOUND'
      AND i.status NOT IN ('RELEASED','RETURNED','ARCHIVED','UNCLAIMED') FOR UPDATE");
  $stmt->execute([$foundReportId]);
  $report=$stmt->fetch();
  if(!$report){$pdo->rollBack();json_response(['ok'=>false,'error'=>'That found-item report could not be found.'],404);}
  $activeCustody=$pdo->prepare("SELECT 1 FROM custody_records WHERE item_id=? AND status='IN_CUSTODY' LIMIT 1 FOR UPDATE");
  $activeCustody->execute([(int)$report['item_id']]);
  if($activeCustody->fetchColumn()){
    $pdo->rollBack();json_response(['ok'=>false,'error'=>'Office A has already recorded physical receipt for this item.'],409);
  }
  $existing=$pdo->prepare("SELECT transfer_id,status FROM security_transfers WHERE found_report_id=? FOR UPDATE");
  $existing->execute([$foundReportId]);$transfer=$existing->fetch();
  if($transfer){$pdo->rollBack();json_response(['ok'=>false,'error'=>'A transfer history already exists for this found item. Contact Office A if another transfer is needed.'],409);}
  $pdo->prepare("INSERT INTO security_transfers(found_report_id,item_id,transferring_user_id,temporary_location,status,discrepancy_note)
    VALUES(?,?,?,?,'PENDING',?)")->execute([$foundReportId,(int)$report['item_id'],(int)$U['user_id'],$temporaryLocation?:null,$notes?:null]);
  $transferId=(int)$pdo->lastInsertId();
  audit('SECURITY_TRANSFER_CREATED','found_report',(int)$foundReportId,null,['transfer_id'=>$transferId,'status'=>'PENDING','temporary_location'=>$temporaryLocation,'physical_custody_confirmed'=>true]);
  notify_role('staff','SECURITY_TRANSFER_PENDING','Security submitted a found-item transfer',
    $report['reference_code'].' '.$report['name'].' is in temporary Security custody and awaiting physical receipt by Staff.',
    APP_URL.'/office-a/found-items.php');
  $pdo->commit();
}catch(Throwable $e){
  if($pdo->inTransaction())$pdo->rollBack();
  error_log('found/transfer: '.$e->getMessage());
  json_response(['ok'=>false,'error'=>'The transfer could not be recorded.'],500);
}
json_response(['ok'=>true,'message'=>'Temporary Security custody recorded; transfer submitted to Staff for physical receipt.','transfer_id'=>$transferId]);
