<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = current_user();
if ($user) {
    header('Location: ' . dashboard_url((string)$user['role_name']));
    exit;
}

$expired = isset($_GET['expired']);
$registered = isset($_GET['registered']);
$reset = isset($_GET['reset']);
$returnUrl = is_string($_GET['return'] ?? null) ? (string)$_GET['return'] : '';
$loginCsrfKey = 'login_csrf_public';
if (!is_string($_SESSION[$loginCsrfKey] ?? null)
    || !preg_match('/\A[a-f0-9]{64}\z/', $_SESSION[$loginCsrfKey])) {
    $_SESSION[$loginCsrfKey] = bin2hex(random_bytes(32));
}
$loginCsrf = $_SESSION[$loginCsrfKey];
?>
<!doctype html>
<html lang="en" data-theme-preference="system" data-theme-default="<?= e(setting('default_theme', 'light')) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#17365D">
<title>Sign in · Smart Campus</title>
<script src="<?= APP_URL ?>/assets/js/theme-init.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme-init.js') ?>"></script>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= filemtime(APP_ROOT . '/assets/css/style.css') ?>">
<script>
window.APP_URL = <?= json_encode(APP_URL) ?>;
window.CSRF = <?= json_encode($loginCsrf) ?>;
window.PORTAL_CONTEXT = null;
</script>
</head>
<body class="login-page auth-page workspace-login-page">
<main class="login-shell">
  <section class="login-brand-panel" aria-label="Smart Campus lost and found system">
    <div class="login-brand-overlay"></div>
    <div class="login-brand-content">
      <div class="login-seal"><img src="<?= APP_URL ?>/image/ChatGPT%20Image%20Sep%2019,%202026,%2006_36_21%20PM.png" alt="NEMSU institutional seal"></div>
      <p class="login-brand-kicker">North Eastern Mindanao State University</p>
      <h1>Cantilan Campus</h1>
      <div class="login-gold-rule"></div>
      <p class="login-brand-product">Smart Campus</p>
      <p class="login-brand-description">Lost &amp; Found and Identification System</p>
      <p class="login-brand-support">A secure, connected platform for campus recovery, identity verification, and accountable item handovers.</p>
    </div>
  </section>

  <section class="login-form-panel" aria-labelledby="loginTitle">
    <?php $themeToggleClass = 'login-theme-toggle'; require __DIR__ . '/includes/theme-toggle.php'; ?>
    <div class="login-form-card">
      <div class="login-mobile-brand">
        <span class="login-mobile-seal"><img src="<?= APP_URL ?>/image/ChatGPT%20Image%20Sep%2019,%202026,%2006_36_21%20PM.png" alt=""></span>
        <span><strong>NEMSU Cantilan</strong><small>Smart Campus</small></span>
      </div>
      <p class="login-eyebrow"><span aria-hidden="true"></span>Secure account access</p>
      <h2 id="loginTitle">Welcome Back</h2>
      <p class="login-intro">Sign in with your existing account. Smart Campus will open the correct portal automatically.</p>

      <?php if ($expired): ?><div class="alert alert-warn" role="status">Your session has expired. Please sign in again.</div><?php endif; ?>
      <?php if ($registered): ?><div class="alert alert-ok" role="status">Account created. Sign in with your student ID or email address.</div><?php endif; ?>
      <?php if ($reset): ?><div class="alert alert-ok" role="status">Password updated. Sign in with your new password.</div><?php endif; ?>

      <form id="loginForm" class="js-form login-form" method="post"
            action="<?= e(APP_URL . '/api/auth/login.php') ?>"
            data-endpoint="<?= e(APP_URL . '/api/auth/login.php') ?>" data-reset="no" novalidate>
        <input type="hidden" name="return_url" value="<?= e($returnUrl) ?>">
        <input type="hidden" name="csrf_token" value="<?= e($loginCsrf) ?>">
        <div class="field login-field">
          <label id="identifierLabel" for="identifier">Email address or student ID number</label>
          <input type="text" id="identifier" name="identifier" required autocomplete="username" maxlength="120" placeholder="Enter your email or student ID" autofocus>
        </div>
        <div class="field login-field">
          <div class="login-label-row"><label for="password">Password</label><a id="forgotPassword" href="<?= e(APP_URL . '/forgot-password.php') ?>">Forgot password?</a></div>
          <div class="pw-wrap login-password-wrap">
            <input type="password" id="password" name="password" required autocomplete="current-password" maxlength="4096" placeholder="Enter your password">
            <button type="button" class="pw-toggle login-password-toggle" data-target="password" aria-label="Show password" aria-pressed="false">Show</button>
          </div>
        </div>
        <label class="check remember-me-option"><input type="checkbox" id="rememberMe" name="remember_me" value="1">Keep this tab signed in for up to 30 days</label>
        <button id="signInButton" class="btn btn-primary login-submit" type="submit">Sign In</button>
      </form>

      <div id="registerActions" class="login-register-actions">
        <span>New student?</span>
        <a href="<?= e(APP_URL . '/register.php') ?>">Create a student account</a>
      </div>
      <div class="login-bottom-links">
        <a href="<?= e(APP_URL . '/help.php') ?>">Help &amp; Support</a>
      </div>
      <p id="loginError" class="login-inline-error" role="alert" hidden></p>
    </div>
  </section>
</main>
<div id="toasts" class="toasts" role="status" aria-live="polite"></div>
<script src="<?= APP_URL ?>/assets/js/login.js?v=<?= filemtime(APP_ROOT . '/assets/js/login.js') ?>"></script>
<script src="<?= APP_URL ?>/assets/js/app.js?v=<?= filemtime(APP_ROOT . '/assets/js/app.js') ?>"></script>
<script src="<?= APP_URL ?>/assets/js/theme.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme.js') ?>"></script>
</body>
</html>
