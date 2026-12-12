<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../middleware/role.php';
$U = current_user();
$PAGE_TITLE = 'My Identification';

$documents = $pdo->prepare(
    "SELECT d.*, reviewer.username AS reviewer_username
       FROM identification_documents d
       LEFT JOIN users reviewer ON reviewer.user_id=d.reviewer_user_id
      WHERE d.owner_user_id=? AND d.is_current=1
      ORDER BY d.document_type"
);
$documents->execute([(int)$U['user_id']]);
$docsByType = [];
foreach ($documents->fetchAll() as $document) {
    $docsByType[$document['document_type']] = $document;
}
$officers = $pdo->prepare(
    "SELECT u.user_id,u.display_name,u.username,u.profile_picture,d.document_id,d.reviewed_at,d.verification_notes
       FROM users u
       JOIN roles r ON r.role_id=u.role_id
       JOIN identification_documents d
         ON d.owner_user_id=u.user_id
        AND d.is_current=1
        AND d.status='VERIFIED'
        AND d.visibility='STUDENT_DIRECTORY'
        AND d.document_type='SECURITY_PERSONNEL_ID'
      WHERE r.role_name='security' AND u.status='ACTIVE'
      ORDER BY u.display_name,u.username"
);
$officers->execute();
$officerRows = $officers->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="grid grid-2 mb">
  <?php
  $types = [
      'STUDENT_ID_FRONT' => ['Student ID - Front', 'Upload a clear picture of the front of your official Student ID.'],
      'STUDENT_ID_BACK' => ['Student ID - Back', 'Optional: upload the back of your official Student ID.'],
      'COR' => ['Certificate of Registration', 'Upload a clear and complete picture or PDF of your current Certificate of Registration.'],
  ];
  foreach ($types as $type => [$title, $instruction]):
      $document = $docsByType[$type] ?? null;
      $status = $document['status'] ?? 'NOT_UPLOADED';
      $replacementBlocked = $document && in_array($status, ['PENDING','UPLOADED','UNDER_REVIEW'], true);
  ?>
  <section class="card identification-document-card">
    <div class="card-head"><h2><?= e($title) ?></h2><span class="badge badge-<?= e(strtolower(str_replace('_','-',$status))) ?>"><?= e(str_replace('_',' ', $status)) ?></span></div>
    <p class="muted"><?= e($instruction) ?></p>
    <?php if ($document): ?>
      <p class="tiny muted">Submitted <?= human_date($document['submitted_at']) ?><?= $document['reviewed_at'] ? ' · Reviewed ' . human_date($document['reviewed_at']) : '' ?></p>
      <?php if ($document['rejection_reason']): ?><div class="alert alert-bad">Reason: <?= e($document['rejection_reason']) ?></div><?php endif; ?>
      <?php if ($document['verification_notes']): ?><div class="alert alert-warn"><?= e($document['verification_notes']) ?></div><?php endif; ?>
      <div class="btn-row mt">
        <a class="btn btn-outline" href="<?= e(APP_URL . '/api/files/identification-document.php?document_id=' . (int)$document['document_id']) ?>" target="_blank" rel="noopener">View Document</a>
        <details><summary>Verification details</summary>
          <p><strong>Uploaded:</strong> <?= human_date($document['submitted_at']) ?></p>
          <p><strong>Status:</strong> <?= e(str_replace('_',' ', $status)) ?></p>
          <?php if ($document['reviewed_at']): ?><p><strong>Reviewed:</strong> <?= human_date($document['reviewed_at']) ?><?= $document['reviewer_username'] ? ' by ' . e($document['reviewer_username']) : '' ?></p><?php endif; ?>
          <?php if ($document['academic_year'] && $document['semester']): ?><p><strong>Academic period:</strong> <?= e($document['academic_year']) ?> · <?= e($document['semester']) ?></p><?php endif; ?>
        </details>
      </div>
    <?php endif; ?>
    <form class="js-form identification-upload-form mt" method="post"
          action="<?= e(portal_context_url(APP_URL . '/api/identifications.php', 'student')) ?>"
          enctype="multipart/form-data"
          data-endpoint="<?= e(portal_context_url(APP_URL . '/api/identifications.php', 'student')) ?>"
          data-reload="yes" novalidate>
      <input type="hidden" name="action" value="upload">
      <input type="hidden" name="document_type" value="<?= e($type) ?>">
      <?php if ($replacementBlocked): ?>
        <div class="alert alert-warn">This document is currently pending or under review and cannot be replaced until the reviewer makes a decision.</div>
      <?php endif; ?>
      <?php if ($type === 'COR'): ?>
        <div class="form-grid">
          <div class="field"><label for="academic-year-<?= e(strtolower($type)) ?>">Academic year</label><input id="academic-year-<?= e(strtolower($type)) ?>" name="academic_year" pattern="\d{4}-\d{4}" placeholder="2026-2027" value="<?= e($document['academic_year'] ?? '') ?>" required></div>
          <div class="field"><label for="semester-<?= e(strtolower($type)) ?>">Semester</label><select id="semester-<?= e(strtolower($type)) ?>" name="semester" required><option value="">Select semester</option><?php foreach (['First Semester','Second Semester','Summer'] as $semester): ?><option value="<?= e($semester) ?>"<?= ($document['semester'] ?? '') === $semester ? ' selected' : '' ?>><?= e($semester) ?></option><?php endforeach; ?></select></div>
        </div>
      <?php endif; ?>
      <div class="field"><label for="document-<?= e(strtolower($type)) ?>">Choose <?= e($title) ?></label>
        <input id="document-<?= e(strtolower($type)) ?>" type="file" name="document" accept=".jpg,.jpeg,.png,.webp<?php if ($type === 'COR'): ?>,.pdf<?php endif; ?>" <?php if ($type !== 'COR' || $type === 'STUDENT_ID_FRONT'): ?>capture="environment"<?php endif; ?> data-preview="documentPreview<?= e(strtolower($type)) ?>" data-allowed-types="image/jpeg,image/png,image/webp<?php if ($type === 'COR'): ?>,application/pdf<?php endif; ?>" data-max-size-mb="<?= upload_size_limit_mb() ?>" required <?= $replacementBlocked ? 'disabled' : '' ?>>
        <img class="preview" id="documentPreview<?= e(strtolower($type)) ?>" alt="Preview of <?= e($title) ?>" hidden>
        <span class="tiny muted" data-file-name aria-live="polite"></span>
        <button class="btn btn-outline btn-sm mt" type="button" data-clear-file hidden>Remove selected document</button>
      </div>
      <button class="btn btn-primary" type="submit" <?= $replacementBlocked ? 'disabled' : '' ?>><?= $document ? 'Replace / Resubmit' : 'Upload Document' ?></button>
      <span class="tiny muted">JPG, PNG or WEBP; PDF also supported for COR. Maximum <?= (int)upload_size_limit_mb() ?> MB.</span>
    </form>
  </section>
  <?php endforeach; ?>
</div>

<section class="card mt" aria-labelledby="securityDirectoryTitle">
  <div class="card-head"><h2 id="securityDirectoryTitle">Verify Campus Security</h2></div>
  <?php if (!$officerRows): ?>
    <div class="empty"><h3>No verified security personnel are currently listed</h3></div>
  <?php else: ?>
    <div class="grid grid-3">
      <?php foreach ($officerRows as $officer): ?>
        <article class="card">
          <h3><?= e($officer['display_name'] ?: $officer['username']) ?></h3>
          <p class="muted">Campus Security personnel · Verified<?= $officer['reviewed_at'] ? ' ' . human_date($officer['reviewed_at']) : '' ?></p>
          <?php if ($officer['verification_notes']): ?><p class="tiny"><?= e($officer['verification_notes']) ?></p><?php endif; ?>
          <a class="btn btn-outline" href="<?= e(APP_URL . '/api/files/identification-document.php?document_id=' . (int)$officer['document_id']) ?>" target="_blank" rel="noopener">View Verified Security ID</a>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
