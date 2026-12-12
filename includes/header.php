<?php
if (!defined('SMART_CAMPUS')) { http_response_code(403); exit('Forbidden'); }
$U          = current_user();
$PAGE_TITLE = $PAGE_TITLE ?? 'Dashboard';
$portalContext = app_portal_context();
require_once __DIR__ . '/messaging.php';
$here       = basename($_SERVER['SCRIPT_NAME']);
$area = match ($U['role_name']) {
  'admin' => 'admin',
  'staff' => 'staff',
  'security' => 'security',
  default => 'student',
};
$accountName = display_name($U);
$accountRoleLabel = role_display_label((string)$U['role_name']);
$portalDisplayLabel = portal_display_label((string)$U['role_name']);
$accountDetails = $accountRoleLabel
  . (!empty($U['student_number']) ? ' · ' . $U['student_number'] : '');
$studentIdVerified = $U['role_name'] === 'student'
  && ($U['student_id_verification_status'] ?? '') === 'VERIFIED';
$accountAvatarUrl = portal_context_url(APP_URL . '/api/files/account-avatar.php', $portalContext);
$accountHasPicture = !empty($U['profile_picture']);
$accountProfileUrl = $area === 'student' ? APP_URL . '/student/profile.php' : APP_URL . '/account.php';
$userPreferences = user_preferences((int)$U['user_id']);
$effectiveTheme = $userPreferences['theme'] === 'system'
  ? setting('default_theme', 'light')
  : $userPreferences['theme'];
$bodyPreferences = 'theme-' . $effectiveTheme
  . ' density-' . $userPreferences['layout_density']
  . ' font-' . $userPreferences['font_size']
  . ((int)$userPreferences['reduced_motion'] === 1 ? ' reduced-motion' : '');
$settingsRoute = $area === 'staff'
  ? APP_URL . '/office-a/settings.php'
  : ($area === 'security'
      ? APP_URL . '/staff/settings.php'
      : APP_URL . '/' . $area . '/settings.php');

