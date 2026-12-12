<?php
declare(strict_types=1);

if (!defined('SMART_CAMPUS')) { http_response_code(403); exit('Forbidden'); }

function messaging_is_staff(array $user): bool {
    return in_array($user['role_name'] ?? '', ['staff', 'security', 'admin'], true)
        && user_has_permission('messages.manage');
}

function messaging_office_key_for_role(string $role): ?string {
    return match ($role) {
        'staff' => 'office_a',
        'security' => 'office_b',
        'admin' => 'admin',
        default => null,
    };
}

function messaging_office_roles(string $officeKey): array {
    return match ($officeKey) {
        'office_a' => ['staff', 'admin'],
        'office_b' => ['security', 'admin'],
        'admin' => ['admin'],
        default => [],
    };
}

function messaging_office_conversation_allowed(
    string $role,
    string $officeKey,
    bool $isAssigned,
    bool $isCreator
): bool {
    if (in_array($role, ['staff', 'security'], true)) {
        return $officeKey === messaging_office_key_for_role($role);
    }
    if ($role !== 'admin') return false;
    if ($officeKey === 'admin') return true;
    return in_array($officeKey, ['office_a', 'office_b'], true)
        && ($isAssigned || $isCreator);
}

function messaging_edit_window_minutes(): int {
    $configured = getenv('MESSAGE_EDIT_WINDOW_MINUTES');
    if ($configured === false || trim($configured) === '') return 15;
    $minutes = filter_var(trim($configured), FILTER_VALIDATE_INT);
    if ($minutes === false || $minutes < 0 || $minutes > 1440) {
        throw new RuntimeException('MESSAGE_EDIT_WINDOW_MINUTES must be an integer from 0 to 1440.');
    }
    return (int)$minutes;
}

function messaging_categories(): array {
    return [
        'GENERAL', 'REPORT_STATUS', 'CLAIM', 'IDENTITY', 'COLLECTION', 'LOGIN',
        'REGISTRATION', 'EMAIL', 'PROFILE', 'MESSAGING', 'NOTIFICATIONS', 'TECHNICAL', 'OTHER',
    ];
}

function messaging_unread_count(array $user): int {
    global $pdo;
    $userId = (int)($user['user_id'] ?? 0);
    $role = (string)($user['role_name'] ?? '');
    $canUseMessaging = $role === 'student'
        ? (user_has_permission('messages.use')
            && ($user['student_status'] ?? null) === 'ENROLLED'
            && (int)($user['student_id'] ?? 0) > 0)
        : (in_array($role, ['staff', 'security', 'admin'], true) && messaging_is_staff($user));
    if ($userId < 1 || !$canUseMessaging) return 0;

    $internalScope = messaging_is_staff($user) && user_has_permission('messages.internal')
        ? "(c.conversation_type='OFFICE_COORDINATION' AND EXISTS (
               SELECT 1 FROM conversation_participants cp
                WHERE cp.conversation_id=c.conversation_id AND cp.user_id=?))"
        : '0=1';
    $scope = match ($role) {
        'student' => "(EXISTS (SELECT 1 FROM conversation_participants cp
                               WHERE cp.conversation_id=c.conversation_id AND cp.user_id=?
                                 AND cp.role_snapshot='student'))",
        'staff' => "(c.office_key='office_a' OR $internalScope)",
        'security' => "(c.office_key='office_b' OR $internalScope)",
        'admin' => "(c.office_key='admin'
                     OR (c.office_key IN ('office_a','office_b')
                         AND (c.assigned_to_user_id=? OR c.created_by_user_id=?))
                     OR $internalScope)",
        default => '0=1',
    };
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
           FROM messages message
           JOIN conversations c ON c.conversation_id=message.conversation_id
          WHERE (message.sender_user_id IS NULL OR message.sender_user_id<>?) AND $scope
            AND NOT EXISTS (SELECT 1 FROM message_receipts receipt
                             WHERE receipt.message_id=message.message_id
                               AND receipt.user_id=? AND receipt.read_at IS NOT NULL)
            AND NOT EXISTS (SELECT 1 FROM conversation_participants hidden
                             WHERE hidden.conversation_id=c.conversation_id
                               AND hidden.user_id=? AND hidden.archived_at IS NOT NULL)"
    );
    $stmt->execute(array_merge(
        [$userId],
        array_fill(0, substr_count($scope, '?'), $userId),
        [$userId, $userId]
    ));
    return (int)$stmt->fetchColumn();
}

