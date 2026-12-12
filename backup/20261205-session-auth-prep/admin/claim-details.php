<?php
require_once __DIR__.'/../includes/bootstrap.php';
require_once __DIR__.'/../middleware/auth.php';
$ALLOWED_ROLES=['admin'];
require_once __DIR__.'/../middleware/role.php';

$id = filter_var($_GET['claim_id'] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    header('Location: ' . APP_URL . '/admin/claims-monitor.php');
    exit;
}

$claim = $pdo->prepare(
    "SELECT c.claim_id,c.status,c.ownership_assessment,c.decision_reason,
            c.admin_approval_status,c.identity_verification_status,
            i.name AS item_name,i.reference_code AS item_reference,
            s.first_name,s.last_name,s.student_number
       FROM claims c
       JOIN found_reports fr ON fr.found_report_id=c.found_report_id
       JOIN items i ON i.item_id=fr.item_id
       JOIN students s ON s.user_id=c.claimant_user_id
      WHERE c.claim_id=?"
);
$claim->execute([(int)$id]);
$row=$claim->fetch();
$evidence = [];
if ($row) {
    $evidenceStmt = $pdo->prepare(
        "SELECT ce.type, ce.file_reference, ce.notes, ce.created_at,
                fm.original_name, fm.mime_type
           FROM claim_evidence ce
           LEFT JOIN file_metadata fm ON fm.file_reference=ce.file_reference
          WHERE ce.claim_id=? ORDER BY ce.evidence_id"
    );
    $evidenceStmt->execute([(int)$id]);
    $evidence = $evidenceStmt->fetchAll();
}
$PAGE_TITLE='Claim exception review';
require __DIR__.'/../includes/header.php';
?>
<section class="card">
  <?php if (!$row): ?>
    <h2>Claim not found</h2>
  <?php else: ?>
    <div class="card-head">
      <div><h2><?= e(claim_reference((int)$id)) ?> · <?= e($row['item_name']) ?></h2><p class="muted"><?= e($row['item_reference']) ?> · <?= e($row['first_name'].' '.$row['last_name']) ?> · <?= e($row['student_number']) ?></p></div>
      <?= status_badge($row['status']) ?>
    </div>
    <p><strong>Ownership status:</strong> <?= status_badge($row['ownership_assessment']) ?></p>
    <p><strong>Staff decision reason:</strong> <?= e($row['decision_reason'] ?: 'Not recorded') ?></p>
    <p><strong>Identity:</strong> <?= status_badge($row['identity_verification_status']) ?></p>
    <h3>Ownership evidence</h3>
    <?php
      $hasEvidencePhoto = false;
      foreach ($evidence as $entry):
        if (!$entry['file_reference']) continue;
        $evidenceUrl = APP_URL . '/api/files/evidence.php?ref=' . urlencode($entry['file_reference']);
        $isImage = in_array(strtolower((string)$entry['mime_type']), ['image/jpeg','image/png','image/webp','image/gif'], true);
        if ($isImage) $hasEvidencePhoto = true;
    ?>
      <?php if ($isImage): ?>
        <img src="<?= e($evidenceUrl) ?>" alt="Supporting claim evidence"
             class="claim-evidence-preview" loading="lazy">
      <?php endif; ?>
      <p><a href="<?= e($evidenceUrl) ?>" target="_blank" rel="noopener">Open supporting evidence</a>
        <?php if ($entry['original_name']): ?> · <?= e($entry['original_name']) ?><?php endif; ?>
        <?php if ($entry['created_at']): ?> · Uploaded <?= e(human_date($entry['created_at'])) ?><?php endif; ?>
      </p>
    <?php endforeach; ?>
    <?php if (!$hasEvidencePhoto): ?><p class="tiny muted">No photograph submitted.</p><?php endif; ?>
    <div class="alert alert-info">This page is read-only for operational claim data. Administrative exceptions are tracked separately and do not change Staff ownership or handover responsibilities.</div>
    <div class="btn-row">
      <a class="btn btn-primary" href="<?= APP_URL ?>/admin/next-stage-approval.php?claim=<?= (int)$id ?>">Open Administrative Oversight</a>
      <a class="btn btn-outline" href="<?= APP_URL ?>/admin/claims-monitor.php">Back to claims monitoring</a>
    </div>
  <?php endif;?>
</section>
<?php require __DIR__.'/../includes/footer.php'; ?>
