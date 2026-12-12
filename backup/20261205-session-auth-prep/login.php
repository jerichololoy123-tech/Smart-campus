<?php
require_once __DIR__ . '/includes/bootstrap.php';

$requestedPortal = is_string($_GET['portal'] ?? null) ? (string)$_GET['portal'] : '';
$validPortals = ['student', 'staff', 'security', 'office_a', 'office_b', 'admin'];
$workspaceSelection = !in_array($requestedPortal, $validPortals, true);


$portalContext = $workspaceSelection ? 'student'
    : match ($requestedPortal) {
        'office_a' => 'staff',
        'office_b' => 'security',
        default => $requestedPortal,
    };
$expired = isset($_GET['expired']);
$registered = isset($_GET['registered']);
$reset = isset($_GET['reset']);
$returnUrl = is_string($_GET['return'] ?? null) ? $_GET['return'] : '';
$tabAuthRestore = ($_GET['tab_restore'] ?? '') === '1';
$tabAuthReturn = safe_return_url($returnUrl, $portalContext) ?? '';

$portalContent = [
    'student' => [
        'title' => 'Student Portal',
        'description' => 'Access your lost and found reports, claims, and notifications.',
        'label' => 'Student ID number or email address',
        'placeholder' => 'Enter your student ID or email',
    ],
    'staff' => [
        'title' => 'Staff - Lost & Found',
        'description' => 'Manage reports, inventory, item custody, and ownership claims.',
        'label' => 'Email address',
        'placeholder' => 'Enter your office email address',
    ],
    'security' => [
        'title' => 'Campus Security',
        'description' => 'Verify identities, inspect items, and manage secure handovers.',
        'label' => 'Email address',
        'placeholder' => 'Enter your office email address',
    ],
    'admin' => [
        'title' => 'System Administration',
        'description' => 'Manage users, permissions, system records, and campus operations.',
        'label' => 'Email address',
        'placeholder' => 'Enter your administrator email',
    ],
];
$selected = $portalContent[$portalContext];
$loginCsrfKey = 'login_csrf_' . $portalContext;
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
<title><?= $workspaceSelection ? 'Choose your workspace' : 'Sign in to ' . e($selected['title']) ?> · Smart Campus</title>
<script src="<?= APP_URL ?>/assets/js/theme-init.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme-init.js') ?>"></script>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= filemtime(APP_ROOT . '/assets/css/style.css') ?>">
<script>
window.APP_URL = <?= json_encode(APP_URL) ?>;
window.CSRF = <?= json_encode($loginCsrf) ?>;
window.PORTAL_CONTEXT = <?= $workspaceSelection ? 'null' : json_encode($portalContext) ?>;
window.TAB_AUTH_RESTORE = <?= $tabAuthRestore ? 'true' : 'false' ?>;
window.TAB_AUTH_RETURN = <?= json_encode($tabAuthReturn) ?>;
if (window.history && window.history.replaceState && new URLSearchParams(window.location.search).has("expired")) {
  var cleanUrl = new URL(window.location.href);
  cleanUrl.searchParams.delete("expired");
  window.history.replaceState(null, "", cleanUrl.pathname + cleanUrl.search + cleanUrl.hash);
}
</script>
<?php if (!$workspaceSelection): ?>
<script src="<?= APP_URL ?>/assets/js/portal-context.js?v=<?= filemtime(APP_ROOT . '/assets/js/portal-context.js') ?>"></script>
<?php endif; ?>
</head>
<body class="login-page auth-page <?= $workspaceSelection ? 'workspace-selection-page' : 'workspace-login-page' ?>">
<?php if ($workspaceSelection): ?>
<main class="workspace-selection-shell">
  <nav class="workspace-header" aria-label="Main navigation">
    <a class="workspace-brand" href="<?= e(APP_URL) ?>/index.php">
      <span class="workspace-logo"><img src="<?= APP_URL ?>/image/ChatGPT%20Image%20Sep%2019,%202026,%2006_36_21%20PM.png" alt=""></span>
      <span><strong>Smart Campus</strong><small>Lost &amp; Found and Identification Management System</small></span>
    </a>
    <div class="workspace-nav-links">
      <a href="<?= e(APP_URL) ?>/index.php">Home</a>
      <a href="<?= e(APP_URL) ?>/help.php">Help &amp; Support</a>
    </div>
  </nav>

  <section class="workspace-hero" aria-labelledby="workspaceHeroTitle">
    <p class="workspace-kicker">Campus workspace access</p>
    <h1 id="workspaceHeroTitle">Welcome to Smart Campus</h1>
    <p class="workspace-subtitle">Your centralized campus platform for lost and found reporting, item identification, verification, and secure item recovery.</p>
    <p class="workspace-prompt">Choose your workspace to continue.</p>
  </section>

  <section class="workspace-grid" aria-label="Available workspaces">
    <article class="workspace-card">
      <div class="workspace-card-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24"><path d="m3 8 9-5 9 5-9 5-9-5Zm3 2.5v5.2c0 1.8 2.7 3.3 6 3.3s6-1.5 6-3.3v-5.2M21 8v6"/></svg>
      </div>
      <p class="workspace-card-eyebrow">Student access</p>
      <h2>Student Portal</h2>
      <p>Report lost belongings, submit found-item information, file ownership claims, and track the status of your reports.</p>
      <ul><li>Submit reports and ownership claims</li><li>View matches and evidence status</li><li>Receive notifications</li></ul>
      <a class="workspace-card-button" href="<?= e(portal_context_url(APP_URL . '/login.php', 'student')) ?>">Continue as Student</a>
    </article>

    <article class="workspace-card">
      <div class="workspace-card-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24"><path d="m21 8-9-5-9 5 9 5 9-5ZM3 8v8l9 5 9-5V8M12 13v8M16 10.7l-9-5"/></svg>
      </div>
      <p class="workspace-card-eyebrow">Staff portal</p>
      <h2>Lost &amp; Found Management</h2>
      <p>Manage lost and found reports, receive physical items, review ownership claims, and maintain item inventory.</p>
      <ul><li>Review reports and claims</li><li>Manage inventory and custody</li><li>Evaluate supporting evidence</li></ul>
      <a class="workspace-card-button" href="<?= e(portal_context_url(APP_URL . '/login.php', 'staff')) ?>">Continue as Staff</a>
    </article>

    <article class="workspace-card">
      <div class="workspace-card-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>
      </div>
      <p class="workspace-card-eyebrow">Security portal</p>
      <h2>Campus Security</h2>
      <p>Verify student identities, confirm physical items, manage handover appointments, and record secure item releases.</p>
      <ul><li>Verify identities and items</li><li>Manage handover appointments</li><li>Record release history</li></ul>
      <a class="workspace-card-button" href="<?= e(portal_context_url(APP_URL . '/login.php', 'security')) ?>">Continue as Security</a>
    </article>

    <article class="workspace-card">
      <div class="workspace-card-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1-1.8 1.8-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.6v.2h-2.6V20a1.7 1.7 0 0 0-1-1.6 1.7 1.7 0 0 0-1.9.3l-.1.1L7.6 17l.1-.1a1.7 1.7 0 0 0 .3-1.9A1.7 1.7 0 0 0 6.4 14H6v-2.6h.4A1.7 1.7 0 0 0 8 10.4a1.7 1.7 0 0 0-.3-1.9L7.6 8l1.8-1.8.1.1a1.7 1.7 0 0 0 1.9.3A1.7 1.7 0 0 0 12.4 5v-.2H15V5a1.7 1.7 0 0 0 1 1.6 1.7 1.7 0 0 0 1.9-.3l.1-.1 1.8 1.8-.1.1a1.7 1.7 0 0 0-.3 1.9 1.7 1.7 0 0 0 1.6 1h.2v2.6H21a1.7 1.7 0 0 0-1.6.4Z"/></svg>
      </div>
      <p class="workspace-card-eyebrow">System access</p>
      <h2>Administration</h2>
      <p>Manage system accounts, staff permissions, announcements, reports, configurations, and overall system operations.</p>
      <ul><li>Manage users and permissions</li><li>Monitor reports and activity logs</li><li>Configure system settings</li></ul>
      <a class="workspace-card-button" href="<?= e(portal_context_url(APP_URL . '/login.php', 'admin')) ?>">Administrator Login</a>
    </article>
  </section>
