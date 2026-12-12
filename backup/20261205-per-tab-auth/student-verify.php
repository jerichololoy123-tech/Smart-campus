<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/email-verification.php';

$tabContext = tab_auth_resolve();
$hasHeaderTab = $tabContext !== null;
$sessionPending = !empty($_SESSION['student_verification_pending'])
    && (int)($_SESSION['pending_user_id'] ?? 0) > 0
    && is_string($_SESSION['student_verification_token'] ?? null)
    && preg_match('/\A[a-f0-9]{64}\z/', (string)$_SESSION['student_verification_token']);
if (PHP_SAPI !== 'cli' && !$hasHeaderTab && !$sessionPending) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html><head><meta charset="utf-8"><title>Restoring verification</title></head><body>';
    echo '<main style="padding:2rem;font-family:sans-serif">Restoring your student verification…</main>';
    echo '<script>';
    echo '(function(){';
    echo 'var key="smartCampusAuthContext";var data=null;try{data=JSON.parse(sessionStorage.getItem(key)||"null");}catch(e){data=null;}';
    echo 'if(!data||!data.token){window.location.replace(' . json_encode(portal_context_url(APP_URL . '/login.php', 'student')) . ');return;}';
    echo 'fetch(window.location.href,{credentials:"same-origin",cache:"no-store",headers:{';
    echo '"Accept":"text/html","X-Smart-Auth-Context":data.token';
    echo '}}).then(async function(r){var text=await r.text();';
    echo 'if(r.status===401||r.status===403){sessionStorage.removeItem(key);window.location.replace(' . json_encode(portal_context_url(APP_URL . '/login.php', 'student')) . ');return;}';
    echo 'if(r.ok&&text){document.open();document.write(text);document.close();}else{window.location.replace(' . json_encode(portal_context_url(APP_URL . '/login.php', 'student')) . ');}';
    echo '}).catch(function(){window.location.replace(' . json_encode(portal_context_url(APP_URL . '/login.php', 'student')) . ');});';
    echo '})();';
    echo '</script></body></html>';
    exit;
}

$userId = $tabContext !== null
    ? (int)$tabContext['pending_user_id']
    : (int)($_SESSION['pending_user_id'] ?? 0);
$challengeToken = is_string($_SESSION['student_verification_token'] ?? null)
    ? $_SESSION['student_verification_token'] : null;
if ($userId < 1) {
    header('Location: ' . portal_context_url(APP_URL . '/login.php', 'student'));
    exit;
}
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
    'SELECT challenge_type, UNIX_TIMESTAMP(expires_at) AS expires_at, UNIX_TIMESTAMP(created_at) AS created_at,
            used_at, revoked_at
       FROM email_verifications
      WHERE user_id = ? AND challenge_hash = ?
      ORDER BY verification_id DESC LIMIT 1'
);
$challengeHash = $tabContext !== null
    ? (string)$tabContext['pending_challenge_hash']
    : hash('sha256', (string)$challengeToken);
$stmt->execute([$userId, $challengeHash]);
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
$isLoginChallenge = $challenge['challenge_type'] === 'LOGIN';
$csrfToken = csrf_token();
?>
<!doctype html>
<html lang="en" data-theme-preference="system" data-theme-default="<?= e(setting('default_theme', 'light')) ?>"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $isLoginChallenge ? 'Verify your sign in' : 'Verify your Gmail address' ?> · <?= e(APP_NAME) ?></title>
<script src="<?= APP_URL ?>/assets/js/theme-init.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme-init.js') ?>"></script>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= filemtime(APP_ROOT . '/assets/css/style.css') ?>">
<script>
window.APP_URL = <?= json_encode(APP_URL) ?>;
window.PORTAL_CONTEXT = "student";
</script>
<script src="<?= APP_URL ?>/assets/js/portal-context.js?v=<?= filemtime(APP_ROOT . '/assets/js/portal-context.js') ?>"></script>
</head>
<body class="centered-page auth-page">
<?php $themeToggleClass = 'theme-toggle-floating'; require __DIR__ . '/includes/theme-toggle.php'; ?>
<main class="auth-card">
    <div class="auth-head">
        <span class="brand-mark" aria-hidden="true"><img src="<?= APP_URL ?>/image/ChatGPT%20Image%20Sep%2019,%202026,%2006_36_21%20PM.png" alt=""></span>
        <div class="institution-brand">
            <strong>North Eastern Mindanao State University</strong>
            <span>Cantilan Campus</span>
            <small>Smart Campus · Student verification</small>
        </div>
    </div>
    <h1><?= $isLoginChallenge ? 'Verify Your Sign In' : 'Verify Your Gmail Address' ?></h1>
    <p class="muted">
      <?php if ($isLoginChallenge): ?>
        We sent a six-digit security code to your registered Gmail address (<strong><?= e($maskedEmail) ?></strong>). Enter it below to continue to your Student Portal.
      <?php else: ?>
        We sent a six-digit verification code to your registered Gmail address (<strong><?= e($maskedEmail) ?></strong>). Please enter the code below to complete your registration.
      <?php endif; ?>
    </p>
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
        <button id="verify-button" class="btn btn-primary" type="submit" style="width:100%"><?= $isLoginChallenge ? 'Verify &amp; Continue' : 'Verify Email' ?></button>
    </form>
    <?php if ($isLoginChallenge): ?>
    <p class="tiny muted mt"><a href="<?= e(portal_context_url(APP_URL . '/login.php', 'student')) ?>">Back to Sign In</a></p>
    <?php endif; ?>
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
  const isLoginChallenge = <?= json_encode($isLoginChallenge) ?>;
  const verifyButtonLabel = isLoginChallenge ? 'Verify & Continue' : 'Verify Email';
  codeInput.addEventListener('input', function () {
    codeInput.value = codeInput.value.replace(/\s+/g, '').replace(/[^0-9]/g, '').slice(0, 6);
  });
  const endpoint = <?= json_encode(portal_context_url(APP_URL . '/api/auth/student-verification.php', 'student'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  let expiresAt = <?= $expiresAt ?>;
  let resendAt = <?= (int)$challenge['created_at'] + 60 ?>;
  let busy = false;
  let completed = false;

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
    codeInput.disabled = remaining <= 0 || busy || completed;
    verifyButton.disabled = remaining <= 0 || busy || completed;
    const wait = resendAt - now;
    resendButton.disabled = wait > 0 || busy || completed;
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
      completed = true;
      updateTimers();
      window.setTimeout(() => window.location.assign(result.redirect), 1500);
    } catch (error) {
      showMessage(error.message);
      if (error.message && /expired/i.test(error.message)) expiresAt = 0;
    } finally {
      if (!completed) {
        busy = false;
        verifyButton.textContent = verifyButtonLabel;
        updateTimers();
      }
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
  const refreshStatus = async () => {
    try {
      const result = await request('status');
      expiresAt = Number(result.expires_at);
      resendAt = Number(result.resend_available_at);
      updateTimers();
    } catch (error) {
      if (/expired|no longer valid|session/i.test(error.message)) {
        showMessage(error.message);
        if (/expired|no longer valid/i.test(error.message)) expiresAt = 0;
      }
    }
  };
  updateTimers();
  refreshStatus();
  window.setInterval(updateTimers, 1000);
  window.setInterval(refreshStatus, 30000);
})();
</script>
<script src="<?= APP_URL ?>/assets/js/theme.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme.js') ?>"></script>
</body></html>