$navs = [
  'student' => [
    ['report-item.php', 'Report an Item'],
    ['browse.php',      'Find an Item'],
    ['my-reports.php',   'My Reports'],
    ['my-claims.php?view=claims', 'My Claims'],
    ['my-claims.php?view=tracking', 'Return Tracking'],
    ['identifications.php', 'My Identification'],
    ['dashboard.php',    'Dashboard'],
    ['chat.php',         'Messages'],
    ['announcements.php', 'Announcements'],
    ['settings.php',     'Settings'],
    ['../help.php',      'Help and guidelines'],
    ['notifications.php','Notifications'],
    ['profile.php',      'My profile'],
  ],
  'staff' => [
    ['dashboard.php', 'Dashboard'],
    ['student-id-status.php', 'Student ID status'],
    ['lost-reports.php', 'Lost reports'],
    ['found-items.php', 'Found items'],
    ['matches.php', 'Match review'],
    ['custody.php', 'Custody records'],
    ['release.php', 'Handover and release'],
    ['reports.php', 'Report management'],
    ['messages.php', 'Office inbox'],
    ['claims.php', 'Claims'],
    ['../administrative-oversight-request.php', 'Administrative Oversight Request'],
    ['notifications.php','Notifications'],
    ['settings.php', 'Settings'],
    ['../help.php', 'Help and guidelines'],
  ],
  'security' => [
    ['dashboard.php',     'Dashboard'],
    ['student-id-verification.php', 'Student ID Verification'],
    ['identifications.php', 'Personnel Identification'],
    ['found-items.php',   'Found item reports'],
    ['messages.php',      'Office inbox'],
    ['notifications.php', 'Notifications'],
    ['settings.php',      'Settings'],
    ['../help.php',       'Help and guidelines'],
    ['profile.php',       'Account security'],
    ['handover-history.php', 'Transfer history'],
    ['reports.php',      'Reports & statistics'],
    ['activity.php',     'Activity log'],
    ['../administrative-oversight-request.php', 'Administrative Oversight Request'],
  ],
  'admin' => [
    ['dashboard.php',  'Dashboard'],
    ['identification-documents.php', 'ID & Document Verification'],
    ['messages.php', 'Admin support'],
    ['notifications.php', 'Notifications'],
    ['../help.php',    'Help and guidelines'],
    ['reports.php',    'Report management'],
    ['claims-monitor.php', 'Claims monitoring'],
    ['next-stage-approval.php', 'Administrative Oversight'],
    ['users.php',      'User management'],
    ['announcements.php', 'Announcements'],
    ['categories.php', 'Category management'],
    ['locations.php',  'Location management'],
    ['analytics.php',  'Reports & analytics'],
    ['audit-logs.php', 'Audit logs'],
    ['settings.php',   'Settings'],
  ],
];
$notificationReadPages = [
  'student' => ['browse.php', 'my-reports.php', 'my-claims.php'],
  'staff' => ['lost-reports.php', 'found-items.php', 'matches.php', 'custody.php', 'claims.php', 'administrative-oversight-request.php'],
  'security' => ['verify-identity.php', 'release.php', 'administrative-oversight-request.php'],
  'admin' => ['reports.php', 'users.php', 'claims.php', 'next-stage-approval.php'],
];
$currentPath = parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
$adminOversightTablesAvailable = false;
if ($area === 'admin') {
  try {
    $oversightTables = $pdo->prepare(
      "SELECT COUNT(*) FROM information_schema.tables
        WHERE table_schema=DATABASE()
          AND table_name IN ('administrative_cases','administrative_case_actions')"
    );
    $oversightTables->execute();
    $adminOversightTablesAvailable = (int)$oversightTables->fetchColumn() === 2;
  } catch (Throwable $exception) {
    error_log('Header could not inspect Administrative Oversight tables: ' . $exception->getMessage());
    $adminOversightTablesAvailable = false;
  }
}
foreach ($navs[$area] as [$file, $label]) {
  $navFile = basename(parse_url($file, PHP_URL_PATH) ?: $file);
  if (!in_array($navFile, $notificationReadPages[$area] ?? [], true)) continue;
  $route = str_starts_with($file, '../')
    ? APP_URL . '/' . substr($file, 3)
    : APP_URL . '/' . ($area === 'staff' ? 'office-a' : ($area === 'security' ? 'staff' : $area)) . '/' . $file;
  if (parse_url($route, PHP_URL_PATH) !== $currentPath) continue;
  if ($navFile === 'administrative-oversight-request.php' && in_array($area, ['staff','security'], true)) {
    $markCaseUpdatesRead = $pdo->prepare(
      "UPDATE notifications SET read_at=NOW()
        WHERE recipient_user_id=? AND recipient_role=? AND read_at IS NULL
          AND type IN ('ADMIN_CASE_CREATED','ADMIN_CASE_ASSIGNED','ADMIN_CASE_UPDATED')
          AND link COLLATE utf8mb4_unicode_ci LIKE
              CONCAT(CONVERT(? USING utf8mb4), _utf8mb4'%')
              COLLATE utf8mb4_unicode_ci"
    );
    $markCaseUpdatesRead->execute([
      (int)$U['user_id'], (string)$U['role_name'], $route
    ]);
    if ($markCaseUpdatesRead->rowCount() > 0) {
      audit('NOTIFICATIONS_MARKED_READ', 'notification', null, null,
        'route=administrative-oversight-request;count=' . $markCaseUpdatesRead->rowCount());
    }
    break;
  }
  if ($area === 'admin' && $navFile === 'next-stage-approval.php') {
    $oversightCaseId = filter_var($_GET['case'] ?? null, FILTER_VALIDATE_INT);
    if ($adminOversightTablesAvailable && $oversightCaseId && $oversightCaseId > 0) {
      $markRouteRead = $pdo->prepare(
        "UPDATE notifications n
           JOIN administrative_cases ac
             ON ac.case_id=CAST(SUBSTRING_INDEX(n.link,'case=',-1) AS UNSIGNED)
            SET n.read_at=NOW()
          WHERE n.recipient_user_id=? AND n.recipient_role='admin' AND n.read_at IS NULL
            AND n.type IN ('ADMIN_CASE_CREATED','ADMIN_CASE_ASSIGNED','ADMIN_CASE_UPDATED')
            AND n.link=CONCAT(?,'?case=',?)
            AND ac.status NOT IN ('APPROVED','REJECTED','CLOSED')"
      );
      $markRouteRead->execute([(int)$U['user_id'], $route, (int)$oversightCaseId]);
      if ($markRouteRead->rowCount() > 0) {
        audit('NOTIFICATIONS_MARKED_READ', 'notification', null, null,
          'route=administrative-oversight;case=' . (int)$oversightCaseId
          . ';count=' . $markRouteRead->rowCount());
      }
    }
    break;
  }
  $markRouteRead = $pdo->prepare(
    "UPDATE notifications SET read_at=NOW()
      WHERE recipient_user_id=? AND recipient_role=? AND read_at IS NULL
        AND (
          link=?
          OR link=?
          OR link=?
          OR link=?
        )"
  );
  $markRouteRead->execute([
    (int)$U['user_id'],
    (string)$U['role_name'],
    $route,
    $route . '?portal=' . rawurlencode($portalContext),
    $route . '&portal=' . rawurlencode($portalContext),
    $route . '#'
  ]);
  if ($markRouteRead->rowCount() > 0) {
    audit('NOTIFICATIONS_MARKED_READ', 'notification', null, null,
      'route=' . basename($route) . ';count=' . $markRouteRead->rowCount());
  }
  break;
}
$unread = unread_notification_count((int)$U['user_id'], (string)$U['role_name']);
$unreadMessages = messaging_unread_count($U);
$unreadNotificationRoutes = unread_notification_routes((int)$U['user_id'], (string)$U['role_name']);
$pendingActionRoutes = pending_action_routes((int)$U['user_id'], (string)$U['role_name']);
$adminOversightHasNewCases = false;
if ($area === 'admin' && $adminOversightTablesAvailable) {
  $oversightUnread = $pdo->prepare(
    "SELECT 1
       FROM notifications n
       JOIN administrative_cases ac
         ON ac.case_id=CAST(SUBSTRING_INDEX(n.link,'case=',-1) AS UNSIGNED)
      WHERE n.recipient_user_id=? AND n.recipient_role='admin' AND n.read_at IS NULL
        AND n.type IN ('ADMIN_CASE_CREATED','ADMIN_CASE_ASSIGNED','ADMIN_CASE_UPDATED')
        AND n.link COLLATE utf8mb4_unicode_ci LIKE
            CONCAT(CONVERT(? USING utf8mb4), _utf8mb4'%')
            COLLATE utf8mb4_unicode_ci
        AND ac.status NOT IN ('APPROVED','REJECTED','CLOSED')
      LIMIT 1"
  );
  $oversightUnread->execute([(int)$U['user_id'], APP_URL . '/admin/next-stage-approval.php?case=']);
  $adminOversightHasNewCases = (bool)$oversightUnread->fetchColumn();
}
$unreadAnnouncement = $area === 'student'
  && student_has_unread_announcements((int)($U['student_id'] ?? 0));
