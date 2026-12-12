<?php
/** POST /api/admin/manage.php — administration actions (categories, locations, users, settings). */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/messaging.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();
$action = (string)($in['action'] ?? '');

switch ($action) {

case 'student_registration_under_review':
case 'student_registration_resubmission':
case 'student_registration_suspend':
    if (!user_has_permission('student.verification.manage')) {
        json_response(['ok'=>false,'error'=>'You do not have permission to manage student verification.'],403);
    }
    $userId=(int)($in['user_id']??0);
    $reason=trim((string)($in['reason']??''));
    if($userId<1)json_response(['ok'=>false,'error'=>'Choose a valid student account.'],422);
    if(mb_strlen($reason)<5||mb_strlen($reason)>255)json_response(['ok'=>false,'error'=>'Provide a reason between 5 and 255 characters.'],422);
    $status=match($action){
        'student_registration_under_review'=>'UNDER_REVIEW',
        'student_registration_resubmission'=>'RESUBMISSION_REQUIRED',
        'student_registration_suspend'=>'SUSPENDED',
    };
    try{
        $pdo->beginTransaction();
        $stmt=$pdo->prepare("SELECT s.student_id,s.user_id FROM students s JOIN users u ON u.user_id=s.user_id JOIN roles r ON r.role_id=u.role_id WHERE s.user_id=? AND r.role_name='student' FOR UPDATE");
        $stmt->execute([$userId]);$student=$stmt->fetch();
        if(!$student){$pdo->rollBack();json_response(['ok'=>false,'error'=>'Student account not found.'],404);}
        $pdo->prepare("UPDATE students SET registration_approval_status=?,registration_approved_by=?,registration_rejection_reason=?,registration_reviewed_at=NOW() WHERE student_id=?")
            ->execute([$status,(int)$U['user_id'],$reason,(int)$student['student_id']]);
        if($status==='SUSPENDED'){
            $pdo->prepare("UPDATE users SET status='SUSPENDED' WHERE user_id=?")->execute([$userId]);
            tab_auth_revoke_user($userId);
        }
        audit('STUDENT_REGISTRATION_'.$status,'student',(int)$student['student_id'],null,$status,(int)$U['user_id']);
        notify($userId,'STUDENT_REGISTRATION_'.$status,
            $status==='SUSPENDED'?'Student account suspended':($status==='UNDER_REVIEW'?'Student verification under review':'Corrected document required'),
            $status==='SUSPENDED'?'Your account has been suspended. Reason: '.$reason:
                ($status==='UNDER_REVIEW'?'Your student verification is now under administrator review.':
                'Please upload a corrected document. Reason: '.$reason),
            APP_URL.'/student-status.php');
        $pdo->commit();
    }catch(Throwable $exception){
        if($pdo->inTransaction())$pdo->rollBack();
        error_log('student verification status update: '.$exception->getMessage());
        json_response(['ok'=>false,'error'=>'The verification status could not be updated.'],500);
    }
    json_response(['ok'=>true,'message'=>'Student verification status updated.']);

case 'student_registration_approve':
case 'student_registration_reject':
case 'student_registration_correction':
    $userId = (int)($in['user_id'] ?? 0);
    $reason = trim((string)($in['reason'] ?? ''));
    if ($userId < 1) json_response(['ok' => false, 'error' => 'Choose a valid student account.'], 422);
    if ($action !== 'student_registration_approve'
        && (mb_strlen($reason) < 5 || mb_strlen($reason) > 255)) {
        json_response(['ok' => false, 'error' => 'Provide a reason between 5 and 255 characters.'], 422);
    }
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "SELECT s.student_id,s.user_id,s.registration_approval_status,u.email_verified_at,u.status AS account_status,r.role_name
               FROM students s JOIN users u ON u.user_id=s.user_id JOIN roles r ON r.role_id=u.role_id
              WHERE s.user_id=? FOR UPDATE"
        );
        $stmt->execute([$userId]);
        $student = $stmt->fetch();
        if (!$student || $student['role_name'] !== 'student') {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Student account not found.'], 404);
        }
        if (!$student['email_verified_at']) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'The student must verify the registered email first.'], 409);
        }
        if ($action === 'student_registration_approve') {
            if ($student['registration_approval_status'] === 'APPROVED') {
                $pdo->commit();
                json_response(['ok' => true, 'already_processed' => true, 'message' => 'This registration is already approved.']);
            }
            $documentCheck = $pdo->prepare(
                "SELECT 1 FROM identification_documents
                  WHERE owner_user_id=? AND is_current=1 AND status='VERIFIED'
                    AND document_type IN ('STUDENT_ID_FRONT','COR') LIMIT 1"
            );
            $documentCheck->execute([$userId]);
            if (!$documentCheck->fetchColumn()) {
                $pdo->rollBack();
                json_response(['ok'=>false,'error'=>'Approve or verify the submitted School ID or COR before approving this student account.'],409);
            }
            $pdo->prepare(
                "UPDATE students SET registration_approval_status='APPROVED',
                    registration_approved_by=?,registration_approved_at=NOW(),
                    registration_rejection_reason=NULL,registration_reviewed_at=NOW()
                  WHERE student_id=? AND registration_approval_status='PENDING'"
            )->execute([(int)$U['user_id'], (int)$student['student_id']]);
            audit('STUDENT_REGISTRATION_APPROVED','student',(int)$student['student_id'],'PENDING','APPROVED',(int)$U['user_id']);
            notify($userId,'STUDENT_REGISTRATION_APPROVED','Student Account Approved',
                'Your student account has been approved. Your Student ID must also be verified before Student Portal access.',
                APP_URL.'/login.php');
            $message = 'Student registration approved.';
        } else {
            $status = $action === 'student_registration_reject' ? 'REJECTED' : 'CORRECTION_REQUIRED';
            $pdo->prepare(
                "UPDATE students SET registration_approval_status=?,
                    registration_approved_by=?,registration_approved_at=?,
                    registration_rejection_reason=?,registration_reviewed_at=NOW()
                  WHERE student_id=? AND registration_approval_status='PENDING'"
            )->execute([$status, (int)$U['user_id'],
                $status === 'REJECTED' ? date('Y-m-d H:i:s') : null,
                $reason, (int)$student['student_id']]);
            audit('STUDENT_REGISTRATION_'.$status,'student',(int)$student['student_id'],'PENDING',$status,(int)$U['user_id']);
            notify($userId,'STUDENT_REGISTRATION_'.$status,'Student Registration Review',
                $status === 'REJECTED'
                    ? 'Your registration was not approved. Reason: '.$reason
                    : 'Additional registration information is required. Reason: '.$reason,
                APP_URL.'/login.php');
            $message = $status === 'REJECTED' ? 'Student registration rejected.' : 'Correction request saved.';
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('admin student registration decision: '.$exception->getMessage());
        json_response(['ok'=>false,'error'=>'The registration decision could not be saved.'],500);
    }
    json_response(['ok'=>true,'message'=>$message]);

