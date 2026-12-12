<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../middleware/role.php';
$U = current_user();
$PAGE_TITLE = 'My profile';

$stmt = $pdo->prepare(
    "SELECT u.email, u.status AS account_status, u.created_at, s.student_id, s.student_number, s.first_name, s.last_name,
            s.program, s.year_level, s.section, s.department, s.contact_number, s.profile_picture,
            s.status AS student_status,
            siv.verification_status, siv.verification_method, siv.verified_at,
            siv.rejection_reason, siv.rejected_at,
            verifier.username AS verified_by_username,rejector.username AS rejected_by_username
       FROM users u JOIN students s ON s.user_id=u.user_id
       LEFT JOIN student_id_verifications siv ON siv.student_id=s.student_id
       LEFT JOIN users verifier ON verifier.user_id=siv.verified_by_security_id
       LEFT JOIN users rejector ON rejector.user_id=siv.rejected_by_security_id
      WHERE u.user_id=?"
);
$stmt->execute([$U['user_id']]);
$profile = $stmt->fetch();
if (!$profile) {
    http_response_code(404);
    exit('Student profile not found.');
}

$documentStmt = $pdo->prepare(
    "SELECT d.*, reviewer.username AS reviewer_username
       FROM identification_documents d
       LEFT JOIN users reviewer ON reviewer.user_id=d.reviewer_user_id
      WHERE d.owner_user_id=? AND d.is_current=1
        AND d.document_type IN ('STUDENT_ID_FRONT','COR')
      ORDER BY d.document_type"
);
$documentStmt->execute([(int)$U['user_id']]);
$identificationDocuments = [];
foreach ($documentStmt->fetchAll(PDO::FETCH_ASSOC) as $document) {
    $identificationDocuments[$document['document_type']] = $document;
}

require __DIR__ . '/../includes/header.php';
?>
<section class="card account-profile-card">
  <div class="account-profile-summary student-profile-summary">
    <span class="account-avatar account-avatar-profile" aria-hidden="true">
      <span><?= e(user_initials($U)) ?></span>
      <?php if (!empty($profile['profile_picture'])): ?>
        <img data-account-avatar src="<?= e(APP_URL . '/api/files/profile-picture.php?student_id=' . (int)$profile['student_id']) ?>" alt="">
      <?php endif; ?>
    </span>
    <div class="student-profile-summary-copy">
      <h2><?= e(trim($profile['first_name'] . ' ' . $profile['last_name'])) ?><?php if (($profile['verification_status'] ?? '') === 'VERIFIED'): ?> <span class="student-verification-check" title="Verified Student" aria-label="Verified Student">✓</span><?php endif; ?></h2>
      <p class="muted"><?= e($profile['student_number']) ?>
        <?php if (($profile['verification_status'] ?? '') === 'VERIFIED'): ?>
          <span class="student-id-check" title="Student ID verified by Campus Security" aria-label="Student ID verified">✓</span>
        <?php endif; ?>
        <?= $profile['program'] ? ' · ' . e($profile['program']) : '' ?>
        <?= $profile['year_level'] ? ' · Year ' . (int)$profile['year_level'] : '' ?></p>
      <p>Account status: <?= status_badge($profile['account_status']) ?></p>
    </div>
    <div class="student-profile-summary-actions">
      <a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(APP_URL . '/student/settings.php', $portalContext)) ?>">Settings</a>
    </div>
  </div>
</section>

