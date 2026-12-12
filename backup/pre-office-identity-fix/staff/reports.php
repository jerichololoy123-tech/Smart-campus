<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['staff','admin'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Reports & statistics';

$one = fn(string $sql) => (int)$pdo->query($sql)->fetchColumn();
$totals = [
  'Lost reports filed'      => $one("SELECT COUNT(*) FROM lost_reports"),
  'Items handed in'         => $one("SELECT COUNT(*) FROM found_reports"),
  'Possible matches made'   => $one("SELECT COUNT(*) FROM matches"),
  'Claims submitted'        => $one("SELECT COUNT(*) FROM claims"),
  'Items returned'          => $one("SELECT COUNT(*) FROM release_transactions"),
  'Identity verifications completed' => $one("SELECT COUNT(*) FROM identity_verifications"),
];

$returnRate = $totals['Items handed in']
  ? round(100 * $totals['Items returned'] / $totals['Items handed in']) : 0;

$byCategory = $pdo->query(
  "SELECT c.name, COUNT(*) AS n FROM items i JOIN categories c ON c.category_id=i.category_id
    WHERE i.kind='LOST' GROUP BY c.name ORDER BY n DESC LIMIT 10")->fetchAll();
$byLocation = $pdo->query(
  "SELECT l.name, COUNT(*) AS n FROM found_reports fr JOIN locations l ON l.location_id=fr.location_id
    GROUP BY l.name ORDER BY n DESC LIMIT 10")->fetchAll();
$byMonth = $pdo->query(
  "SELECT DATE_FORMAT(created_at, '%Y-%m') AS m, COUNT(*) AS n FROM lost_reports
    GROUP BY m ORDER BY m DESC LIMIT 6")->fetchAll();
$claimOutcomes = $pdo->query(
  "SELECT status, COUNT(*) AS n FROM claims GROUP BY status ORDER BY n DESC")->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="grid grid-3 mb">
  <?php foreach ($totals as $label => $n): ?>
    <div class="stat"><div class="n"><?= $n ?></div><div class="l"><?= e($label) ?></div></div>
  <?php endforeach; ?>
</div>
<div class="card"><h2>Return rate</h2>
  <p class="muted"><?= $returnRate ?>% of items handed in have been returned to their owner.</p>
  <div class="meter" style="max-width:100%"><span style="width:<?= $returnRate ?>%"></span></div>
</div>

<div class="grid grid-2">
  <section class="card"><h2>What students lose most</h2>
    <?php if (!$byCategory): ?><p class="muted">No data yet.</p><?php else: ?>
    <div class="table-wrap"><table><thead><tr><th>Category</th><th>Reports</th></tr></thead><tbody>
      <?php foreach ($byCategory as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= (int)$r['n'] ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </section>
  <section class="card"><h2>Where items turn up</h2>
    <?php if (!$byLocation): ?><p class="muted">No data yet.</p><?php else: ?>
    <div class="table-wrap"><table><thead><tr><th>Location</th><th>Items</th></tr></thead><tbody>
      <?php foreach ($byLocation as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= (int)$r['n'] ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </section>
  <section class="card"><h2>Reports by month</h2>
    <?php if (!$byMonth): ?><p class="muted">No data yet.</p><?php else: ?>
    <div class="table-wrap"><table><thead><tr><th>Month</th><th>Lost reports</th></tr></thead><tbody>
      <?php foreach ($byMonth as $r): ?><tr><td><?= e($r['m']) ?></td><td><?= (int)$r['n'] ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </section>
  <section class="card"><h2>Claim outcomes</h2>
    <?php if (!$claimOutcomes): ?><p class="muted">No claims yet.</p><?php else: ?>
    <div class="table-wrap"><table><thead><tr><th>Status</th><th>Claims</th></tr></thead><tbody>
      <?php foreach ($claimOutcomes as $r): ?><tr><td><?= status_badge($r['status']) ?></td><td><?= (int)$r['n'] ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