case 'staff_create':
    $fullName = trim((string)($in['full_name'] ?? ''));
    $username = trim((string)($in['username'] ?? ''));
    $email = strtolower(trim((string)($in['email'] ?? '')));
    $contact = trim((string)($in['contact_number'] ?? ''));
    $password = (string)($in['password'] ?? '');
    $passwordConfirm = (string)($in['password_confirm'] ?? '');
    $role = (string)($in['role_name'] ?? '');
    if (!preg_match('/^[A-Za-z0-9_.-]{3,60}$/', $username)) json_response(['ok'=>false,'error'=>'Username must be 3–60 letters, numbers, dots, dashes, or underscores.'],422);
    if (mb_strlen($fullName)<2 || mb_strlen($fullName)>120) json_response(['ok'=>false,'error'=>'Enter the staff member complete name.'],422);
    if ($contact!=='' && !preg_match('/^[0-9+()\-\s]{7,30}$/',$contact)) json_response(['ok'=>false,'error'=>'Enter a valid contact number.'],422);
    if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>120) json_response(['ok'=>false,'error'=>'Enter a valid email address.'],422);
    if ($passwordError = password_policy_error($password)) json_response(['ok'=>false,'error'=>$passwordError],422);
    if ($password !== $passwordConfirm) json_response(['ok'=>false,'error'=>'The passwords do not match.'],422);
    if (!in_array($role,['staff','security'],true)) json_response(['ok'=>false,'error'=>'Only Staff and Campus Security staff accounts can be created here.'],403);
    try {
        $pdo->beginTransaction();
        lock_staff_capacity($pdo);
        if (staff_capacity_counts($pdo)['total'] >= 5) { $pdo->rollBack(); json_response(['ok'=>false,'error'=>'Staff account limit reached. The system allows a maximum of five staff accounts across Staff and Campus Security.'],409); }
        $check=$pdo->prepare('SELECT 1 FROM users WHERE username=? OR email=? LIMIT 1');$check->execute([$username,$email]);
        if($check->fetchColumn()){$pdo->rollBack();json_response(['ok'=>false,'error'=>'Username or email is already in use.'],409);}
        $insert=$pdo->prepare("INSERT INTO users (username,display_name,email,contact_number,password_hash,role_id,status,created_by_user_id,password_changed_at) VALUES (?,?,?,?,?,(SELECT role_id FROM roles WHERE role_name=?),'ACTIVE',?,NOW())");
        $insert->execute([$username,$fullName,$email,$contact?:null,password_hash($password,PASSWORD_DEFAULT),$role,(int)$U['user_id']]);
        $userId=(int)$pdo->lastInsertId();
        audit('STAFF_ACCOUNT_CREATED','user',$userId,null,['username'=>$username,'email'=>$email,'role'=>$role]);
        $pdo->commit();
    } catch(Throwable $exception) {
        if($pdo->inTransaction())$pdo->rollBack();
        error_log('admin/manage staff_create: '.$exception->getMessage());
        json_response(['ok'=>false,'error'=>'The staff account could not be created.'],500);
    }
    json_response(['ok'=>true,'message'=>'Staff account created.']);

