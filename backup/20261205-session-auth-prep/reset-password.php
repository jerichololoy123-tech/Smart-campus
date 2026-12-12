<?php
require_once __DIR__ . '/includes/bootstrap.php';
http_response_code(410);
?>
<!doctype html>
<html lang="en" data-theme-preference="system" data-theme-default="<?= e(setting('default_theme', 'light')) ?>">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Password recovery updated · <?= APP_NAME ?></title>
<script src="<?= APP_URL ?>/assets/js/theme-init.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme-init.js') ?>"></script>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= filemtime(APP_ROOT . '/assets/css/style.css') ?>">
</head>
<body class="centered-page auth-page">
<?php $themeToggleClass = 'theme-toggle-floating'; require __DIR__ . '/includes/theme-toggle.php'; ?>
<main class="auth-card">
  <div class="auth-head">
    <span class="brand-mark" aria-hidden="true"><img src="<?= APP_URL ?>/image/ChatGPT%20Image%20Sep%2019,%202026,%2006_36_21%20PM.png" alt=""></span>
    <div class="institution-brand">
      <strong>North Eastern Mindanao State University</strong>
      <span>Cantilan Campus</span>
      <small>Smart Campus · Account recovery</small>
    </div>
  </div>
  <h1>Password recovery updated</h1>
  <p class="muted">Password reset links are no longer active. Use the email verification process to reset your password.</p>
  <a class="btn btn-primary" href="<?= e(portal_context_url(APP_URL . '/forgot-password.php', app_portal_context())) ?>">Continue to Forgot Password</a>
  <div class="auth-foot"><a href="<?= e(portal_context_url(APP_URL . '/login.php', app_portal_context())) ?>">Back to Login</a></div>
</main>
<script src="<?= APP_URL ?>/assets/js/theme.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme.js') ?>"></script>
</body>
</html>
