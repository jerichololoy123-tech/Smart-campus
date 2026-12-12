<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../config/mail.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_method('POST');
$in=request_input(); require_csrf($in['csrf_token']??null); $U=current_user();
if (!in_array($U['role_name']??'', ['admin','staff','security'], true)) json_response(['ok'=>false,'error'=>'This account type cannot change email here.'],403);
$action=(string)($in['action']??''); $uid=(int)$U['user_id'];
if ($action==='request_code') {
  $email=strtolower(trim((string)($in['new_email']??''))); $confirm=strtolower(trim((string)($in['confirm_email']??''))); $current=(string)($in['current_password']??'');
  if (!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>120) json_response(['ok'=>false,'error'=>'Enter a valid email address.'],422);
  if ($email!==$confirm) json_response(['ok'=>false,'error'=>'The email addresses do not match.'],422);
  if ($email===strtolower((string)$U['email'])) json_response(['ok'=>false,'error'=>'Enter a different email address.'],422);
  if (!smtp_ready()) json_response(['ok'=>false,'error'=>'Email delivery is not configured. Your current email was not changed.'],503);
  $q=$pdo->prepare('SELECT password_hash,email FROM users WHERE user_id=? AND status=\'ACTIVE\''); $q->execute([$uid]); $acct=$q->fetch();
  if (!$acct||!password_verify($current,(string)$acct['password_hash'])) json_response(['ok'=>false,'error'=>'Your current password is not correct.'],401);
  $q=$pdo->prepare('SELECT COUNT(*) FROM email_change_requests WHERE user_id=? AND created_at>DATE_SUB(NOW(),INTERVAL 1 HOUR)'); $q->execute([$uid]);
  if ((int)$q->fetchColumn()>=3) json_response(['ok'=>false,'error'=>'Too many verification requests. Try again later.'],429);
  $q=$pdo->prepare('SELECT 1 FROM users WHERE email=? AND user_id<>?'); $q->execute([$email,$uid]); if($q->fetchColumn()) json_response(['ok'=>false,'error'=>'That email is already registered.'],409);
  $code=str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
  try {
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE email_change_requests SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$uid]);
    $pdo->prepare('INSERT INTO email_change_requests(user_id,pending_email,code_hash,expires_at) VALUES(?,?,?,DATE_ADD(NOW(),INTERVAL 10 MINUTE))')->execute([$uid,$email,password_hash($code,PASSWORD_DEFAULT)]);
    $requestId=(int)$pdo->lastInsertId(); $pdo->commit();
    try { send_email_change_code($email,$code); }
    catch(Throwable $mailEx) { $pdo->prepare('UPDATE email_change_requests SET used_at=NOW() WHERE request_id=?')->execute([$requestId]); error_log('Email change verification delivery failed for user ID '.$uid.': '.$mailEx->getMessage()); json_response(['ok'=>false,'error'=>'The verification email could not be sent. Your current email remains unchanged.'],502); }
    audit('EMAIL_CHANGE_REQUESTED','user',$uid,null,['pending_email'=>$email]);
    json_response(['ok'=>true,'message'=>'A verification code was sent to the new email address.']);
  } catch(Throwable $ex) {if($pdo->inTransaction())$pdo->rollBack(); error_log('email change request: '.$ex->getMessage()); json_response(['ok'=>false,'error'=>'Could not start email verification.'],500);}
}
if ($action==='verify_code') {
  $requestId=(int)($in['request_id']??0); $code=trim((string)($in['code']??''));
  if (!$requestId||!preg_match('/^\d{6}$/',$code)) json_response(['ok'=>false,'error'=>'Enter the six-digit verification code.'],422);
  try {
    $pdo->beginTransaction();
    $q=$pdo->prepare('SELECT e.*,u.email AS old_email FROM email_change_requests e JOIN users u ON u.user_id=e.user_id WHERE e.request_id=? AND e.user_id=? FOR UPDATE'); $q->execute([$requestId,$uid]); $r=$q->fetch();
    if (!$r||$r['used_at']||strtotime($r['expires_at'])<time()||(int)$r['attempt_count']>=5) { $pdo->rollBack(); json_response(['ok'=>false,'error'=>'This verification request is expired or unavailable. Request another code.'],410); }
    if (!password_verify($code,(string)$r['code_hash'])) { $pdo->prepare('UPDATE email_change_requests SET attempt_count=attempt_count+1 WHERE request_id=?')->execute([$requestId]); $pdo->commit(); json_response(['ok'=>false,'error'=>'The verification code is not correct.'],422); }
    $q=$pdo->prepare('SELECT 1 FROM users WHERE email=? AND user_id<>?'); $q->execute([$r['pending_email'],$uid]); if($q->fetchColumn()) { $pdo->rollBack(); json_response(['ok'=>false,'error'=>'That email is now in use. Request a new code.'],409); }
    $pdo->prepare('UPDATE users SET email=?,email_verified_at=NOW() WHERE user_id=?')->execute([$r['pending_email'],$uid]);
    $pdo->prepare('UPDATE email_change_requests SET used_at=NOW() WHERE request_id=?')->execute([$requestId]);
    $pdo->prepare('UPDATE password_resets SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$uid]);
    audit('EMAIL_CHANGED','user',$uid,$r['old_email'],$r['pending_email']); $pdo->commit();
    try { send_email_changed_notice((string)$r['old_email']); } catch(Throwable $e) {error_log('Email-change notice failed for user ID '.$uid.': '.$e->getMessage());}
    session_regenerate_id(true);
    json_response(['ok'=>true,'message'=>'Your email address has been verified and updated.']);
  } catch(Throwable $ex) {if($pdo->inTransaction())$pdo->rollBack(); error_log('email change verification: '.$ex->getMessage()); json_response(['ok'=>false,'error'=>'Could not verify the new email address.'],500);}
}
json_response(['ok'=>false,'error'=>'Unknown action.'],422);