$notificationStmt = $pdo->prepare(
  "SELECT notification.notification_id, notification.type, notification.title, notification.message,
          notification.link, notification.read_at, notification.created_at,
          notification.sender_user_id, notification.conversation_id, notification.message_id,
          message.sender_name_snapshot AS sender_name
     FROM notifications notification
     LEFT JOIN messages message ON message.message_id=notification.message_id
    WHERE notification.recipient_user_id = ? AND notification.recipient_role = ?
    ORDER BY created_at DESC, notification_id DESC
    LIMIT 5"
);
$notificationStmt->execute([$U['user_id'], $U['role_name']]);
$headerNotifications = $notificationStmt->fetchAll();
$activeNavIndex = null;
foreach ($navs[$area] as $index => [$file, $label]) {
  $navFile = basename(parse_url($file, PHP_URL_PATH) ?: $file);
  $navQuery = parse_url($file, PHP_URL_QUERY);
  $navParams = [];
  if (is_string($navQuery)) parse_str($navQuery, $navParams);
  $navView = $navParams['view'] ?? null;
  $currentView = $area === 'student' && $navFile === 'my-claims.php'
    ? (string)($_GET['view'] ?? 'claims')
    : null;
  if ($navFile === $here && ($navView === null || $navView === $currentView)) {
    $activeNavIndex = $index;
    break;
  }
}
$navIcons = [
  'dashboard.php' => 'layout-dashboard',
  'report-item.php' => 'package-plus',
  'report-lost.php' => 'search',
  'report-found.php' => 'package-plus',
  'browse.php' => 'package-search',
  'browse-lost.php' => 'search',
  'chat.php' => 'message-circle',
  'messages.php' => 'message-square',
  'announcements.php' => 'megaphone',
  'help.php' => 'circle-help',
  'my-reports.php' => 'clipboard-list',
  'my-claims.php' => 'file-check',
  'return-schedule.php' => 'calendar-days',
  'notifications.php' => 'bell',
  'profile.php' => 'user-round',
  'claims.php' => 'file-check',
  'claims-monitor.php' => 'file-check',
  'verify-identity.php' => 'scan-face',
  'student-id-verification.php' => 'badge-check',
  'student-id-status.php' => 'badge-check',
  'release.php' => 'package-check',
  'handover-history.php' => 'history',
  'lost-reports.php' => 'file-search',
  'found-items.php' => 'package-search',
  'matches.php' => 'search',
  'custody.php' => 'warehouse',
  'reports.php' => 'bar-chart-3',
  'activity.php' => 'activity',
  'next-stage-approval.php' => 'shield-check',
  'administrative-oversight-request.php' => 'shield-check',
  'users.php' => 'users',
  'categories.php' => 'tags',
  'locations.php' => 'map-pin',
  'analytics.php' => 'chart-no-axes-combined',
  'audit-logs.php' => 'history',
  'settings.php' => 'settings',
];
?>
<!doctype html>
<html lang="en" data-theme-account="1" data-theme-user-id="<?= (int)$U['user_id'] ?>" data-theme-preference="<?= e((string)$userPreferences['theme']) ?>" data-theme-default="<?= e(setting('default_theme', 'light')) ?>" data-theme="<?= e($effectiveTheme) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($PAGE_TITLE) ?> · <?= APP_NAME ?></title>
<script src="<?= APP_URL ?>/assets/js/theme-init.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme-init.js') ?>"></script>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= filemtime(APP_ROOT . '/assets/css/style.css') ?>">
<script>
window.APP_URL = <?= json_encode(APP_URL) ?>;
window.CSRF = <?= json_encode(csrf_token()) ?>;
window.PORTAL_CONTEXT = <?= json_encode($portalContext) ?>;
</script>
<script src="<?= APP_URL ?>/assets/js/portal-context.js?v=<?= filemtime(APP_ROOT . '/assets/js/portal-context.js') ?>"></script>
</head>
<body class="app <?= e($area) ?>-portal <?= e($bodyPreferences) ?>">
<a class="skip-link" href="#main">Skip to content</a>

