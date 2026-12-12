<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/email-verification.php';

if (empty($_SESSION['pending_user_id'])
    || ($_SESSION['student_verification_pending'] ?? false) !== true
    || !is_string($_SESSION['student_verification_token'] ?? null)) {
    header('Location: ' . portal_context_url(APP_URL . '/login.php', 'student'));
    exit;
}

$userId = (int)$_SESSION['pending_user_id'];
$challengeToken = $_SESSION['student_verification_token'];
$stmt = $pdo->prepare(
    "SELECT u.email
       FROM users u JOIN roles r ON r.role_id = u.role_id
      WHERE u.user_id = ? AND u.status = 'ACTIVE' AND r.role_name = 'student'
      LIMIT 1"
);
$stmt->execute([$userId]);
$email = $stmt->fetchColumn();
if (!is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    unset(
        $_SESSION['pending_user_id'], $_SESSION['pending_student_id'],
        $_SESSION['student_verification_pending'], $_SESSION['student_verification_token']
    );
    unset($_SESSION['post_login_return']);
    header('Location: ' . portal_context_url(APP_URL . '/login.php', 'student'));
    exit;
}
$stmt = $pdo->prepare(
    'SELECT UNIX_TIMESTAMP(expires_at) AS expires_at, UNIX_TIMESTAMP(created_at) AS created_at,
            used_at, revoked_at
       FROM email_verifications
      WHERE user_id = ? AND challenge_hash = ? AND session_hash = ?
      ORDER BY verification_id DESC LIMIT 1'
);
$stmt->execute([
    $userId,
    hash('sha256', $challengeToken),
    hash('sha256', session_id()),
]);
$challenge = $stmt->fetch();
if (!$challenge) {
    unset(
        $_SESSION['pending_user_id'], $_SESSION['pending_student_id'],
        $_SESSION['student_verification_pending'], $_SESSION['student_verification_token']
    );
    header('Location: ' . portal_context_url(APP_URL . '/login.php', 'student'));
    exit;
}

$maskedEmail = student_verification_mask_email($email);
$expiresAt = $challenge['used_at'] !== null || $challenge['revoked_at'] !== null
    ? 0
    : (int)$challenge['expires_at'];
$csrfToken = csrf_token();
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Verify student email · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= filemtime(APP_ROOT . '/assets/css/style.css') ?>">
<script>
window.APP_URL = <?= json_encode(APP_URL) ?>;
window.PORTAL_CONTEXT = "student";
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
            <small>Smart Campus · Student verification</small>
        </div>
    </div>
    <h1>Verify your email</h1>
    <p class="muted">Enter the six-digit code sent to <strong><?= e($maskedEmail) ?></strong> to finish signing in.</p>
    <p id="verification-feedback" class="alert" role="status" aria-live="polite" hidden></p>
    <form id="verify-form" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <div class="field">
            <label for="code">Six-digit verification code</label>
            <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code"
                   pattern="[0-9]{6}" maxlength="6" minlength="6" required autofocus
                   aria-describedby="code-help code-expiry">
            <small id="code-help" class="muted">Check your inbox and spam folder. The code can be used once.</small>
        </div>
        <p id="code-expiry" class="tiny muted" aria-live="polite"></p>
        <button id="verify-button" class="btn btn-primary" type="submit" style="width:100%">Verify and sign in</button>
    </form>
    <div class="mt">
        <button id="resend-button" class="btn btn-outline" type="button" style="width:100%">Resend code</button>
        <p id="resend-help" class="tiny muted mt" aria-live="polite"></p>
    </div>
    <form method="post" action="<?= e(portal_context_url(APP_URL . '/logout.php', 'student')) ?>" class="tiny muted mt">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <button class="btn btn-outline btn-sm" type="submit">Cancel and return to the public page</button>
    </form>
</main>
<script>
(() => {
  const form = document.getElementById('verify-form');
  const codeInput = document.getElementById('code');
  const feedback = document.getElementById('verification-feedback');
  const verifyButton = document.getElementById('verify-button');
  const resendButton = document.getElementById('resend-button');
  const expiryLabel = document.getElementById('code-expiry');
  const resendHelp = document.getElementById('resend-help');
  const csrfToken = form.querySelector('[name="csrf_token"]').value;
  const endpoint = <?= json_encode(portal_context_url(APP_URL . '/api/auth/student-verification.php', 'student'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  let expiresAt = <?= $expiresAt ?>;
  let resendAt = <?= (int)$challenge['created_at'] + 60 ?>;
  let busy = false;

  const showMessage = (message, success = false) => {
    feedback.textContent = message;
    feedback.className = `alert ${success ? 'alert-ok' : 'alert-bad'}`;
    feedback.hidden = false;
  };
  const countdown = (seconds) => {
    const value = Math.max(0, seconds);
    return `${String(Math.floor(value / 60)).padStart(2, '0')}:${String(value % 60).padStart(2, '0')}`;
  };
  const updateTimers = () => {
    const now = Math.floor(Date.now() / 1000);
    const remaining = expiresAt - now;
    expiryLabel.textContent = remaining > 0
      ? `Code expires in ${countdown(remaining)}.`
      : 'This code has expired. Request a new code to continue.';
    codeInput.disabled = remaining <= 0 || busy;
    verifyButton.disabled = remaining <= 0 || busy;
    const wait = resendAt - now;
    resendButton.disabled = wait > 0 || busy;
    resendHelp.textContent = wait > 0
      ? `You can request another code in ${countdown(wait)}.`
      : 'You can request a new code now. Only the newest code will work.';
  };
  const request = async (action, code = '') => {
    const response = await fetch(endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
      body: JSON.stringify({ action, code, csrf_token: csrfToken })
    });
    let result;
    try {
      result = await response.json();
    } catch {
      throw new Error('The server returned an invalid response. Please try again.');
    }
    if (!response.ok || !result.ok) {
      if (Number(result.retry_after) > 0) {
        resendAt = Math.max(resendAt, Math.floor(Date.now() / 1000) + Number(result.retry_after));
      }
      if (result.expired) expiresAt = 0;
      throw new Error(result.error || 'The request could not be completed.');
    }
    return result;
  };
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (busy) return;
    if (!/^[0-9]{6}$/.test(codeInput.value)) {
      showMessage('Enter all six digits. Letters and spaces are not accepted.');
      codeInput.focus();
      return;
    }
    busy = true;
    verifyButton.textContent = 'Verifying…';
    updateTimers();
    try {
      const result = await request('verify', codeInput.value);
      showMessage(result.message, true);
      window.location.assign(result.redirect);
    } catch (error) {
      showMessage(error.message);
      if (error.message && /expired|no longer valid|too many attempts/i.test(error.message)) expiresAt = 0;
    } finally {
      busy = false;
      verifyButton.textContent = 'Verify and sign in';
      updateTimers();
    }
  });
  resendButton.addEventListener('click', async () => {
    if (busy || resendButton.disabled) return;
    busy = true;
    resendButton.textContent = 'Sending…';
    updateTimers();
    try {
      const result = await request('resend');
      expiresAt = Number(result.expires_at);
      resendAt = Number(result.resend_available_at);
      codeInput.value = '';
      showMessage(result.message, true);
      codeInput.focus();
    } catch (error) {
      showMessage(error.message);
    } finally {
      busy = false;
      resendButton.textContent = 'Resend code';
      updateTimers();
    }
  });
  updateTimers();
  window.setInterval(updateTimers, 1000);
})();
</script>
</body></html>
