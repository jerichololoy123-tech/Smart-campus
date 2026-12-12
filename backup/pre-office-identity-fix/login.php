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
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign In · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= filemtime(APP_ROOT . '/assets/css/style.css') ?>">
<script>
window.APP_URL = <?= json_encode(APP_URL) ?>;
window.CSRF = <?= json_encode(csrf_token()) ?>;
window.PORTAL_CONTEXT = <?= json_encode($portalContext) ?>;
</script>
<script src="<?= APP_URL ?>/assets/js/portal-context.js"></script>
</head>
<body class="centered-page auth-page">
<main class="auth-card">
  <div class="auth-head">
    <span class="brand-mark" aria-hidden="true"><img src="<?= APP_URL ?>/image/ChatGPT%20Image%20Sep%2019,%202026,%2006_36_21%20PM.png" alt=""></span>
    <div class="institution-brand">
      <strong>North Eastern Mindanao State University</strong>
      <span>Cantilan Campus</span>
      <small>Smart Campus · Lost &amp; Found</small>
    </div>
  </div>
  <?php if ($expired): ?><div class="alert alert-warn" role="status">Your session ended. Sign in to continue.</div><?php endif; ?>
  <?php if ($registered): ?><div class="alert alert-ok" role="status">Account created. Sign in to get started.</div><?php endif; ?>
  <?php if ($reset): ?><div class="alert alert-ok" role="status">Password updated. Sign in with your new password.</div><?php endif; ?>

  <h1>Welcome Back to Smart Campus</h1>
  <p class="muted">Choose a portal and sign in to access your campus account.</p>
  <form class="js-form" data-endpoint="<?= e(portal_context_url(APP_URL . '/api/auth/login.php', $portalContext)) ?>" data-reset="no" novalidate>
    <input type="hidden" name="return_url" value="<?= e($returnUrl) ?>">
    <div class="field">
      <label for="portal">Portal</label>
      <select id="portal">
        <option value="student"<?= $portalContext === 'student' ? ' selected' : '' ?>>Student Portal</option>
        <option value="office_a"<?= $portalContext === 'office_a' ? ' selected' : '' ?>>Office A — Lost &amp; Found</option>
        <option value="office_b"<?= $portalContext === 'office_b' ? ' selected' : '' ?>>Office B — Campus Security</option>
        <option value="admin"<?= $portalContext === 'admin' ? ' selected' : '' ?>>Admin Portal</option>
      </select>
      <small class="muted">Office A accounts are separate from Admin accounts. Existing Admin accounts may still use the Office A portal. Office B uses a Staff account.</small>
    </div>
    <div class="field">
      <label for="identifier"><?= $portalContext === 'student' ? 'Student ID Number or Email Address' : 'Email Address' ?></label>
      <input type="text" id="identifier" name="identifier" required autocomplete="username"
             placeholder="<?= $portalContext === 'student' ? 'Enter your Student ID or email address' : 'Enter your email address' ?>" autofocus>
    </div>
    <div class="field">
      <label for="password">Password</label>
      <div class="pw-wrap">
        <input type="password" id="password" name="password" required autocomplete="current-password"
               placeholder="Enter your password">
        <button type="button" class="pw-toggle" data-target="password">Show</button>
      </div>
    </div>
    <button class="btn btn-primary" type="submit" style="width:100%">Sign In</button>
  </form>

  <div class="auth-foot">
    <a href="<?= e(portal_context_url(APP_URL . '/forgot-password.php', $portalContext)) ?>">Forgot Password?</a>
    <a href="<?= e(portal_context_url(APP_URL . '/register.php', 'student')) ?>">Create Your Account</a>
  </div>
  <p class="tiny muted mt"><a href="<?= APP_URL ?>/index.php">Back to Homepage</a></p>
</main>
<div id="toasts" class="toasts" role="status" aria-live="polite"></div>
<script>
document.getElementById('portal').addEventListener('change', function () {
  var params = new URLSearchParams(window.location.search);
  params.set('portal', this.value);
  window.location.assign(window.APP_URL + '/login.php?' + params.toString());
});
</script>
<script src="<?= APP_URL ?>/assets/js/app.js"></script>
</body>
</html>