function messaging_can_access(int $conversationId, array $user): ?array {
    global $pdo;
    $stmt = $pdo->prepare(
        "SELECT c.*,
                EXISTS (SELECT 1 FROM conversation_participants cp
                         WHERE cp.conversation_id=c.conversation_id AND cp.user_id=?) AS is_participant,
                (SELECT cp.role_snapshot FROM conversation_participants cp
                  WHERE cp.conversation_id=c.conversation_id AND cp.user_id=? LIMIT 1) AS participant_role,
                (SELECT cp.muted_at IS NOT NULL FROM conversation_participants cp
                  WHERE cp.conversation_id=c.conversation_id AND cp.user_id=? LIMIT 1) AS is_muted,
                (SELECT cp.pinned_at IS NOT NULL FROM conversation_participants cp
                  WHERE cp.conversation_id=c.conversation_id AND cp.user_id=? LIMIT 1) AS is_pinned,
                (SELECT cp.archived_at IS NOT NULL FROM conversation_participants cp
                  WHERE cp.conversation_id=c.conversation_id AND cp.user_id=? LIMIT 1) AS is_archived,
                (c.assigned_to_user_id=?) AS is_assignee,
                (c.created_by_user_id=?) AS is_creator
           FROM conversations c
          WHERE c.conversation_id=?"
    );
    $userId = (int)$user['user_id'];
    $stmt->execute([$userId, $userId, $userId, $userId, $userId, $userId, $userId, $conversationId]);
    $conversation = $stmt->fetch();
    if (!$conversation) return null;

    $participant = (bool)$conversation['is_participant'];
    $role = (string)$user['role_name'];
    $officeKey = $conversation['office_key'];
    if ($role === 'student'
        && (!user_has_permission('messages.use')
            || ($user['student_status'] ?? null) !== 'ENROLLED'
            || (int)($user['student_id'] ?? 0) < 1)) return null;
    if (in_array($role, ['staff', 'security', 'admin'], true) && !messaging_is_staff($user)) return null;
    if ($role === 'student' && $conversation['participant_role'] !== 'student') return null;
    if ($conversation['conversation_type'] === 'OFFICE_COORDINATION') {
        return $participant && messaging_is_staff($user)
            && user_has_permission('messages.internal') ? $conversation : null;
    }
    if ($conversation['conversation_type'] === 'STUDENT') {
        return $role === 'student' && $participant ? $conversation : null;
    }

    $allowed = $role === 'student'
        ? $participant
        : messaging_office_conversation_allowed(
            $role,
            (string)$officeKey,
            (bool)$conversation['is_assignee'],
            (bool)$conversation['is_creator']
        );
    if (!$allowed) return null;
    if ($conversation['conversation_type'] === 'OFFICE_COORDINATION' && !$participant) {
        return null;
    }
    return $conversation;
}

function messaging_audit_admin_content_access(array $conversation, array $user): void {
    if (($user['role_name'] ?? '') !== 'admin'
        || !in_array((string)($conversation['office_key'] ?? ''), ['office_a', 'office_b'], true)) {
        return;
    }
    $conversationId = (int)($conversation['conversation_id'] ?? 0);
    if ($conversationId < 1) return;
    $now = time();
    if (!isset($_SESSION['admin_message_access_audited'])
        || !is_array($_SESSION['admin_message_access_audited'])) {
        $_SESSION['admin_message_access_audited'] = [];
    }
    foreach ($_SESSION['admin_message_access_audited'] as $id => $accessTime) {
        if (!is_int($accessTime) || $now - $accessTime > 86400) {
            unset($_SESSION['admin_message_access_audited'][$id]);
        }
    }
    if (!empty($_SESSION['admin_message_access_audited'][$conversationId])) return;
    audit('ADMIN_MESSAGE_CONTENT_VIEWED', 'conversation', $conversationId, null,
        'Admin accessed an explicitly authorized support conversation.');
    $_SESSION['admin_message_access_audited'][$conversationId] = $now;
}

