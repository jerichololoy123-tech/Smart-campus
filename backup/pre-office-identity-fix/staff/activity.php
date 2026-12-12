<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['staff','admin'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Activity log';

/* Staff see operational actions only. Security events stay with admins. */
$allowed = ['REPORT_CREATED','ITEM_UPDATED','MATCH_CREATED','MATCH_REVIEWED','CLAIM_CREATED',
            'CLAIM_APPROVED','CLAIM_REJECTED','CLAIM_MORE_INFO','IDENTITY_VERIFIED',
            'ITEM_RELEASED','CUSTODY_RECEIVED','FILE_UPLOADED'];
$in = implode(',', array_fill(0, count($allowed), '?'));
$stmt = $pdo->prepare(
  "SELECT a.action, a.entity_type, a.entity_id, a.new_value, a.created_at, u.username
     FROM audit_logs a LEFT JOIN users u ON u.user_id = a.actor_user_id
    WHERE a.action IN ($in) ORDER BY a.created_at DESC LIMIT 200");
$stmt->execute($allowed);
$rows = $stmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <div class="field" style="max-width:340px"><label for="quick">Search the log</label>
    <input type="search" id="quick" data-filter-target="#logBody tr" placeholder="Action, user, reference"></div>
</div>
<div class="card">
  <?php if (!$rows): ?>
    <div class="empty"><h3>No activity recorded yet</h3></div>
  <?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Record</th><th>Detail</th></tr></thead>
      <tbody id="logBody">
      <?php foreach ($rows as $r): ?>
        <tr><td class="nowrap"><?= human_date($r['created_at']) ?></td>
            <td><?= e($r['username'] ?: 'system') ?></td>
            <td><?= e(ucwords(strtolower(str_replace('_',' ',$r['action'])))) ?></td>
            <td><?= e($r['entity_type'] ?: '—') ?><?= $r['entity_id'] ? ' #' . (int)$r['entity_id'] : '' ?></td>
            <td><?= e(mb_strimwidth((string)$r['new_value'], 0, 60, '…')) ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
