<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/config/mail.php';
require_once __DIR__ . '/includes/password-recovery.php';
?>
<!doctype html>
<html lang="en" data-theme-preference="system" data-theme-default="<?= e(setting('default_theme', 'light')) ?>">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Account Recovery · <?= e(APP_NAME) ?></title>
<script src="<?= APP_URL ?>/assets/js/theme-init.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme-init.js') ?>"></script>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= filemtime(APP_ROOT . '/assets/css/style.css') ?>">
</head>
<body class="centered-page recovery-page">
<?php $themeToggleClass = 'theme-toggle-floating'; require __DIR__ . '/includes/theme-toggle.php'; ?>
<?php
$activeStep = ['email' => 1, 'code' => 2, 'password' => 3, 'success' => 3][$state] ?? 1;
$stepLabels = ['Email', 'Verify Code', 'Change Password'];
?>
<main class="auth-card recovery-card">
  <div class="auth-head">
    <span class="brand-mark" aria-hidden="true"><img src="<?= APP_URL ?>/image/ChatGPT%20Image%20Sep%2019,%202026,%2006_36_21%20PM.png" alt=""></span>
    <div class="institution-brand">
      <strong>North Eastern Mindanao State University</strong>
      <span>Cantilan Campus</span>
      <small>Smart Campus · Account recovery</small>
    </div>
    <span class="recovery-lock" role="img" aria-label="Secure password recovery"></span>
  </div>
  <ol class="recovery-progress" aria-label="Password recovery progress">
    <?php foreach ($stepLabels as $index => $label): $number = $index + 1; ?>
      <li class="<?= $number < $activeStep || $state === 'success' ? 'is-complete' : '' ?> <?= $number === $activeStep && $state !== 'success' ? 'is-current' : '' ?>" <?= $number === $activeStep && $state !== 'success' ? 'aria-current="step"' : '' ?>>
        <span class="progress-marker"><?= $number < $activeStep || $state === 'success' ? '&#10003;' : $number ?></span>
        <span><?= e($label) ?></span>
      </li>
    <?php endforeach; ?>
  </ol>
  <?php if ($state === 'code'): ?>
    <h1>Verify Your Email</h1>
    <p class="muted">If an eligible account matches this email, enter the six-digit code sent to its registered address.</p>
    <p class="recovery-address"><?= e(password_recovery_mask_email((string)$recovery['email'])) ?></p>
    <p id="recovery-countdown" class="tiny muted" aria-live="polite"></p>
  <?php elseif ($state === 'password'): ?>
    <h1>Create New Password</h1>
    <p class="muted">Choose 12–72 characters with uppercase and lowercase letters, a number, and a special character.</p>
  <?php elseif ($state === 'success'): ?>
    <h1>Password Changed</h1>
    <div class="alert alert-ok" role="status">Your password has been successfully changed.</div>
    <p class="muted">You can now sign in to Smart Campus with your new password.</p>
  <?php else: ?>
    <h1>Account Recovery</h1>
    <p class="muted">Enter your registered email address to begin resetting your password.</p>
  <?php endif; ?>
  <?php if ($error): ?><div class="alert alert-bad" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?php if ($message): ?><div class="alert <?= $state === 'password' ? 'alert-ok' : 'alert-info' ?>" role="status"><?= e($message) ?></div><?php endif; ?>

  <?php if ($state === 'code'): ?>
    <form method="post" novalidate>
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="verify_code">
      <div class="otp-inputs" aria-label="6-digit verification code">
        <?php for ($digit = 0; $digit < 6; $digit++): ?>
          <input class="otp-digit" type="text" name="otp[]" inputmode="numeric" pattern="<?= $digit === 0 ? '[0-9]{1,6}' : '[0-9]' ?>" maxlength="<?= $digit === 0 ? 6 : 1 ?>" required aria-label="Digit <?= $digit + 1 ?>" autocomplete="<?= $digit === 0 ? 'one-time-code' : 'off' ?>" <?= $digit === 0 ? 'autofocus' : '' ?>>
        <?php endfor; ?>
      </div>
      <button class="btn btn-primary recovery-primary" type="submit">Verify Code</button>
    </form>
    <div class="recovery-actions">
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="resend_code">
        <button id="resend-code" class="recovery-link" type="submit">Resend Code</button>
      </form>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="change_email">
        <button class="recovery-link" type="submit">Back</button>
      </form>
    </div>
  <?php elseif ($state === 'password'): ?>
    <form method="post" novalidate>
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="reset_password">
      <div class="field">
        <label for="password">New Password</label>
        <div class="pw-wrap">
          <input id="password" name="password" type="password" required minlength="12" autocomplete="new-password">
          <button class="pw-toggle" type="button" data-target="password">Show</button>
        </div>
      </div>
      <div class="field">
        <label for="password_confirm">Confirm New Password</label>
        <div class="pw-wrap">
          <input id="password_confirm" name="password_confirm" type="password" required minlength="12" autocomplete="new-password">
          <button class="pw-toggle" type="button" data-target="password_confirm">Show</button>
        </div>
      </div>
      <p class="password-guidance">Use 12–72 characters with uppercase and lowercase letters, a number, and a special character.</p>
      <button class="btn btn-primary recovery-primary" type="submit">Reset Password</button>
    </form>
  <?php elseif ($state === 'success'): ?>
    <a class="btn btn-primary recovery-primary" href="<?= e($loginUrl) ?>">Back to Sign In</a>
  <?php else: ?>
    <form method="post" novalidate>
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="send_code">
      <div class="field">
        <label for="email">Email Address</label>
        <input type="email" id="email" name="email" required autocomplete="email" autofocus
               placeholder="Enter your registered email" value="<?= e((string)($_POST['email'] ?? '')) ?>">
      </div>
      <button class="btn btn-primary recovery-primary" type="submit">Continue</button>
    </form>
  <?php endif; ?>
  <?php if ($state !== 'success'): ?><div class="auth-foot"><a href="<?= e($loginUrl) ?>">Back to Sign In</a></div><?php endif; ?>