function messaging_add_participant(int $conversationId, int $userId): void {
    global $pdo;
    $stmt = $pdo->prepare(
        "INSERT IGNORE INTO conversation_participants (conversation_id, user_id, role_snapshot)
         SELECT ?, u.user_id, r.role_name
           FROM users u JOIN roles r ON r.role_id=u.role_id
          WHERE u.user_id=?"
    );
    $stmt->execute([$conversationId, $userId]);
}

function messaging_record_event(int $conversationId, string $event, ?string $detail = null): void {
    global $pdo;
    $currentUser = current_user();
    $pdo->prepare(
        "INSERT INTO conversation_events (conversation_id, actor_user_id, event_type, event_detail)
         VALUES (?,?,?,?)"
    )->execute([
        $conversationId,
        $currentUser ? (int)$currentUser['user_id'] : null,
        mb_substr($event, 0, 40),
        $detail === null ? null : mb_substr($detail, 0, 255),
    ]);
}

function messaging_clear_invalid_assignments(int $userId, string $role, string $status): void {
    global $pdo;
    $validOfficeScope = $status !== 'ACTIVE' ? '0=1' : match ($role) {
        'staff' => "office_key='office_a'",
        'security' => "office_key='office_b'",
        'admin' => "office_key IN ('office_a','office_b','admin')",
        default => '0=1',
    };
    $invalidScope = "(office_key IS NULL OR NOT ($validOfficeScope))";
    $stmt = $pdo->prepare(
        "SELECT conversation_id, assigned_to_user_id FROM conversations
          WHERE assigned_to_user_id=? AND $invalidScope"
    );
    $stmt->execute([$userId]);
    $assignments = $stmt->fetchAll();
    if (!$assignments) return;

    $update = $pdo->prepare(
        "UPDATE conversations
            SET assigned_to_user_id=NULL, updated_at=NOW()
          WHERE assigned_to_user_id=? AND $invalidScope"
    );
    $update->execute([$userId]);
    foreach ($assignments as $assignment) {
        messaging_record_event(
            (int)$assignment['conversation_id'],
            'ASSIGNEE_CLEARED',
            'previous=' . (int)$assignment['assigned_to_user_id']
                . ';assigned=none;reason=account-access-changed'
        );
    }
}

function messaging_notification_link(array $conversation, string $recipientRole): string {
    $page = match ($recipientRole) {
        'student' => '/student/chat.php',
        'staff' => '/office-a/messages.php',
        'security' => '/staff/messages.php',
        default => '/admin/messages.php',
    };
    $context = match ($page) {
        '/student/chat.php' => 'student',
        '/office-a/messages.php' => 'staff',
        '/staff/messages.php' => 'security',
        default => 'admin',
    };
    return portal_context_url(
        APP_URL . $page . '?conversation=' . (int)$conversation['conversation_id'],
        $context
    );
}