case 'setting_history':
    $key = trim((string)($in['setting_key'] ?? ''));
    if ($key === '' || !preg_match('/^[a-z][a-z0-9_]{0,59}$/', $key)) {
        json_response(['ok' => false, 'error' => 'Choose a valid setting.'], 422);
    }
    $exists = $pdo->prepare('SELECT 1 FROM system_settings WHERE setting_key=?');
    $exists->execute([$key]);
    if (!$exists->fetchColumn()) json_response(['ok' => false, 'error' => 'Unknown setting.'], 404);
    $history = $pdo->prepare("SELECT a.old_value,a.new_value,a.created_at,u.username AS actor FROM audit_logs a LEFT JOIN users u ON u.user_id=a.actor_user_id WHERE a.entity_type='setting' AND (a.old_value LIKE ? OR a.new_value LIKE ?) ORDER BY a.created_at DESC LIMIT 50");
    $pattern = $key . '=%';
    $history->execute([$pattern,$pattern]);
    $safeRows = [];
    foreach ($history->fetchAll() as $record) {
        if (str_starts_with((string)$record['old_value'], $key.'=') || str_starts_with((string)$record['new_value'], $key.'=')) {
            $record['old_value'] = str_starts_with((string)$record['old_value'], $key.'=') ? substr((string)$record['old_value'], strlen($key)+1) : null;
            $record['new_value'] = str_starts_with((string)$record['new_value'], $key.'=') ? substr((string)$record['new_value'], strlen($key)+1) : null;
            $safeRows[] = $record;
        }
    }
    json_response(['ok'=>true,'rows'=>$safeRows]);

case 'category_add':
    $name = trim((string)($in['name'] ?? ''));
    if (mb_strlen($name) < 2) json_response(['ok' => false, 'error' => 'Enter a category name.'], 422);
    try {
        $pdo->prepare("INSERT INTO categories (name) VALUES (?)")->execute([$name]);
    } catch (PDOException $e) { json_response(['ok' => false, 'error' => 'That category already exists.'], 409); }
    audit('SETTINGS_CHANGED', 'category', (int)$pdo->lastInsertId(), null, $name);
    json_response(['ok' => true, 'message' => 'Category added.']);

