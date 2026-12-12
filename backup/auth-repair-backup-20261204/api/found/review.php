<?php
/** POST /api/found/review.php - Staff A found-report review actions. */
require_once __DIR__.'/../../includes/bootstrap.php';
require_once __DIR__.'/../../middleware/auth.php';
$ALLOWED_ROLES=['staff'];
require_once __DIR__.'/../../middleware/role.php';
require_method('POST');
$in=request_input();require_csrf($in['csrf_token']??null);
$U=current_user();
$reportId=filter_var($in['report_id']??null,FILTER_VALIDATE_INT);
$action=(string)($in['action']??'');
$matches=0;
$matchingFailed=false;
if(!$reportId||$reportId<1||!in_array($action,['start_found_review','under_found_review','resolve_found_review','request_found_information','verify_found','reject_found'],true)){
  json_response(['ok'=>false,'error'=>'Choose a valid found-report action.'],422);
}
try{
  $pdo->beginTransaction();
  $stmt=$pdo->prepare("SELECT fr.found_report_id,fr.finder_user_id,fr.status,fr.review_status,
    fr.information_request, i.item_id,i.name,i.reference_code,i.status AS item_status
    FROM found_reports fr JOIN items i ON i.item_id=fr.item_id
    WHERE fr.found_report_id=? FOR UPDATE");
  $stmt->execute([$reportId]);$report=$stmt->fetch();
  if(!$report||in_array($report['status'],['RELEASED','RESOLVED','ARCHIVED','REJECTED','UNCLAIMED','CLOSED'],true)){
    $pdo->rollBack();json_response(['ok'=>false,'error'=>'That found report is not active.'],409);
  }
  if(in_array($action,['start_found_review','under_found_review'],true)){
    $reason=trim((string)($in['reason']??$in['notes']??''));
    if(mb_strlen($reason)<5||mb_strlen($reason)>500){
      $pdo->rollBack();json_response(['ok'=>false,'error'=>'Enter a 5 to 500 character review reason.'],422);
    }
    $pdo->prepare("UPDATE found_reports SET review_status='UNDER_REVIEW',information_request=?,information_requested_at=NOW(),information_requested_by=?,reviewed_by=?,reviewed_at=NULL WHERE found_report_id=?")
      ->execute([$reason,(int)$U['user_id'],(int)$U['user_id'],$reportId]);
    $pdo->prepare("UPDATE items SET status='UNDER_REVIEW' WHERE item_id=? AND status NOT IN ('RELEASED','RETURNED','ARCHIVED','UNCLAIMED')")
      ->execute([(int)$report['item_id']]);
    audit('FOUND_REPORT_REVIEW_STARTED','found_report',$reportId,$report['review_status'],['review_status'=>'UNDER_REVIEW','reason'=>$reason]);
    notify((int)$report['finder_user_id'],'REPORT_UNDER_REVIEW','Found report under review',
      'Staff placed '.$report['name'].' ('.$report['reference_code'].') under review. '.$reason,
      APP_URL.'/student/my-reports.php');
  }elseif($action==='resolve_found_review'){
    $resolution=trim((string)($in['resolution']??$in['reason']??$in['notes']??''));
    if(mb_strlen($resolution)<5||mb_strlen($resolution)>500){
      $pdo->rollBack();json_response(['ok'=>false,'error'=>'Enter a 5 to 500 character resolution note.'],422);
    }
    if($report['review_status']!=='UNDER_REVIEW'){
      $pdo->rollBack();json_response(['ok'=>false,'error'=>'This found report is not under a blocking review.'],409);
    }
    $pdo->prepare("UPDATE found_reports SET review_status='VERIFIED',information_request=NULL,information_requested_at=NULL,information_requested_by=NULL,reviewed_by=?,reviewed_at=NOW() WHERE found_report_id=?")
      ->execute([(int)$U['user_id'],$reportId]);
    $pdo->prepare("UPDATE items SET status='REPORTED' WHERE item_id=? AND status='UNDER_REVIEW'")
      ->execute([(int)$report['item_id']]);
    audit('FOUND_REPORT_REVIEW_RESOLVED','found_report',$reportId,'UNDER_REVIEW',['resolution_status'=>'VERIFIED','resolution_note'=>$resolution]);
    notify((int)$report['finder_user_id'],'FOUND_REPORT_REVIEW_RESOLVED','Found report review resolved',
      'Staff resolved the under-review status for '.$report['name'].' ('.$report['reference_code'].'). '.$resolution,
      APP_URL.'/student/my-reports.php');
  }elseif($action==='request_found_information'){
    $request=trim((string)($in['information_request']??$in['reason']??''));
    if(mb_strlen($request)<5||mb_strlen($request)>500){
      $pdo->rollBack();json_response(['ok'=>false,'error'=>'Enter 5 to 500 characters explaining what is needed.'],422);
    }
    $pdo->prepare("UPDATE found_reports SET review_status='INFORMATION_REQUIRED',
      information_request=CASE WHEN information_request IS NULL OR information_request=''
                              THEN ? ELSE CONCAT(information_request,'\n---\n',?) END,
      information_requested_at=NOW(),information_requested_by=?,reviewed_by=NULL,reviewed_at=NULL
      WHERE found_report_id=?")
      ->execute([$request,$request,(int)$U['user_id'],$reportId]);
    audit('FOUND_REPORT_INFORMATION_REQUESTED','found_report',$reportId,$report['review_status'],'INFORMATION_REQUIRED');
    notify((int)$report['finder_user_id'],'FOUND_REPORT_MORE_INFO','More information is needed',
      $request.' Staff needs additional details for '.$report['name'].' ('.$report['reference_code'].').',
      APP_URL.'/student/edit-report.php?type=found&id='.$reportId);
  }elseif($action==='reject_found'){
    $reason=trim((string)($in['reason']??$in['notes']??''));
    if(mb_strlen($reason)<5||mb_strlen($reason)>500){
      $pdo->rollBack();json_response(['ok'=>false,'error'=>'Enter a 5 to 500 character rejection reason.'],422);
    }
    $pdo->prepare("UPDATE found_reports SET status='REJECTED',review_status='REJECTED',reviewed_by=?,reviewed_at=NOW(),information_request=NULL WHERE found_report_id=?")
      ->execute([(int)$U['user_id'],$reportId]);
    $pdo->prepare("UPDATE items SET status='REJECTED' WHERE item_id=?")
      ->execute([(int)$report['item_id']]);
    audit('FOUND_REPORT_REJECTED','found_report',$reportId,$report['review_status'],['status'=>'REJECTED','reason'=>$reason]);
    notify((int)$report['finder_user_id'],'FOUND_REPORT_REJECTED','Found report rejected',
      'Staff rejected '.$report['name'].' ('.$report['reference_code'].'). '.$reason,
      APP_URL.'/student/my-reports.php');
  }else{
    $notes=trim((string)($in['notes']??$in['reason']??''));
    if(mb_strlen($notes)>500){
      $pdo->rollBack();json_response(['ok'=>false,'error'=>'Verification notes must be 500 characters or fewer.'],422);
    }
    if($report['review_status']==='INFORMATION_REQUIRED'){
      $pdo->rollBack();json_response(['ok'=>false,'error'=>'Unresolved information is still required before verification.'],409);
    }
    if(in_array($report['review_status'],['VERIFIED'],true)){
      $pdo->rollBack();json_response(['ok'=>false,'error'=>'This found report is already verified.'],409);
    }
    $pdo->prepare("UPDATE found_reports SET review_status='VERIFIED',information_request=NULL,reviewed_by=?,reviewed_at=NOW() WHERE found_report_id=?")
      ->execute([(int)$U['user_id'],$reportId]);
    $pdo->prepare("UPDATE found_reports SET information_request=NULL,information_requested_at=NULL,information_requested_by=NULL WHERE found_report_id=?")
      ->execute([$reportId]);
    $pdo->prepare("UPDATE items SET status='REPORTED' WHERE item_id=? AND status IN ('UNDER_REVIEW','VERIFIED','REPORTED')")
      ->execute([(int)$report['item_id']]);
    audit('FOUND_REPORT_VERIFIED','found_report',$reportId,$report['review_status'],$notes ?: 'VERIFIED');
    notify((int)$report['finder_user_id'],'FOUND_REPORT_VERIFIED','Found report verified',
      'Staff verified '.$report['name'].' ('.$report['reference_code'].').',
      APP_URL.'/student/my-reports.php');
    $matchingFailed=true;
    $matches=run_matching_for_found((int)$reportId);
    $matchingFailed=false;
  }
  $pdo->commit();
}catch(Throwable $e){
  if($pdo->inTransaction())$pdo->rollBack();
  error_log('found/review: '.$e->getMessage());
  json_response(['ok'=>false,'error'=>$matchingFailed
    ? 'Possible matches could not be generated, so verification was rolled back. Please try again.'
    : 'The found report could not be updated. No changes were saved.'],500);
}
$message = $action === 'verify_found'
  ? 'Found report verified. ' . $matches . ' new possible match' . ($matches === 1 ? '' : 'es') . ' generated.'
  : 'Found report review updated.';
json_response(['ok'=>true,'message'=>$message,'matches'=>$matches]);