function messaging_notify_participants(
    array $conversation,
    int $actorUserId,
    string $type,
    string $title,
    string $message
): void {
    global $pdo;
    $recipientScope = match ($conversation['conversation_type'] ?? '') {
        'STUDENT' => "AND role.role_name='student' AND participant.role_snapshot='student'
            AND student.status='ENROLLED'
            AND EXISTS (
                SELECT 1 FROM role_permissions rp
                JOIN permissions permission ON permission.permission_id=rp.permission_id
                WHERE rp.role_id=role.role_id AND permission.permission_key='messages.use'
            )",
        'OFFICE_COORDINATION' => "AND role.role_name IN ('staff','security','admin')
            AND EXISTS (
                SELECT 1 FROM role_permissions rp
                JOIN permissions permission ON permission.permission_id=rp.permission_id
                WHERE rp.role_id=role.role_id AND permission.permission_key='messages.manage'
            )
            AND EXISTS (
                SELECT 1 FROM role_permissions rp
                JOIN permissions permission ON permission.permission_id=rp.permission_id
                WHERE rp.role_id=role.role_id AND permission.permission_key='messages.internal'
            )",
        default => "AND (
            (role.role_name='student' AND student.status='ENROLLED' AND EXISTS (
                SELECT 1 FROM role_permissions rp
                JOIN permissions permission ON permission.permission_id=rp.permission_id
                WHERE rp.role_id=role.role_id AND permission.permission_key='messages.use'
            ))
            OR (role.role_name IN ('staff','security','admin') AND EXISTS (
                SELECT 1 FROM role_permissions rp
                JOIN permissions permission ON permission.permission_id=rp.permission_id
                WHERE rp.role_id=role.role_id AND permission.permission_key='messages.manage'
            ))
        )",
    };
    $stmt = $pdo->prepare(
        "SELECT DISTINCT u.user_id, role.role_name
           FROM conversation_participants participant
           JOIN users u ON u.user_id=participant.user_id AND u.status='ACTIVE'
           JOIN roles role ON role.role_id=u.role_id
           LEFT JOIN students student ON student.user_id=u.user_id
          WHERE participant.conversation_id=? AND participant.user_id<>?
            AND participant.muted_at IS NULL
            $recipientScope"
    );
    $stmt->execute([(int)$conversation['conversation_id'], $actorUserId]);
    foreach ($stmt->fetchAll() as $recipient) {
        notify(
            (int)$recipient['user_id'],
            $type,
            $title,
            $message,
            messaging_notification_link($conversation, (string)$recipient['role_name']),
            (string)$recipient['role_name'],
            null,
            (int)$conversation['conversation_id']
        );
    }
}