<div class="grid grid-2">
  <section class="card">
    <h2>Personal information</h2>
    <table>
      <tr><th>Email address</th><td><?= e($profile['email'] ?: 'Not provided') ?></td></tr>
      <tr><th>Enrollment status</th><td><?= status_badge($profile['student_status'] ?: 'Not provided') ?></td></tr>
      <tr><th>Registered</th><td><?= human_date($profile['created_at']) ?></td></tr>
      <tr><th>Student ID Verification</th>
        <td>
          <?php if (($profile['verification_status'] ?? '') === 'VERIFIED'): ?>
            <span class="verified-badge">✓ Student ID Verified</span>
            <div class="tiny muted mt">Verified by <?= e($profile['verified_by_username'] ?: 'Campus Security') ?> on <?= human_date($profile['verified_at']) ?> · <?= e(str_replace('_', ' ', ucfirst(strtolower((string)$profile['verification_method'])))) ?></div>
          <?php elseif (($profile['verification_status'] ?? '') === 'REQUIRES_REVIEW'): ?>
            <span class="review-badge">! Verification Requires Review</span>
            <div class="tiny muted mt">Campus Security must resolve a record discrepancy before verification can continue.</div>
          <?php elseif (($profile['verification_status'] ?? '') === 'REJECTED'): ?>
            <span class="review-badge">! Student ID Verification Rejected</span>
            <div class="tiny muted mt">Rejected <?= human_date($profile['rejected_at']) ?> by <?= e($profile['rejected_by_username'] ?: 'Campus Security') ?></div>
            <div class="tiny mt"><strong>Reason:</strong> <?= e($profile['rejection_reason'] ?: 'No reason was recorded.') ?></div>
            <div class="tiny muted mt">Contact the Campus Security Office to discuss the next steps for correcting your record.</div>
            <button class="btn btn-outline btn-sm mt" type="button"
              data-post="<?= e(APP_URL) ?>/api/students/profile.php"
              data-payload='<?= e(json_encode(['action'=>'resubmit_student_id_verification'])) ?>'
              data-reload="yes"
              data-confirm="Correct your submitted information first, if needed. Resubmit this Student ID request for Campus Security review?">
              Correct and resubmit
            </button>
          <?php elseif ($profile['account_status'] !== 'ACTIVE' || $profile['student_status'] !== 'ENROLLED'): ?>
            <span class="review-badge">○ Verification Pending</span>
          <?php else: ?>
            <span class="pending-badge">○ Verification Pending</span>
            <div class="tiny muted mt">Campus Security will verify your official Student ID after email verification is complete.</div>
          <?php endif; ?>
        </td>
      </tr>
    </table>
    <p class="tiny muted mt">Your student ID and name are verified identity fields. Contact the registrar to correct them.</p>
    <p class="tiny muted">Email, contact number, and section details are not shown on public student profiles. Profile-picture visibility follows the existing authorized-report and conversation rules; anonymous reports remain protected.</p>
  </section>

  <section class="card">
    <h2>Academic and contact details</h2>
    <p class="muted">Keep your course and contact information up to date. Fields without a saved value are shown as “Not provided.”</p>
    <form class="js-form" id="studentProfileForm" data-protect-unsaved
      data-endpoint="<?= APP_URL ?>/api/students/profile.php"
      data-reset="no" data-reload="yes" enctype="multipart/form-data" novalidate>
      <div class="field"><label for="program">Course / Program</label>
        <input type="text" id="program" name="program" value="<?= e($profile['program'] ?: '') ?>"
          maxlength="100" placeholder="e.g., BS Information Technology" required></div>
      <div class="field"><label for="year_level">Year level</label>
        <select id="year_level" name="year_level" required>
          <option value="">Select year level</option>
          <?php for ($year = 1; $year <= 6; $year++): ?>
            <option value="<?= $year ?>" <?= (int)$profile['year_level'] === $year ? 'selected' : '' ?>>
              <?= $year ?><?= $year === 1 ? 'st' : ($year === 2 ? 'nd' : ($year === 3 ? 'rd' : 'th')) ?> Year
            </option>
          <?php endfor; ?>
        </select></div>
      <div class="field"><label for="section">Section (optional)</label>
        <input type="text" id="section" name="section" value="<?= e($profile['section'] ?: '') ?>"
          maxlength="60" placeholder="Not provided"></div>
      <div class="field"><label for="department">Department or college (optional)</label>
        <input type="text" id="department" name="department" value="<?= e($profile['department'] ?: '') ?>"
          maxlength="120" placeholder="Not provided"></div>
      <div class="field"><label for="contact_number">Contact number (optional)</label>
        <input type="tel" id="contact_number" name="contact_number" value="<?= e($profile['contact_number'] ?: '') ?>"
          maxlength="30" autocomplete="tel" placeholder="Not provided"></div>
      <div class="field" id="profile-picture"><label for="profile_picture">Profile picture (optional)</label>
        <input type="file" id="profile_picture" name="profile_picture"
          accept="image/jpeg,image/png,image/webp,image/gif"
          capture="environment"
          data-preview="studentProfilePicturePreview"
          data-allowed-types="image/jpeg,image/png,image/webp,image/gif"
          data-max-size-mb="<?= upload_size_limit_mb() ?>">
        <span class="tiny muted" data-file-name aria-live="polite"></span>
        <img class="student-profile-picture-preview" id="studentProfilePicturePreview"
          alt="Preview of the selected profile picture" hidden>
        <button class="btn btn-outline btn-sm mt" type="button" data-clear-file hidden>Remove selected picture</button>
        <span class="hint">Upload JPG, PNG, WEBP or GIF. The server validates image type and size before saving.</span>
      </div>
      <div class="btn-row">
        <button class="btn btn-primary" type="submit">Save profile</button>
        <button class="btn btn-outline" type="reset">Cancel</button>
      </div>
    </form>
    <?php if (!empty($profile['profile_picture'])): ?>
      <button class="btn btn-outline btn-sm mt" type="button"
        data-post="<?= e(APP_URL . '/api/students/profile.php') ?>"
        data-payload='<?= e(json_encode(["action"=>"remove_profile_picture"])) ?>'
        data-confirm="Remove your profile picture? Your initials will be shown instead.">
        Remove profile picture
      </button>
    <?php endif; ?>
  </section>