case 'category_update':
    $id = filter_var($in['category_id'] ?? null, FILTER_VALIDATE_INT);
    $name = trim((string)($in['name'] ?? ''));
    if (!$id || $id < 1 || mb_strlen($name) < 2 || mb_strlen($name) > 60) {
        json_response(['ok' => false, 'error' => 'Enter a category name between 2 and 60 characters.'], 422);
    }
    $stmt = $pdo->prepare('SELECT name FROM categories WHERE category_id=?');
    $stmt->execute([$id]);
    $oldName = $stmt->fetchColumn();
    if ($oldName === false) json_response(['ok' => false, 'error' => 'That category no longer exists.'], 404);
    try {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE categories SET name=? WHERE category_id=?')->execute([$name, $id]);
        audit('CATEGORY_UPDATED', 'category', $id, $oldName, $name);
        $pdo->commit();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($exception->getCode() === '23000') json_response(['ok' => false, 'error' => 'A category with that name already exists.'], 409);
        error_log('admin/manage category_update: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The category could not be updated.'], 500);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('admin/manage category_update: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The category could not be updated.'], 500);
    }
    json_response(['ok' => true, 'message' => 'Category updated.']);

case 'category_toggle':
    $id = (int)($in['category_id'] ?? 0);
    $pdo->prepare("UPDATE categories SET is_active = 1 - is_active WHERE category_id = ?")->execute([$id]);
    audit('SETTINGS_CHANGED', 'category', $id, null, 'toggled');
    json_response(['ok' => true, 'message' => 'Category updated.']);

case 'location_add':
    $name = trim((string)($in['name'] ?? ''));
    $building = trim((string)($in['building'] ?? ''));
    if (mb_strlen($name) < 2) json_response(['ok' => false, 'error' => 'Enter a location name.'], 422);
    $pdo->prepare("INSERT INTO locations (name, building) VALUES (?,?)")->execute([$name, $building ?: null]);
    audit('SETTINGS_CHANGED', 'location', (int)$pdo->lastInsertId(), null, $name);
    json_response(['ok' => true, 'message' => 'Location added.']);

case 'location_update':
    $id = filter_var($in['location_id'] ?? null, FILTER_VALIDATE_INT);
    $name = trim((string)($in['name'] ?? ''));
    $building = trim((string)($in['building'] ?? ''));
    if (!$id || $id < 1 || mb_strlen($name) < 2 || mb_strlen($name) > 100 || mb_strlen($building) > 100) {
        json_response(['ok' => false, 'error' => 'Enter a location name (2–100 characters) and a building name up to 100 characters.'], 422);
    }
    $stmt = $pdo->prepare('SELECT name, building FROM locations WHERE location_id=?');
    $stmt->execute([$id]);
    $old = $stmt->fetch();
    if (!$old) json_response(['ok' => false, 'error' => 'That location no longer exists.'], 404);
    $duplicate = $pdo->prepare('SELECT 1 FROM locations WHERE name=? AND building <=> ? AND location_id<>? LIMIT 1');
    $duplicate->execute([$name, $building ?: null, $id]);
    if ($duplicate->fetchColumn()) json_response(['ok' => false, 'error' => 'A location with that name and building already exists.'], 409);
    try {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE locations SET name=?, building=? WHERE location_id=?')
            ->execute([$name, $building ?: null, $id]);
        audit('LOCATION_UPDATED', 'location', $id, $old, ['name' => $name, 'building' => $building ?: null]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('admin/manage location_update: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The location could not be updated.'], 500);
    }
    json_response(['ok' => true, 'message' => 'Location updated.']);

case 'location_toggle':
    $id = (int)($in['location_id'] ?? 0);
    $pdo->prepare("UPDATE locations SET is_active = 1 - is_active WHERE location_id = ?")->execute([$id]);
    audit('SETTINGS_CHANGED', 'location', $id, null, 'toggled');
    json_response(['ok' => true, 'message' => 'Location updated.']);

