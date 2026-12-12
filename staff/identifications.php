<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['security'];
require_once __DIR__ . '/../middleware/role.php';
$U = current_user();
$PAGE_TITLE = 'Personnel Identification';

$stmt = $pdo->prepare(
    "SELECT d.*, reviewer.username AS reviewer_username
       FROM identification_documents d
       LEFT JOIN users reviewer ON reviewer.user_id=d.reviewer_user_id
      WHERE d.owner_user_id=? AND d.is_current=1
      ORDER BY d.document_type"
);
$stmt->execute([(int)$U['user_id']]);
$docsByType = [];
foreach ($stmt->fetchAll() as $document) $docsByType[$document['document_type']] = $document;

require __DIR__ . '/../includes/header.php';
?>
<section class="card mb">
  <div class="card-head"><h2>Campus Security Personnel Identification</h2></div>
  <p class="muted">Upload official identification for administrator verification. Only verified documents with approved directory visibility may appear to students.</p>
</section>
<div class="grid grid-2">
<?php
$types = [
  'SECURITY_PERSONNEL_ID' => ['Official personnel ID', 'Upload a clear image of your official security personnel ID.'],
  'SECURITY_AUTHORIZATION' => ['Authorization document', 'Upload an approved authorization document or certificate, if applicable.'],
  'SECURITY_SUPPORTING' => ['Supporting identification', 'Upload any additional supporting identification requested by an administrator.'],
];
foreach ($types as $type => [$title, $instruction]):
  $document = $docsByType[$type] ?? null;
  $status = $document['status'] ?? 'NOT_UPLOADED';
?>
<section class="card identification-document-card">
  <div class="card-head"><h2><?= e($title) ?></h2><span class="badge"><?= e(str_replace('_',' ', $status)) ?></span></div>
  <p class="muted"><?= e($instruction) ?></p>
  <?php if ($document): ?>
    <p class="tiny muted">Submitted <?= human_date($document['submitted_at']) ?><?= $document['reviewed_at'] ? ' · Reviewed ' . human_date($document['reviewed_at']) : '' ?></p>
    <?php if ($document['rejection_reason']): ?><div class="alert alert-bad">Reason: <?= e($document['rejection_reason']) ?></div><?php endif; ?>
    <?php if ($document['verification_notes']): ?><div class="alert alert-warn"><?= e($document['verification_notes']) ?></div><?php endif; ?>
    <a class="btn btn-outline mt" href="<?= e(APP_URL . '/api/files/identification-document.php?document_id=' . (int)$document['document_id']) ?>" target="_blank" rel="noopener">View Document</a>
  <?php endif; ?>
  <form class="js-form identification-upload-form mt" method="post"
    action="<?= e(portal_context_url(APP_URL . '/api/identifications.php', 'security')) ?>"
    enctype="multipart/form-data"
    data-endpoint="<?= e(portal_context_url(APP_URL . '/api/identifications.php', 'security')) ?>" data-reload="yes" novalidate>
    <input type="hidden" name="action" value="upload">
    <input type="hidden" name="document_type" value="<?= e($type) ?>">
    <div class="field"><label for="<?= e(strtolower($type)) ?>">Choose <?= e($title) ?></label>
      <input id="<?= e(strtolower($type)) ?>" type="file" name="document" accept=".jpg,.jpeg,.png,.webp,.pdf" required>
    </div>
    <button class="btn btn-primary" type="submit"><?= $document ? 'Replace / Resubmit' : 'Upload Document' ?></button>
    <span class="tiny muted">JPG, PNG, WEBP or PDF. Maximum <?= (int)upload_size_limit_mb() ?> MB.</span>
  </form>
</section>
<?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
