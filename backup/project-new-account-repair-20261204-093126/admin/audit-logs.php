<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Audit logs';

$action = $_GET['action'] ?? '';
$sql = "SELECT a.log_id, a.action, a.entity_type, a.entity_id, a.old_value, a.new_value,
               a.ip_address, a.created_at, u.username
          FROM audit_logs a LEFT JOIN users u ON u.user_id = a.actor_user_id WHERE 1=1";
$params = [];
if ($action !== '') { $sql .= " AND a.action = ?"; $params[] = $action; }
$sql .= " ORDER BY a.log_id DESC LIMIT 300";
$stmt = $pdo->prepare($sql); $stmt->execute($params);
$rows = $stmt->fetchAll();
$actions = $pdo->query("SELECT DISTINCT action FROM audit_logs ORDER BY action")->fetchAll(PDO::FETCH_COLUMN);

require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <form class="filters" method="get">
    <div class="field"><label for="action">Action</label>
      <select id="action" name="action"><option value="">All actions</option>
        <?php foreach ($actions as $a): ?>
          <option value="<?= e($a) ?>" <?= $action === $a ? 'selected' : '' ?>><?= e($a) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="field"><label for="quick">Search the results</label>
      <input type="search" id="quick" data-filter-target="#auditBody tr" placeholder="User, record, value"></div>
    <button class="btn btn-primary" type="submit">Apply filters</button>
  </form>
  <p class="tiny muted mt">Passwords and tokens are never written to this log.</p>
</div>
<div class="card">
  <?php if (!$rows): ?>
    <div class="empty"><h3>No entries</h3></div>
  <?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>#</th><th>When</th><th>Who</th><th>Action</th><th>Record</th><th>Before</th><th>After</th><th>IP</th></tr></thead>
      <tbody id="auditBody">
      <?php foreach ($rows as $r): ?>
        <tr><td><?= (int)$r['log_id'] ?></td><td class="nowrap"><?= human_date($r['created_at']) ?></td>
            <td><?= e($r['username'] ?: 'system') ?></td><td><?= e($r['action']) ?></td>
            <td><?= e($r['entity_type'] ?: '—') ?><?= $r['entity_id'] ? ' #' . (int)$r['entity_id'] : '' ?></td>
            <td class="tiny"><?= e(mb_strimwidth((string)$r['old_value'], 0, 40, '…')) ?></td>
            <td class="tiny"><?= e(mb_strimwidth((string)$r['new_value'], 0, 40, '…')) ?></td>
            <td class="tiny"><?= e($r['ip_address'] ?: '—') ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
