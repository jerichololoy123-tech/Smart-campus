<?php
/** POST /api/admin/administrative-cases.php - isolated administrative exception-case actions. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['admin','staff','security'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();
$actionInput = $in['action'] ?? '';
if (!is_string($actionInput)) {
    json_response(['ok' => false, 'error' => 'Choose a valid administrative action.'], 422);
}
$action = trim($actionInput);
$isAdmin = $U['role_name'] === 'admin';
if (!$isAdmin && $action !== 'create') {
    json_response(['ok' => false, 'error' => 'Only Admin can manage Administrative Oversight cases.'], 403);
}
$allowedActions = [
    'create','request_explanation','assign','escalate','approve_exception',
    'reject_exception','return_clarification','record_remarks','close'
];
if (!in_array($action, $allowedActions, true)) {
    json_response(['ok' => false, 'error' => 'Choose a valid administrative action.'], 422);
}

$caseIdInput = $in['case_id'] ?? null;
$caseId = is_scalar($caseIdInput) ? filter_var($caseIdInput, FILTER_VALIDATE_INT) : false;
$reasonInput = $in['reason'] ?? $in['remarks'] ?? '';
if (!is_string($reasonInput)) {
    json_response(['ok' => false, 'error' => 'Enter valid administrative remarks.'], 422);
}
$reason = trim($reasonInput);
$decisionActions = [
    'assign','request_explanation','escalate','approve_exception','reject_exception',
    'return_clarification','close','record_remarks',
];
if (in_array($action, $decisionActions, true) && mb_strlen($reason) < 5) {
    json_response(['ok' => false, 'error' => 'Enter at least 5 characters for the administrative record.'], 422);
}
if (mb_strlen($reason) > 500) {
    json_response(['ok' => false, 'error' => 'Remarks must be 500 characters or fewer.'], 422);
}
$dueDateInput = $in['due_date'] ?? '';
if (!is_string($dueDateInput)) {
    json_response(['ok' => false, 'error' => 'Choose a valid follow-up deadline.'], 422);
}
$dueAt = null;
if ($dueDateInput !== '') {
    $dueDate = DateTimeImmutable::createFromFormat('!Y-m-d', $dueDateInput);
    $dateErrors = DateTimeImmutable::getLastErrors();
    if (!$dueDate || ($dateErrors !== false && ($dateErrors['warning_count'] || $dateErrors['error_count']))
        || $dueDate->format('Y-m-d') !== $dueDateInput) {
        json_response(['ok' => false, 'error' => 'Choose a valid follow-up deadline.'], 422);
    }
    $dueAt = $dueDate->format('Y-m-d') . ' 23:59:59';
}

try {
    $tableCheck = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.tables
          WHERE table_schema=DATABASE()
            AND table_name IN ('administrative_cases','administrative_case_actions')"
    );
    $tableCheck->execute();
    if ((int)$tableCheck->fetchColumn() !== 2) {
        json_response(['ok' => false, 'error' => 'Administrative case tables have not been migrated.'], 409);
    }

    if ($action === 'create') {
        $readRelatedId = static function(string $key) use ($in): ?int {
            $raw = $in[$key] ?? null;
            if ($raw === null || $raw === '') return null;
            if (!is_scalar($raw)) {
                json_response(['ok' => false, 'error' => 'Related record IDs must be positive numbers.'], 422);
            }
            $id = filter_var($raw, FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                json_response(['ok' => false, 'error' => 'Related record IDs must be positive numbers.'], 422);
            }
            return (int)$id;
        };
        foreach (['title','case_type','priority'] as $stringField) {
            if (isset($in[$stringField]) && !is_string($in[$stringField])) {
                json_response(['ok' => false, 'error' => 'Provide valid case details.'], 422);
            }
        }
        $title = trim((string)($in['title'] ?? ''));
        $caseType = trim((string)($in['case_type'] ?? 'OTHER'));
        $priority = trim((string)($in['priority'] ?? 'NORMAL'));
        $lostReportId = $readRelatedId('lost_report_id');
        $foundReportId = $readRelatedId('found_report_id');
        $transferId = $readRelatedId('transfer_id');
        $claimId = $readRelatedId('claim_id');
        $reportingUserId = $readRelatedId('reporting_user_id');
        $assignedAdminId = $readRelatedId('assigned_admin_user_id');
        $allowedTypes = ['CUSTODY_CONFLICT','TRANSFER_DISCREPANCY','UNAUTHORIZED_ACTION','REPEATED_FAILURE','COMPLAINT','ADMIN_REQUEST','SECURITY_REQUEST','STAFF_REQUEST','OTHER'];
        $allowedPriorities = ['LOW','NORMAL','HIGH','CRITICAL'];
        if (!$isAdmin) {
            $roleTypes = $U['role_name'] === 'staff'
                ? ['STAFF_REQUEST','CUSTODY_CONFLICT','TRANSFER_DISCREPANCY','UNAUTHORIZED_ACTION','REPEATED_FAILURE','COMPLAINT','OTHER']
                : ['SECURITY_REQUEST','CUSTODY_CONFLICT','TRANSFER_DISCREPANCY','UNAUTHORIZED_ACTION','REPEATED_FAILURE','COMPLAINT','OTHER'];
            if (!in_array($caseType, $roleTypes, true)) {
                json_response(['ok' => false, 'error' => 'Choose a request type available to your role.'], 403);
            }
            $reportingUserId = (int)$U['user_id'];
            $reportingRole = $U['role_name'];
            $assignedAdminId = null;
            $priority = 'NORMAL';
            $dueAt = null;
        }
        if (mb_strlen($title) < 5 || mb_strlen($title) > 160
            || mb_strlen($reason) < 5 || mb_strlen($reason) > 500
            || !in_array($caseType, $allowedTypes, true)
            || !in_array($priority, $allowedPriorities, true)) {
            json_response(['ok' => false, 'error' => 'Provide a valid title, reason, case type, and priority.'], 422);
        }

        foreach ([
            [$lostReportId, 'lost_reports', 'lost_report_id'],
            [$foundReportId, 'found_reports', 'found_report_id'],
            [$transferId, 'security_transfers', 'transfer_id'],
            [$claimId, 'claims', 'claim_id'],
        ] as [$relatedId, $table, $column]) {
            if ($relatedId === null) continue;
            $related = $pdo->prepare("SELECT 1 FROM {$table} WHERE {$column}=?");
            $related->execute([$relatedId]);
            if (!$related->fetchColumn()) {
                json_response(['ok' => false, 'error' => 'A related record could not be found.'], 422);
            }
        }

        $pdo->beginTransaction();
        do {
            $caseReference = 'ADM-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));
            $exists = $pdo->prepare('SELECT 1 FROM administrative_cases WHERE case_reference=?');
            $exists->execute([$caseReference]);
        } while ($exists->fetchColumn());

        if ($reportingUserId !== null) {
            $reporter = $pdo->prepare("SELECT r.role_name FROM users u JOIN roles r ON r.role_id=u.role_id WHERE u.user_id=?");
            $reporter->execute([(int)$reportingUserId]);
            $reportingRole = $reporter->fetchColumn();
            if (!in_array($reportingRole, ['staff','security','student','admin'], true)) {
                $pdo->rollBack();
                json_response(['ok' => false, 'error' => 'Choose a valid reporting user.'], 422);
            }
        } else {
            $reportingUserId = null;
            $reportingRole = null;
        }

        if ($assignedAdminId !== null) {
            $assigned = $pdo->prepare("SELECT 1 FROM users u JOIN roles r ON r.role_id=u.role_id WHERE u.user_id=? AND r.role_name='admin' AND u.status='ACTIVE'");
            $assigned->execute([(int)$assignedAdminId]);
            if (!$assigned->fetchColumn()) {
                $pdo->rollBack();
                json_response(['ok' => false, 'error' => 'Choose an active administrator for follow-up.'], 422);
            }
        } else {
            $assignedAdminId = null;
        }

        $pdo->prepare(
            "INSERT INTO administrative_cases
             (case_reference,title,case_type,priority,status,reason,reporting_user_id,reporting_role,
              assigned_admin_user_id,lost_report_id,found_report_id,transfer_id,claim_id,due_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
        )->execute([
            $caseReference,$title,$caseType,$priority,'OPEN',$reason,
            $reportingUserId ?: null,$reportingRole,
            $assignedAdminId ?: null,
            $lostReportId && $lostReportId > 0 ? (int)$lostReportId : null,
            $foundReportId && $foundReportId > 0 ? (int)$foundReportId : null,
            $transferId && $transferId > 0 ? (int)$transferId : null,
            $claimId && $claimId > 0 ? (int)$claimId : null,
            $dueAt,
        ]);
        $newCaseId = (int)$pdo->lastInsertId();
        $pdo->prepare(
            "INSERT INTO administrative_case_actions
             (case_id,actor_user_id,actor_role,action,previous_status,new_status,new_value,reason)
             VALUES (?,?,?,?,NULL,'OPEN',?,?)"
        )->execute([
            $newCaseId,(int)$U['user_id'],$U['role_name'],'CASE_CREATED',
            json_encode([
                'case_reference'=>$caseReference,
                'title'=>$title,
                'case_type'=>$caseType,
                'priority'=>$priority,
                'reporting_user_id'=>$reportingUserId ?: null,
                'assigned_admin_user_id'=>$assignedAdminId ?: null,
                'lost_report_id'=>$lostReportId,
                'found_report_id'=>$foundReportId,
                'transfer_id'=>$transferId,
                'claim_id'=>$claimId,
                'due_at'=>$dueAt,
            ], JSON_UNESCAPED_SLASHES),
            $reason,
        ]);
        audit('ADMIN_CASE_CREATED','administrative_case',$newCaseId,null,
            ['reference'=>$caseReference,'actor_role'=>$U['role_name']]);
        if ($assignedAdminId) {
            notify((int)$assignedAdminId,'ADMIN_CASE_ASSIGNED','Administrative Oversight case assigned',
                $caseReference.' - '.$title.' was assigned to you for follow-up.',
                APP_URL.'/admin/next-stage-approval.php?case='.$newCaseId,'admin',(int)$U['user_id']);
        } else {
            notify_role('admin','ADMIN_CASE_CREATED','Administrative Oversight case created',
                $caseReference.' - '.$title.' requires administrative review.',
                APP_URL.'/admin/next-stage-approval.php?case='.$newCaseId);
        }
        if ($reportingUserId) {
            $reporterLink = $reportingRole === 'admin'
                ? APP_URL.'/admin/next-stage-approval.php?case='.$newCaseId
                : (in_array($reportingRole, ['staff','security'], true)
                    ? portal_context_url(APP_URL.'/administrative-oversight-request.php#my-requests', $reportingRole)
                    : APP_URL.'/student/notifications.php');
            notify((int)$reportingUserId,'ADMIN_CASE_CREATED','Administrative Oversight case created',
                $caseReference.' was created for the reported issue: '.$title,
                $reporterLink,
                $reportingRole,(int)$U['user_id']);
        }
        $pdo->commit();
        json_response(['ok' => true, 'message' => 'Administrative case created.', 'case_id' => $newCaseId, 'case_reference' => $caseReference]);
    }

    if (!$caseId || $caseId < 1) {
        json_response(['ok' => false, 'error' => 'Choose a valid administrative case.'], 422);
    }

    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT * FROM administrative_cases WHERE case_id=? FOR UPDATE"
    );
    $stmt->execute([(int)$caseId]);
    $case = $stmt->fetch();
    if (!$case) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Administrative case not found.'], 404);
    }

    $oldStatus = (string)$case['status'];
    $newStatus = $oldStatus;
    $actionName = strtoupper($action);
    $newAssigned = null;
    $oldValue = $oldStatus;
    $newValue = $oldStatus;

    if ($action === 'request_explanation') {
        if (mb_strlen($reason) < 5) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Enter 5 to 500 characters explaining what is needed.'], 422);
        }
        $newStatus = 'EXPLANATION_REQUESTED';
    } elseif ($action === 'assign') {
        $assignedInput = $in['assigned_admin_user_id'] ?? null;
        $assignedAdminId = is_scalar($assignedInput)
            ? filter_var($assignedInput, FILTER_VALIDATE_INT)
            : false;
        if (!$assignedAdminId || $assignedAdminId < 1) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Choose an administrator to assign.'], 422);
        }
        $assigned = $pdo->prepare("SELECT 1 FROM users u JOIN roles r ON r.role_id=u.role_id WHERE u.user_id=? AND r.role_name='admin' AND u.status='ACTIVE'");
        $assigned->execute([(int)$assignedAdminId]);
        if (!$assigned->fetchColumn()) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'That administrator is not active.'], 422);
        }
        $newAssigned = (int)$assignedAdminId;
        $newStatus = 'ASSIGNED';
        $oldValue = json_encode([
            'assigned_admin_user_id'=>$case['assigned_admin_user_id'] ? (int)$case['assigned_admin_user_id'] : null,
            'due_at'=>$case['due_at'],
        ], JSON_UNESCAPED_SLASHES);
        $newValue = json_encode([
            'assigned_admin_user_id'=>$newAssigned,
            'due_at'=>$dueDateInput !== '' ? $dueAt : $case['due_at'],
        ], JSON_UNESCAPED_SLASHES);
        $pdo->prepare('UPDATE administrative_cases SET assigned_admin_user_id=? WHERE case_id=?')
            ->execute([$newAssigned,(int)$caseId]);
        if ($dueDateInput !== '') {
            $pdo->prepare('UPDATE administrative_cases SET due_at=?,updated_at=NOW() WHERE case_id=?')
                ->execute([$dueAt,(int)$caseId]);
        } else {
            $pdo->prepare('UPDATE administrative_cases SET updated_at=NOW() WHERE case_id=?')
                ->execute([(int)$caseId]);
        }
    } elseif ($action === 'escalate') {
        $newStatus = 'ESCALATED';
        $pdo->prepare('UPDATE administrative_cases SET escalated_at=NOW() WHERE case_id=?')
            ->execute([(int)$caseId]);
    } elseif ($action === 'approve_exception') {
        $newStatus = 'APPROVED';
    } elseif ($action === 'reject_exception') {
        $newStatus = 'REJECTED';
    } elseif ($action === 'return_clarification') {
        $newStatus = 'RETURNED_FOR_CLARIFICATION';
    } elseif ($action === 'close') {
        $newStatus = 'CLOSED';
    }
    if ($action !== 'assign') {
        $oldValue = $oldStatus;
        $newValue = $newStatus;
    }

    $final = in_array($action, ['approve_exception','reject_exception','close'], true);
    $pdo->prepare(
        "UPDATE administrative_cases
           SET status=?, resolution_remarks=CASE WHEN ?<>'' THEN ? ELSE resolution_remarks END,
               final_decision=CASE WHEN ?<>'' THEN ? ELSE final_decision END,
               resolved_at=CASE WHEN ?=1 THEN NOW() ELSE resolved_at END,
               updated_at=NOW()
         WHERE case_id=?"
    )->execute([
        $newStatus,$reason !== '' ? 1 : 0,$reason ?: null,
        $final ? 1 : 0,$final ? $newStatus : null,
        $final ? 1 : 0,(int)$caseId
    ]);

    $pdo->prepare(
        "INSERT INTO administrative_case_actions
         (case_id,actor_user_id,actor_role,action,previous_status,new_status,old_value,new_value,reason)
         VALUES (?,?,?,?,?,?,?,?,?)"
    )->execute([
        (int)$caseId,(int)$U['user_id'],$U['role_name'],$actionName,$oldStatus,$newStatus,
        $oldValue,$newValue,$reason ?: null
    ]);
    audit('ADMIN_CASE_ACTION','administrative_case',(int)$caseId,$oldStatus,
        ['status'=>$newStatus,'action'=>$actionName,'reason'=>$reason ?: null]);

    $recipients = [];
    if ($case['assigned_admin_user_id']) $recipients[] = (int)$case['assigned_admin_user_id'];
    if ($newAssigned) $recipients[] = $newAssigned;
    if ($case['reporting_user_id']) $recipients[] = (int)$case['reporting_user_id'];
    $recipients = array_values(array_unique(array_filter($recipients)));
    foreach ($recipients as $recipientId) {
        $roleStmt = $pdo->prepare("SELECT r.role_name FROM users u JOIN roles r ON r.role_id=u.role_id WHERE u.user_id=?");
        $roleStmt->execute([$recipientId]);
        $recipientRole = $roleStmt->fetchColumn();
        if (!is_string($recipientRole)) continue;
        $assignedToRecipient = $action === 'assign' && $newAssigned === (int)$recipientId;
        $isReporter = (int)($case['reporting_user_id'] ?? 0) === (int)$recipientId;
        $recipientLink = $recipientRole === 'admin'
            ? APP_URL.'/admin/next-stage-approval.php?case='.(int)$caseId
            : (in_array($recipientRole, ['staff','security'], true)
                ? portal_context_url(APP_URL.'/administrative-oversight-request.php#my-requests', $recipientRole)
                : APP_URL.'/student/notifications.php');
        $notificationMessage = $assignedToRecipient
            ? (string)$case['case_reference'].' was assigned to you for follow-up.'
            : (string)$case['case_reference'].' status changed to '.strtolower(str_replace('_',' ', $newStatus)).'.';
        if ($isReporter && in_array($action, [
            'request_explanation','return_clarification','approve_exception','reject_exception','close'
        ], true)) {
            $notificationMessage .= ' Admin note: '.$reason;
        }
        notify((int)$recipientId,
            $assignedToRecipient ? 'ADMIN_CASE_ASSIGNED' : 'ADMIN_CASE_UPDATED',
            $assignedToRecipient ? 'Administrative Oversight case assigned' : 'Administrative Oversight case updated',
            $notificationMessage,
            $recipientLink,
            $recipientRole,(int)$U['user_id']);
    }
    $pdo->commit();
    json_response(['ok' => true, 'message' => 'Administrative case updated.', 'status' => $newStatus]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('administrative-cases: ' . $exception->getMessage());
    json_response(['ok' => false, 'error' => 'The administrative case could not be updated.'], 500);
}