</main>
<?php if ($state === 'code'): ?>
<script>
(() => {
  const countdown = document.getElementById('recovery-countdown');
  const resend = document.getElementById('resend-code');
  const expiresAt = <?= json_encode($codeExpiresAt) ?>;
  const resendAt = <?= json_encode($resendAt) ?>;
  const inputs = Array.from(document.querySelectorAll('.otp-digit'));
  const format = (seconds) => String(Math.floor(seconds / 60)).padStart(2, '0')
    + ':' + String(seconds % 60).padStart(2, '0');
  const update = () => {
    const now = Math.floor(Date.now() / 1000);
    const remaining = Math.max(0, expiresAt - now);
    countdown.textContent = remaining > 0
      ? 'Code expires in ' + format(remaining) + '.'
      : 'This code has expired. Request a new one to continue.';
    countdown.classList.toggle('recovery-expired', remaining === 0);
    const wait = Math.max(0, resendAt - now);
    resend.disabled = wait > 0;
    if (wait > 0) countdown.textContent += ' You can resend in ' + format(wait) + '.';
  };
  update();
  window.setInterval(update, 1000);

  inputs.forEach((input, index) => {
    input.addEventListener('input', () => {
      const digits = input.value.replace(/\D/g, '');
      if (digits.length > 1) {
        digits.slice(0, inputs.length - index).split('').forEach((digit, offset) => {
          inputs[index + offset].value = digit;
        });
      } else {
        input.value = digits;
      }
      if (input.value && index < inputs.length - 1) inputs[index + 1].focus();
    });
    input.addEventListener('keydown', (event) => {
      if (event.key === 'Backspace' && !input.value && index > 0) {
        inputs[index - 1].focus();
      }
    });
    input.addEventListener('paste', (event) => {
      const clipboard = event.clipboardData ? event.clipboardData.getData('text') : '';
      const digits = clipboard.replace(/\D/g, '');
      if (!digits) return;
      event.preventDefault();
      digits.slice(0, inputs.length).split('').forEach((digit, offset) => {
        inputs[offset].value = digit;
      });
      inputs[Math.min(digits.length, inputs.length) - 1].focus();
    });
  });
})();
</script>
<?php endif; ?>
<script src="<?= APP_URL ?>/assets/js/app.js"></script>
<script src="<?= APP_URL ?>/assets/js/theme.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme.js') ?>"></script>
</body>
</html>