function messaging_notify_recipients(
    array $conversation,
    int $senderUserId,
    string $senderRole,
    int $messageId,
    string $senderName,
    string $messageBody,
    bool $hasAttachment,
    bool $reopened = false
): void {
    global $pdo;
    $type = (string)$conversation['conversation_type'];
    if ($type === 'STUDENT' || $type === 'OFFICE_COORDINATION') {
        $recipientScope = $type === 'STUDENT'
            ? "AND r.role_name='student' AND cp.role_snapshot='student'
               AND student.status='ENROLLED'
               AND EXISTS (
                   SELECT 1 FROM role_permissions rp
                   JOIN permissions permission ON permission.permission_id=rp.permission_id
                   WHERE rp.role_id=r.role_id AND permission.permission_key='messages.use'
               )"
            : "AND r.role_name IN ('staff','security','admin')
               AND EXISTS (
                   SELECT 1 FROM role_permissions rp
                   JOIN permissions permission ON permission.permission_id=rp.permission_id
                   WHERE rp.role_id=r.role_id AND permission.permission_key='messages.manage'
               )
               AND EXISTS (
                   SELECT 1 FROM role_permissions rp
                   JOIN permissions permission ON permission.permission_id=rp.permission_id
                   WHERE rp.role_id=r.role_id AND permission.permission_key='messages.internal'
               )";
        $stmt = $pdo->prepare(
            "SELECT u.user_id, r.role_name
               FROM conversation_participants cp
               JOIN users u ON u.user_id=cp.user_id AND u.status='ACTIVE'
               JOIN roles r ON r.role_id=u.role_id
               LEFT JOIN students student ON student.user_id=u.user_id
              WHERE cp.conversation_id=? AND cp.user_id<>? AND cp.muted_at IS NULL
                 $recipientScope"
        );
        $stmt->execute([(int)$conversation['conversation_id'], $senderUserId]);
        $recipients = $stmt->fetchAll();
    } elseif ($senderRole === 'student') {
        $recipients = [];
        $assignedId = (int)($conversation['assigned_to_user_id'] ?? 0);
        if ($assignedId > 0) {
            $assignedStmt = $pdo->prepare(
                "SELECT u.user_id, role.role_name, u.status, participant.muted_at
                   FROM users u
                   JOIN roles role ON role.role_id=u.role_id
                   LEFT JOIN conversation_participants participant
                     ON participant.conversation_id=? AND participant.user_id=u.user_id
                  WHERE u.user_id=? AND EXISTS (
                      SELECT 1 FROM role_permissions rp
                      JOIN permissions permission ON permission.permission_id=rp.permission_id
                      WHERE rp.role_id=role.role_id AND permission.permission_key='messages.manage'
                  )
                  LIMIT 1"
            );
            $assignedStmt->execute([(int)$conversation['conversation_id'], $assignedId]);
            $assigned = $assignedStmt->fetch();
            $allowedAssignedRoles = match ($conversation['office_key']) {
                'office_a' => ['staff', 'admin'],
                'office_b' => ['security', 'admin'],
                'admin' => ['admin'],
                default => [],
            };
            if ($assigned && $assigned['status'] === 'ACTIVE'
                && $assigned['muted_at'] === null
                && in_array((string)$assigned['role_name'], $allowedAssignedRoles, true)) {
                $recipients = [$assigned];
            }
        }
        if (!$recipients) {
            $officeRole = match ($conversation['office_key']) {
                'office_a' => 'staff',
                'office_b' => 'security',
                'admin' => 'admin',
                default => null,
            };
            if ($officeRole === null) return;
            $roleNames = [$officeRole];
            $placeholders = implode(',', array_fill(0, count($roleNames), '?'));
            $stmt = $pdo->prepare(
                "SELECT DISTINCT u.user_id, role.role_name
                   FROM users u
                   JOIN roles role ON role.role_id=u.role_id
                   LEFT JOIN conversation_participants participant
                     ON participant.conversation_id=? AND participant.user_id=u.user_id
                  WHERE u.status='ACTIVE' AND role.role_name IN ($placeholders)
                    AND EXISTS (
                        SELECT 1 FROM role_permissions rp
                        JOIN permissions permission ON permission.permission_id=rp.permission_id
                        WHERE rp.role_id=role.role_id AND permission.permission_key='messages.manage'
                    )
                    AND (participant.muted_at IS NULL OR participant.user_id IS NULL)"
            );
            $stmt->execute(array_merge([(int)$conversation['conversation_id']], $roleNames));
            $recipients = $stmt->fetchAll();
        }
    } else {
        $stmt = $pdo->prepare(
            "SELECT u.user_id, role.role_name
               FROM conversation_participants participant
               JOIN users u ON u.user_id=participant.user_id AND u.status='ACTIVE'
               JOIN roles role ON role.role_id=u.role_id
               JOIN students student ON student.user_id=u.user_id AND student.status='ENROLLED'
              WHERE participant.conversation_id=? AND participant.role_snapshot='student'
                AND participant.user_id<>? AND participant.muted_at IS NULL
                AND EXISTS (
                    SELECT 1 FROM role_permissions rp
                    JOIN permissions permission ON permission.permission_id=rp.permission_id
                    WHERE rp.role_id=role.role_id AND permission.permission_key='messages.use'
                )"
        );
        $stmt->execute([(int)$conversation['conversation_id'], $senderUserId]);
        $recipients = $stmt->fetchAll();
    }

    if (in_array($type, ['OFFICE_A', 'OFFICE_B', 'ADMIN_SUPPORT'], true)) {
        $explicitAdminStmt = $pdo->prepare(
            "SELECT u.user_id, role.role_name
               FROM conversation_participants participant
               JOIN users u ON u.user_id=participant.user_id AND u.status='ACTIVE'
               JOIN roles role ON role.role_id=u.role_id AND role.role_name='admin'
              WHERE participant.conversation_id=? AND participant.user_id<>?
                AND participant.muted_at IS NULL
                AND EXISTS (
                    SELECT 1 FROM role_permissions rp
                    JOIN permissions permission ON permission.permission_id=rp.permission_id
                    WHERE rp.role_id=role.role_id AND permission.permission_key='messages.manage'
                )"
        );
        $explicitAdminStmt->execute([(int)$conversation['conversation_id'], $senderUserId]);
        foreach ($explicitAdminStmt->fetchAll() as $adminRecipient) {
            $already = false;
            foreach ($recipients as $recipient) {
                if ((int)$recipient['user_id'] === (int)$adminRecipient['user_id']) {
                    $already = true;
                    break;
                }
            }
            if (!$already) $recipients[] = $adminRecipient;
        }
    }

    $preview = preg_replace('/\s+/u', ' ', trim($messageBody)) ?? '';
    if ($preview === '') {
        $preview = $hasAttachment ? 'Sent an attachment.' : 'Sent a message.';
    } elseif ($hasAttachment) {
        $preview .= ' · Attachment included.';
    }
    $preview = mb_substr($preview, 0, 180);
    $notificationType = $reopened ? 'CONVERSATION_REOPENED' : 'MESSAGE_RECEIVED';
    $notificationTitle = $reopened
        ? 'Conversation reopened by ' . mb_substr($senderName, 0, 96)
        : 'New message from ' . mb_substr($senderName, 0, 103);
    foreach ($recipients as $recipient) {
        $recipientId = (int)$recipient['user_id'];
        if ($recipientId === $senderUserId) continue;
        notify(
            $recipientId,
            $notificationType,
            $notificationTitle,
            $preview,
            messaging_notification_link($conversation, (string)$recipient['role_name']),
            (string)$recipient['role_name'],
            $senderUserId,
            (int)$conversation['conversation_id'],
            $messageId
        );
    }
}

