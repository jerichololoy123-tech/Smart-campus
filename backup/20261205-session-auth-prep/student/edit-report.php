<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../middleware/role.php';
$user = current_user();
$maxUploadMb = upload_size_limit_mb();
$type = strtolower((string)($_GET['type'] ?? ''));
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!in_array($type, ['lost', 'found'], true) || !$id || $id < 1) {
    http_response_code(404);
    exit('Report not found.');
}
if ($type === 'lost') {
    $stmt = $pdo->prepare(
        "SELECT lr.lost_report_id AS report_id, lr.reporter_user_id AS owner_id, lr.status AS report_status,
                lr.lost_at AS event_at, lr.location_id, lr.place_detail, i.item_id, i.category_id,
                i.name, i.description, i.brand, i.model, i.color, i.unique_marks, i.status AS item_status,
                (SELECT p.file_reference FROM item_photos p WHERE p.item_id=i.item_id ORDER BY p.photo_id DESC LIMIT 1) AS photo,
                (SELECT p.visibility FROM item_photos p WHERE p.item_id=i.item_id ORDER BY p.photo_id DESC LIMIT 1) AS photo_visibility,
                EXISTS (SELECT 1 FROM matches m WHERE m.lost_report_id=lr.lost_report_id AND m.status<>'REJECTED') AS related
           FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id WHERE lr.lost_report_id=?"
    );
} else {
    $stmt = $pdo->prepare(
        "SELECT fr.found_report_id AS report_id, fr.finder_user_id AS owner_id, fr.status AS report_status,
                fr.found_at AS event_at, fr.location_id, fr.place_detail, fr.physical_possession,
                fr.received_by, fr.publicly_available_at,
                i.item_id, i.category_id, i.name, i.description, i.brand, i.color, i.item_condition,
                i.status AS item_status,
                (SELECT p.file_reference FROM item_photos p WHERE p.item_id=i.item_id ORDER BY p.photo_id DESC LIMIT 1) AS photo,
                EXISTS (SELECT 1 FROM custody_records cu WHERE cu.item_id=i.item_id) AS has_custody,
                EXISTS (SELECT 1 FROM claims c WHERE c.found_report_id=fr.found_report_id) AS has_claim,
                EXISTS (SELECT 1 FROM release_transactions rt WHERE rt.item_id=i.item_id) AS has_handover
           FROM found_reports fr JOIN items i ON i.item_id=fr.item_id WHERE fr.found_report_id=?"
    );
}
$stmt->execute([$id]);
$report = $stmt->fetch();
if (!$report || (int)$report['owner_id'] !== (int)$user['user_id']) {
    http_response_code(404);
    exit('Report not found.');
}
$editable = $report['report_status'] === 'OPEN' && $report['item_status'] === 'REPORTED';
if ($type === 'lost') $editable = $editable && !(int)$report['related'];
else $editable = $editable && !$report['received_by'] && !$report['publicly_available_at']
    && !(int)$report['has_custody'] && !(int)$report['has_claim'] && !(int)$report['has_handover'];
