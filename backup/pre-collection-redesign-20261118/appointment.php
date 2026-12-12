<?php
/** POST /api/handover/appointment.php â€” Office B manages appointments and arrival. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');
$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();
$claimId = filter_var($in['claim_id'] ?? null, FILTER_VALIDATE_INT);
$action = strtoupper(trim((string)($in['action'] ?? '')));
$notes = trim((string)($in['notes'] ?? ''));
$reason = trim((string)($in['reason'] ?? ''));
$location = trim((string)($in['location'] ?? ''));
if (!$claimId || $claimId < 1 || !in_array($action, ['RECEIVE','SCHEDULE','MISSED','CANCEL','ATTENDED'], true)
    || mb_strlen($notes) > 255 || mb_strlen($reason) > 255 || mb_strlen($location) > 160) {
    json_response(['ok'=>false,'error'=>'Choose a claim and valid appointment details.'], 422);
}
$when = null;
if ($action === 'SCHEDULE') {
    $raw = trim((string)($in['scheduled_at'] ?? ''));
    $dt = DateTime::createFromFormat('Y-m-d\\TH:i', $raw);
    if (!$dt || $dt->format('Y-m-d\\TH:i') !== $raw || $dt < new DateTime('+5 minutes') || $dt > new DateTime('+90 days')) {
        json_response(['ok'=>false,'error'=>'Set an appointment between 5 minutes and 90 days from now.'], 422);
    }
    if (mb_strlen($location) < 3) {
        json_response(['ok'=>false,'error'=>'Enter the campus location for the appointment.'], 422);
    }
    $when = $dt->format('Y-m-d H:i:s');
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("SELECT t.*, c.status AS claim_status, c.claimant_user_id, i.name, i.reference_code
        FROM handover_tasks t JOIN claims c ON c.claim_id=t.claim_id JOIN items i ON i.item_id=t.item_id
        WHERE t.claim_id=? FOR UPDATE");
    $stmt->execute([$claimId]);
    $task = $stmt->fetch();
    if (!$task || $task['claim_status'] !== 'READY_FOR_RELEASE'
        || in_array($task['status'], ['COMPLETED','CANCELLED','ON_HOLD'], true)) {
        $pdo->rollBack();
        json_response(['ok'=>false,'error'=>'This claim has no schedulable handover task.'], 409);
    }

    if ($action === 'RECEIVE') {
        if ($task['received_at']) {
            $pdo->rollBack();
            json_response(['ok'=>false,'error'=>'This handover has already been received by Office B.'],409);
        }
        $pdo->prepare('UPDATE handover_tasks SET received_by=?,received_at=NOW() WHERE task_id=? AND received_at IS NULL')
            ->execute([$U['user_id'],$task['task_id']]);
        record_claim_history((int)$claimId, 'OFFICE_B_HANDOVER_RECEIVED', $task['status'], $task['status'], 'Handover received by Office B.');
        $text = 'Campus Security received your approved return request and will arrange your appointment.';
        $type = 'HANDOVER_RECEIVED';
        notify_role('office_a', 'HANDOVER_RECEIVED', 'Office B received a handover', claim_reference((int)$claimId) . ' for ' . $task['name'] . '.', APP_URL . '/admin/claims.php?status=READY_FOR_RELEASE&portal=office_a');
        notify_role('admin', 'HANDOVER_RECEIVED', 'Office B received a handover', claim_reference((int)$claimId) . ' for ' . $task['name'] . '.', APP_URL . '/admin/claims-monitor.php?status=READY_FOR_RELEASE');
    } elseif ($action === 'SCHEDULE') {
        if (empty($task['received_at'])) {
            $pdo->rollBack();
            json_response(['ok'=>false,'error'=>'Record Office B receipt before scheduling the student appointment.'],409);
        }
    }

    if ($action === 'SCHEDULE') {
        $stmt = $pdo->prepare("SELECT appointment_id, scheduled_at, attended_at, assigned_officer_user_id, admin_notes FROM handover_appointments
            WHERE task_id=? AND status IN ('SCHEDULED','RESCHEDULED')
            ORDER BY appointment_id DESC LIMIT 1 FOR UPDATE");
        $stmt->execute([$task['task_id']]);
        $current = $stmt->fetch();
        if ($current && $current['assigned_officer_user_id']
            && (int)$current['assigned_officer_user_id'] !== (int)$U['user_id']) {
            $pdo->rollBack();
            json_response(['ok'=>false,'error'=>'This appointment is assigned to another Campus Security officer.'],403);
        }
        if ($current && mb_strlen($reason) < 5) {
            $pdo->rollBack();
            json_response(['ok'=>false,'error'=>'Enter a reason of at least 5 characters when rescheduling.'],422);
        }
        if ($current && $current['attended_at']) {
            $pdo->rollBack();
            json_response(['ok'=>false,'error'=>'The student has already arrived for this appointment; complete the checks or record an authorized outcome.'], 409);
        }
        $conflict = $pdo->prepare("SELECT 1 FROM handover_appointments ha
            JOIN handover_tasks other_task ON other_task.task_id=ha.task_id
            WHERE ha.scheduled_at=? AND ha.location=? AND ha.status IN ('SCHEDULED','RESCHEDULED')
              AND NOT EXISTS (SELECT 1 FROM handover_appointments newer
                               WHERE newer.task_id=ha.task_id AND newer.appointment_id>ha.appointment_id)
              AND other_task.claim_id<>? AND other_task.status NOT IN ('COMPLETED','CANCELLED','ON_HOLD')
            LIMIT 1 FOR UPDATE");
        $conflict->execute([$when, $location, $claimId]);
        if ($conflict->fetchColumn()) {
            $pdo->rollBack();
            json_response(['ok'=>false,'error'=>'That location already has a handover scheduled at this time. Choose another time or location.'], 409);
        }
        if ($current) {
            $pdo->prepare("UPDATE handover_appointments SET status='RESCHEDULED' WHERE appointment_id=?")
                ->execute([$current['appointment_id']]);
        }
        $pdo->prepare("INSERT INTO handover_appointments
                (task_id,scheduled_at,location,status,notes,scheduled_by,assigned_officer_user_id,admin_notes)
            VALUES (?,?,?,'SCHEDULED',?,?,?,?)")
            ->execute([$task['task_id'],$when,$location,$notes ?: null,$U['user_id'],
                $current['assigned_officer_user_id'] ?? null,$current['admin_notes'] ?? null]);
        $newAppointmentId = (int)$pdo->lastInsertId();
        $pdo->prepare("UPDATE handover_tasks SET status='SCHEDULED' WHERE task_id=?")
            ->execute([$task['task_id']]);
        record_claim_history((int)$claimId, $current ? 'OFFICE_B_APPOINTMENT_RESCHEDULED' : 'OFFICE_B_APPOINTMENT_SCHEDULED',
            $task['claim_status'], $task['claim_status'], 'Appointment #' . $newAppointmentId . ' at ' . $location . ($current ? '. Reschedule reason: ' . $reason : '') . ($notes ? '. ' . $notes : ''));
        $text = 'Office B scheduled your item handover for ' . date('M j, Y g:i A', strtotime($when))
            . ' at ' . $location . '. Bring your active campus ID.' . ($current ? ' Reason for the change: ' . $reason . '.' : '') . ($notes ? ' ' . $notes : '');
        $type = $current ? 'HANDOVER_APPOINTMENT_RESCHEDULED' : 'HANDOVER_APPOINTMENT_SCHEDULED';
    } elseif ($action !== 'RECEIVE') {
        $stmt = $pdo->prepare("SELECT appointment_id, scheduled_at, attended_at, assigned_officer_user_id FROM handover_appointments
            WHERE task_id=? AND status IN ('SCHEDULED','RESCHEDULED')
            ORDER BY appointment_id DESC LIMIT 1 FOR UPDATE");
        $stmt->execute([$task['task_id']]);
        $current = $stmt->fetch();
        if (!$current) {
            $pdo->rollBack();
            json_response(['ok'=>false,'error'=>'There is no active appointment to update.'], 409);
        }
        if ($current['assigned_officer_user_id']
            && (int)$current['assigned_officer_user_id'] !== (int)$U['user_id']) {
            $pdo->rollBack();
            json_response(['ok'=>false,'error'=>'This appointment is assigned to another Campus Security officer.'],403);
        }
        if ($action === 'ATTENDED') {
            if ($current['attended_at']) {
                $pdo->rollBack();
                json_response(['ok'=>false,'error'=>'Student arrival has already been recorded.'], 409);
            }
            if (strtotime($current['scheduled_at']) > time() + 300) {
                $pdo->rollBack();
                json_response(['ok'=>false,'error'=>'Arrival can be recorded at the appointment time.'], 409);
            }
            $attendanceUpdate = $pdo->prepare("UPDATE handover_appointments SET attended_by=?, attended_at=NOW() WHERE appointment_id=? AND attended_at IS NULL");
            $attendanceUpdate->execute([$U['user_id'],$current['appointment_id']]);
            if ($attendanceUpdate->rowCount() !== 1) {
                throw new RuntimeException('Appointment attendance changed during update.');
            }
            record_claim_history((int)$claimId, 'OFFICE_B_STUDENT_ATTENDED', $task['claim_status'], $task['claim_status'],
                'Arrival recorded for appointment #' . (int)$current['appointment_id'] . ($notes ? '. ' . $notes : ''));
            notify_return_ready_for_collection((int)$claimId);
            $text = 'Office B recorded your arrival for the item handover. Your identity and the physical item must still pass verification.';
            $type = 'HANDOVER_STUDENT_ATTENDED';
        } else {
            if ($action === 'CANCEL' && mb_strlen($reason) < 5) {
                $pdo->rollBack();
                json_response(['ok'=>false,'error'=>'Enter a cancellation reason of at least 5 characters.'],422);
            }
            if ($current['attended_at']) {
                $pdo->rollBack();
                json_response(['ok'=>false,'error'=>'This appointment has attendance recorded and cannot be marked missed or cancelled.'], 409);
            }
            if ($action === 'MISSED' && strtotime($current['scheduled_at']) > time()) {
                $pdo->rollBack();
                json_response(['ok'=>false,'error'=>'A future appointment cannot be marked missed.'], 409);
            }
            $appointmentStatus = $action === 'MISSED' ? 'MISSED' : 'CANCELLED';
            $reasonText = $reason ?: $notes;
            $pdo->prepare('UPDATE handover_appointments SET status=?, outcome_reason=? WHERE appointment_id=?')
                ->execute([$appointmentStatus,$reasonText ?: null,$current['appointment_id']]);
            $taskStatus = $action === 'MISSED' ? 'MISSED' : 'AWAITING_APPOINTMENT';
            $pdo->prepare('UPDATE handover_tasks SET status=? WHERE task_id=?')
                ->execute([$taskStatus,$task['task_id']]);
            record_claim_history((int)$claimId, 'OFFICE_B_APPOINTMENT_' . $action,
                $task['claim_status'], $task['claim_status'], 'Appointment #' . (int)$current['appointment_id'] . ($reasonText ? '. ' . $reasonText : ''));
            $text = $action === 'MISSED'
                ? 'Your handover appointment was recorded as missed. Contact Office B to arrange another time.'
                : 'Your handover appointment was cancelled. Contact Office B to arrange another time.';
            if ($reasonText) $text .= ' Reason: ' . $reasonText;
            $type = 'HANDOVER_APPOINTMENT_' . $action;
            if (in_array($action, ['MISSED','CANCEL'], true)) {
                $staffMessage = claim_reference((int)$claimId) . ' (' . $task['name'] . '): ' . strtolower($action) . ' appointment #' . (int)$current['appointment_id'] . '.' . ($reasonText ? ' Reason: ' . $reasonText : '');
                notify_role('office_a', $type, $action === 'MISSED' ? 'Handover appointment missed' : 'Handover appointment cancelled', $staffMessage, APP_URL . '/admin/claims.php?status=READY_FOR_RELEASE&portal=office_a');
                notify_role('admin', $type, $action === 'MISSED' ? 'Handover appointment missed' : 'Handover appointment cancelled', $staffMessage, APP_URL . '/admin/claims-monitor.php?status=READY_FOR_RELEASE');
            }
        }
    }
    $notificationTitle = match ($action) {
        'RECEIVE' => 'Campus Security received your handover',
        'SCHEDULE' => 'Handover appointment scheduled',
        'ATTENDED' => 'Your arrival was recorded',
        'MISSED' => 'Handover appointment missed',
        default => 'Handover appointment cancelled',
    };
    notify((int)$task['claimant_user_id'], $type, $notificationTitle, $text,
        APP_URL . '/student/my-claims.php#claim-' . (int)$claimId);
    audit('HANDOVER_' . $action, 'claim', (int)$claimId, null, $when ?: ($location . ' ' . ($reason ?: $notes)));
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('handover/appointment: ' . $ex->getMessage());
    json_response(['ok'=>false,'error'=>'The appointment could not be updated. Check the details and try again.'],500);
}
json_response(['ok'=>true,'message'=>match ($action) {
    'RECEIVE' => 'Handover received by Office B.',
    'SCHEDULE' => 'Appointment scheduled.',
    'ATTENDED' => 'Student arrival recorded.',
    default => 'Appointment updated.',
}]);