function messaging_case_details(array $conversation): ?array {
    global $pdo;
    if ($conversation['claim_id']) {
        $stmt = $pdo->prepare(
            "SELECT c.claim_id, c.status, i.name, i.reference_code
               FROM claims c
               JOIN found_reports fr ON fr.found_report_id=c.found_report_id
               JOIN items i ON i.item_id=fr.item_id
              WHERE c.claim_id=?"
        );
        $stmt->execute([(int)$conversation['claim_id']]);
    } elseif ($conversation['found_report_id']) {
        $stmt = $pdo->prepare(
            "SELECT fr.found_report_id AS case_id, fr.status, i.name, i.reference_code,
                    (SELECT photo.file_reference FROM item_photos photo
                      JOIN file_metadata metadata ON metadata.file_reference=photo.file_reference
                     WHERE photo.item_id=i.item_id AND photo.visibility='PUBLIC'
                       AND metadata.visibility='PUBLIC'
                       AND i.status<>'READY_FOR_RELEASE'
                     ORDER BY photo.photo_id DESC LIMIT 1) AS photo_file_reference
               FROM found_reports fr JOIN items i ON i.item_id=fr.item_id
              WHERE fr.found_report_id=?"
        );
        $stmt->execute([(int)$conversation['found_report_id']]);
    } elseif ($conversation['lost_report_id']) {
        $stmt = $pdo->prepare(
            "SELECT lr.lost_report_id AS case_id, lr.status, i.name, i.reference_code,
                    (SELECT photo.file_reference FROM item_photos photo
                      JOIN file_metadata metadata ON metadata.file_reference=photo.file_reference
                     WHERE photo.item_id=i.item_id AND photo.visibility='PUBLIC'
                       AND metadata.visibility='PUBLIC'
                     ORDER BY photo.photo_id DESC LIMIT 1) AS photo_file_reference
               FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id
              WHERE lr.lost_report_id=?"
        );
        $stmt->execute([(int)$conversation['lost_report_id']]);
    } else {
        return null;
    }
    $row = $stmt->fetch();
    if (!$row) return null;
    $row['photo_url'] = !empty($row['photo_file_reference'])
        ? item_photo_url((string)$row['photo_file_reference'])
        : null;
    unset($row['photo_file_reference']);
    if ($conversation['claim_id']) {
        $row['case_type'] = 'CLAIM';
        $row['case_id'] = 'CLM-' . str_pad((string)$row['claim_id'], 6, '0', STR_PAD_LEFT);
    } elseif ($conversation['found_report_id']) {
        $row['case_type'] = 'FOUND_REPORT';
    } else {
        $row['case_type'] = 'LOST_REPORT';
    }
    return $row;
}
