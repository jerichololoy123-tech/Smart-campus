<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_method('POST'); $U=current_user(); $in=request_input(); require_csrf($in['csrf_token']??null);
if(!in_array($U['role_name'],['admin','staff','staff'],true)) json_response(['ok'=>false,'error'=>'Profile updates are not available for this account.'],403);
$name=trim((string)($in['display_name']??'')); $contact=trim((string)($in['contact_number']??''));
if(mb_strlen($name)<2||mb_strlen($name)>120) json_response(['ok'=>false,'error'=>'Enter a name between 2 and 120 characters.'],422);
if($contact!==''&&!preg_match('/^[0-9+()\-\s]{7,30}$/',$contact)) json_response(['ok'=>false,'error'=>'Enter a valid contact number.'],422);
try{$q=$pdo->prepare('SELECT display_name,contact_number FROM users WHERE user_id=? AND status=\'ACTIVE\' FOR UPDATE');$pdo->beginTransaction();$q->execute([(int)$U['user_id']]);$old=$q->fetch();if(!$old){$pdo->rollBack();json_response(['ok'=>false,'error'=>'Account unavailable.'],404);}$pdo->prepare('UPDATE users SET display_name=?,contact_number=? WHERE user_id=?')->execute([$name,$contact?:null,(int)$U['user_id']]);audit('PROFILE_UPDATED','user',(int)$U['user_id'],['display_name'=>$old['display_name'],'contact_number'=>$old['contact_number']],['display_name'=>$name,'contact_number'=>$contact?:null]);$pdo->commit();json_response(['ok'=>true,'message'=>'Profile information updated.']);}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('account profile update: '.$e->getMessage());json_response(['ok'=>false,'error'=>'Profile information could not be updated.'],500);}
