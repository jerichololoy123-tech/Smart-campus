<?php
require_once __DIR__ . '/includes/bootstrap.php';
?>
<!doctype html>
<html lang="en" data-theme-preference="system" data-theme-default="<?= e(setting('default_theme', 'light')) ?>">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Create an account · <?= APP_NAME ?></title>
<script src="<?= APP_URL ?>/assets/js/theme-init.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme-init.js') ?>"></script>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= filemtime(APP_ROOT . '/assets/css/style.css') ?>">
<script>window.APP_URL = <?= json_encode(APP_URL) ?>; window.CSRF = <?= json_encode(csrf_token()) ?>; window.PORTAL_CONTEXT = "student";</script>
<script src="<?= APP_URL ?>/assets/js/portal-context.js?v=<?= filemtime(APP_ROOT . '/assets/js/portal-context.js') ?>"></script>
</head>
<body class="centered-page auth-page">
<?php $themeToggleClass = 'theme-toggle-floating'; require __DIR__ . '/includes/theme-toggle.php'; ?>
<main class="auth-card wide">
  <div class="auth-head">
    <span class="brand-mark" aria-hidden="true"><img src="<?= APP_URL ?>/image/ChatGPT%20Image%20Sep%2019,%202026,%2006_36_21%20PM.png" alt=""></span>
    <div class="institution-brand">
      <strong>North Eastern Mindanao State University</strong>
      <span>Cantilan Campus</span>
      <small>Smart Campus · Student registration</small>
    </div>
  </div>
  <h1>Create your student account</h1>
  <p class="muted">Use the student ID issued to you by NEMSU and a Gmail address you can access. We will email a six-digit code to complete registration.</p>

  <form class="js-form" data-endpoint="<?= e(portal_context_url(APP_URL . '/api/auth/register.php', 'student')) ?>" enctype="multipart/form-data"
        data-redirect="<?= e(portal_context_url(APP_URL . '/student-verify.php', 'student')) ?>" novalidate>
    <div class="form-grid">
      <div class="field">
        <label for="student_number">Student ID</label>
        <input type="text" id="student_number" name="student_number" required placeholder="2023-00145">
      </div>
      <div class="field">
        <label for="email">Gmail Address</label>
        <input type="email" id="email" name="email" required autocomplete="email" maxlength="120" data-gmail-only="true">
        <span class="hint">Use your own personal Gmail address. Verification codes will be sent to this address.</span>
      </div>
      <div class="field">
        <label for="first_name">First name</label>
        <input type="text" id="first_name" name="first_name" required autocomplete="given-name">
      </div>
      <div class="field">
        <label for="last_name">Last name</label>
        <input type="text" id="last_name" name="last_name" required autocomplete="family-name">
      </div>
      <div class="field">
        <label for="program">Program or department</label>
        <input type="text" id="program" name="program" required maxlength="100" placeholder="BS Information Technology">
      </div>
      <div class="field">
        <label for="year_level">Year level</label>
        <select id="year_level" name="year_level" required>
          <option value="">Select</option>
          <?php for ($i = 1; $i <= 6; $i++): ?><option value="<?= $i ?>"><?= $i ?><?= $i === 1 ? 'st' : ($i === 2 ? 'nd' : ($i === 3 ? 'rd' : 'th')) ?> Year</option><?php endfor; ?>
        </select>
      </div>
      <div class="field">
        <label for="section">Section (optional)</label>
        <input type="text" id="section" name="section" maxlength="60" placeholder="e.g., BSIT 2A">
      </div>
      <div class="field">
        <label for="department">Department or college (optional)</label>
        <input type="text" id="department" name="department" maxlength="120" placeholder="e.g., College of Computing and Information Sciences">
      </div>
      <div class="field">
        <label for="contact_number">Contact number (optional)</label>
        <input type="tel" id="contact_number" name="contact_number" maxlength="30" autocomplete="tel" placeholder="e.g., 09XX XXX XXXX">
      </div>
      <div class="field">
        <label for="profile_picture">Profile picture (optional)</label>
        <input type="file" id="profile_picture" name="profile_picture" accept="image/jpeg,image/png,image/webp,image/gif" capture="environment">
        <span class="hint">JPG, PNG, WEBP or GIF. Your picture is visible only to you and authorized administrators.</span>
      </div>
      <div class="field">
        <label for="password">Password</label>
        <div class="pw-wrap">
          <input type="password" id="password" name="password" required data-minlength="12" autocomplete="new-password">
          <button type="button" class="pw-toggle" data-target="password">Show</button>
        </div>
        <span class="hint">12–72 characters, with uppercase and lowercase letters, a number, and a special character.</span>
      </div>
      <div class="field">
        <label for="password_confirm">Confirm password</label>
        <input type="password" id="password_confirm" name="password_confirm" required
               data-match="#password" autocomplete="new-password">
      </div>
    </div>
    <label class="check mb">
      <input type="checkbox" name="agree" value="1" required>
      I confirm these details are mine and my student information matches my campus records.
    </label>
    <button class="btn btn-primary" type="submit" style="width:100%">Create account</button>
  </form>
  <div class="auth-foot"><span class="muted">Already registered?</span><a href="<?= e(portal_context_url(APP_URL . '/login.php', 'student')) ?>">Log in</a></div>
</main>
<div id="toasts" class="toasts" role="status" aria-live="polite"></div>
<script src="<?= APP_URL ?>/assets/js/app.js"></script>
<script src="<?= APP_URL ?>/assets/js/theme.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme.js') ?>"></script>
</body>
</html>
