<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Custody records';

$rows = $pdo->query(
  "SELECT cu.custody_id, cu.holder_name, cu.storage_place, cu.received_at, cu.released_at, cu.status,
          i.item_id, i.name, i.reference_code, i.status AS item_status,
          u.username AS received_by
     FROM custody_records cu
     JOIN items i ON i.item_id = cu.item_id
     JOIN users u ON u.user_id = cu.received_by
    ORDER BY cu.status = 'RELEASED', cu.received_at DESC LIMIT 200")->fetchAll();

$held = array_filter($rows, fn($r) => $r['status'] === 'IN_CUSTODY');
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <div class="card-head"><h2><?= count($held) ?> items physically held</h2></div>
  <p class="muted">Custody starts when the desk takes the item and ends when it is released to a verified owner.</p>
  <div class="field" style="max-width:340px">
    <label for="quick">Search</label>
    <input type="search" id="quick" data-filter-target="#custodyBody tr" placeholder="Item, reference, shelf">
  </div>
</div>

<div class="card">
  <?php if (!$rows): ?>
    <div class="empty"><h3>Nothing in custody</h3><p class="muted">Register a found item and take custody of it from the found items page.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>Reference</th><th>Item</th><th>Handed in by</th><th>Stored</th><th data-sort>Received</th><th>Released</th><th>Status</th><th></th></tr></thead>
      <tbody id="custodyBody">
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="nowrap"><?= e($r['reference_code']) ?></td>
          <td><?= e($r['name']) ?></td>
          <td><?= e($r['holder_name']) ?><br><span class="tiny muted">logged by <?= e($r['received_by']) ?></span></td>
          <td><?= e($r['storage_place'] ?: '—') ?></td>
          <td class="nowrap"><?= human_date($r['received_at']) ?></td>
          <td class="nowrap"><?= $r['released_at'] ? human_date($r['released_at']) : '—' ?></td>
          <td><?= status_badge($r['status']) ?></td>
          <td class="right">
            <?php if ($r['status'] === 'IN_CUSTODY' && $r['item_status'] !== 'RELEASED'): ?>
              <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/items/custody.php"
                data-payload='<?= e(json_encode(["action"=>"status","item_id"=>(int)$r['item_id'],"status"=>"UNDER_REVIEW"])) ?>'>Mark under review</button>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
