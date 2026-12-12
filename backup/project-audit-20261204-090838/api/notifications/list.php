<?php
/** GET /api/notifications/list.php — own notifications. POST manages their read state. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$U = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = request_input();
    require_csrf($in['csrf_token'] ?? null);
    $action = is_string($in['action'] ?? null) ? $in['action'] : '';
    if (!in_array($action, ['', 'mark_read', 'mark_all', 'delete'], true)) {
        json_response(['ok' => false, 'error' => 'Choose a valid notification action.'], 422);
    }
    $notificationId = null;
    if ($action === 'delete' || $action === 'mark_read' || array_key_exists('notification_id', $in)) {
        $notificationId = filter_var($in['notification_id'] ?? null, FILTER_VALIDATE_INT);
        if ($notificationId === false || $notificationId < 1) {
            json_response(['ok' => false, 'error' => 'Provide a valid notification ID.'], 422);
        }
    }

    try {
        $pdo->beginTransaction();
        if ($action === 'delete') {
            $stmt = $pdo->prepare(
                "DELETE FROM notifications
                  WHERE notification_id = ? AND recipient_user_id = ? AND recipient_role = ?"
            );
            $stmt->execute([$notificationId, $U['user_id'], $U['role_name']]);
            if ($stmt->rowCount() !== 1) {
                $pdo->rollBack();
                json_response(['ok' => false, 'error' => 'That notification was not found.'], 404);
            }
            audit('NOTIFICATION_DELETED', 'notification', $notificationId);
        } elseif ($action === 'mark_all' || (!$action && $notificationId === null)) {
            $stmt = $pdo->prepare("UPDATE notifications SET read_at = NOW()
                                    WHERE recipient_user_id = ? AND recipient_role = ? AND read_at IS NULL");
            $stmt->execute([$U['user_id'], $U['role_name']]);
            if ($stmt->rowCount() > 0) {
                audit('NOTIFICATIONS_MARKED_READ', 'notification', null, null, (string)$stmt->rowCount());
            }
        } else {
            $stmt = $pdo->prepare("UPDATE notifications SET read_at = NOW()
                                    WHERE notification_id = ? AND recipient_user_id = ?
                                      AND recipient_role = ? AND read_at IS NULL");
            $stmt->execute([$notificationId, $U['user_id'], $U['role_name']]);
            if ($stmt->rowCount() === 1) {
                audit('NOTIFICATION_MARKED_READ', 'notification', $notificationId);
            } else {
                $exists = $pdo->prepare(
                    "SELECT 1 FROM notifications
                      WHERE notification_id = ? AND recipient_user_id = ? AND recipient_role = ?"
                );
                $exists->execute([$notificationId, $U['user_id'], $U['role_name']]);
                if (!$exists->fetchColumn()) {
                    $pdo->rollBack();
                    json_response(['ok' => false, 'error' => 'That notification was not found.'], 404);
                }
            }
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('notifications/list POST: ' . $ex->getMessage());
        json_response(['ok' => false, 'error' => 'The notification action could not be completed.'], 500);
    }
    json_response([
        'ok' => true,
        'message' => $action === 'delete' ? 'Notification deleted.' : 'Notification updated.',
        'unread' => unread_notification_count((int)$U['user_id'], (string)$U['role_name']),
    ]);
}

require_method('GET');
$unread = unread_notification_count((int)$U['user_id'], (string)$U['role_name']);
if (($_GET['count'] ?? '') === '1') {
    json_response(['ok' => true, 'unread' => $unread]);
}
$limit = filter_var($_GET['limit'] ?? 50, FILTER_VALIDATE_INT);
if ($limit === false || $limit < 1) {
    json_response(['ok' => false, 'error' => 'Provide a valid notification limit.'], 422);
}
$limit = min($limit, 50);
$stmt = $pdo->prepare(
    "SELECT notification.notification_id, notification.type, notification.title,
            notification.message, notification.link, notification.priority,
            notification.read_at, notification.created_at, notification.sender_user_id,
            notification.conversation_id, notification.message_id,
            message.sender_name_snapshot AS sender_name
       FROM notifications notification
       LEFT JOIN messages message ON message.message_id=notification.message_id
      WHERE notification.recipient_user_id = ? AND notification.recipient_role = ?
      ORDER BY created_at DESC, notification_id DESC LIMIT $limit"
);
$stmt->execute([$U['user_id'], $U['role_name']]);
$notifications = $stmt->fetchAll();
foreach ($notifications as &$notification) {
    $notification['tone'] = notification_tone((string)$notification['type']);
}
unset($notification);
json_response(['ok' => true, 'notifications' => $notifications,
               'unread' => $unread,
               'pending_routes' => pending_action_routes((int)$U['user_id'], (string)$U['role_name']),
               'unread_routes' => unread_notification_routes(
                   (int)$U['user_id'],
                   (string)$U['role_name']
               ),
               'announcement_unread' => ($U['role_name'] === 'student')
                   && student_has_unread_announcements((int)($U['student_id'] ?? 0))]);
