<?php
if (!defined('SMART_CAMPUS')) { exit; }
$u = current_user();
$deniedPreferences = user_preferences((int)$u['user_id']);
$deniedDefaultTheme = setting('default_theme', 'light');
$deniedTheme = $deniedPreferences['theme'] === 'system' ? $deniedDefaultTheme : $deniedPreferences['theme'];
$deniedPortal = app_portal_context();
$themeEndpoint = portal_context_url(APP_URL . '/api/user-settings.php', $deniedPortal);
?>
<!doctype html>
<html lang="en" data-theme-account="1" data-theme-preference="<?= e((string)$deniedPreferences['theme']) ?>" data-theme-default="<?= e($deniedDefaultTheme) ?>" data-theme="<?= e($deniedTheme) ?>"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Access denied · <?= APP_NAME ?></title>
<script src="<?= APP_URL ?>/assets/js/theme-init.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme-init.js') ?>"></script>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= filemtime(APP_ROOT . '/assets/css/style.css') ?>">
<script>window.CSRF = <?= json_encode(csrf_token()) ?>;</script>
</head><body class="centered-page theme-<?= e($deniedTheme) ?>">
<?php $themeToggleClass = 'theme-toggle-floating'; require __DIR__ . '/theme-toggle.php'; ?>
<main class="auth-card">
  <h1>This area is closed to your account</h1>
  <p class="muted">Your role does not include this page. If you need access, contact the Lost &amp; Found desk.</p>
  <a class="btn btn-primary" href="<?= dashboard_url($u['role_name']) ?>">Back to my dashboard</a>
</main>
<script src="<?= APP_URL ?>/assets/js/theme.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme.js') ?>"></script>
</body></html>
