<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Reports & analytics';

$one = fn(string $sql) => (int)$pdo->query($sql)->fetchColumn();
$lost = $one("SELECT COUNT(*) FROM lost_reports");
$found = $one("SELECT COUNT(*) FROM found_reports");
$returned = $one("SELECT COUNT(*) FROM release_transactions");
$claims = $one("SELECT COUNT(*) FROM claims");
$approved = $one("SELECT COUNT(*) FROM claims WHERE status IN ('READY_FOR_RELEASE','COMPLETED','RELEASED')");
$avgScore = (float)$pdo->query("SELECT COALESCE(AVG(score),0) FROM matches")->fetchColumn();
$avgHours = (float)$pdo->query(
  "SELECT COALESCE(AVG(TIMESTAMPDIFF(HOUR, c.created_at, c.reviewed_at)),0)
     FROM claims c WHERE c.reviewed_at IS NOT NULL")->fetchColumn();

$matchOutcome = $pdo->query("SELECT status, COUNT(*) n FROM matches GROUP BY status")->fetchAll();
$staffWork = $pdo->query(
  "SELECT u.username,
          SUM(a.action IN ('CLAIM_APPROVED','CLAIM_REJECTED','CLAIM_MORE_INFO')) AS decisions,
          SUM(a.action = 'IDENTITY_VERIFIED') AS id_checks,
          SUM(a.action = 'ITEM_RELEASED') AS releases
     FROM audit_logs a JOIN users u ON u.user_id = a.actor_user_id
     JOIN roles r ON r.role_id = u.role_id AND r.role_name IN ('staff','admin')
    GROUP BY u.user_id ORDER BY decisions DESC LIMIT 10")->fetchAll();
$slow = $pdo->query(
  "SELECT i.name, i.reference_code, fr.found_at, DATEDIFF(NOW(), fr.found_at) AS days
     FROM found_reports fr JOIN items i ON i.item_id = fr.item_id
    WHERE fr.status = 'OPEN' ORDER BY fr.found_at ASC LIMIT 10")->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<?php require __DIR__ . '/../includes/analytics-panel.php'; ?>
<div class="grid grid-4 mb">
  <div class="stat accent"><div class="n"><?= $lost ?></div><div class="l">Lost reports</div></div>
  <div class="stat"><div class="n"><?= $found ?></div><div class="l">Items handed in</div></div>
  <div class="stat ok"><div class="n"><?= $returned ?></div><div class="l">Returned</div></div>
  <div class="stat warn"><div class="n"><?= $claims ? round(100 * $approved / $claims) : 0 ?>%</div><div class="l">Claims approved</div></div>
</div>

<div class="grid grid-2">
  <section class="card">
    <h2>Match quality</h2>
    <p class="muted">Average score of a recorded match: <strong><?= number_format($avgScore, 1) ?>/100</strong>.
       Average time from claim to decision: <strong><?= number_format($avgHours, 1) ?> hours</strong>.</p>
    <div class="table-wrap"><table><thead><tr><th>Match outcome</th><th>Count</th></tr></thead><tbody>
      <?php foreach ($matchOutcome as $m): ?><tr><td><?= status_badge($m['status']) ?></td><td><?= (int)$m['n'] ?></td></tr><?php endforeach; ?>
      <?php if (!$matchOutcome): ?><tr><td colspan="2" class="muted">No matches recorded yet.</td></tr><?php endif; ?>
    </tbody></table></div>
  </section>

  <section class="card">
    <h2>Staff activity</h2>
    <?php if (!$staffWork): ?><p class="muted">No staff activity recorded yet.</p><?php else: ?>
      <div class="table-wrap"><table>
        <thead><tr><th>Staff</th><th>Claim decisions</th><th>Identity verifications</th><th>Handovers</th></tr></thead>
        <tbody><?php foreach ($staffWork as $s): ?>
          <tr><td><?= e($s['username']) ?></td><td><?= (int)$s['decisions'] ?></td>
              <td><?= (int)$s['id_checks'] ?></td><td><?= (int)$s['releases'] ?></td></tr>
        <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Oldest unclaimed items</h2>
    <?php if (!$slow): ?><p class="muted">Nothing is waiting.</p><?php else: ?>
      <div class="table-wrap"><table>
        <thead><tr><th>Item</th><th>Reference</th><th>Days held</th></tr></thead>
        <tbody><?php foreach ($slow as $s): ?>
          <tr><td><?= e($s['name']) ?></td><td><?= e($s['reference_code']) ?></td><td><?= (int)$s['days'] ?></td></tr>
        <?php endforeach; ?></tbody></table></div>
      <p class="tiny muted mt">Policy holds items for <?= e(setting('unclaimed_days','90')) ?> days.</p>
    <?php endif; ?>
  </section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
