<?php
/** Admin appointment management; ownership approval, attendance, verification, and release remain separate. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');
if (!user_has_permission('appointment.manage')) {
    json_response(['ok'=>false,'error'=>'You do not have permission to manage return appointments.'],403);
}
$in=request_input();
require_csrf($in['csrf_token'] ?? null);
$U=current_user();
$action=strtoupper(trim((string)($in['action'] ?? '')));
$claimId=filter_var($in['claim_id'] ?? 0,FILTER_VALIDATE_INT);
$appointmentId=filter_var($in['appointment_id'] ?? 0,FILTER_VALIDATE_INT);
$whenRaw=trim((string)($in['scheduled_at'] ?? ''));
$location=trim((string)($in['location'] ?? ''));
$notes=trim((string)($in['notes'] ?? ''));
$adminNotes=trim((string)($in['admin_notes'] ?? ''));
$reason=trim((string)($in['reason'] ?? ''));
$assignedOfficerId=filter_var($in['assigned_officer_user_id'] ?? 0,FILTER_VALIDATE_INT);
if (!in_array($action,['CREATE','RESCHEDULE','EDIT','CANCEL','RESTORE'],true)
    || mb_strlen($location)>160 || mb_strlen($notes)>255 || mb_strlen($adminNotes)>255 || mb_strlen($reason)>255) {
    json_response(['ok'=>false,'error'=>'Choose a valid appointment action and keep each field within its limit.'],422);
}
if (($action==='CREATE' && $appointmentId) || ($action!=='CREATE' && !$appointmentId)) {
    json_response(['ok'=>false,'error'=>'Choose a valid appointment operation and record.'],422);
}
if (in_array($action,['RESCHEDULE','EDIT','CANCEL','RESTORE'],true) && (!$appointmentId || $appointmentId<1)) {
    json_response(['ok'=>false,'error'=>'Choose a valid appointment record.'],422);
}
if (mb_strlen($reason)<5) json_response(['ok'=>false,'error'=>'Enter a reason of at least 5 characters.'],422);
$dt=DateTime::createFromFormat('Y-m-d\\TH:i',$whenRaw);
if ($action!=='CANCEL' && (!$dt || $dt->format('Y-m-d\\TH:i')!==$whenRaw || $dt<new DateTime('+5 minutes') || $dt>new DateTime('+90 days'))) {
    json_response(['ok'=>false,'error'=>'Set a valid appointment between 5 minutes and 90 days from now.'],422);
}
if ($action!=='CANCEL' && mb_strlen($location)<3) json_response(['ok'=>false,'error'=>'Enter a collection location.'],422);
if ($action!=='CANCEL' && (!$assignedOfficerId || $assignedOfficerId<1)) json_response(['ok'=>false,'error'=>'Assign an active Campus Security officer.'],422);
$scheduledAt=$action==='CANCEL' ? null : $dt->format('Y-m-d H:i:s');

try {
    $pdo->beginTransaction();
    if ($appointmentId) {
        $stmt=$pdo->prepare("SELECT ha.*,ht.task_id,ht.claim_id,ht.status AS handover_status,ht.received_at,
                c.status AS claim_status,c.claimant_user_id,c.reviewed_by,c.reviewed_at,c.ownership_review_note,
                i.item_id,i.name AS item_name,i.reference_code,s.student_id,s.first_name,s.last_name,s.student_number
            FROM handover_appointments ha JOIN handover_tasks ht ON ht.task_id=ha.task_id
            JOIN claims c ON c.claim_id=ht.claim_id JOIN items i ON i.item_id=ht.item_id
            JOIN students s ON s.user_id=c.claimant_user_id
            WHERE ha.appointment_id=? FOR UPDATE");
        $stmt->execute([$appointmentId]); $current=$stmt->fetch();
        if (!$current) { $pdo->rollBack(); json_response(['ok'=>false,'error'=>'Appointment not found.'],404); }
        $claimId=(int)$current['claim_id'];
    } else { $current=null; }
    if (!$claimId || $claimId<1) { $pdo->rollBack(); json_response(['ok'=>false,'error'=>'Choose a handover.'],422); }
    $taskStmt=$pdo->prepare("SELECT ht.*,c.status AS claim_status,c.claimant_user_id,c.reviewed_by,c.reviewed_at,
            i.item_id,i.name AS item_name,i.reference_code,i.status AS item_status,
            fr.status AS found_status,s.student_id,s.first_name,s.last_name,s.student_number,
            EXISTS(SELECT 1 FROM release_transactions rt WHERE rt.claim_id=c.claim_id OR rt.item_id=i.item_id) AS is_released,
            EXISTS(SELECT 1 FROM custody_records cu JOIN users receiver ON receiver.user_id=cu.received_by JOIN roles rr ON rr.role_id=receiver.role_id WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY' AND rr.role_name IN ('office_a','admin')) AS in_office_custody
        FROM handover_tasks ht JOIN claims c ON c.claim_id=ht.claim_id JOIN items i ON i.item_id=ht.item_id
        JOIN found_reports fr ON fr.found_report_id=c.found_report_id
        JOIN students s ON s.user_id=c.claimant_user_id WHERE ht.claim_id=? FOR UPDATE");
    $taskStmt->execute([$claimId]); $task=$taskStmt->fetch();
    if (!$task || $task['claim_status']!=='READY_FOR_RELEASE' || empty($task['received_at'])
        || $task['item_status']!=='READY_FOR_RELEASE' || !in_array($task['found_status'],['OPEN','MATCHED'],true)
        || !(int)$task['in_office_custody'] || (int)$task['is_released']
        || in_array($task['status'],['COMPLETED','CANCELLED','ON_HOLD'],true)) {
        $pdo->rollBack(); json_response(['ok'=>false,'error'=>'Only an Office A-approved, Office B-received, active handover can be scheduled. Resolve any hold first.'],409);
    }
    if ($current && ((int)$current['task_id']!==(int)$task['task_id'] || $current['attended_at']
        || $current['status']==='COMPLETED' || !in_array($current['status'],['SCHEDULED','RESCHEDULED','CANCELLED'],true))) {
        $pdo->rollBack(); json_response(['ok'=>false,'error'=>'This appointment cannot be changed after attendance or completion.'],409);
    }
    if ($current && in_array($action,['EDIT','RESCHEDULE','CANCEL'],true)
        && !in_array($current['status'],['SCHEDULED','RESCHEDULED'],true)) {
        $pdo->rollBack(); json_response(['ok'=>false,'error'=>'Only an active appointment can be edited, rescheduled, or cancelled.'],409);
    }
    if ($current) {
        $latest=$pdo->prepare('SELECT MAX(appointment_id) FROM handover_appointments WHERE task_id=?');
        $latest->execute([$task['task_id']]);
        if ((int)$latest->fetchColumn()!==(int)$current['appointment_id']) {
            $pdo->rollBack(); json_response(['ok'=>false,'error'=>'Only the latest appointment record can be managed.'],409);
        }
    }
    if ($action==='CREATE') {
        $active=$pdo->prepare("SELECT 1 FROM handover_appointments WHERE task_id=? AND status IN ('SCHEDULED','RESCHEDULED') ORDER BY appointment_id DESC LIMIT 1 FOR UPDATE");
        $active->execute([$task['task_id']]);
        if ($active->fetchColumn()) { $pdo->rollBack(); json_response(['ok'=>false,'error'=>'This handover already has an active appointment. Use Reschedule instead.'],409); }
    }
    if ($action==='CANCEL') {
        if (!$current || !in_array($current['status'],['SCHEDULED','RESCHEDULED'],true)) {
            $pdo->rollBack(); json_response(['ok'=>false,'error'=>'Only an active appointment can be cancelled.'],409);
        }
        $pdo->prepare("UPDATE handover_appointments SET status='CANCELLED',outcome_reason=? WHERE appointment_id=?")
            ->execute([$reason,$current['appointment_id']]);
        $pdo->prepare("UPDATE handover_tasks SET status='AWAITING_APPOINTMENT' WHERE task_id=?")->execute([$task['task_id']]);
        $type='ADMIN_APPOINTMENT_CANCELLED'; $oldValue=$current['scheduled_at']; $newValue='CANCELLED';
        $studentText='An administrator cancelled your return appointment. Office B will arrange another appointment. Reason: '.$reason;
        $newAppointmentId=(int)$current['appointment_id'];
    } else {
        if ($action==='RESTORE' && (!$current || $current['status']!=='CANCELLED')) {
            $pdo->rollBack(); json_response(['ok'=>false,'error'=>'Only a cancelled appointment can be restored.'],409);
        }
        $officer=$pdo->prepare("SELECT u.user_id,u.username FROM users u JOIN roles r ON r.role_id=u.role_id WHERE u.user_id=? AND r.role_name='staff' AND u.status='ACTIVE'");
        $officer->execute([$assignedOfficerId]); $officerRow=$officer->fetch();
        if (!$officerRow) { $pdo->rollBack(); json_response(['ok'=>false,'error'=>'Select an active Campus Security officer.'],422); }
        $conflict=$pdo->prepare("SELECT 1 FROM handover_appointments ha JOIN handover_tasks other_task ON other_task.task_id=ha.task_id
            WHERE ha.scheduled_at=? AND ha.status IN ('SCHEDULED','RESCHEDULED')
              AND NOT EXISTS (SELECT 1 FROM handover_appointments newer WHERE newer.task_id=ha.task_id AND newer.appointment_id>ha.appointment_id)
              AND other_task.status NOT IN ('COMPLETED','CANCELLED','ON_HOLD')
              AND ((ha.location=? AND ha.scheduled_at=?) OR (ha.assigned_officer_user_id=? AND ha.scheduled_at=?))
              AND other_task.claim_id<>? LIMIT 1 FOR UPDATE");
        $conflict->execute([$scheduledAt,$location,$scheduledAt,$assignedOfficerId,$scheduledAt,$claimId]);
        if ($conflict->fetchColumn()) { $pdo->rollBack(); json_response(['ok'=>false,'error'=>'The location or officer already has an appointment at that time. Choose another time or officer.'],409); }
        if ($current && in_array($current['status'],['SCHEDULED','RESCHEDULED'],true)) {
            $pdo->prepare("UPDATE handover_appointments SET status='RESCHEDULED',outcome_reason=? WHERE appointment_id=?")
                ->execute([$reason,$current['appointment_id']]);
        }
        $pdo->prepare("INSERT INTO handover_appointments
            (task_id,scheduled_at,location,status,notes,scheduled_by,assigned_officer_user_id,admin_notes)
            VALUES (?,?,?,'SCHEDULED',?,?,?,?)")
            ->execute([$task['task_id'],$scheduledAt,$location,$notes ?: null,$U['user_id'],$assignedOfficerId,$adminNotes ?: null]);
        $newAppointmentId=(int)$pdo->lastInsertId();
        $pdo->prepare("UPDATE handover_tasks SET status='SCHEDULED' WHERE task_id=?")->execute([$task['task_id']]);
        $type=match($action) {
            'RESTORE'=>'ADMIN_APPOINTMENT_RESTORED',
            'EDIT'=>'ADMIN_APPOINTMENT_EDITED',
            'RESCHEDULE'=>'ADMIN_APPOINTMENT_RESCHEDULED',
            default=>'ADMIN_APPOINTMENT_SCHEDULED',
        };
        $oldValue=$current ? $current['scheduled_at'].' @ '.$current['location'] : 'No active appointment';
        $newValue=$scheduledAt.' @ '.$location.'; officer '.$officerRow['username'];
        $studentText=match($action) {
            'RESTORE'=>'Your return appointment was restored and scheduled for '.date('M j, Y g:i A',strtotime($scheduledAt)).' at '.$location.'. Bring your active campus ID. Reason: '.$reason,
            'EDIT','RESCHEDULE'=>'Your return appointment was changed to '.date('M j, Y g:i A',strtotime($scheduledAt)).' at '.$location.'. Bring your active campus ID. Reason: '.$reason,
            default=>'Your return appointment was scheduled for '.date('M j, Y g:i A',strtotime($scheduledAt)).' at '.$location.'. Bring your active campus ID.',
        };
    }
    record_claim_history($claimId,$type,$task['status'],$action==='CANCEL'?'AWAITING_APPOINTMENT':'SCHEDULED',
        'Admin '.$action.' appointment #'.$newAppointmentId.'. '.$oldValue.' => '.$newValue.'. Reason: '.$reason);
    audit($type,'claim',$claimId,$oldValue,$newValue.'; reason: '.$reason);
    notify((int)$task['claimant_user_id'],$type,'Return appointment update',$studentText,APP_URL.'/student/return-schedule.php');
    $staffText=$action==='CANCEL'
        ? claim_reference($claimId).' for '.$task['item_name'].' was cancelled by Admin. Reason: '.$reason
        : claim_reference($claimId).' for '.$task['item_name'].' is scheduled for '.date('M j, Y g:i A',strtotime($scheduledAt)).' at '.$location.'. Assigned officer: '.$officerRow['username'].($reason?' Reason: '.$reason:'');
    notify_role('staff',$type,$action==='CANCEL'?'Admin cancelled a return appointment':'Admin updated a return appointment',$staffText,APP_URL.'/staff/release.php?claim_id='.$claimId);
    notify_role('office_a',$type,'Return appointment updated',claim_reference($claimId).' for '.$task['item_name'].' was updated by an administrator. '.$reason,APP_URL.'/admin/claims.php?status=READY_FOR_RELEASE&portal=office_a');
    notify_role('admin',$type,'Return appointment administration recorded',claim_reference($claimId).' for '.$task['item_name'].' was changed. '.$reason,APP_URL.'/admin/return-schedule.php?view=all&appointment='.$newAppointmentId.'#appointment-details');
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('admin/return-appointments: '.$ex->getMessage());
    json_response(['ok'=>false,'error'=>'The appointment change could not be saved. Check the details and try again.'],500);
}
json_response(['ok'=>true,'message'=>match($action) {
    'CREATE'=>'Appointment created.',
    'RESCHEDULE'=>'Appointment rescheduled.',
    'EDIT'=>'Appointment updated.',
    'CANCEL'=>'Appointment cancelled.',
    'RESTORE'=>'Appointment restored as a new schedule record.',
}]);