</div>

<section class="card mt" aria-labelledby="studentIdentificationDocumentsTitle">
  <h2 id="studentIdentificationDocumentsTitle">My Identification Documents</h2>
  <p class="muted">Upload or replace the documents authorized campus personnel use to verify your identity.</p>
  <div class="grid grid-2 mt">
    <?php
    $documentCards = [
      'STUDENT_ID_FRONT' => ['Student ID', 'Upload a clear picture of the front of your official school ID.'],
      'COR' => ['Certificate of Registration', 'Upload a clear and complete picture or PDF of your current COR.'],
    ];
    foreach ($documentCards as $type => [$title, $instructions]):
      $document = $identificationDocuments[$type] ?? null;
      $status = $document['status'] ?? 'NOT_UPLOADED';
    ?>
    <article class="card identification-document-card">
      <div class="card-head"><h3><?= e($title) ?></h3><span class="badge"><?= e(str_replace('_',' ', $status)) ?></span></div>
      <p class="muted"><?= e($instructions) ?></p>
      <?php if ($document): ?>
        <p class="tiny muted">Uploaded <?= human_date($document['submitted_at']) ?><?php if ($document['reviewed_at']): ?> · Reviewed <?= human_date($document['reviewed_at']) ?><?php endif; ?></p>
        <?php if ($document['rejection_reason']): ?><div class="alert alert-bad">Reason: <?= e($document['rejection_reason']) ?></div><?php endif; ?>
        <?php if ($document['verification_notes']): ?><div class="alert alert-warn"><?= e($document['verification_notes']) ?></div><?php endif; ?>
        <a class="btn btn-outline btn-sm mt" href="<?= e(APP_URL . '/api/files/identification-document.php?document_id=' . (int)$document['document_id']) ?>" target="_blank" rel="noopener">View Document</a>
      <?php else: ?>
        <div class="alert alert-warn">Not uploaded.</div>
      <?php endif; ?>
      <form class="js-form mt" method="post"
        action="<?= e(portal_context_url(APP_URL . '/api/identifications.php', 'student')) ?>"
        enctype="multipart/form-data"
        data-endpoint="<?= e(portal_context_url(APP_URL . '/api/identifications.php', 'student')) ?>" data-reload="yes" novalidate>
        <input type="hidden" name="action" value="upload">
        <input type="hidden" name="document_type" value="<?= e($type) ?>">
        <div class="field" data-image-dropzone>
          <label for="profile-<?= e(strtolower($type)) ?>"><?= $document ? 'Replace document' : 'Upload document' ?></label>
          <input type="file" id="profile-<?= e(strtolower($type)) ?>" name="document" required
            accept="<?= $type === 'COR' ? '.jpg,.jpeg,.png,.webp,.pdf,application/pdf' : '.jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp' ?>"
            <?= in_array($type, ['STUDENT_ID_FRONT','COR'], true) ? 'capture="environment"' : '' ?>
            data-preview="profile-<?= e(strtolower($type)) ?>-preview"
            data-allowed-types="<?= $type === 'COR' ? 'image/jpeg,image/png,image/webp,application/pdf' : 'image/jpeg,image/png,image/webp' ?>"
            data-max-size-mb="<?= upload_size_limit_mb() ?>">
          <span class="hint" data-file-name aria-live="polite"></span>
          <img class="preview" id="profile-<?= e(strtolower($type)) ?>-preview" alt="Preview of <?= e($title) ?>" hidden>
          <button class="btn btn-outline btn-sm mt" type="button" data-clear-file hidden>Remove selected document</button>
        </div>
        <button class="btn btn-primary btn-sm" type="submit"><?= $document ? 'Replace / Resubmit' : 'Upload Document' ?></button>
      </form>
    </article>
    <?php endforeach; ?>
  </div>
</section>

<section class="card mt">
  <h2>Account security</h2>
  <p class="muted">Password changes are managed in Settings so there is one secure workflow for your account.</p>
  <a class="btn btn-outline" href="<?= e(portal_context_url(APP_URL . '/student/settings.php#settings-security', $portalContext)) ?>">Open Security Settings</a>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