$PAGE_TITLE = 'Edit ' . ($type === 'lost' ? 'lost-item' : 'found-item') . ' report';
$categories = $pdo->query('SELECT category_id, name, is_active FROM categories ORDER BY name')->fetchAll();
$locations = $pdo->query('SELECT location_id, name, building, is_active FROM locations ORDER BY name')->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<section class="card" style="max-width:760px">
  <?php if (!$editable): ?>
    <h2>This report can no longer be edited</h2>
    <p class="muted">Staff review or a related claim or custody workflow has started. Contact the office if the report needs correction.</p>
    <a class="btn btn-outline" href="<?= APP_URL ?>/student/my-reports.php">Back to my reports</a>
  <?php else: ?>
    <p class="muted">You can edit this report while it is still open and no related workflow has started.</p>
    <form class="js-form" data-endpoint="<?= APP_URL ?>/api/reports/student-manage.php" data-redirect="<?= APP_URL ?>/student/my-reports.php" enctype="multipart/form-data" novalidate>
      <input type="hidden" name="action" value="update_own">
      <input type="hidden" name="report_type" value="<?= e($type) ?>">
      <input type="hidden" name="report_id" value="<?= (int)$report['report_id'] ?>">
      <div class="form-grid">
        <div class="field"><label for="category_id">Category</label>
          <select id="category_id" name="category_id" required>
            <?php foreach ($categories as $category): ?>
              <option value="<?= (int)$category['category_id'] ?>" <?= (int)$category['category_id'] === (int)$report['category_id'] ? 'selected' : '' ?>><?= e($category['name'] . (!$category['is_active'] ? ' (inactive)' : '')) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="field"><label for="name">Item name</label>
          <input id="name" name="name" type="text" required minlength="3" maxlength="120" value="<?= e($report['name']) ?>"></div>
      </div>
      <div class="field"><label for="description">Description</label>
        <textarea id="description" name="description" required data-minlength="10" maxlength="5000"><?= e($report['description']) ?></textarea></div>
      <div class="form-grid">
        <div class="field"><label for="brand">Brand (optional)</label><input id="brand" name="brand" maxlength="60" value="<?= e($report['brand'] ?? '') ?>"></div>
        <div class="field"><label for="model">Model (optional)</label><input id="model" name="model" maxlength="60" value="<?= e($report['model'] ?? '') ?>"></div>
        <div class="field"><label for="color">Color (optional)</label><input id="color" name="color" maxlength="40" value="<?= e($report['color'] ?? '') ?>"></div>
        <?php if ($type === 'found'): ?>
          <div class="field"><label for="item_condition">Condition</label>
            <select id="item_condition" name="item_condition"><option value="">Not stated</option>
              <?php foreach (['Good','Damaged','Wet','Incomplete'] as $condition): ?>
                <option value="<?= e($condition) ?>" <?= ($report['item_condition'] ?? '') === $condition ? 'selected' : '' ?>><?= e($condition) ?></option>
              <?php endforeach; ?>
            </select></div>
        <?php else: ?>
          <div class="field"><label for="unique_marks">Private identifying marks (optional)</label>
            <input id="unique_marks" name="unique_marks" maxlength="255" value="<?= e($report['unique_marks'] ?? '') ?>"></div>
        <?php endif; ?>
        <div class="field"><label for="event_at">Date and time <?= $type === 'lost' ? 'lost' : 'found' ?></label>
          <input id="event_at" name="<?= $type ?>_at" type="datetime-local" required max="<?= date('Y-m-d\TH:i') ?>" value="<?= e(date('Y-m-d\TH:i', strtotime($report['event_at']))) ?>"></div>
        <div class="field"><label for="location_id">Campus location</label>
          <select id="location_id" name="location_id" required>
            <?php foreach ($locations as $location): ?>
              <option value="<?= (int)$location['location_id'] ?>" <?= (int)$location['location_id'] === (int)$report['location_id'] ? 'selected' : '' ?>><?= e($location['name'] . ($location['building'] ? ' — ' . $location['building'] : '') . (!$location['is_active'] ? ' (inactive)' : '')) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="field"><label for="place_detail">Exact spot (optional)</label>
          <input id="place_detail" name="place_detail" maxlength="160" value="<?= e($report['place_detail'] ?? '') ?>"></div>
      </div>
      <?php if ($type === 'found'): ?>
        <div class="field"><label for="physical_possession">Where is the physical item now? (required)</label>
          <select id="physical_possession" name="physical_possession" required>
            <option value="">Choose the current situation</option>
            <option value="HAS_ITEM" <?= ($report['physical_possession'] ?? '') === 'HAS_ITEM' ? 'selected' : '' ?>>I have it and can bring it to the Lost &amp; Found Office</option>
            <option value="DOES_NOT_HAVE" <?= ($report['physical_possession'] ?? '') === 'DOES_NOT_HAVE' ? 'selected' : '' ?>>I do not have the physical item</option>
            <option value="ALREADY_TURNED_IN" <?= ($report['physical_possession'] ?? '') === 'ALREADY_TURNED_IN' ? 'selected' : '' ?>>I already handed it to an authorized staff member</option>
          </select>
          <span class="hint">Staff must confirm actual receipt before inventory is created.</span></div>
      <?php endif; ?>
      <div class="field"><label for="photo">Replace photo (optional)</label>
        <?php if (!empty($report['photo'])): ?><img class="preview" src="<?= e(item_photo_url($report['photo'])) ?>" alt="Current report photo"><?php endif; ?>
        <input type="file" id="photo" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" capture="environment" data-preview="photoPreview" data-allowed-types="image/jpeg,image/png,image/webp" data-max-size-mb="<?= $maxUploadMb ?>">
        <img class="preview" id="photoPreview" alt="Replacement photo preview" hidden>
        <div class="btn-row mt"><span class="tiny muted" data-file-name aria-live="polite"></span><button class="btn btn-outline btn-sm" type="button" data-clear-file hidden>Remove selected photo</button></div>
        <span class="hint">JPG, PNG or WEBP up to <?= $maxUploadMb ?> MB. Replacing the photo removes the old file.</span></div>
      <?php if ($type === 'lost'): ?><label class="check"><input type="checkbox" name="share_photo" value="1"<?= ($report['photo_visibility'] ?? '') === 'PUBLIC' ? ' checked' : '' ?>> Share this item photo in Browse Lost for signed-in students</label><?php endif; ?>
      <div class="btn-row"><a class="btn btn-outline" href="<?= APP_URL ?>/student/my-reports.php">Cancel</a>
        <button class="btn btn-primary" type="submit">Save changes</button></div>
    </form>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
