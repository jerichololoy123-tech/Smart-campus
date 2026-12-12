<?php
/** GET/POST /api/chat/messages.php — retrieve, deliver, read, and send authorized messages. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/messaging.php';
require_once __DIR__ . '/../../middleware/auth.php';
$U = current_user();
$userId = (int)$U['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $conversationRaw = $_GET['conversation_id'] ?? null;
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
    $beforeRaw = $_GET['before_message_id'] ?? null;
    $beforeId = $beforeRaw === null || $beforeRaw === ''
        ? null
        : (is_scalar($beforeRaw) ? filter_var((string)$beforeRaw, FILTER_VALIDATE_INT) : false);
    if ($beforeId === false || ($beforeId !== null && $beforeId < 1)) {
        json_response(['ok'=>false,'error'=>'Choose a valid history position.'],422);
    }
    messaging_audit_admin_content_access($conversation, $U);
    try {
        $editWindowMinutes = messaging_edit_window_minutes();
    } catch (RuntimeException $exception) {
        error_log('chat/messages edit policy: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'Message edit policy is misconfigured.'], 500);
    }
    $historyClause = $beforeId === null ? '' : ' AND message.message_id < ?';
    $stmt = $pdo->prepare(
        "SELECT message.message_id, message.sender_user_id, message.sender_name_snapshot AS sender_name,
                CASE WHEN message.deleted_at IS NULL THEN message.message_body ELSE '' END AS message_body,
                CASE WHEN message.deleted_at IS NULL
                     AND NOT EXISTS (
                        SELECT 1 FROM message_user_visibility visibility
                         WHERE visibility.message_id=message.message_id
                           AND visibility.user_id=?
                     ) THEN 1 ELSE 0 END AS can_remove_for_you,
                message.sent_at, message.edited_at, message.deleted_at,
                TIMESTAMPDIFF(SECOND, message.sent_at, NOW()) AS age_seconds,
                (SELECT student.student_id FROM students student
                  WHERE student.user_id=message.sender_user_id LIMIT 1) AS sender_student_id,
                (SELECT sender_role.role_name FROM users sender_user
                   JOIN roles sender_role ON sender_role.role_id=sender_user.role_id
                  WHERE sender_user.user_id=message.sender_user_id LIMIT 1) AS sender_role,
                (SELECT MAX(receipt.delivered_at) FROM message_receipts receipt
                  WHERE receipt.message_id=message.message_id
                    AND receipt.user_id<>COALESCE(message.sender_user_id,0)) AS delivered_at,
                CASE WHEN message.sender_user_id=?
                     THEN (SELECT MAX(receipt.read_at) FROM message_receipts receipt
                            WHERE receipt.message_id=message.message_id
                              AND receipt.user_id<>COALESCE(message.sender_user_id,0))
                     ELSE (SELECT receipt.read_at FROM message_receipts receipt
                            WHERE receipt.message_id=message.message_id AND receipt.user_id=? LIMIT 1)
                END AS read_at
           FROM messages message
          WHERE message.conversation_id=?
            $historyClause
            AND NOT EXISTS (
                SELECT 1 FROM message_user_visibility visibility
                 WHERE visibility.message_id=message.message_id
                   AND visibility.user_id=?
            )
          ORDER BY message.message_id DESC
          LIMIT 101"
    );
    $messageParams = [$userId, $userId, $userId, (int)$conversationId];
    if ($beforeId !== null) $messageParams[] = (int)$beforeId;
    $messageParams[] = $userId;
    $stmt->execute($messageParams);
    $descendingMessages = $stmt->fetchAll();
    $hasMoreMessages = count($descendingMessages) > 100;
    $messages = array_reverse(array_slice($descendingMessages, 0, 100));
    if ($messages) {
        $pdo->prepare(
            "INSERT IGNORE INTO message_receipts (message_id, user_id, delivered_at)
             SELECT message_id, ?, NOW() FROM messages
              WHERE conversation_id=? AND message_id BETWEEN ? AND ?
                AND (sender_user_id IS NULL OR sender_user_id<>?)"
        )->execute([
            $userId, (int)$conversationId,
            (int)$messages[0]['message_id'], (int)$messages[count($messages) - 1]['message_id'],
            $userId,
        ]);
    }
    $attachmentStmt = $pdo->prepare(
        "SELECT attachment.attachment_id, attachment.message_id, attachment.original_name,
                attachment.mime_type, attachment.size_bytes
           FROM message_attachments attachment
           JOIN messages message ON message.message_id=attachment.message_id
          WHERE message.conversation_id=? AND message.message_id BETWEEN ? AND ?
            AND message.deleted_at IS NULL
            AND NOT EXISTS (
              SELECT 1 FROM message_user_visibility visibility
               WHERE visibility.message_id=message.message_id
                 AND visibility.user_id=?
            )
          ORDER BY attachment.attachment_id"
    );
    $firstMessageId = $messages ? (int)$messages[0]['message_id'] : 0;
    $lastMessageId = $messages ? (int)$messages[count($messages)-1]['message_id'] : 0;
    $attachmentStmt->execute([(int)$conversationId, $firstMessageId, $lastMessageId, (int)$U['user_id']]);
    $attachmentsByMessage = [];
    foreach ($attachmentStmt->fetchAll() as $attachment) {
        $attachmentsByMessage[(int)$attachment['message_id']][] = $attachment;
    }
    foreach ($messages as &$message) {
        $message['attachments'] = $attachmentsByMessage[(int)$message['message_id']] ?? [];
        $message['delivery_status'] = $message['read_at'] ? 'read'
            : ($message['delivered_at'] ? 'delivered' : 'sent');
        $hasCaseReference = !empty($conversation['found_report_id'])
            || !empty($conversation['lost_report_id'])
            || !empty($conversation['claim_id']);
        $withinEditWindow = (int)$message['age_seconds'] >= 0
            && (int)$message['age_seconds'] <= $editWindowMinutes * 60
            && $editWindowMinutes > 0;
        $canModify = (int)($message['sender_user_id'] ?? 0) === $userId
            && $message['deleted_at'] === null
            && !$hasCaseReference
            && $withinEditWindow;
        $message['can_edit'] = $canModify && !$message['attachments'];
        $message['can_delete'] = $canModify;
        $message['can_remove_for_you'] = (int)($message['can_remove_for_you'] ?? 1) === 1
            && $message['deleted_at'] === null
            && !$hasCaseReference;
        unset($message['age_seconds']);
    }
    unset($message);

    $notes = [];
    $assignmentHistory = [];
    if (messaging_is_staff($U) && $conversation['conversation_type'] !== 'STUDENT') {
        $noteStmt = $pdo->prepare(
            "SELECT note.note_id, note.note_body, note.created_at, note.author_user_id,
                    COALESCE(NULLIF(TRIM(CONCAT_WS(' ', student.first_name, student.last_name)), ''),
                             author.username, 'Former account') AS author_name
               FROM conversation_notes note
               LEFT JOIN users author ON author.user_id=note.author_user_id
               LEFT JOIN students student ON student.user_id=author.user_id
              WHERE note.conversation_id=? ORDER BY note.note_id"
        );
        $noteStmt->execute([(int)$conversationId]);
        $notes = $noteStmt->fetchAll();
        if ($conversation['conversation_type'] !== 'OFFICE_COORDINATION') {
            $assignmentStmt = $pdo->prepare(
                "SELECT ce.event_type, ce.event_detail, ce.created_at,
                        COALESCE(NULLIF(TRIM(CONCAT_WS(' ', actor_student.first_name, actor_student.last_name)), ''),
                                 actor.username, 'Former account') AS actor_name,
                        COALESCE(NULLIF(TRIM(CONCAT_WS(' ', previous_student.first_name, previous_student.last_name)), ''),
                                 previous_user.username) AS previous_assignee_name,
                        COALESCE(NULLIF(TRIM(CONCAT_WS(' ', assigned_student.first_name, assigned_student.last_name)), ''),
                                 assigned_user.username) AS assigned_name
                   FROM conversation_events ce
                   LEFT JOIN users actor ON actor.user_id=ce.actor_user_id
                   LEFT JOIN students actor_student ON actor_student.user_id=actor.user_id
                   LEFT JOIN users previous_user
                     ON previous_user.user_id=CAST(NULLIF(
                         SUBSTRING_INDEX(SUBSTRING_INDEX(ce.event_detail, 'previous=', -1), ';', 1),
                         'none') AS UNSIGNED)
                   LEFT JOIN students previous_student ON previous_student.user_id=previous_user.user_id
                   LEFT JOIN users assigned_user
                     ON assigned_user.user_id=CAST(NULLIF(
                         SUBSTRING_INDEX(SUBSTRING_INDEX(ce.event_detail, 'assigned=', -1), ';', 1),
                         'none') AS UNSIGNED)
                   LEFT JOIN students assigned_student ON assigned_student.user_id=assigned_user.user_id
                  WHERE ce.conversation_id=?
                    AND ce.event_type IN ('CONVERSATION_ASSIGNED','ASSIGNEE_CLEARED')
                  ORDER BY ce.event_id DESC LIMIT 10"
            );
            $assignmentStmt->execute([(int)$conversationId]);
            $assignmentHistory = $assignmentStmt->fetchAll();
        }
    }
    $case = messaging_case_details($conversation);
    json_response([
        'ok' => true,
        'conversation' => [
            'conversation_id' => (int)$conversation['conversation_id'],
            'conversation_type' => $conversation['conversation_type'],
            'office_key' => $conversation['office_key'],
            'subject' => $conversation['subject'],
            'category' => $conversation['category'],
            'status' => $conversation['status'],
            'priority' => $conversation['priority'],
            'assigned_to_user_id' => $conversation['assigned_to_user_id'] ? (int)$conversation['assigned_to_user_id'] : null,
            'is_muted' => (bool)$conversation['is_muted'],
            'is_pinned' => (bool)$conversation['is_pinned'],
            'is_archived' => (bool)$conversation['is_archived'],
            'case' => $case,
        ],
        'messages' => $messages,
        'has_more_messages' => $hasMoreMessages,
        'internal_notes' => $notes,
        'assignment_history' => $assignmentHistory,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}
$in = request_input();
require_csrf(is_string($in['csrf_token'] ?? null) ? $in['csrf_token'] : null);
$action = is_string($in['action'] ?? null) ? $in['action'] : 'send';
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

if ($action === 'read') {
    $firstRaw = $in['first_message_id'] ?? null;
    $lastRaw = $in['last_message_id'] ?? null;
    $firstId = is_scalar($firstRaw) ? filter_var((string)$firstRaw, FILTER_VALIDATE_INT) : false;
    $lastId = is_scalar($lastRaw) ? filter_var((string)$lastRaw, FILTER_VALIDATE_INT) : false;
    if ($firstId === false || $lastId === false || $firstId < 1 || $lastId < $firstId) {
        json_response(['ok' => false, 'error' => 'Provide the visible message range.'], 422);
    }
    try {
        $pdo->beginTransaction();
        messaging_add_participant((int)$conversationId, $userId);
        $pdo->prepare(
            "INSERT INTO message_receipts (message_id, user_id, delivered_at, read_at)
             SELECT message_id, ?, NOW(), NOW() FROM messages
              WHERE conversation_id=? AND message_id BETWEEN ? AND ?
                AND (sender_user_id IS NULL OR sender_user_id<>?)
             ON DUPLICATE KEY UPDATE
               delivered_at=COALESCE(delivered_at, VALUES(delivered_at)),
               read_at=COALESCE(read_at, VALUES(read_at))"
        )->execute([$userId, (int)$conversationId, $firstId, $lastId, $userId]);
        $pdo->prepare(
            "UPDATE conversation_participants
                SET last_read_message_id=GREATEST(
                    COALESCE(last_read_message_id,0),
                    COALESCE((SELECT MAX(message_id) FROM messages
                               WHERE conversation_id=? AND message_id BETWEEN ? AND ?),0)
                )
              WHERE conversation_id=? AND user_id=?"
        )->execute([(int)$conversationId, $firstId, $lastId, (int)$conversationId, $userId]);
        $pdo->prepare(
            "UPDATE notifications
                SET read_at=NOW()
              WHERE recipient_user_id=? AND recipient_role=?
                AND type IN ('MESSAGE_RECEIVED','CONVERSATION_REOPENED')
                AND conversation_id=? AND message_id BETWEEN ? AND ? AND read_at IS NULL"
        )->execute([
            $userId, (string)$U['role_name'], (int)$conversationId, $firstId, $lastId,
        ]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('chat/messages read: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'Read status could not be updated.'], 500);
    }
    json_response([
        'ok' => true,
        'notification_unread' => unread_notification_count($userId, (string)$U['role_name']),
        'message_unread' => messaging_unread_count($U),
    ]);
}

if (in_array($action, ['edit', 'delete'], true)) {
    $messageRaw = $in['message_id'] ?? null;
    $messageId = is_scalar($messageRaw)
        ? filter_var((string)$messageRaw, FILTER_VALIDATE_INT)
        : false;
    if ($messageId === false || $messageId < 1) {
        json_response(['ok' => false, 'error' => 'Choose a valid message.'], 422);
    }
    $deleteMode = $action === 'delete'
        ? (is_string($in['mode'] ?? null) ? strtolower(trim($in['mode'])) : 'for_everyone')
        : null;
    if ($action === 'delete' && !in_array($deleteMode, ['for_everyone', 'for_you'], true)) {
        json_response(['ok' => false, 'error' => 'Choose a valid message removal mode.'], 422);
    }
    $requiresEditWindow = $action === 'edit'
        || ($action === 'delete' && $deleteMode === 'for_everyone');
    $editWindowMinutes = null;
    if ($requiresEditWindow) {
        try {
            $editWindowMinutes = messaging_edit_window_minutes();
        } catch (RuntimeException $exception) {
            error_log('chat/messages ' . ($action === 'edit' ? 'edit' : 'unsend') . ' policy: '
                . $exception->getMessage());
            json_response(['ok' => false, 'error' => 'Message change policy is misconfigured.'], 500);
        }
        if ($editWindowMinutes < 1) {
            $error = $action === 'edit'
                ? 'Message editing is disabled.'
                : 'Message removal for everyone is disabled.';
            json_response(['ok' => false, 'error' => $error], 403);
        }
    }

    try {
        $pdo->beginTransaction();
        $messageStmt = $pdo->prepare(
            "SELECT message.sender_user_id, message.message_body, message.deleted_at,
                    TIMESTAMPDIFF(SECOND, message.sent_at, NOW()) AS age_seconds,
                    (SELECT COUNT(*) FROM message_attachments attachment
                      WHERE attachment.message_id=message.message_id) AS attachment_count,
                    conversation.found_report_id, conversation.lost_report_id, conversation.claim_id
               FROM messages message
               JOIN conversations conversation ON conversation.conversation_id=message.conversation_id
              WHERE message.message_id=? AND message.conversation_id=?
              FOR UPDATE"
        );
        $messageStmt->execute([(int)$messageId, (int)$conversationId]);
        $message = $messageStmt->fetch();
        if (!$message) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'That message is not available.'], 404);
        }
        if ($action === 'edit' && (int)($message['sender_user_id'] ?? 0) !== $userId) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'You can only change your own messages.'], 403);
        }
        if ($action === 'delete' && $deleteMode === 'for_everyone'
            && (int)($message['sender_user_id'] ?? 0) !== $userId) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'You can only remove your own message for everyone.'], 403);
        }
        if ($message['deleted_at'] !== null) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'That message has already been deleted.'], 409);
        }
        if ($message['found_report_id'] !== null || $message['lost_report_id'] !== null
            || $message['claim_id'] !== null) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Case-linked messages are retained and cannot be changed.'], 403);
        }
        if ($requiresEditWindow && ((int)$message['age_seconds'] < 0
            || (int)$message['age_seconds'] > $editWindowMinutes * 60)) {
            $pdo->rollBack();
            $error = $action === 'edit'
                ? 'The message edit window has expired.'
                : 'The message removal window has expired.';
            json_response(['ok' => false, 'error' => $error], 409);
        }

        if ($action === 'edit') {
            if ((int)$message['attachment_count'] > 0) {
                $pdo->rollBack();
                json_response(['ok' => false, 'error' => 'Messages with attachments cannot be edited.'], 409);
            }
            $newBody = is_string($in['message'] ?? null) ? trim($in['message']) : '';
            if ($newBody === '' || mb_strlen($newBody) > 2000) {
                $pdo->rollBack();
                json_response(['ok' => false, 'error' => 'Enter a message of 1 to 2,000 characters.'], 422);
            }
            if ($newBody === $message['message_body']) {
                $pdo->rollBack();
                json_response(['ok' => true, 'unchanged' => true]);
            }
            $pdo->prepare(
                "INSERT INTO message_edit_history
                    (message_id, editor_user_id, old_body, new_body)
                 VALUES (?,?,?,?)"
            )->execute([(int)$messageId, $userId, $message['message_body'], $newBody]);
            $pdo->prepare("UPDATE messages SET message_body=?, edited_at=NOW() WHERE message_id=?")
                ->execute([$newBody, (int)$messageId]);
            $preview = mb_substr(preg_replace('/\s+/u', ' ', $newBody) ?? '', 0, 180);
            $pdo->prepare(
                "UPDATE notifications SET message=?
                  WHERE message_id=? AND type IN ('MESSAGE_RECEIVED','CONVERSATION_REOPENED')"
            )->execute([$preview, (int)$messageId]);
            $pdo->prepare("UPDATE conversations SET updated_at=NOW() WHERE conversation_id=?")
                ->execute([(int)$conversationId]);
            messaging_record_event((int)$conversationId, 'MESSAGE_EDITED', 'message_id=' . (int)$messageId);
            audit('MESSAGE_EDITED', 'message', (int)$messageId, null, 'edited');
        } else {
            if ($deleteMode === 'for_everyone') {
                $affected = $pdo->prepare(
                    "UPDATE messages
                        SET deleted_at=NOW(), deleted_by_user_id=?
                      WHERE message_id=? AND deleted_at IS NULL"
                );
                $affected->execute([$userId, (int)$messageId]);
                if ($affected->rowCount() < 1) {
                    $pdo->rollBack();
                    json_response(['ok' => false, 'error' => 'That message was already removed.'], 409);
                }
                $pdo->prepare(
                    "UPDATE notifications
                        SET title='Message removed', message='This message was removed.'
                      WHERE message_id=? AND type IN ('MESSAGE_RECEIVED','CONVERSATION_REOPENED')"
                )->execute([(int)$messageId]);
                messaging_record_event((int)$conversationId, 'MESSAGE_DELETED_FOR_EVERYONE', 'message_id=' . (int)$messageId);
                audit('MESSAGE_DELETED_FOR_EVERYONE', 'message', (int)$messageId, null, 'removed_for_everyone');
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO message_user_visibility (message_id, user_id, hidden_at)
                     VALUES (?, ?, NOW())
                     ON DUPLICATE KEY UPDATE hidden_at=NOW()"
                );
                $stmt->execute([(int)$messageId, $userId]);
                messaging_record_event((int)$conversationId, 'MESSAGE_HIDDEN_FOR_USER', 'message_id=' . (int)$messageId . ';user_id=' . $userId);
                audit('MESSAGE_HIDDEN_FOR_USER', 'message', (int)$messageId, (int)$userId, 'removed_for_you');
            }
            $pdo->prepare("UPDATE conversations SET updated_at=NOW() WHERE conversation_id=?")
                ->execute([(int)$conversationId]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('chat/messages ' . $action . ': ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The message could not be changed. Please try again.'], 500);
    }
    json_response(['ok' => true, 'message_id' => (int)$messageId]);
}

if ($action !== 'send') {
    json_response(['ok' => false, 'error' => 'Choose a valid message action.'], 422);
}

$body = is_string($in['message'] ?? null) ? trim($in['message']) : '';
$attachment = $_FILES['attachment'] ?? null;
$hasAttachment = is_array($attachment) && ($attachment['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
$clientRequestId = is_string($in['client_request_id'] ?? null)
    ? strtolower(trim($in['client_request_id']))
    : '';
if ($clientRequestId !== '' && !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $clientRequestId)) {
    json_response(['ok' => false, 'error' => 'The message request identifier is invalid.'], 422);
}
if ($clientRequestId !== '') {
    $existingMessage = $pdo->prepare(
        'SELECT message.message_id,message.sent_at,message.conversation_id,message.message_body,
                EXISTS(SELECT 1 FROM message_attachments attachment WHERE attachment.message_id=message.message_id) AS has_attachment
           FROM messages message WHERE message.sender_user_id=? AND message.client_request_id=? LIMIT 1'
    );
    $existingMessage->execute([$userId, $clientRequestId]);
    $existing = $existingMessage->fetch();
    if ($existing) {
        if ((int)$existing['conversation_id'] !== (int)$conversationId
            || (string)$existing['message_body'] !== $body
            || (bool)$existing['has_attachment'] !== $hasAttachment) {
            json_response(['ok'=>false,'error'=>'This request identifier was already used for a different message.'],409);
        }
        json_response(['ok'=>true,'message_id'=>(int)$existing['message_id'],'sent_at'=>$existing['sent_at'],'status'=>'sent','duplicate'=>true]);
    }
}
if (($body === '' && !$hasAttachment) || mb_strlen($body) > 2000) {
    json_response(['ok' => false, 'error' => 'Enter a message of up to 2,000 characters or attach a permitted file.'], 422);
}
if ($conversation['conversation_type'] === 'STUDENT') {
    $blockStmt = $pdo->prepare(
        "SELECT 1 FROM conversation_participants blocker
          JOIN conversation_participants blocked
            ON blocked.conversation_id=blocker.conversation_id
          JOIN user_blocks b
            ON (b.blocker_user_id=blocker.user_id AND b.blocked_user_id=blocked.user_id)
            OR (b.blocker_user_id=blocked.user_id AND b.blocked_user_id=blocker.user_id)
         WHERE blocker.conversation_id=? AND blocker.user_id=? LIMIT 1"
    );
    $blockStmt->execute([(int)$conversationId, $userId]);
    if ($blockStmt->fetchColumn()) {
        json_response(['ok' => false, 'error' => 'This student conversation is blocked.'], 403);
    }
}
$rateStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM messages
      WHERE sender_user_id=? AND sent_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)"
);
$rateStmt->execute([$userId]);
if ((int)$rateStmt->fetchColumn() >= 20) {
    json_response(['ok' => false, 'error' => 'You are sending messages too quickly. Wait a minute and try again.'], 429);
}

$storedPath = null;
$fileReference = null;
$fileMime = null;
$fileName = null;
$fileSize = 0;
if ($hasAttachment) {
    if (($attachment['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($attachment['tmp_name'] ?? null)
        || !is_uploaded_file($attachment['tmp_name'])) {
        json_response(['ok' => false, 'error' => 'The attachment could not be uploaded.'], 422);
    }
    $fileSize = (int)filesize($attachment['tmp_name']);
    if ($fileSize < 1 || $fileSize > 8 * 1024 * 1024) {
        json_response(['ok' => false, 'error' => 'Attachments must be 8 MB or smaller.'], 422);
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $fileMime = $finfo->file($attachment['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
    if (!is_string($fileMime) || !isset($extensions[$fileMime])) {
        json_response(['ok' => false, 'error' => 'Only JPG, PNG, WEBP, and PDF attachments are permitted.'], 422);
    }
    if (str_starts_with($fileMime, 'image/') && @getimagesize($attachment['tmp_name']) === false) {
        json_response(['ok' => false, 'error' => 'The image attachment is invalid.'], 422);
    }
    $fileName = basename(str_replace('\\', '/', (string)($attachment['name'] ?? 'attachment')));
    $fileName = preg_replace('/[\x00-\x1F\x7F]/', '', $fileName);
    $fileName = mb_substr($fileName ?: 'attachment', 0, 255);
    $fileReference = 'messages/' . bin2hex(random_bytes(16)) . '.' . $extensions[$fileMime];
    $storedPath = UPLOAD_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $fileReference);
    $messageDirectory = dirname($storedPath);
    if (!is_dir($messageDirectory) && !mkdir($messageDirectory, 0770, true) && !is_dir($messageDirectory)) {
        json_response(['ok' => false, 'error' => 'The attachment storage directory is unavailable.'], 500);
    }
}

try {
    $pdo->beginTransaction();
    $senderName = display_name($U);
    $pdo->prepare(
        "INSERT INTO messages (conversation_id, sender_user_id, client_request_id, sender_name_snapshot, message_body)
         VALUES (?,?,?,?,?)"
    )->execute([(int)$conversationId, $userId, $clientRequestId !== '' ? $clientRequestId : null, mb_substr($senderName, 0, 120), $body]);
    $messageId = (int)$pdo->lastInsertId();
    if ($hasAttachment) {
        if (!move_uploaded_file($attachment['tmp_name'], $storedPath)) {
            throw new RuntimeException('The attachment could not be stored.');
        }
        @chmod($storedPath, 0640);
        $pdo->prepare(
            "INSERT INTO file_metadata
                (file_reference, original_name, mime_type, size_bytes, owner_user_id, visibility)
             VALUES (?,?,?,?,?,'PRIVATE')"
        )->execute([$fileReference, $fileName, $fileMime, $fileSize, $userId]);
        $pdo->prepare(
            "INSERT INTO message_attachments
                (message_id, file_reference, original_name, mime_type, size_bytes)
             VALUES (?,?,?,?,?)"
        )->execute([$messageId, $fileReference, $fileName, $fileMime, $fileSize]);
    }
    if (messaging_is_staff($U) && $conversation['office_key'] !== 'internal') {
        messaging_add_participant((int)$conversationId, $userId);
    }
    $reopened = $conversation['status'] === 'RESOLVED';
    $pdo->prepare(
        "UPDATE conversations
            SET updated_at=NOW(), last_message_at=NOW(),
                status=IF(status='RESOLVED','OPEN',status)
          WHERE conversation_id=?"
    )->execute([(int)$conversationId]);
    $conversation['status'] = $conversation['status'] === 'RESOLVED' ? 'OPEN' : $conversation['status'];
    $conversation['assigned_to_user_id'] = $conversation['assigned_to_user_id'] ?? null;
    if ($reopened) {
        messaging_record_event((int)$conversationId, 'CONVERSATION_REOPENED', 'Reopened by a new message');
    }
    messaging_record_event((int)$conversationId, 'MESSAGE_SENT', $hasAttachment ? 'Attachment included' : null);
    messaging_notify_recipients(
        $conversation,
        $userId,
        (string)$U['role_name'],
        $messageId,
        $senderName,
        $body,
        $hasAttachment,
        $reopened
    );
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($storedPath && is_file($storedPath) && !unlink($storedPath)) {
        error_log('chat/messages send: failed to remove an uncommitted attachment');
    }
    if ($clientRequestId !== '' && $exception instanceof PDOException && $exception->getCode() === '23000') {
        $existingMessage = $pdo->prepare(
            'SELECT message.message_id,message.sent_at,message.conversation_id,message.message_body,
                    EXISTS(SELECT 1 FROM message_attachments attachment WHERE attachment.message_id=message.message_id) AS has_attachment
               FROM messages message WHERE message.sender_user_id=? AND message.client_request_id=? LIMIT 1'
        );
        $existingMessage->execute([$userId, $clientRequestId]);
        $existing = $existingMessage->fetch();
        if ($existing) {
            if ((int)$existing['conversation_id'] !== (int)$conversationId
                || (string)$existing['message_body'] !== $body
                || (bool)$existing['has_attachment'] !== $hasAttachment) {
                json_response(['ok'=>false,'error'=>'This request identifier was already used for a different message.'],409);
            }
            json_response(['ok'=>true,'message_id'=>(int)$existing['message_id'],'sent_at'=>$existing['sent_at'],'status'=>'sent','duplicate'=>true]);
        }
    }
    error_log('chat/messages send: ' . $exception->getMessage());
    json_response(['ok' => false, 'error' => 'Your message could not be sent. Please try again.'], 500);
}

json_response(['ok' => true, 'message_id' => $messageId, 'sent_at' => date('Y-m-d H:i:s'), 'status' => 'sent']);