</main>
<?php else: ?>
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
    <div class="login-form-card">
      <div class="login-mobile-brand">
        <span class="login-mobile-seal"><img src="<?= APP_URL ?>/image/ChatGPT%20Image%20Sep%2019,%202026,%2006_36_21%20PM.png" alt=""></span>
        <span><strong>NEMSU Cantilan</strong><small>Smart Campus</small></span>
      </div>
      <div class="selected-workspace">
        <span class="selected-workspace-icon" aria-hidden="true">
          <?php if ($portalContext === 'student'): ?><svg viewBox="0 0 24 24"><path d="m3 8 9-5 9 5-9 5-9-5Zm3 2.5v5.2c0 1.8 2.7 3.3 6 3.3s6-1.5 6-3.3v-5.2M21 8v6"/></svg>
          <?php elseif ($portalContext === 'staff'): ?><svg viewBox="0 0 24 24"><path d="m21 8-9-5-9 5 9 5 9-5ZM3 8v8l9 5 9-5V8M12 13v8"/></svg>
          <?php elseif ($portalContext === 'security'): ?><svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>
          <?php else: ?><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg><?php endif; ?>
        </span>
        <span><strong><?= e($selected['title']) ?></strong><small><?= e($selected['description']) ?></small></span>
      </div>
      <p class="login-eyebrow"><span aria-hidden="true"></span>Secure account access</p>
      <h2 id="loginTitle">Welcome Back</h2>
      <p class="login-intro">Sign in to access your Smart Campus workspace.</p>

      <?php if ($expired): ?><div class="alert alert-warn" role="status">Your session has expired. Please sign in again.</div><?php endif; ?>
      <?php if ($registered): ?><div class="alert alert-ok" role="status">Account created. Sign in with your student ID or Gmail address, then verify your email.</div><?php endif; ?>
      <?php if ($reset): ?><div class="alert alert-ok" role="status">Password updated. Sign in with your new password.</div><?php endif; ?>

      <form id="loginForm" class="js-form login-form" method="post" action="<?= e(portal_context_url(APP_URL . '/api/auth/login.php', $portalContext)) ?>" data-endpoint="<?= e(portal_context_url(APP_URL . '/api/auth/login.php', $portalContext)) ?>" data-reset="no" novalidate>
        <input type="hidden" name="portal" value="<?= e($portalContext) ?>">
        <input type="hidden" name="return_url" value="<?= e($returnUrl) ?>">
        <input type="hidden" name="csrf_token" value="<?= e($loginCsrf) ?>">
        <div class="field login-field">
          <label id="identifierLabel" for="identifier"><?= e($selected['label']) ?></label>
          <input type="<?= $portalContext === 'student' ? 'text' : 'email' ?>" id="identifier" name="identifier" required autocomplete="username" maxlength="120" placeholder="<?= e($selected['placeholder']) ?>" autofocus>
        </div>
        <div class="field login-field">
          <div class="login-label-row"><label for="password">Password</label><a id="forgotPassword" href="<?= e(portal_context_url(APP_URL . '/forgot-password.php', $portalContext)) ?>">Forgot password?</a></div>
          <div class="pw-wrap login-password-wrap">
            <input type="password" id="password" name="password" required autocomplete="current-password" maxlength="4096" placeholder="Enter your password">
            <button type="button" class="pw-toggle login-password-toggle" data-target="password" aria-label="Show password" aria-pressed="false">Show</button>
          </div>
        </div>
        <label class="check remember-me-option"><input type="checkbox" id="rememberMe" name="remember_me" value="1">Keep this tab signed in for up to 30 days</label>
        <button id="signInButton" class="btn btn-primary login-submit" type="submit">Sign In</button>
      </form>

      <?php if ($portalContext === 'student'): ?>
      <div id="registerActions" class="login-register-actions">
        <span>New to Smart Campus?</span>
        <a href="<?= e(portal_context_url(APP_URL . '/register.php', 'student')) ?>">Create a student account</a>
      </div>
      <?php endif; ?>
      <div class="login-bottom-links">
        <a href="<?= e(APP_URL) ?>/login.php" data-no-portal-context>← Back to Workspaces</a>
        <a href="<?= e(APP_URL) ?>/help.php">Help &amp; Support</a>
      </div>
      <p id="loginError" class="login-inline-error" role="alert" hidden></p>
    </div>
  </section>
</main>
<?php endif; ?>
<div id="toasts" class="toasts" role="status" aria-live="polite"></div>
<script src="<?= APP_URL ?>/assets/js/login.js?v=<?= filemtime(APP_ROOT . '/assets/js/login.js') ?>"></script>
<script src="<?= APP_URL ?>/assets/js/app.js?v=<?= filemtime(APP_ROOT . '/assets/js/app.js') ?>"></script>
<script src="<?= APP_URL ?>/assets/js/theme.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme.js') ?>"></script>
</body>
</html>