case 'user_role':
    $userId = (int)($in['user_id'] ?? 0);
    $role   = (string)($in['role_name'] ?? '');
    if ($userId === (int)$U['user_id']) json_response(['ok' => false, 'error' => 'You cannot change your own role.'], 409);
    if (!in_array($role, ['student','staff','security'], true)) {
        json_response(['ok' => false, 'error' => 'Choose Student, Staff Staff, or Campus Security Staff. Administrator access is assigned only through the approved provisioning process.'], 403);
    }
    $pdo->beginTransaction();
    lock_staff_capacity($pdo);
    $stmt = $pdo->prepare(
        "SELECT r.role_name, u.status
           FROM users u JOIN roles r ON r.role_id=u.role_id
          WHERE u.user_id=? FOR UPDATE"
    );
    $stmt->execute([$userId]);
    $target = $stmt->fetch();
    if (!$target) { $pdo->rollBack(); json_response(['ok' => false, 'error' => 'No such user.'], 404); }
    $old = (string)$target['role_name'];
    if ($old === 'admin') {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'The designated administrator role cannot be changed from User Management.'], 403);
    }
    try {
        if (in_array($role,['staff','security'],true) && !in_array($old,['staff','security'],true) && $target['status'] !== 'DISABLED' && staff_capacity_counts($pdo)['total'] >= 5) { $pdo->rollBack(); json_response(['ok'=>false,'error'=>'Staff account limit reached. The system allows a maximum of five staff accounts across Staff and Campus Security.'],409); }
        $pdo->prepare("UPDATE users SET role_id=(SELECT role_id FROM roles WHERE role_name=?) WHERE user_id=?")
            ->execute([$role, $userId]);
        revoke_user_remember_tokens($userId);
        tab_auth_revoke_user($userId);
        messaging_clear_invalid_assignments($userId, $role, (string)$target['status']);
        audit('ROLE_CHANGED', 'user', $userId, $old, $role);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('admin/manage user_role: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The user role could not be updated. Please try again.'], 500);
    }
    notify($userId, 'ROLE_CHANGED', 'Your access level changed', 'Your account role is now ' . $role . '.');
    json_response(['ok' => true, 'message' => 'Role updated.']);

case 'user_status':
    $userId = (int)($in['user_id'] ?? 0);
    $status = strtoupper((string)($in['status'] ?? ''));
    if ($userId === (int)$U['user_id']) json_response(['ok' => false, 'error' => 'You cannot disable your own account.'], 409);
    if (!in_array($status, ['ACTIVE','PENDING','SUSPENDED','DISABLED'], true)) json_response(['ok' => false, 'error' => 'Unknown status.'], 422);
    $pdo->beginTransaction();
    lock_staff_capacity($pdo);
    $stmt = $pdo->prepare(
        "SELECT r.role_name,u.status FROM users u JOIN roles r ON r.role_id=u.role_id
          WHERE u.user_id=? FOR UPDATE"
    );
    $stmt->execute([$userId]);
    $target = $stmt->fetch();
    if (!$target) { $pdo->rollBack(); json_response(['ok' => false, 'error' => 'No such user.'], 404); }
    $role=(string)$target['role_name'];
    if ($role === 'admin') {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'The designated administrator account cannot be disabled from User Management.'], 403);
    }
    try {
        if (in_array($role,['staff','security'],true) && $target['status']==='DISABLED' && $status !== 'DISABLED' && staff_capacity_counts($pdo)['total'] >= 5) { $pdo->rollBack(); json_response(['ok'=>false,'error'=>'Staff account limit reached. Restore is blocked until a staff slot is available.'],409); }
        $pdo->prepare("UPDATE users SET status=? WHERE user_id=?")->execute([$status, $userId]);
        if ($role === 'student') {
            if ($status === 'SUSPENDED') {
                $pdo->prepare(
                    "UPDATE students SET registration_approval_status='SUSPENDED',
                        registration_approved_by=?,registration_reviewed_at=NOW()
                      WHERE user_id=?"
                )->execute([(int)$U['user_id'],$userId]);
            } elseif ($status === 'ACTIVE') {
                $pdo->prepare(
                    "UPDATE students SET registration_approval_status='APPROVED',
                        registration_approved_by=COALESCE(registration_approved_by,?),
                        registration_approved_at=COALESCE(registration_approved_at,NOW()),
                        registration_reviewed_at=NOW()
                      WHERE user_id=?"
                )->execute([(int)$U['user_id'],$userId]);
            }
        }
        if ($status !== 'ACTIVE') {
            revoke_user_remember_tokens($userId);
            tab_auth_revoke_user($userId);
        }
        messaging_clear_invalid_assignments($userId, (string)$role, $status);
        audit('USER_STATUS_CHANGED', 'user', $userId, $target['status'], $status);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('admin/manage user_status: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The account status could not be updated. Please try again.'], 500);
    }
    json_response(['ok' => true, 'message' => 'Account status updated.']);