<header class="topbar">
  <a class="brand" href="<?= dashboard_url($U['role_name']) ?>">
    <span class="brand-mark" aria-hidden="true"><img src="<?= APP_URL ?>/image/ChatGPT%20Image%20Sep%2019,%202026,%2006_36_21%20PM.png" alt=""></span>
    <span class="brand-text" aria-label="North Eastern Mindanao State University, Cantilan Campus">
      <span class="brand-long">North Eastern Mindanao State University</span>
      <span class="brand-short">NEMSU Cantilan</span>
      <small><?= e($portalDisplayLabel) ?> · Smart Campus</small>
    </span>
  </a>
  <div class="topbar-right">
    <?php $themeEndpoint = portal_context_url(APP_URL . '/api/user-settings.php', $portalContext); require __DIR__ . '/theme-toggle.php'; ?>
    <button class="icon-btn nav-toggle" id="navToggle" type="button" aria-label="Open navigation" aria-expanded="false" aria-controls="sidebar">
      <span class="nav-toggle-lines" aria-hidden="true">
        <span></span><span></span><span></span>
      </span>
    </button>
    <details class="notification-menu">
      <summary class="bell" aria-label="Notifications, <?= (int)$unread ?> unread">
        <span class="bell-icon" aria-hidden="true">
          <?= smart_campus_icon('bell') ?>
          <span class="notification-dot" data-unread-badge<?= $unread ? '' : ' hidden' ?>></span>
        </span>
      </summary>
      <section class="notification-dropdown" aria-label="Recent notifications">
        <p class="notification-load-error" id="notificationLoadError" role="alert" hidden>
          Unable to refresh notifications. The list or unread count may be outdated.
        </p>
        <p class="notification-load-error" id="messageUnreadLoadError" role="alert" hidden>
          Unable to refresh the Messages unread count.
        </p>
        <div class="notification-dropdown-head">
          <strong>Notifications</strong>
          <span><span data-unread-count><?= (int)$unread ?></span> unread</span>
        </div>
        <div class="notification-items" data-notification-items aria-live="polite">
        <?php if (!$headerNotifications): ?>
          <div class="notification-empty"><strong>You're All Caught Up!</strong><p>You currently have no notifications.</p></div>
        <?php else: foreach ($headerNotifications as $notification): ?>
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
          ?>
          <article class="notification-item notification-<?= e(notification_tone($notification['type'])) ?><?= $notification['read_at'] ? ' read' : ' unread' ?>"
            data-notification-item="<?= (int)$notification['notification_id'] ?>">
            <?php if ($hasInternalLink): ?>
              <a class="notification-open" href="<?= e(portal_context_url($notificationLink, $portalContext)) ?>"
                 data-notification-id="<?= (int)$notification['notification_id'] ?>">
            <?php else: ?><div class="notification-copy"><?php endif; ?>
              <?php if ($hasMessageAvatar): ?>
                <span class="notification-avatar">
                  <span aria-hidden="true"><?= e(initials_from_name($senderName)) ?></span>
                  <img src="<?= e(APP_URL . '/api/files/message-avatar.php?user_id=' . (int)$notification['sender_user_id']
                    . '&conversation_id=' . (int)$notification['conversation_id'] . '&portal=' . rawurlencode($portalContext)) ?>"
                    alt="Profile picture of <?= e($senderName) ?>">
                </span>
              <?php endif; ?>
              <span class="notification-copy-content">
                <strong><?= e($notification['title']) ?></strong>
                <?php if ($notification['type'] === 'ANNOUNCEMENT'): ?><span class="badge badge-info">ANNOUNCEMENT</span><?php endif; ?>
                <p><?= e($notification['message']) ?></p>
                <span class="notification-meta"><?= e(human_date($notification['created_at'])) ?>
                · <?= e(strtolower(notification_priority($notification['type']))) ?> priority</span>
              </span>
            <?php if ($hasInternalLink): ?></a><?php else: ?></div><?php endif; ?>
          </article>
        <?php endforeach; endif; ?>
        </div>
        <button class="notification-mark-all btn btn-outline btn-sm" type="button"
          data-notification-mark-all data-post="<?= APP_URL ?>/api/notifications/list.php"
          data-payload='{"action":"mark_all"}'<?= $unread ? '' : ' hidden' ?>>Mark all as read</button>
        <?php $notificationsUrl = $area === 'staff'
          ? APP_URL . '/office-a/notifications.php'
          : ($area === 'security'
            ? APP_URL . '/staff/notifications.php'
            : APP_URL . '/' . $area . '/notifications.php'); ?>
        <a class="notification-view-all" href="<?= e(portal_context_url($notificationsUrl, $portalContext)) ?>">View all notifications</a>
      </section>
    </details>
    <div class="account-menu" id="accountMenu">
      <button class="account-trigger" id="accountMenuTrigger" type="button"
        aria-label="Open account menu for <?= e($accountName) ?>"
        aria-haspopup="true" aria-expanded="false" aria-controls="accountDropdown">
        <span class="account-avatar" aria-hidden="true">
          <span><?= e(user_initials($U)) ?></span>
          <?php if ($accountHasPicture): ?>
            <img data-account-avatar src="<?= e($accountAvatarUrl) ?>" alt="Profile picture of <?= e($accountName) ?>">
          <?php endif; ?>
        </span>
      </button>
      <section class="account-dropdown" id="accountDropdown" aria-label="Account menu" hidden>
        <div class="account-dropdown-profile">
          <span class="account-avatar account-avatar-large" aria-hidden="true">
            <span><?= e(user_initials($U)) ?></span>
            <?php if ($accountHasPicture): ?>
              <img data-account-avatar src="<?= e($accountAvatarUrl) ?>" alt="">
            <?php endif; ?>
          </span>
          <div class="account-dropdown-identity">
            <strong class="student-verified-name">
              <?= e($accountName) ?>
              <?php if ($studentIdVerified): ?>
                <span class="student-verification-check" title="Verified Student" aria-label="Verified Student">✓</span>
              <?php endif; ?>
            </strong>
            <span><?= e($accountDetails) ?></span>
          </div>
        </div>
        <nav class="account-dropdown-links" aria-label="Account actions">
          <a href="<?= e(portal_context_url($accountProfileUrl, $portalContext)) ?>">My Profile</a>
          <a href="<?= e(portal_context_url($settingsRoute, $portalContext)) ?>">Settings</a>
          <a href="<?= e(APP_URL) ?>/login.php" data-no-portal-context>Switch workspace</a>
          <?php if ($area !== 'student'): ?>
            <a href="<?= e(portal_context_url(APP_URL . '/account.php#account-settings', $portalContext)) ?>">Account Settings</a>
            <a href="<?= e(portal_context_url(APP_URL . '/account.php#profile-picture', $portalContext)) ?>">Change Profile Picture</a>
          <?php endif; ?>
        </nav>
        <form method="post" action="<?= e(portal_context_url(APP_URL . '/logout.php', $portalContext)) ?>">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <button class="account-signout" type="submit">Sign out</button>
        </form>
      </section>
    </div>
    <div class="who">
      <strong class="student-verified-name">
        <?= e($accountName) ?>
        <?php if ($studentIdVerified): ?>
          <span class="student-verification-check" title="Verified Student" aria-label="Verified Student">✓</span>
        <?php endif; ?>
      </strong>
      <span><?= e($accountDetails) ?></span>
    </div>
  </div>
