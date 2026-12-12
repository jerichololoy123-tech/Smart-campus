<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['security'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Approved claims';

$claims = $pdo->query(
    "SELECT c.claim_id, c.status, c.reviewed_at, c.identity_verification_status,
            i.name AS item_name, i.reference_code,
            s.first_name, s.last_name, s.student_number,
            reviewer.username AS staff_reviewer
       FROM claims c
       JOIN found_reports fr ON fr.found_report_id=c.found_report_id
       JOIN items i ON i.item_id=fr.item_id
       JOIN students s ON s.user_id=c.claimant_user_id
       LEFT JOIN users reviewer ON reviewer.user_id=c.reviewed_by
      WHERE c.status IN ('APPROVED','READY_FOR_RELEASE')
      ORDER BY c.reviewed_at ASC LIMIT 100"
)->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<section class="card">
  <p class="muted">Only claims approved by the Lost &amp; Found Office appear here. Campus Security verifies the claimant and physical item, then records the actual handover.</p>
  <a class="btn btn-primary" href="<?= APP_URL ?>/staff/release.php">Open handover queue</a>
</section>

<?php if (!$claims): ?>
      <div class="card empty"><h3>No approved claims</h3><p class="muted">Claims appear after the Lost &amp; Found Office approves ownership evidence.</p></div>
<?php else: ?>
  <section class="card">
    <div class="table-wrap"><table>
      <thead><tr><th>Claim</th><th>Item</th><th>Approved claimant</th><th>Staff decision</th><th>Identity verification</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($claims as $claim): ?>
        <tr>
          <td><?= e(claim_reference((int)$claim['claim_id'])) ?><br><span class="tiny muted"><?= human_date($claim['reviewed_at']) ?></span></td>
          <td><?= item_type_indicator('FOUND') ?> <?= e($claim['item_name']) ?><br><span class="tiny muted"><?= e($claim['reference_code']) ?></span></td>
          <td><?= e($claim['first_name'] . ' ' . $claim['last_name']) ?><br><span class="tiny muted"><?= e($claim['student_number']) ?></span></td>
          <td><?= e($claim['staff_reviewer'] ?: 'Staff') ?></td>
          <td><?= status_badge($claim['identity_verification_status']) ?></td>
          <td><a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/staff/claim-details.php?claim_id=<?= (int)$claim['claim_id'] ?>">Open checks</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </section>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
