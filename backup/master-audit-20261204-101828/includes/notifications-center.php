<?php
if (!isset($U) || !is_array($U)) {
    http_response_code(403);
    exit('Forbidden');
}

$PAGE_TITLE = 'Notifications';
$pageSize = 20;
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$page = $page === false || $page < 1 ? 1 : $page;
$view = is_string($_GET['view'] ?? null) ? $_GET['view'] : 'all';
$category = is_string($_GET['category'] ?? null) ? $_GET['category'] : 'all';
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$date = is_string($_GET['date'] ?? null) ? $_GET['date'] : '';
$views = ['all', 'unread', 'read', 'important', 'critical', 'success', 'pending', 'information'];
$categories = ['all', 'reports', 'claims', 'security', 'handover', 'announcements', 'accounts', 'messages', 'office', 'system'];
$priorities = ['all', 'HIGH', 'MEDIUM', 'LOW'];
$priority = is_string($_GET['priority'] ?? null) ? strtoupper($_GET['priority']) : 'all';
if (!in_array($view, $views, true)) $view = 'all';
if (!in_array($category, $categories, true)) $category = 'all';
if (!in_array($priority, $priorities, true)) $priority = 'all';
if (mb_strlen($search) > 100) $search = mb_substr($search, 0, 100);
if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = '';

$conditions = ['recipient_user_id = ?', 'recipient_role = ?'];
$params = [(int)$U['user_id'], (string)$U['role_name']];
if ($view === 'unread') {
    $conditions[] = 'read_at IS NULL';
} elseif ($view === 'read') {
    $conditions[] = 'read_at IS NOT NULL';
} elseif ($view === 'important' || $view === 'critical') {
    $conditions[] = "priority = 'HIGH'";
} elseif ($view === 'success') {
    $conditions[] = "(type REGEXP 'VERIFIED|APPROVED|RELEASED|PUBLISHED|SUFFICIENT|HANDOVER_COMPLETED|REPORT_SUBMITTED|ACCOUNT_REGISTERED|REACTIVATED|PROFILE_UPDATED|PASSWORD_CHANGED'
                      AND type NOT IN ('FOUND_ITEM_AVAILABLE','MATCH_CONFIRMED','POSSIBLE_MATCH'))";
} elseif ($view === 'pending') {
    $conditions[] = "priority = 'MEDIUM'";
} elseif ($view === 'information') {
    $conditions[] = "type REGEXP 'ANNOUNCEMENT|REPORT_UNDER_REVIEW|CREATED|UPDATED|MATCH|ROLE_CHANGED'";
}
if ($priority !== 'all') {
    $conditions[] = 'priority = ?';
    $params[] = $priority;
}
if ($category === 'reports') {
    $conditions[] = "(type LIKE '%REPORT%' OR type LIKE 'FOUND_%')";
} elseif ($category === 'claims') {
    $conditions[] = "(type LIKE '%CLAIM%' OR type LIKE 'OWNERSHIP_%')";
} elseif ($category === 'security') {
    $conditions[] = "(type LIKE 'IDENTITY_%' OR type LIKE 'ITEM_%')";
} elseif ($category === 'handover') {
    $conditions[] = "(type LIKE '%HANDOVER%' OR type LIKE '%RELEASE%')";
} elseif ($category === 'announcements') {
    $conditions[] = "type = 'ANNOUNCEMENT'";
} elseif ($category === 'accounts') {
    $conditions[] = "(type LIKE '%USER%' OR type LIKE '%ACCOUNT%' OR type LIKE '%EMAIL%' OR type LIKE '%STUDENT%')";
} elseif ($category === 'messages') {
    $conditions[] = "(type = 'MESSAGE_RECEIVED' OR (type = 'CONVERSATION_REOPENED' AND message_id IS NOT NULL))";
} elseif ($category === 'office') {
    $conditions[] = "(type LIKE 'CONVERSATION_%' OR (type = 'MESSAGE_RECEIVED' AND EXISTS (
                       SELECT 1 FROM conversations notification_conversation
                        WHERE notification_conversation.conversation_id=notifications.conversation_id
                          AND notification_conversation.conversation_type<>'STUDENT')))";
} elseif ($category === 'system') {
    $conditions[] = "(type LIKE '%SYSTEM%' OR type LIKE '%SETTING%' OR type LIKE '%CONFIG%')";
}
if ($search !== '') {
    $conditions[] = '(title LIKE ? OR message LIKE ?)';
    $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
    $params[] = '%' . $escapedSearch . '%';
    $params[] = '%' . $escapedSearch . '%';
}
if ($date !== '' && checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)substr($date, 0, 4))) {
    $conditions[] = 'DATE(created_at) = ?';
    $params[] = $date;
} else {
    $date = '';
}
$where = implode(' AND ', $conditions);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE $where");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$pages = max(1, (int)ceil($total / $pageSize));
$page = min($page, $pages);
$offset = ($page - 1) * $pageSize;
$stmt = $pdo->prepare(
    "SELECT notifications.notification_id, notifications.type, notifications.title,
            notifications.message, notifications.link, notifications.priority,
            notifications.created_at, notifications.read_at, notifications.sender_user_id,
            notifications.conversation_id, notifications.message_id,
            message.sender_name_snapshot AS sender_name
       FROM notifications
       LEFT JOIN messages message ON message.message_id=notifications.message_id
      WHERE $where
      ORDER BY created_at DESC, notification_id DESC
      LIMIT $pageSize OFFSET $offset"
);
$stmt->execute($params);
$notes = $stmt->fetchAll();
$unread = unread_notification_count((int)$U['user_id'], (string)$U['role_name']);
$summaryStmt = $pdo->prepare(
    "SELECT COUNT(*) AS total_notifications,
            SUM(read_at IS NULL) AS unread_notifications,
            SUM(read_at IS NOT NULL) AS read_notifications,
            SUM(priority = 'HIGH') AS important_notifications
       FROM notifications
      WHERE recipient_user_id = ? AND recipient_role = ?"
);
$summaryStmt->execute([(int)$U['user_id'], (string)$U['role_name']]);
$notificationSummary = $summaryStmt->fetch();
$notificationSummary = [
    'total_notifications' => (int)($notificationSummary['total_notifications'] ?? 0),
    'unread_notifications' => (int)($notificationSummary['unread_notifications'] ?? 0),
    'read_notifications' => (int)($notificationSummary['read_notifications'] ?? 0),
    'important_notifications' => (int)($notificationSummary['important_notifications'] ?? 0),
];
$query = array_filter([
    'view' => $view !== 'all' ? $view : null,
    'category' => $category !== 'all' ? $category : null,
    'priority' => $priority !== 'all' ? $priority : null,
    'q' => $search !== '' ? $search : null,
    'date' => $date !== '' ? $date : null,
], static fn($value) => $value !== null);
$pageUrl = static function (int $number) use ($query): string {
    return '?' . http_build_query($query + ['page' => $number]);
};

