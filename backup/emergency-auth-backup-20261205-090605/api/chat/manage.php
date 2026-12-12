<?php
/** POST /api/chat/manage.php — manage authorized office inbox state and private notes. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/messaging.php';
require_once __DIR__ . '/../../middleware/auth.php';
$U = current_user();
require_method('POST');
$in = request_input();
require_csrf(is_string($in['csrf_token'] ?? null) ? $in['csrf_token'] : null);
$action = is_string($in['action'] ?? null) ? $in['action'] : '';
$conversationRaw = $in['conversation_id'] ?? null;
$conversationId = is_scalar($conversationRaw)
    ? filter_var((string)$conversationRaw, FILTER_VALIDATE_INT)
    : false;
if ($conversationId === false || $conversationId < 1) {
    json_response(['ok' => false, 'error' => 'Choose a valid conversation.'], 422);
}
$conversation = messaging_can_access((int)$conversationId, $U);
if (!$conversation) {
    json_response(['ok' => false, 'error' => 'That conversation is not available.'], 404);
}
messaging_audit_admin_content_access($conversation, $U);
$role = (string)$U['role_name'];
$userId = (int)$U['user_id'];
$staff = messaging_is_staff($U);

if (in_array($action, ['archive', 'mute', 'pin', 'mark_unread'], true)) {
    try {
        messaging_add_participant((int)$conversationId, $userId);
        $column = match ($action) {
            'archive' => 'archived_at',
            'mute' => 'muted_at',
            'pin' => 'pinned_at',
            default => null,
        };
        if ($action === 'mark_unread') {
            $pdo->prepare(
                "UPDATE message_receipts receipt
                   JOIN messages message ON message.message_id=receipt.message_id
                    SET receipt.read_at=NULL
                  WHERE message.conversation_id=? AND receipt.user_id=?
                    AND (message.sender_user_id IS NULL OR message.sender_user_id<>?)"
            )->execute([(int)$conversationId, $userId, $userId]);
        } else {
            $value = filter_var($in['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
            $sql = $value
                ? "UPDATE conversation_participants SET $column=NOW() WHERE conversation_id=? AND user_id=?"
                : "UPDATE conversation_participants SET $column=NULL WHERE conversation_id=? AND user_id=?";
            $pdo->prepare($sql)->execute([(int)$conversationId, $userId]);
        }
        messaging_record_event((int)$conversationId, 'CONVERSATION_' . strtoupper($action));
    } catch (Throwable $exception) {
        error_log('chat/manage participant action: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The conversation preference could not be saved.'], 500);
    }
    json_response(['ok' => true]);
}

if ($action === 'block' && $conversation['conversation_type'] === 'STUDENT' && $role === 'student') {
    $otherStmt = $pdo->prepare(
        "SELECT user_id FROM conversation_participants
          WHERE conversation_id=? AND user_id<>? LIMIT 1"
    );
    $otherStmt->execute([(int)$conversationId, $userId]);
    $otherId = (int)$otherStmt->fetchColumn();
    if (!$otherId) json_response(['ok' => false, 'error' => 'The other participant was not found.'], 404);
    $pdo->prepare("INSERT IGNORE INTO user_blocks (blocker_user_id, blocked_user_id) VALUES (?,?)")
        ->execute([$userId, $otherId]);
    audit('MESSAGE_USER_BLOCKED', 'user', $otherId);
    json_response(['ok' => true]);
}

if (!$staff || $conversation['conversation_type'] === 'STUDENT') {
    json_response(['ok' => false, 'error' => 'You cannot manage this conversation.'], 403);
}
if ($conversation['conversation_type'] === 'OFFICE_COORDINATION'
    && in_array($action, ['assignees', 'assign', 'details', 'status', 'priority'], true)) {
    json_response(['ok' => false, 'error' => 'Staff coordination conversations do not have support-inbox settings.'], 403);
}

if ($action === 'assignees') {
    $roles = messaging_office_roles((string)$conversation['office_key']);
    if (!$roles) {
        json_response(['ok' => false, 'error' => 'This conversation has no assignable support office.'], 403);
    }
    $placeholders = implode(',', array_fill(0, count($roles), '?'));
    $assignees = $pdo->prepare(
        "SELECT u.user_id, role.role_name,
                COALESCE(NULLIF(TRIM(CONCAT_WS(' ', student.first_name, student.last_name)), ''),
                         u.username) AS display_name
           FROM users u
           JOIN roles role ON role.role_id=u.role_id
           LEFT JOIN students student ON student.user_id=u.user_id
          WHERE u.status='ACTIVE' AND role.role_name IN ($placeholders)
            AND EXISTS (
                SELECT 1 FROM role_permissions rp
                JOIN permissions permission ON permission.permission_id=rp.permission_id
                WHERE rp.role_id=role.role_id AND permission.permission_key='messages.manage'
            )
          ORDER BY display_name, u.user_id"
    );
    $assignees->execute($roles);
    json_response(['ok' => true, 'assignees' => $assignees->fetchAll()]);
}

if ($action === 'note') {
    $note = is_string($in['note'] ?? null) ? trim($in['note']) : '';
    if ($note === '' || mb_strlen($note) > 2000) {
        json_response(['ok' => false, 'error' => 'Enter an internal note of 1 to 2,000 characters.'], 422);
    }
    try {
        $pdo->beginTransaction();
        $pdo->prepare(
            "INSERT INTO conversation_notes (conversation_id, author_user_id, note_body)
             VALUES (?,?,?)"
        )->execute([(int)$conversationId, $userId, $note]);
        messaging_add_participant((int)$conversationId, $userId);
        messaging_record_event((int)$conversationId, 'INTERNAL_NOTE_ADDED');
        audit('MESSAGE_INTERNAL_NOTE_ADDED', 'conversation', (int)$conversationId);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('chat/manage note: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The internal note could not be saved.'], 500);
    }
    json_response(['ok' => true]);
}

if ($action === 'assign') {
    $assignedRaw = $in['assigned_to_user_id'] ?? null;
    $assignedId = $assignedRaw === null || $assignedRaw === ''
        ? null
        : (is_scalar($assignedRaw) ? filter_var((string)$assignedRaw, FILTER_VALIDATE_INT) : false);
    if ($assignedId === false || ($assignedId !== null && $assignedId < 1)) {
        json_response(['ok' => false, 'error' => 'Choose a valid staff account.'], 422);
    }
    if ($assignedId !== null) {
        $roles = messaging_office_roles((string)$conversation['office_key']);
        if (!$roles) {
            json_response(['ok' => false, 'error' => 'This conversation has no assignable support office.'], 403);
        }
        $placeholders = implode(',', array_fill(0, count($roles), '?'));
        $check = $pdo->prepare(
            "SELECT r.role_name FROM users u JOIN roles r ON r.role_id=u.role_id
             WHERE u.user_id=? AND u.status='ACTIVE' AND r.role_name IN ($placeholders)
               AND EXISTS (
                   SELECT 1 FROM role_permissions rp
                   JOIN permissions permission ON permission.permission_id=rp.permission_id
                   WHERE rp.role_id=r.role_id AND permission.permission_key='messages.manage'
               )"
        );
        $check->execute(array_merge([(int)$assignedId], $roles));
        $assignedRole = $check->fetchColumn();
        if (!$assignedRole) {
            json_response(['ok' => false, 'error' => 'That account is not authorized for this inbox.'], 403);
        }
    }
    $previousAssignedId = (int)($conversation['assigned_to_user_id'] ?? 0);
    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE conversations SET assigned_to_user_id=?, updated_at=NOW() WHERE conversation_id=?")
            ->execute([$assignedId, (int)$conversationId]);
        if ($assignedId !== null) messaging_add_participant((int)$conversationId, (int)$assignedId);
        messaging_record_event(
            (int)$conversationId,
            'CONVERSATION_ASSIGNED',
            'previous=' . ($previousAssignedId > 0 ? $previousAssignedId : 'none')
                . ';assigned=' . ($assignedId !== null ? (int)$assignedId : 'none')
        );
        audit(
            'MESSAGE_CONVERSATION_ASSIGNED',
            'conversation',
            (int)$conversationId,
            $previousAssignedId > 0 ? $previousAssignedId : null,
            $assignedId
        );
        if ($previousAssignedId !== (int)($assignedId ?? 0)) {
            if ($assignedId !== null && $assignedRole && (int)$assignedId !== $userId) {
                $reassigned = $previousAssignedId > 0;
                notify(
                    (int)$assignedId,
                    $reassigned ? 'CONVERSATION_REASSIGNED' : 'CONVERSATION_ASSIGNED',
                    $reassigned ? 'Conversation reassigned to you' : 'Conversation assigned to you',
                    'A campus conversation was assigned to your inbox.',
                    messaging_notification_link($conversation, (string)$assignedRole),
                    (string)$assignedRole,
                    null,
                    (int)$conversationId
                );
            }
            if ($previousAssignedId > 0 && $previousAssignedId !== (int)($assignedId ?? 0)
                && $previousAssignedId !== $userId) {
                $previousRoleStmt = $pdo->prepare(
                    "SELECT role.role_name
                       FROM users u JOIN roles role ON role.role_id=u.role_id
                      WHERE u.user_id=? AND u.status='ACTIVE'"
                );
                $previousRoleStmt->execute([$previousAssignedId]);
                $previousRole = $previousRoleStmt->fetchColumn();
                if ($previousRole) {
                    notify(
                        $previousAssignedId,
                        'CONVERSATION_REASSIGNED',
                        $assignedId === null ? 'Conversation unassigned' : 'Conversation reassigned',
                        $assignedId === null
                            ? 'This conversation is no longer assigned to you.'
                            : 'This conversation was reassigned to another staff member.',
                        messaging_notification_link($conversation, (string)$previousRole),
                        (string)$previousRole,
                        null,
                        (int)$conversationId
                    );
                }
            }
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('chat/manage assign: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The conversation assignment could not be saved.'], 500);
    }
    json_response(['ok' => true]);
}

if ($action === 'details') {
    $subject = is_string($in['subject'] ?? null) ? trim($in['subject']) : '';
    $category = is_string($in['category'] ?? null) ? strtoupper(trim($in['category'])) : '';
    if ($subject === '' || mb_strlen($subject) > 160) {
        json_response(['ok' => false, 'error' => 'Enter a subject of 1 to 160 characters.'], 422);
    }
    if (!in_array($category, messaging_categories(), true)) {
        json_response(['ok' => false, 'error' => 'Choose a supported conversation category.'], 422);
    }
    try {
        $pdo->beginTransaction();
        $pdo->prepare(
            "UPDATE conversations
                SET subject=?, category=?, updated_at=NOW()
              WHERE conversation_id=?"
        )->execute([$subject, $category, (int)$conversationId]);
        messaging_record_event((int)$conversationId, 'CONVERSATION_DETAILS_UPDATED');
        audit('MESSAGE_CONVERSATION_DETAILS_UPDATED', 'conversation', (int)$conversationId, null, 'updated');
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('chat/manage details: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'Conversation details could not be updated.'], 500);
    }
    json_response(['ok' => true]);
}

if ($action === 'status') {
    $status = is_string($in['status'] ?? null) ? strtoupper(trim($in['status'])) : '';
    if (!in_array($status, ['OPEN', 'PENDING', 'RESOLVED', 'ESCALATED', 'ARCHIVED'], true)) {
        json_response(['ok' => false, 'error' => 'Choose a valid conversation status.'], 422);
    }
    $oldStatus = (string)$conversation['status'];
    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE conversations SET status=?, updated_at=NOW() WHERE conversation_id=?")
            ->execute([$status, (int)$conversationId]);
        messaging_record_event((int)$conversationId, 'CONVERSATION_STATUS_CHANGED', $status);
        audit('MESSAGE_CONVERSATION_STATUS_CHANGED', 'conversation', (int)$conversationId, $oldStatus, $status);
        if ($oldStatus !== $status) {
            $notificationType = match (true) {
                $status === 'RESOLVED' => 'CONVERSATION_RESOLVED',
                $status === 'ESCALATED' => 'CONVERSATION_ESCALATED',
                $status === 'OPEN' && in_array($oldStatus, ['RESOLVED', 'ARCHIVED'], true) => 'CONVERSATION_REOPENED',
                default => 'CONVERSATION_STATUS_CHANGED',
            };
            $title = match ($notificationType) {
                'CONVERSATION_RESOLVED' => 'Conversation resolved',
                'CONVERSATION_ESCALATED' => 'Conversation escalated',
                'CONVERSATION_REOPENED' => 'Conversation reopened',
                default => 'Conversation status updated',
            };
            messaging_notify_participants(
                $conversation,
                $userId,
                $notificationType,
                $title,
                'The conversation status changed to ' . strtolower($status) . '.'
            );
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('chat/manage status: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The conversation status could not be updated.'], 500);
    }
    json_response(['ok' => true]);
}

if ($action === 'priority') {
    $priority = is_string($in['priority'] ?? null) ? strtoupper(trim($in['priority'])) : '';
    if (!in_array($priority, ['LOW', 'MEDIUM', 'HIGH'], true)) {
        json_response(['ok' => false, 'error' => 'Choose a valid priority.'], 422);
    }
    $oldPriority = (string)$conversation['priority'];
    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE conversations SET priority=?, updated_at=NOW() WHERE conversation_id=?")
            ->execute([$priority, (int)$conversationId]);
        messaging_record_event((int)$conversationId, 'CONVERSATION_PRIORITY_CHANGED', $priority);
        audit('MESSAGE_CONVERSATION_PRIORITY_CHANGED', 'conversation', (int)$conversationId, $oldPriority, $priority);
        if ($priority === 'HIGH' && $oldPriority !== 'HIGH') {
            messaging_notify_participants(
                $conversation,
                $userId,
                'CONVERSATION_PRIORITY_CHANGED',
                'Conversation marked high priority',
                'This conversation needs urgent attention.'
            );
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('chat/manage priority: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The conversation priority could not be updated.'], 500);
    }
    json_response(['ok' => true]);
}

json_response(['ok' => false, 'error' => 'Choose a valid conversation action.'], 422);
