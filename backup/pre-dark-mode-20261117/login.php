<?php
require_once __DIR__ . '/includes/bootstrap.php';
$portalContext = app_portal_context();
if ($user = current_user()) {
    header('Location: ' . dashboard_url($user['role_name']));
    exit;
}
$expired = isset($_GET['expired']);
$registered = isset($_GET['registered']);
$reset = isset($_GET['reset']);
$returnUrl = is_string($_GET['return'] ?? null) ? $_GET['return'] : '';
$portalHelp = match ($portalContext) {
    'office_a' => 'Sign in using your authorized Lost & Found Office account.',
    'office_b' => 'Sign in using your authorized Campus Security Office account.',
    'admin' => 'Sign in using the designated System Administrator account.',
    default => 'Sign in using your registered student account.',
};
$identifierLabel = $portalContext === 'student' ? 'Student ID number or email address' : 'Email address';
$identifierPlaceholder = $portalContext === 'student' ? 'Enter your student ID or email' : 'Enter your email address';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0b2854">
<title>Sign In · Smart Campus</title>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= filemtime(APP_ROOT . '/assets/css/style.css') ?>">
<script>
window.APP_URL = <?= json_encode(APP_URL) ?>;
window.CSRF = <?= json_encode(csrf_token()) ?>;
window.PORTAL_CONTEXT = <?= json_encode($portalContext) ?>;
</script>
<script src="<?= APP_URL ?>/assets/js/portal-context.js?v=<?= filemtime(APP_ROOT . '/assets/js/portal-context.js') ?>"></script>
</head>
<body class="login-page auth-page">
<main class="login-shell">
  <section class="login-brand-panel" aria-label="North Eastern Mindanao State University Cantilan Campus">
    <div class="login-brand-overlay"></div>
    <div class="login-brand-content">
      <div class="login-seal"><img src="<?= APP_URL ?>/image/ChatGPT%20Image%20Sep%2019,%202026,%2006_36_21%20PM.png" alt="NEMSU institutional seal"></div>
      <p class="login-brand-kicker">North Eastern Mindanao State University</p>
      <h1>Cantilan Campus</h1>
      <div class="login-gold-rule"></div>
      <p class="login-brand-product">Smart Campus</p>
      <p class="login-brand-description">Lost &amp; Found and Identification System</p>
      <p class="login-brand-support">Connecting students and campus offices through a secure and organized lost and found management system.</p>
    </div>
    <div class="login-brand-footer"><span>Secure campus access</span><span>·</span><span>NEMSU Cantilan</span></div>
  </section>

  <section class="login-form-panel" aria-labelledby="loginTitle">
    <div class="login-form-card">
      <div class="login-mobile-brand">
        <span class="login-mobile-seal"><img src="<?= APP_URL ?>/image/ChatGPT%20Image%20Sep%2019,%202026,%2006_36_21%20PM.png" alt=""></span>
        <span><strong>NEMSU Cantilan</strong><small>Smart Campus</small></span>
      </div>
      <p class="login-eyebrow"><span aria-hidden="true"></span> Secure account access</p>
      <h2 id="loginTitle">Welcome back</h2>
      <p class="login-intro">Sign in to access your Smart Campus account.</p>

      <?php if ($expired): ?><div class="alert alert-warn" role="status">Your session ended. Sign in to continue.</div><?php endif; ?>
      <?php if ($registered): ?><div class="alert alert-ok" role="status">Account created. Sign in to get started.</div><?php endif; ?>
      <?php if ($reset): ?><div class="alert alert-ok" role="status">Password updated. Sign in with your new password.</div><?php endif; ?>

      <form id="loginForm" class="js-form login-form" method="post" action="<?= e(portal_context_url(APP_URL . '/api/auth/login.php', $portalContext)) ?>" data-endpoint="<?= e(portal_context_url(APP_URL . '/api/auth/login.php', $portalContext)) ?>" data-reset="no" novalidate>
        <input type="hidden" name="return_url" value="<?= e($returnUrl) ?>">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="field login-field">
          <label for="portal">Select your portal</label>
          <select id="portal" name="portal" aria-describedby="portalDescription">
            <option value="student"<?= $portalContext === 'student' ? ' selected' : '' ?>>Student Portal</option>
            <option value="office_a"<?= $portalContext === 'office_a' ? ' selected' : '' ?>>Lost &amp; Found Office</option>
            <option value="office_b"<?= $portalContext === 'office_b' ? ' selected' : '' ?>>Campus Security Office</option>
            <option value="admin"<?= $portalContext === 'admin' ? ' selected' : '' ?>>System Administration</option>
          </select>
          <div id="portalDescription" class="portal-description" aria-live="polite"><?= e($portalHelp) ?></div>
        </div>
        <div class="field login-field">
          <label id="identifierLabel" for="identifier"><?= e($identifierLabel) ?></label>
          <input type="text" id="identifier" name="identifier" required autocomplete="username" maxlength="120" placeholder="<?= e($identifierPlaceholder) ?>" autofocus>
        </div>
        <div class="field login-field">
          <div class="login-label-row"><label for="password">Password</label><a id="forgotPassword" href="<?= e(portal_context_url(APP_URL . '/forgot-password.php', $portalContext)) ?>">Forgot password?</a></div>
          <div class="pw-wrap login-password-wrap">
            <input type="password" id="password" name="password" required autocomplete="current-password" maxlength="4096" placeholder="Enter your password">
            <button type="button" class="pw-toggle login-password-toggle" data-target="password" aria-label="Show password" aria-pressed="false">Show</button>
          </div>
        </div>
        <label class="check remember-me-option"><input type="checkbox" id="rememberMe" name="remember_me" value="1">
          Keep me signed in on this device for 30 days</label>
        <button id="signInButton" class="btn btn-primary login-submit" type="submit">Sign in</button>
      </form>

      <div id="registerActions" class="login-register-actions"<?= $portalContext === 'student' ? '' : ' hidden' ?>>
        <span>New to Smart Campus?</span>
        <a id="registerLink" href="<?= e(portal_context_url(APP_URL . '/register.php', 'student')) ?>">Create a student account</a>
      </div>
      <div class="login-bottom-links"><a href="<?= e(APP_URL) ?>/index.php">← Back to homepage</a><span>Protected university account</span></div>
      <p id="loginError" class="login-inline-error" role="alert" hidden></p>
    </div>
    <p class="login-copyright">North Eastern Mindanao State University · Cantilan Campus</p>
  </section>
</main>
<div id="toasts" class="toasts" role="status" aria-live="polite"></div>
<script src="<?= APP_URL ?>/assets/js/login.js?v=<?= filemtime(APP_ROOT . '/assets/js/login.js') ?>"></script>
<script src="<?= APP_URL ?>/assets/js/app.js?v=<?= filemtime(APP_ROOT . '/assets/js/app.js') ?>"></script>
</body>
</html>