require __DIR__ . '/header.php';
?>
<div class="grid grid-4 mb">
  <div class="stat"><div class="n"><?= $notificationSummary['total_notifications'] ?></div><div class="l">Total notifications</div></div>
  <div class="stat warn"><div class="n"><?= $notificationSummary['unread_notifications'] ?></div><div class="l">Unread notifications</div></div>
  <div class="stat"><div class="n"><?= $notificationSummary['read_notifications'] ?></div><div class="l">Read notifications</div></div>
  <div class="stat accent"><div class="n"><?= $notificationSummary['important_notifications'] ?></div><div class="l">Important notifications</div></div>
</div>
<section class="card notification-history">
  <div class="card-head">
    <div>
      <h2>Notifications</h2>
      <p class="muted">View important updates and activities related to your portal responsibilities. <?= $total ?> result<?= $total === 1 ? '' : 's' ?> · <?= (int)$unread ?> unread</p>
    </div>
    <?php if ($unread): ?>
      <button class="btn btn-outline btn-sm" type="button"
        data-post="<?= APP_URL ?>/api/notifications/list.php"
        data-payload='{"action":"mark_all"}'>Mark all as read</button>
    <?php endif; ?>
  </div>

  <form class="notification-filters" method="get">
    <label>Show
      <select name="view">
        <?php foreach (['all' => 'All notifications', 'unread' => 'Unread', 'read' => 'Read', 'important' => 'Important', 'success' => 'Success', 'pending' => 'Pending', 'information' => 'Information'] as $value => $label): ?>
          <option value="<?= e($value) ?>"<?= $view === $value ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Category
      <select name="category">
        <?php foreach (['all' => 'All categories', 'reports' => 'Reports', 'claims' => 'Claims', 'security' => 'Security', 'handover' => 'Handovers', 'announcements' => 'Announcements', 'accounts' => 'Accounts', 'messages' => 'Messages', 'office' => 'Office updates', 'system' => 'System'] as $value => $label): ?>
          <option value="<?= e($value) ?>"<?= $category === $value ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Priority
      <select name="priority">
        <?php foreach (['all' => 'All priorities', 'HIGH' => 'High', 'MEDIUM' => 'Medium', 'LOW' => 'Low'] as $value => $label): ?>
          <option value="<?= e($value) ?>"<?= $priority === $value ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Search
      <input type="search" name="q" maxlength="100" value="<?= e($search) ?>" placeholder="Title or message">
    </label>
    <label>Date
      <input type="date" name="date" value="<?= e($date) ?>">
    </label>
    <button class="btn btn-primary btn-sm" type="submit">Apply filters</button>
  </form>

  <?php if (!$notes): ?>
    <div class="notification-empty">
      <h3><?= $total === 0 && $view === 'all' && $category === 'all' && $priority === 'all' && $search === '' && $date === '' ? "You're All Caught Up!" : 'No notifications match these filters.' ?></h3>
      <p class="muted"><?= $total === 0 && $view === 'all' && $category === 'all' && $priority === 'all' && $search === '' && $date === '' ? 'You currently have no notifications.' : 'Try changing or clearing your filters.' ?></p>
    </div>
  <?php else: foreach ($notes as $notification): ?>
    <?php
      $notificationLink = (string)($notification['link'] ?? '');
      $hasInternalLink = $notificationLink !== ''
        && str_starts_with($notificationLink, APP_URL . '/')
        && !str_starts_with($notificationLink, '//');
      $senderName = (string)($notification['sender_name'] ?? '');
      if ($senderName === '' && str_starts_with((string)$notification['title'], 'New message from ')) {
          $senderName = substr((string)$notification['title'], strlen('New message from '));
      }
      $hasMessageAvatar = in_array($notification['type'], ['MESSAGE_RECEIVED', 'CONVERSATION_REOPENED'], true)
        && (int)($notification['sender_user_id'] ?? 0) > 0
        && (int)($notification['conversation_id'] ?? 0) > 0
        && (int)($notification['message_id'] ?? 0) > 0;
      $messageAvatarUrl = $hasMessageAvatar
        ? portal_context_url(
            APP_URL . '/api/files/message-avatar.php?user_id=' . (int)$notification['sender_user_id']
                . '&conversation_id=' . (int)$notification['conversation_id'],
            app_portal_context()
          )
        : '';
    ?>
    <article class="notification-item notification-history-item notification-<?= e(notification_tone($notification['type'])) ?><?= $notification['read_at'] ? ' read' : ' unread' ?>">
      <?php if ($hasMessageAvatar): ?>
        <span class="notification-avatar notification-history-avatar">
          <span aria-hidden="true"><?= e(initials_from_name($senderName)) ?></span>
          <img src="<?= e($messageAvatarUrl) ?>" alt="Profile picture of <?= e($senderName) ?>">
        </span>
      <?php endif; ?>
      <div class="notification-copy">
        <div class="notification-title">
          <strong><?= e($notification['title']) ?></strong>
          <span class="notification-priority"><?= e(strtolower($notification['priority'])) ?> priority</span>
          <?php if ($notification['type'] === 'ANNOUNCEMENT'): ?><span class="badge badge-info">ANNOUNCEMENT</span><?php endif; ?>
          <?php if (!$notification['read_at']): ?><span class="pill">Unread</span><?php endif; ?>
        </div>
        <p><?= e($notification['message']) ?></p>
        <span class="notification-meta"><?= e(human_date($notification['created_at'])) ?> · <?= e(str_replace('_', ' ', strtolower($notification['type']))) ?></span>
      </div>
      <div class="notification-actions">
        <?php if ($hasInternalLink): ?>
          <a class="btn btn-outline btn-sm notification-open" href="<?= e(portal_context_url($notificationLink, app_portal_context())) ?>"
             data-notification-id="<?= (int)$notification['notification_id'] ?>">Open</a>
        <?php endif; ?>
        <?php if (!$notification['read_at']): ?>
          <button class="btn btn-outline btn-sm" type="button" aria-label="Mark notification as read"
            data-post="<?= APP_URL ?>/api/notifications/list.php"
            data-payload='<?= e(json_encode(["notification_id" => (int)$notification['notification_id']])) ?>'>Mark read</button>
        <?php endif; ?>
        <button class="btn btn-outline btn-sm" type="button" aria-label="Delete notification"
          data-post="<?= APP_URL ?>/api/notifications/list.php"
          data-confirm="Delete this notification? This will not delete the related report, claim, or handover."
          data-payload='<?= e(json_encode(["action" => "delete", "notification_id" => (int)$notification['notification_id']])) ?>'>Delete</button>
      </div>
    </article>
  <?php endforeach; endif; ?>

  <?php if ($pages > 1): ?>
    <nav class="notification-pagination" aria-label="Notification pages">
      <?php if ($page > 1): ?><a class="btn btn-outline btn-sm" href="<?= e($pageUrl($page - 1)) ?>">Previous</a><?php endif; ?>
      <span>Page <?= (int)$page ?> of <?= (int)$pages ?></span>
      <?php if ($page < $pages): ?><a class="btn btn-outline btn-sm" href="<?= e($pageUrl($page + 1)) ?>">Next</a><?php endif; ?>
    </nav>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/footer.php'; ?>