case 'campus_id_status':
    $campusId = (int)($in['campus_id'] ?? 0);
    $status   = strtoupper((string)($in['status'] ?? ''));
    if (!in_array($status, ['ACTIVE','EXPIRED','BLOCKED','REPLACED'], true)) {
        json_response(['ok' => false, 'error' => 'Unknown campus ID status.'], 422);
    }
    $pdo->prepare("UPDATE campus_ids SET status=? WHERE campus_id=?")->execute([$status, $campusId]);
    audit('SETTINGS_CHANGED', 'campus_id', $campusId, null, $status);
    json_response(['ok' => true, 'message' => 'Campus ID updated.']);

case 'setting_save':
    if (!user_has_permission('settings.manage')) json_response(['ok'=>false,'error'=>'You do not have permission to change system settings.'],403);
    $key   = (string)($in['setting_key'] ?? '');
    $value = trim((string)($in['setting_value'] ?? ''));
    $settingReason = trim((string)($in['reason'] ?? ''));
    $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key=?");
    $stmt->execute([$key]);
    $old = $stmt->fetchColumn();
    if ($old === false) json_response(['ok' => false, 'error' => 'Unknown setting.'], 404);
    if ($value === '')  json_response(['ok' => false, 'error' => 'Enter a value.'], 422);

    $integerRanges = [
        'session_timeout_minutes' => [5, 240],
        'match_threshold' => [0, 100],
        'max_upload_mb' => [1, 4],
        'login_max_attempts' => [3, 10],
        'login_lockout_minutes' => [5, 60],
        'unclaimed_days' => [1, 3650],
        'match_weight_name_description' => [0, 100],
        'match_weight_category' => [0, 100],
        'match_weight_brand_model' => [0, 100],
        'match_weight_color' => [0, 100],
        'match_weight_location' => [0, 100],
        'match_weight_date' => [0, 100],
        'match_weight_unique_marks' => [0, 100],
    ];
    if ($key === 'default_theme' && !in_array($value, ['light', 'dark'], true)) {
        json_response(['ok' => false, 'error' => 'Choose light or dark as the system default theme.'], 422);
    }
    if ($key === 'claim_approval_authority'
        && !in_array($value, ['OFFICE_A_ONLY', 'ADMIN_EMERGENCY_OVERRIDE', 'AUTHORIZED_ADMIN_AND_OFFICE_A'], true)) {
        json_response(['ok' => false, 'error' => 'Choose a supported claim approval authority.'], 422);
    }
    if ($key === 'claim_approval_authority'
        && (mb_strlen($settingReason) < 5 || mb_strlen($settingReason) > 255)) {
        json_response(['ok' => false, 'error' => 'Enter a reason between 5 and 255 characters to change claim approval authority.'], 422);
    }
    if (isset($integerRanges[$key])) {
        [$minimum, $maximum] = $integerRanges[$key];
        if (!ctype_digit($value) || (int)$value < $minimum || (int)$value > $maximum) {
            json_response([
                'ok' => false,
                'error' => ucfirst(str_replace('_', ' ', $key)) . " must be a whole number from {$minimum} to {$maximum}.",
            ], 422);
        }
    }
    if ($key === 'campus_help_email'
        && (!filter_var($value, FILTER_VALIDATE_EMAIL) || mb_strlen($value) > 120)) {
        json_response(['ok' => false, 'error' => 'Enter a valid contact email address.'], 422);
    }
    $validatedKeys = array_merge(array_keys($integerRanges), ['default_theme', 'campus_help_email', 'claim_approval_authority']);
    if (!in_array($key, $validatedKeys, true)) {
        json_response(['ok' => false, 'error' => 'This setting cannot be edited here.'], 422);
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE system_settings SET setting_value=? WHERE setting_key=?")->execute([$value, $key]);
        audit('SETTINGS_CHANGED', 'setting', null, $key . '=' . $old, $key . '=' . $value . ($key==='claim_approval_authority' ? '; reason: '.$settingReason : ''));
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('admin/manage setting_save: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The setting could not be saved. Please try again.'], 500);
    }
    json_response(['ok' => true, 'message' => 'Setting saved.']);
}

json_response(['ok' => false, 'error' => 'Unknown action.'], 422);