</header>

<div class="shell">
  <nav class="sidebar <?= e($area) ?>-sidebar" id="sidebar" aria-label="Main navigation">
    <ul>
      <?php foreach ($navs[$area] as $index => [$file, $label]): ?>
        <?php $navUrl = str_starts_with($file, '../')
          ? APP_URL . '/' . substr($file, 3)
          : APP_URL . '/' . ($area === 'staff' ? 'office-a' : ($area === 'security' ? 'staff' : $area)) . '/' . $file; ?>
        <?php $navUrl = portal_context_url($navUrl, $portalContext); ?>
        <?php
          $navPath = parse_url($navUrl, PHP_URL_PATH) ?: '';
          $navFile = basename(parse_url($file, PHP_URL_PATH) ?: $file);
          $navParams = [];
          parse_str((string)(parse_url($file, PHP_URL_QUERY) ?: ''), $navParams);
          $navView = $navParams['view'] ?? '';
          $navClass = $navView !== '' ? ' nav-item-' . preg_replace('/[^a-z0-9_-]/', '-', $navView) : '';
          $isMessageNav = in_array($navFile, ['chat.php', 'messages.php'], true);
          $isNotificationNav = $navFile === 'notifications.php';
          $isStudentAnnouncementNav = $area === 'student' && $navFile === 'announcements.php';
          $isAdminOversightNav = $area === 'admin' && $navFile === 'next-stage-approval.php';
          $dotActive = $isAdminOversightNav
            ? $adminOversightHasNewCases
            : ($isMessageNav
            ? $unreadMessages > 0
            : ($isNotificationNav
              ? $unread > 0
              : ($isStudentAnnouncementNav
                ? ($unreadAnnouncement
                    || in_array($navPath, $unreadNotificationRoutes, true)
                    || in_array($navPath, $pendingActionRoutes, true))
                : (in_array($navPath, $unreadNotificationRoutes, true)
                    || in_array($navPath, $pendingActionRoutes, true)))));
        ?>
        <li class="sidebar-nav-item<?= e($navClass) ?>">
          <a class="nav-link<?= $navView !== '' ? ' nav-link-' . preg_replace('/[^a-z0-9_-]/', '-', $navView) : '' ?><?= $index === $activeNavIndex ? ' active' : '' ?>" href="<?= e($navUrl) ?>"
            aria-label="<?= e($label . ($dotActive ? ', new activity' : '')) ?>"
            <?= $index === $activeNavIndex ? 'aria-current="page"' : '' ?>>
            <span class="nav-feature-icon" aria-hidden="true">
              <?= smart_campus_icon($navIcons[$navFile] ?? 'dot') ?>
              <?php if ($isNotificationNav): ?>
                <span class="notification-dot" data-unread-badge<?= $dotActive ? '' : ' hidden' ?>></span>
              <?php elseif ($isMessageNav): ?>
                <span class="notification-dot" data-message-unread-dot<?= $dotActive ? '' : ' hidden' ?>></span>
              <?php elseif ($isStudentAnnouncementNav): ?>
                <span class="notification-dot" data-announcement-unread-dot<?= $dotActive ? '' : ' hidden' ?>></span>
              <?php else: ?>
                <span class="notification-dot" data-route-notification-dot
                  data-notification-route="<?= e($navPath) ?>"<?= $dotActive ? '' : ' hidden' ?>></span>
              <?php endif; ?>
            </span>
            <span class="nav-label"><?= e($label) ?></span>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
    <p class="sidebar-note"><?= $area === 'staff'
      ? 'Staff A manages reports, custody, ownership verification, and physical release.'
      : ($area === 'security'
        ? 'Staff B discovers, secures, reports, and transfers found items to Staff A.'
        : ($area === 'admin'
          ? 'Manage Staff accounts and system supervision. Ordinary Lost & Found operations remain with Staff A.'
          : 'A possible match is a lead, not proof of ownership. Authorized staff review each claim.')) ?></p>
  </nav>

  <main class="content" id="main">
    <h1 class="page-title"><?= e($PAGE_TITLE) ?></h1>
