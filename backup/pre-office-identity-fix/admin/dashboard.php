<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Admin dashboard';

$one = fn(string $sql) => (int)$pdo->query($sql)->fetchColumn();
$stats = [
  'Students'        => $one("SELECT COUNT(*) FROM students"),
  'Staff accounts'  => $one("SELECT COUNT(*) FROM users u JOIN roles r ON r.role_id=u.role_id WHERE r.role_name IN ('staff','admin')"),
  'Disabled accounts'=> $one("SELECT COUNT(*) FROM users WHERE status='DISABLED'"),
  'Items on record' => $one("SELECT COUNT(*) FROM items"),
  'Open claims'     => $one("SELECT COUNT(*) FROM claims WHERE status IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE')"),
  'Items returned'  => $one("SELECT COUNT(*) FROM release_transactions"),
];
$failedLogins = $pdo->query(
  "SELECT identifier, COUNT(*) AS n, MAX(attempted_at) AS last_try
     FROM login_attempts WHERE success=0 AND attempted_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
    GROUP BY identifier HAVING n >= 3 ORDER BY n DESC LIMIT 10")->fetchAll();
$recentAudit = $pdo->query(
  "SELECT a.action, a.entity_type, a.entity_id, a.created_at, u.username
     FROM audit_logs a LEFT JOIN users u ON u.user_id=a.actor_user_id
    ORDER BY a.log_id DESC LIMIT 12")->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<?php require __DIR__ . '/../includes/analytics-panel.php'; ?>
<div class="grid grid-3 mb">
  <?php foreach ($stats as $label => $n): ?>
    <div class="stat"><div class="n"><?= $n ?></div><div class="l"><?= e($label) ?></div></div>
  <?php endforeach; ?>
</div>

<div class="grid grid-2">
  <section class="card">
    <div class="card-head"><h2>Repeated failed logins (24h)</h2><a href="<?= APP_URL ?>/admin/audit-logs.php">Audit logs</a></div>
    <?php if (!$failedLogins): ?>
      <p class="muted">Nothing unusual in the last day.</p>
    <?php else: ?>
      <div class="table-wrap"><table>
        <thead><tr><th>Identifier tried</th><th>Attempts</th><th>Last try</th></tr></thead>
        <tbody><?php foreach ($failedLogins as $f): ?>
          <tr><td><?= e($f['identifier']) ?></td><td><?= (int)$f['n'] ?></td><td class="nowrap"><?= human_date($f['last_try']) ?></td></tr>
        <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="card-head"><h2>Latest recorded actions</h2></div>
    <div class="table-wrap"><table>
      <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Record</th></tr></thead>
      <tbody><?php foreach ($recentAudit as $r): ?>
        <tr><td class="nowrap"><?= human_date($r['created_at']) ?></td><td><?= e($r['username'] ?: 'system') ?></td>
            <td><?= e(ucwords(strtolower(str_replace('_',' ',$r['action'])))) ?></td>
            <td><?= e($r['entity_type'] ?: '—') ?><?= $r['entity_id'] ? ' #' . (int)$r['entity_id'] : '' ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
  </section>
</div>

<div class="card">
  <h2>Desk operations</h2>
  <p class="muted">Admins can use every staff screen as well.</p>
  <div class="btn-row">
    <a class="btn btn-outline" href="<?= APP_URL ?>/staff/dashboard.php">Desk dashboard</a>
    <a class="btn btn-outline" href="<?= APP_URL ?>/staff/claims.php">Claims queue</a>
    <a class="btn btn-outline" href="<?= APP_URL ?>/staff/release.php">Handover desk</a>
    <a class="btn btn-outline" href="<?= APP_URL ?>/staff/reports.php">Statistics</a>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
