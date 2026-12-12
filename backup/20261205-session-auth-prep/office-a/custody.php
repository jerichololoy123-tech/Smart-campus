<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Custody records';

$rows = $pdo->query(
  "SELECT cu.custody_id, cu.holder_name, cu.storage_place, cu.remarks, cu.received_at, cu.released_at, cu.status,
          i.item_id, i.name, i.reference_code, i.status AS item_status,
          (SELECT p.file_reference FROM item_photos p
            WHERE p.item_id=i.item_id ORDER BY p.photo_id DESC LIMIT 1) AS item_photo,
          u.username AS received_by
     FROM custody_records cu
     JOIN items i ON i.item_id = cu.item_id
     JOIN users u ON u.user_id = cu.received_by
    ORDER BY cu.status = 'RELEASED', cu.received_at DESC LIMIT 200")->fetchAll();

$heldCount = (int)$pdo->query(
    "SELECT COUNT(DISTINCT cu.item_id)
       FROM custody_records cu
       JOIN items i ON i.item_id=cu.item_id
      WHERE cu.status='IN_CUSTODY'"
)->fetchColumn();
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <div class="card-head"><h2><?= $heldCount ?> items physically held</h2></div>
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
      <thead><tr><th>Reference</th><th>Item</th><th>Handed in by</th><th>Stored</th><th data-sort>Received</th><th>Released</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody id="custodyBody">
      <?php foreach ($rows as $r): ?>
        <tr id="custody-item-<?= (int)$r['item_id'] ?>">
          <td class="nowrap"><?= e($r['reference_code']) ?></td>
          <td>
            <?php if (!empty($r['item_photo'])): ?>
              <img src="<?= e(item_photo_url($r['item_photo'])) ?>" alt="Photo of <?= e($r['name']) ?>"
                   class="report-photo-thumb" loading="lazy">
            <?php else: ?>
              <span class="tiny muted">No photograph submitted</span><br>
            <?php endif; ?>
            <?= e($r['name']) ?>
          </td>
          <td><?= e($r['holder_name']) ?><br><span class="tiny muted">logged by <?= e($r['received_by']) ?></span></td>
          <td><?= e($r['storage_place'] ?: '—') ?><?php if (!empty($r['remarks'])): ?><br><span class="tiny muted">Receipt notes: <?= e($r['remarks']) ?></span><?php endif; ?></td>
          <td class="nowrap"><?= human_date($r['received_at']) ?></td>
          <td class="nowrap"><?= $r['released_at'] ? human_date($r['released_at']) : '—' ?></td>
          <td><?= status_badge($r['status']) ?></td>
          <td class="right">
            <?php if ($r['status'] === 'IN_CUSTODY' && $r['item_status'] !== 'RELEASED'): ?>
              <div class="btn-row">
              <button class="btn btn-outline btn-sm" data-modal="storageModal"
                data-fill='<?= e(json_encode(["item_id"=>(string)$r['item_id'],"item"=>$r['name'],"storage_place"=>$r['storage_place'] ?? ""])) ?>'>Update storage</button>
              <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/items/custody.php"
                data-payload='<?= e(json_encode(["action"=>"status","item_id"=>(int)$r['item_id'],"status"=>"UNDER_REVIEW"])) ?>'>Mark under review</button>
              </div>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
  <?php endif; ?>
</div>
<div class="modal" id="storageModal" hidden role="dialog" aria-modal="true" aria-labelledby="storageTitle">
  <h2 id="storageTitle">Update storage location</h2>
  <p class="muted">Item: <strong data-fill="item"></strong></p>
  <form class="js-form" data-endpoint="<?= APP_URL ?>/api/items/custody.php" data-reload="yes" novalidate>
    <input type="hidden" name="action" value="storage_update">
    <input type="hidden" name="item_id" data-value="item_id">
    <div class="field"><label for="storagePlace">Storage location</label>
      <input type="text" id="storagePlace" name="storage_place" data-value="storage_place" required maxlength="120"></div>
    <div class="modal-actions"><button class="btn btn-outline" type="button" data-close-modal>Cancel</button>
      <button class="btn btn-primary" type="submit">Save location</button></div>
  </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
