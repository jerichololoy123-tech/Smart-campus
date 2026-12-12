<?php
require_once __DIR__ . '/includes/bootstrap.php';

$authenticated = current_user();
$userId = $authenticated ? (int)$authenticated['user_id']
    : (int)($_SESSION['student_onboarding_user_id'] ?? 0);
$expiresAt = (int)($_SESSION['student_onboarding_expires_at'] ?? 0);
if ($userId < 1 || (!$authenticated && $expiresAt < time())) {
    unset($_SESSION['student_onboarding_user_id'], $_SESSION['student_onboarding_expires_at']);
    header('Location: ' . portal_context_url(APP_URL . '/login.php', 'student'));
    exit;
}

$stmt = $pdo->prepare(
    "SELECT u.email,u.status AS account_status,u.email_verified_at,
            s.student_number,s.first_name,s.last_name,s.status AS student_status,
            s.registration_approval_status,
            siv.verification_status,siv.verification_method,siv.verified_at,
            siv.rejection_reason,siv.rejected_at,
            verifier.username AS verifier_username,rejector.username AS rejector_username
       FROM users u
       JOIN roles r ON r.role_id=u.role_id AND r.role_name='student'
       JOIN students s ON s.user_id=u.user_id
       LEFT JOIN student_id_verifications siv ON siv.student_id=s.student_id
       LEFT JOIN users verifier ON verifier.user_id=siv.verified_by_security_id
       LEFT JOIN users rejector ON rejector.user_id=siv.rejected_by_security_id
      WHERE u.user_id=?"
);
$stmt->execute([$userId]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$student) {
    unset($_SESSION['student_onboarding_user_id'], $_SESSION['student_onboarding_expires_at']);
    header('Location: ' . portal_context_url(APP_URL . '/login.php', 'student'));
    exit;
}

