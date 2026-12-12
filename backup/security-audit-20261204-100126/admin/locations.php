<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Location management';
$rows = $pdo->query(
  "SELECT l.location_id, l.name, l.building, l.is_active,
          (SELECT COUNT(*) FROM found_reports f WHERE f.location_id=l.location_id) AS found_count,
          (SELECT COUNT(*) FROM lost_reports lo WHERE lo.location_id=l.location_id) AS lost_count
     FROM locations l ORDER BY l.building, l.name")->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<div class="grid grid-2 locations-layout">
  <section class="card locations-add-card">
    <h2>Add a location</h2>
    <form class="js-form locations-add-form" data-endpoint="<?= APP_URL ?>/api/admin/manage.php" data-reload="yes" novalidate>
      <input type="hidden" name="action" value="location_add">
      <div class="field"><label for="name">Location name</label>
        <input type="text" id="name" name="name" required maxlength="100" placeholder="Lecture Hall 204"></div>
      <div class="field"><label for="building">Building (optional)</label>
        <input type="text" id="building" name="building" maxlength="100" placeholder="Academic Building B"></div>
      <button class="btn btn-primary" type="submit">Add location</button>
    </form>
  </section>
  <section class="card locations-list-card">
    <div class="card-head">
      <h2>Campus locations</h2>
      <span class="badge badge-info"><?= count($rows) ?> total</span>
    </div>
    <div class="table-wrap locations-table-wrap" role="region" aria-label="Campus locations table" tabindex="0">
      <table class="locations-table" aria-label="Campus locations and item counts">
      <thead><tr><th>Location</th><th>Building</th><th>Lost here</th><th>Found here</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody><?php if (!$rows): ?>
        <tr><td colspan="6"><p class="muted locations-empty">No locations configured yet.</p></td></tr>
      <?php else: foreach ($rows as $r): ?>
        <tr><td><?= e($r['name']) ?></td><td><?= e($r['building'] ?: '—') ?></td>
          <td><?= (int)$r['lost_count'] ?></td><td><?= (int)$r['found_count'] ?></td>
          <td><?= $r['is_active'] ? status_badge('ACTIVE') : status_badge('INACTIVE') ?></td>
          <td class="right"><button class="btn btn-outline btn-sm" data-modal="locationEditModal"
            data-fill='<?= e(json_encode(["location_id"=>(string)$r['location_id'],"name"=>$r['name'],"building"=>$r['building'] ?? ""])) ?>'>Edit</button>
            <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/admin/manage.php"
            data-payload='<?= e(json_encode(["action"=>"location_toggle","location_id"=>(int)$r['location_id']])) ?>'
            data-confirm="<?= $r['is_active'] ? 'Turn off this location? Existing records will remain unchanged.' : 'Turn on this location for new reports?' ?>">
            <?= $r['is_active'] ? 'Turn off' : 'Turn on' ?></button></td></tr>
      <?php endforeach; endif; ?></tbody></table></div>
  </section>
</div>
<div class="modal" id="locationEditModal" hidden role="dialog" aria-modal="true" aria-labelledby="locationEditTitle">
  <h2 id="locationEditTitle">Edit location</h2>
  <form class="js-form" data-endpoint="<?= APP_URL ?>/api/admin/manage.php" data-reload="yes" novalidate>
    <input type="hidden" name="action" value="location_update">
    <input type="hidden" name="location_id" data-value="location_id">
    <div class="field"><label for="editLocationName">Location name</label>
      <input type="text" id="editLocationName" name="name" data-value="name" required minlength="2" maxlength="100"></div>
    <div class="field"><label for="editLocationBuilding">Building (optional)</label>
      <input type="text" id="editLocationBuilding" name="building" data-value="building" maxlength="100"></div>
    <div class="modal-actions"><button class="btn btn-outline" type="button" data-close-modal>Cancel</button>
      <button class="btn btn-primary" type="submit">Save location</button></div>
  </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
