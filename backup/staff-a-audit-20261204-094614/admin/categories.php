<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Category management';
$rows = $pdo->query(
  "SELECT c.category_id, c.name, c.is_active, COUNT(i.item_id) AS items
     FROM categories c LEFT JOIN items i ON i.category_id = c.category_id
    GROUP BY c.category_id ORDER BY c.name")->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<div class="grid grid-2">
  <section class="card">
    <h2>Add a category</h2>
    <form class="js-form" data-endpoint="<?= APP_URL ?>/api/admin/manage.php" data-reload="yes" novalidate>
      <input type="hidden" name="action" value="category_add">
      <div class="field"><label for="name">Category name</label>
        <input type="text" id="name" name="name" required maxlength="60" placeholder="Sports equipment"></div>
      <button class="btn btn-primary" type="submit">Add category</button>
    </form>
    <p class="tiny muted mt">Turning a category off hides it from new reports. Existing records keep it.</p>
  </section>
  <section class="card">
    <h2><?= count($rows) ?> categories</h2>
    <div class="table-wrap"><table>
      <thead><tr><th>Name</th><th>Items</th><th>Shown in forms</th><th>Actions</th></tr></thead>
      <tbody><?php if (!$rows): ?>
        <tr><td colspan="4"><p class="muted table-empty">No categories configured yet.</p></td></tr>
      <?php else: foreach ($rows as $r): ?>
        <tr><td><?= e($r['name']) ?></td><td><?= (int)$r['items'] ?></td>
          <td><?= $r['is_active'] ? status_badge('ACTIVE') : status_badge('INACTIVE') ?></td>
          <td class="right"><button class="btn btn-outline btn-sm" data-modal="categoryEditModal"
            data-fill='<?= e(json_encode(["category_id"=>(string)$r['category_id'],"name"=>$r['name']])) ?>'>Edit</button>
            <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/admin/manage.php"
            data-payload='<?= e(json_encode(["action"=>"category_toggle","category_id"=>(int)$r['category_id']])) ?>'
            data-confirm="<?= $r['is_active'] ? 'Turn off this category? It will be hidden from new reports; existing records will remain.' : 'Turn on this category for new reports?' ?>">
            <?= $r['is_active'] ? 'Turn off' : 'Turn on' ?></button></td></tr>
      <?php endforeach; endif; ?></tbody></table></div>
  </section>
</div>
<div class="modal" id="categoryEditModal" hidden role="dialog" aria-modal="true" aria-labelledby="categoryEditTitle">
  <h2 id="categoryEditTitle">Edit category</h2>
  <form class="js-form" data-endpoint="<?= APP_URL ?>/api/admin/manage.php" data-reload="yes" novalidate>
    <input type="hidden" name="action" value="category_update">
    <input type="hidden" name="category_id" data-value="category_id">
    <div class="field"><label for="editCategoryName">Category name</label>
      <input type="text" id="editCategoryName" name="name" data-value="name" required minlength="2" maxlength="60"></div>
    <div class="modal-actions"><button class="btn btn-outline" type="button" data-close-modal>Cancel</button>
      <button class="btn btn-primary" type="submit">Save category</button></div>
  </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
