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
        s.security_account_status,s.security_account_decided_at,
        s.security_account_rejection_reason,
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
$verificationSnapshot = student_verification_snapshot($pdo, $userId);
$verificationStatus = (string)$verificationSnapshot['student_id_review_status'];
$requiredDocumentStatus = (string)$verificationSnapshot['required_document_status'];
$documents = array_values($verificationSnapshot['documents']);
$accessState = student_portal_access_state([
    'account_status' => $student['account_status'],
    'student_status' => $student['student_status'],
    'security_account_status' => $student['security_account_status'],
    'email_verified_at' => $student['email_verified_at'],
    'student_id_verification_status' => $verificationStatus,
    'required_document_status' => $requiredDocumentStatus,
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
      <?php elseif (in_array($verificationStatus, ['MISMATCH','NEEDS_MANUAL_REVIEW','UNDER_REVIEW'], true)): ?>
        <span>Mismatch / record review required</span>
        <small><?= $verificationSnapshot['mismatch_reasons'] ? e(implode(' · ', $verificationSnapshot['mismatch_reasons'])) : 'Campus Security must resolve a record discrepancy before verification can continue.' ?></small>
      <?php else: ?>
        <span>Awaiting Student ID verification</span>
        <small>Visit the Campus Security Office or wait for an institutional database match.</small>
      <?php endif; ?>
    </li>
    <li class="<?= $requiredDocumentStatus === 'VERIFIED' ? 'is-complete' : '' ?>">
      <strong>School document review</strong>
      <span><?= e(str_replace('_', ' ', ucfirst(strtolower($requiredDocumentStatus)))) ?></span>
      <?php if ($documents): ?>
        <ul>
          <?php foreach ($documents as $document): ?>
            <li><?= e(str_replace('_', ' ', $document['document_type'])) ?>:
              <?= e(str_replace('_', ' ', ucfirst(strtolower($document['status'])))) ?>
              <?php if ($document['rejection_reason']): ?>
                — <?= e($document['rejection_reason']) ?>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <small>Submit a Student ID Front or Certificate of Registration (COR). The current registration policy requires at least one of those documents to be verified.</small>
      <?php endif; ?>
    </li>
    <li class="<?= $student['security_account_status'] === 'APPROVED' ? 'is-complete' : '' ?>">
      <strong>Campus Security account approval</strong>
      <span><?= e(str_replace('_', ' ', ucfirst(strtolower($student['security_account_status'])))) ?></span>
      <?php if ($student['security_account_decided_at']): ?>
        <small>Last decision <?= e(human_date($student['security_account_decided_at'])) ?></small>
      <?php endif; ?>
      <?php if ($student['security_account_rejection_reason']): ?>
        <small>Reason: <?= e($student['security_account_rejection_reason']) ?></small>
      <?php endif; ?>
    </li>
  </ol>

  <?php if ($accessState === 'ACCOUNT_REJECTED'): ?>
    <div class="alert alert-bad" role="alert">Campus Security did not approve account access. Contact the Campus Security Office for assistance.</div>
  <?php elseif ($accessState === 'ACCOUNT_SUSPENDED'): ?>
    <div class="alert alert-bad" role="alert">Your account is currently suspended. Contact the Smart Campus administrator.</div>
  <?php elseif ($accessState === 'ACCOUNT_NOT_ACTIVE'): ?>
    <div class="alert alert-bad" role="alert">Your account is currently inactive. Contact the Smart Campus administrator.</div>
  <?php elseif ($accessState === 'EMAIL_NOT_VERIFIED'): ?>
    <div class="alert alert-warn" role="status">Verify your email address before signing in to the Student Portal.</div>
  <?php elseif ($accessState === 'UNDER_REVIEW'): ?>
    <div class="alert alert-warn" role="status">
      <strong>Your Student ID record needs review</strong><br>
      <?= $verificationSnapshot['mismatch_reasons'] ? e(implode(' · ', $verificationSnapshot['mismatch_reasons'])) : 'Campus Security must resolve a record discrepancy before verification can continue.' ?>
    </div>
    <form class="js-form identification-upload-form mt" method="post"
      action="<?= e(portal_context_url(APP_URL . '/api/identifications.php', 'student')) ?>"
      enctype="multipart/form-data"
      data-endpoint="<?= e(portal_context_url(APP_URL . '/api/identifications.php', 'student')) ?>" data-reload="yes" novalidate>
      <input type="hidden" name="action" value="upload">
      <input type="hidden" name="document_type" value="STUDENT_ID_FRONT">
      <div class="field"><label for="mismatch-document">Corrected Student ID image</label>
      <input id="mismatch-document" type="file" name="document" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" capture="environment" required></div>
      <button class="btn btn-primary" type="submit">Upload Corrected Student ID</button>
    </form>
    <button class="btn btn-outline mt" type="button"
      data-post="<?= e(APP_URL) ?>/api/students/profile.php"
      data-payload='<?= e(json_encode(['action' => 'resubmit_student_id_verification'])) ?>'
      data-reload="yes"
      data-confirm="Submit the corrected record for Campus Security review again?">
      Resubmit for Review
    </button>
  <?php elseif (in_array($accessState, ['RESUBMISSION_REQUIRED', 'DOCUMENTS_INCOMPLETE'], true)
      || $verificationStatus === 'REJECTED'): ?>
    <div class="alert alert-warn" role="status">
      <?php if ($verificationStatus === 'REJECTED'): ?>
        <strong>Correct your Student ID submission</strong><br>Upload the corrected Student ID Front, then request Campus Security review again.
      <?php elseif ($accessState === 'RESUBMISSION_REQUIRED'): ?>
        <strong>Please Submit a Corrected Document</strong><br>Upload a replacement Student ID Front or Certificate of Registration.
      <?php else: ?>
        <strong>School documents are required</strong><br>Submit a Student ID Front or Certificate of Registration to begin administrator review.
      <?php endif; ?>
    </div>
    <form class="js-form identification-upload-form mt" method="post"
      action="<?= e(portal_context_url(APP_URL . '/api/identifications.php', 'student')) ?>"
      enctype="multipart/form-data"
      data-endpoint="<?= e(portal_context_url(APP_URL . '/api/identifications.php', 'student')) ?>" data-reload="yes" novalidate>
      <input type="hidden" name="action" value="upload">
      <div class="field"><label for="resubmission-document-type">Document type</label>
        <select id="resubmission-document-type" name="document_type" required>
          <?php if ($verificationStatus === 'REJECTED'): ?>
            <option value="STUDENT_ID_FRONT">Student ID Front</option>
          <?php else: ?>
            <option value="STUDENT_ID_FRONT">Student ID Front</option>
            <option value="COR">Certificate of Registration (COR)</option>
          <?php endif; ?>
        </select></div>
      <div class="field"><label for="resubmission-document">Corrected document</label>
      <input id="resubmission-document" type="file" name="document" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" capture="environment" required></div>
      <button class="btn btn-primary" type="submit"><?= $verificationStatus === 'REJECTED' ? 'Upload Corrected Student ID' : 'Submit Corrected Document' ?></button>
    </form>
    <?php if ($verificationStatus === 'REJECTED'): ?>
      <button class="btn btn-outline mt" type="button"
        data-post="<?= e(APP_URL) ?>/api/students/profile.php"
        data-payload='<?= e(json_encode(['action' => 'resubmit_student_id_verification'])) ?>'
        data-reload="yes"
        data-confirm="Correct your submitted information first, if needed. Resubmit this Student ID request for Campus Security review?">
        Correct and resubmit Student ID
      </button>
    <?php endif; ?>
  <?php elseif ($accessState === 'DOCUMENTS_PENDING'): ?>
    <div class="alert alert-warn" role="status"><strong>School document review is pending</strong><br>Your required Student ID Front or COR must be verified by an Administrator.</div>
  <?php elseif ($accessState === 'SECURITY_STUDENT_ID_PENDING'): ?>
    <div class="alert alert-warn" role="status"><strong>Campus Security Student ID verification is pending</strong><br>Your Student ID must be verified separately from school document review.</div>
  <?php elseif ($accessState === 'SECURITY_ACCOUNT_PENDING'): ?>
    <div class="alert alert-warn" role="status"><strong>Awaiting Campus Security account approval</strong><br>Your email, Student ID, and required school document checks are complete. Campus Security must approve account access.</div>
  <?php elseif ($accessState === 'ELIGIBLE'): ?>
    <div class="alert alert-ok" role="status">All required checks are complete. Sign in again to access the Student Portal.</div>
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
<script>
const verificationType = document.getElementById('resubmission-document-type');
const verificationFile = document.getElementById('resubmission-document');
if (verificationType && verificationFile) {
  const updateVerificationFileTypes = function() {
    verificationFile.accept = verificationType.value === 'COR'
      ? '.jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf'
      : '.jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp';
  };
  verificationType.addEventListener('change', updateVerificationFileTypes);
  updateVerificationFileTypes();
}
</script>
<script src="<?= APP_URL ?>/assets/js/theme.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme.js') ?>"></script>
<script src="<?= APP_URL ?>/assets/js/app.js?v=<?= filemtime(APP_ROOT . '/assets/js/app.js') ?>"></script>
</body>
</html>
