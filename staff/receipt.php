<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['security'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Physical handover receipt';

$releaseId = filter_var($_GET['release_id'] ?? null, FILTER_VALIDATE_INT);
$stmt = $pdo->prepare(
    "SELECT rt.release_id, rt.claim_id, rt.item_id, rt.student_id, rt.staff_user_id,
            rt.released_at, rt.remarks, rt.student_acknowledged, i.name AS item_name, i.reference_code, i.description,
            s.first_name, s.last_name, s.student_number, s.program,
            u.username AS officer_username, u.email AS officer_email,
            (SELECT iv.result FROM identity_verifications iv
              JOIN users iu ON iu.user_id=iv.verifier_user_id JOIN roles ir ON ir.role_id=iu.role_id
              WHERE iv.claim_id=rt.claim_id AND ir.role_name='security' ORDER BY iv.verified_at DESC LIMIT 1) AS identity_result,
            (SELECT iv.verified_at FROM identity_verifications iv
              JOIN users iu ON iu.user_id=iv.verifier_user_id JOIN roles ir ON ir.role_id=iu.role_id
              WHERE iv.claim_id=rt.claim_id AND ir.role_name='security' ORDER BY iv.verified_at DESC LIMIT 1) AS identity_at,
            (SELECT iv.result FROM item_verifications iv
              JOIN users iu ON iu.user_id=iv.verifier_user_id JOIN roles ir ON ir.role_id=iu.role_id
              WHERE iv.claim_id=rt.claim_id AND ir.role_name='security'
              ORDER BY iv.verified_at DESC, iv.item_verification_id DESC LIMIT 1) AS item_result,
            (SELECT iv.verified_at FROM item_verifications iv
              JOIN users iu ON iu.user_id=iv.verifier_user_id JOIN roles ir ON ir.role_id=iu.role_id
              WHERE iv.claim_id=rt.claim_id AND ir.role_name='security'
              ORDER BY iv.verified_at DESC, iv.item_verification_id DESC LIMIT 1) AS item_at
       FROM release_transactions rt
       JOIN items i ON i.item_id=rt.item_id
       JOIN students s ON s.student_id=rt.student_id
       JOIN users u ON u.user_id=rt.staff_user_id
      WHERE rt.release_id=?"
);
$stmt->execute([$releaseId ?: 0]);
$record = $stmt->fetch();
if (!$record) {
    http_response_code(404);
}
require __DIR__ . '/../includes/header.php';
?>
<?php if (!$record): ?>
  <div class="card empty"><h2>Receipt not found</h2><p class="muted">A receipt is available only for an actual saved handover.</p>
    <a class="btn btn-outline" href="<?= APP_URL ?>/staff/handover-history.php">Open handover history</a></div>
<?php else: ?>
  <div class="card handover-receipt" style="max-width:850px;margin:0 auto">
    <div class="btn-row" style="justify-content:flex-end"><button class="btn btn-outline" type="button" onclick="window.print()">Print receipt</button></div>
    <header style="text-align:center;border-bottom:2px solid var(--line);padding:1rem 0">
      <h1>SMART CAMPUS LOST &amp; FOUND AND IDENTIFICATION SYSTEM</h1>
      <p class="muted">CAMPUS SECURITY – PHYSICAL ITEM HANDOVER RECEIPT</p>
    </header>
    <table class="mt">
      <tr><th>Transaction</th><td>REL-<?= str_pad((string)$record['release_id'], 6, '0', STR_PAD_LEFT) ?></td></tr>
      <tr><th>Claim</th><td><?= e(claim_reference((int)$record['claim_id'])) ?></td></tr>
      <tr><th>Item ID</th><td><?= (int)$record['item_id'] ?></td></tr>
      <tr><th>Item</th><td><?= e($record['item_name']) ?> (<?= e($record['reference_code']) ?>)</td></tr>
      <tr><th>Description</th><td><?= e($record['description'] ?: '—') ?></td></tr>
      <tr><th>Receiving student</th><td><?= e($record['first_name'] . ' ' . $record['last_name']) ?> · <?= e($record['student_number']) ?></td></tr>
      <tr><th>Releasing officer</th><td><?= e(display_name(['username' => $record['officer_username'], 'first_name' => '', 'last_name' => ''])) ?></td></tr>
      <tr><th>Handover date and time</th><td><?= human_date($record['released_at']) ?></td></tr>
      <tr><th>Identity verification</th><td><?= e($record['identity_result'] ?: 'Not recorded') ?><?= $record['identity_at'] ? ' · ' . human_date($record['identity_at']) : '' ?></td></tr>
      <tr><th>Item verification</th><td><?= e($record['item_result'] ?: 'Not recorded') ?><?= $record['item_at'] ? ' · ' . human_date($record['item_at']) : '' ?></td></tr>
      <tr><th>Handover notes</th><td><?= e($record['remarks'] ?: '—') ?></td></tr>
      <tr><th>Student acknowledged receipt</th><td><?= $record['student_acknowledged'] ? 'Yes' : 'Not recorded' ?></td></tr>
    </table>
    <div class="grid grid-2 mt" style="padding-top:2rem">
      <p>Receiving Student Signature: __________________________</p>
      <p>Releasing Security Officer: __________________________</p>
      <p>Date: __________________________</p>
    </div>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