$csrfToken = csrf_token();
$verificationStatus = (string)($student['verification_status'] ?? 'PENDING');
$accessState = student_portal_access_state([
    'account_status' => $student['account_status'],
    'student_status' => $student['student_status'],
    'registration_approval_status' => $student['registration_approval_status'],
    'email_verified_at' => $student['email_verified_at'],
    'student_id_verification_status' => $verificationStatus,
]);
?>
<!doctype html>
<html lang="en" data-theme-preference="system" data-theme-default="<?= e(setting('default_theme', 'light')) ?>">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Student account status · <?= e(APP_NAME) ?></title>
<script src="<?= APP_URL ?>/assets/js/theme-init.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme-init.js') ?>"></script>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= filemtime(APP_ROOT . '/assets/css/style.css') ?>">
<script>window.APP_URL=<?= json_encode(APP_URL) ?>;window.CSRF=<?= json_encode($csrfToken) ?>;window.PORTAL_CONTEXT="student";</script>
<script src="<?= APP_URL ?>/assets/js/portal-context.js?v=<?= filemtime(APP_ROOT . '/assets/js/portal-context.js') ?>"></script>
</head>
<body class="centered-page auth-page">
<?php $themeToggleClass = 'theme-toggle-floating'; require __DIR__ . '/includes/theme-toggle.php'; ?>
<main class="auth-card student-onboarding-status" aria-labelledby="student-status-heading">
  <div class="auth-head">
    <span class="brand-mark" aria-hidden="true"><img src="<?= APP_URL ?>/image/ChatGPT%20Image%20Sep%2019,%202026,%2006_36_21%20PM.png" alt=""></span>
    <div class="institution-brand">
      <strong>North Eastern Mindanao State University</strong>
      <span>Cantilan Campus</span>
      <small>Smart Campus · Student account status</small>
    </div>
  </div>
  <h1 id="student-status-heading">Your verification status</h1>
  <p class="muted"><?= e(trim($student['first_name'] . ' ' . $student['last_name'])) ?> · Student ID <?= e($student['student_number']) ?></p>

  <ol class="verification-progress">
    <li class="<?= $student['email_verified_at'] ? 'is-complete' : '' ?>"><strong>Email verification</strong><span><?= $student['email_verified_at'] ? 'Complete' : 'Pending' ?></span></li>
    <li class="<?= $verificationStatus === 'VERIFIED' ? 'is-complete' : '' ?>">
      <strong>Campus Security Student ID verification</strong>
      <?php if ($verificationStatus === 'VERIFIED'): ?>
        <span>Verified<?= $student['verified_at'] ? ' · ' . e(human_date($student['verified_at'])) : '' ?></span>
        <small>Verified by <?= e($student['verifier_username'] ?: 'Campus Security') ?></small>
      <?php elseif ($verificationStatus === 'REJECTED'): ?>
        <span>Rejected<?= $student['rejected_at'] ? ' · ' . e(human_date($student['rejected_at'])) : '' ?></span>
        <small>Rejected by <?= e($student['rejector_username'] ?: 'Campus Security') ?><?= $student['rejected_at'] ? ' · ' . e(human_date($student['rejected_at'])) : '' ?></small>
        <small>Reason: <?= e($student['rejection_reason'] ?: 'No reason was recorded.') ?></small>
        <small>Contact the Campus Security Office to discuss the next steps for correcting your record.</small>
      <?php elseif ($verificationStatus === 'REQUIRES_REVIEW'): ?>
        <span>Requires record review</span>
        <small>Campus Security must resolve a record discrepancy before verification can continue.</small>
      <?php else: ?>
        <span>Awaiting Student ID verification</span>
        <small>Visit the Campus Security Office or wait for an institutional database match.</small>
      <?php endif; ?>
    </li>
  </ol>

  <?php if ($accessState === 'ACCOUNT_REJECTED'): ?>
    <div class="alert alert-bad" role="alert">Your student registration was rejected. Contact the university office for assistance.</div>
  <?php elseif ($accessState === 'ACCOUNT_SUSPENDED'): ?>
    <div class="alert alert-bad" role="alert">Your account is currently suspended. Contact the Smart Campus administrator.</div>
  <?php elseif ($accessState === 'ACCOUNT_NOT_ACTIVE'): ?>
    <div class="alert alert-bad" role="alert">Your account is currently inactive. Contact the Smart Campus administrator.</div>
  <?php elseif ($accessState === 'EMAIL_NOT_VERIFIED'): ?>
    <div class="alert alert-warn" role="status">Verify your email address before signing in to the Student Portal.</div>
  <?php elseif ($accessState === 'UNDER_REVIEW'): ?>
    <div class="alert alert-warn" role="status"><strong>Your Documents Are Being Reviewed</strong><br>Your submitted information is currently being checked by the administration.</div>
  <?php elseif ($accessState === 'RESUBMISSION_REQUIRED'): ?>
    <div class="alert alert-warn" role="status"><strong>Please Submit a Corrected Document</strong><br>Upload a replacement School ID or Certificate of Registration.</div>
    <form class="js-form identification-upload-form mt" method="post"
      action="<?= e(portal_context_url(APP_URL . '/api/identifications.php', 'student')) ?>"
      enctype="multipart/form-data"
      data-endpoint="<?= e(portal_context_url(APP_URL . '/api/identifications.php', 'student')) ?>" data-reload="yes" novalidate>
      <input type="hidden" name="action" value="upload">
      <div class="field"><label for="resubmission-document-type">Document type</label>
        <select id="resubmission-document-type" name="document_type" required>
          <option value="STUDENT_ID_FRONT">School ID</option>
          <option value="COR">Certificate of Registration (COR)</option>
        </select></div>
      <div class="field"><label for="resubmission-document">Corrected document</label>
        <input id="resubmission-document" type="file" name="document" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" capture="environment" required></div>
      <button class="btn btn-primary" type="submit">Submit Corrected Document</button>
    </form>
  <?php elseif ($accessState === 'REGISTRATION_PENDING'): ?>
    <div class="alert alert-warn" role="status"><strong>Your Account Is Awaiting Verification</strong><br>Your registration was submitted. Your school document is waiting for administrator review. Protected Student Portal features are unavailable until approval.</div>
  <?php elseif ($accessState === 'ELIGIBLE'): ?>
    <div class="alert alert-ok" role="status">All required checks are complete. Sign in again to access the Student Portal.</div>
  <?php elseif ($verificationStatus === 'REJECTED'): ?>
    <div class="alert alert-bad" role="alert">Your Student ID verification was rejected. Contact the Campus Security Office for assistance.</div>
  <?php else: ?>
    <p class="tiny muted">Email confirmation and Campus Security Student ID verification are required for Student Portal access.</p>
  <?php endif; ?>

  <div class="btn-row mt">
    <form method="post" action="<?= e(portal_context_url(APP_URL . '/logout.php', 'student')) ?>">
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <button class="btn btn-primary" type="submit">Return to sign in</button>
    </form>
  </div>
</main>
<script src="<?= APP_URL ?>/assets/js/theme.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme.js') ?>"></script>
<script src="<?= APP_URL ?>/assets/js/app.js?v=<?= filemtime(APP_ROOT . '/assets/js/app.js') ?>"></script>
</body>
</html>
