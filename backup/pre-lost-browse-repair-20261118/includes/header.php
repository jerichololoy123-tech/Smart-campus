<?php
if (!defined('SMART_CAMPUS')) { http_response_code(403); exit('Forbidden'); }
$U          = current_user();
$PAGE_TITLE = $PAGE_TITLE ?? 'Dashboard';
$portalContext = app_portal_context();
require_once __DIR__ . '/messaging.php';
$here       = basename($_SERVER['SCRIPT_NAME']);
$area = match ($U['role_name']) {
  'admin' => 'admin',
  'office_a' => 'office_a',
  'staff' => 'staff',
  default => 'student',
};
$accountName = display_name($U);
$accountRoleLabel = role_display_label((string)$U['role_name']);
$portalDisplayLabel = portal_display_label((string)$U['role_name']);
$accountDetails = $accountRoleLabel
  . (!empty($U['student_number']) ? ' · ' . $U['student_number'] : '');
$accountAvatarUrl = APP_URL . '/api/files/account-avatar.php';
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
$settingsRoute = $area === 'office_a'
  ? APP_URL . '/office-a/settings.php'
  : APP_URL . '/' . $area . '/settings.php';

$navs = [
  'student' => [
    ['dashboard.php',    'Dashboard'],
    ['report-lost.php',  'Report a lost item'],
    ['report-found.php', 'Report a found item'],
    ['browse.php',       'Browse found items'],
    ['chat.php',         'Messages'],
    ['announcements.php', 'Announcements'],
    ['settings.php',     'Settings'],
    ['../help.php',      'Help and guidelines'],
    ['my-reports.php',   'My reports'],
    ['my-claims.php',    'My claims'],
    ['notifications.php','Notifications'],
    ['profile.php',      'My profile'],
  ],
  'office_a' => [
    ['dashboard.php', 'Dashboard'],
    ['lost-reports.php', 'Lost reports'],
    ['found-items.php', 'Found items'],
    ['matches.php', 'Match review'],
    ['custody.php', 'Custody records'],
    ['../admin/reports.php', 'Report management'],
    ['messages.php', 'Office inbox'],
    ['../admin/claims.php', 'Claims'],
    ['../admin/notifications.php', 'Notifications'],
    ['settings.php', 'Settings'],
    ['../help.php', 'Help and guidelines'],
  ],
  'staff' => [
    ['dashboard.php',     'Dashboard'],
    ['messages.php',      'Office inbox'],
    ['notifications.php', 'Notifications'],
    ['settings.php',      'Settings'],
    ['../help.php',       'Help and guidelines'],
    ['profile.php',       'Account security'],
    ['verify-identity.php', 'Identity verification'],
    ['release.php',       'Handover queue'],
    ['handover-history.php', 'Handover history'],
    ['reports.php',      'Reports & statistics'],
    ['activity.php',     'Activity log'],
  ],
  'admin' => [
    ['dashboard.php',  'Dashboard'],
    ['messages.php', 'Admin support'],
    ['notifications.php', 'Notifications'],
    ['../help.php',    'Help and guidelines'],
    ['reports.php',    'Report management'],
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
  'office_a' => ['lost-reports.php', 'found-items.php', 'matches.php', 'custody.php', 'claims.php'],
  'staff' => ['verify-identity.php', 'release.php'],
  'admin' => ['reports.php', 'users.php', 'claims.php'],
];
$currentPath = parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
foreach ($navs[$area] as [$file, $label]) {
  if (!in_array(basename($file), $notificationReadPages[$area] ?? [], true)) continue;
  $route = str_starts_with($file, '../')
    ? APP_URL . '/' . substr($file, 3)
    : APP_URL . '/' . ($area === 'office_a' ? 'office-a' : $area) . '/' . $file;
  if (parse_url($route, PHP_URL_PATH) !== $currentPath) continue;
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
  if (basename($file) === $here) {
    $activeNavIndex = $index;
    break;
  }
}
$navIcons = [
  'dashboard.php' => 'layout-dashboard',
  'report-lost.php' => 'search',
  'report-found.php' => 'package-plus',
  'browse.php' => 'package-search',
  'chat.php' => 'message-circle',
  'messages.php' => 'message-square',
  'announcements.php' => 'megaphone',
  'help.php' => 'circle-help',
  'my-reports.php' => 'clipboard-list',
  'my-claims.php' => 'file-check',
  'notifications.php' => 'bell',
  'profile.php' => 'user-round',
  'claims.php' => 'file-check',
  'verify-identity.php' => 'scan-face',
  'release.php' => 'package-check',
  'handover-history.php' => 'history',
  'lost-reports.php' => 'file-search',
  'found-items.php' => 'package-search',
  'matches.php' => 'search',
  'custody.php' => 'warehouse',
  'reports.php' => 'bar-chart-3',
  'activity.php' => 'activity',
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
<meta charset="utf-8">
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
  <button class="icon-btn" id="navToggle" aria-label="Open navigation" aria-expanded="false" aria-controls="sidebar">
    <?= smart_campus_icon('menu', ['aria-hidden' => 'true']) ?>
  </button>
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
        <?php $notificationsUrl = $area === 'office_a'
          ? APP_URL . '/admin/notifications.php'
          : APP_URL . '/' . $area . '/notifications.php'; ?>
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
            <strong><?= e($accountName) ?></strong>
            <span><?= e($accountDetails) ?></span>
          </div>
        </div>
        <nav class="account-dropdown-links" aria-label="Account actions">
          <a href="<?= e(portal_context_url($accountProfileUrl, $portalContext)) ?>">My Profile</a>
          <a href="<?= e(portal_context_url($settingsRoute, $portalContext)) ?>">Settings</a>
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
      <strong><?= e($accountName) ?></strong>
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
          : APP_URL . '/' . ($area === 'office_a' ? 'office-a' : $area) . '/' . $file; ?>
        <?php $navUrl = portal_context_url($navUrl, $portalContext); ?>
        <?php
          $navPath = parse_url($navUrl, PHP_URL_PATH) ?: '';
          $navFile = basename($file);
          $isMessageNav = in_array($navFile, ['chat.php', 'messages.php'], true);
          $isNotificationNav = $navFile === 'notifications.php';
          $isStudentAnnouncementNav = $area === 'student' && $navFile === 'announcements.php';
          $dotActive = $isMessageNav
            ? $unreadMessages > 0
            : ($isNotificationNav
              ? $unread > 0
              : ($isStudentAnnouncementNav
                ? ($unreadAnnouncement || in_array($navPath, $unreadNotificationRoutes, true))
                : in_array($navPath, $unreadNotificationRoutes, true)));
        ?>
        <li>
          <a class="nav-link<?= $index === $activeNavIndex ? ' active' : '' ?>" href="<?= e($navUrl) ?>"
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
      ? 'The Lost & Found Office reviews ownership. Campus Security verifies identity and the physical item before handover.'
      : ($area === 'office_a'
        ? 'Record found items only after they are physically received. Approve ownership claims; Campus Security completes identity checks and handover.'
      : ($area === 'admin'
        ? 'Review ownership evidence and claim decisions separately from the physical item handover.'
        : 'A possible match is a lead, not proof of ownership. Authorized staff review each claim.')) ?></p>
  </nav>

  <main class="content" id="main">
    <h1 class="page-title"><?= e($PAGE_TITLE) ?></h1>
