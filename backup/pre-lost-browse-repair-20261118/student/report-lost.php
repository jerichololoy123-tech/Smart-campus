<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Report a lost item';
$categories = $pdo->query("SELECT category_id, name FROM categories WHERE is_active=1 ORDER BY name")->fetchAll();
$locations  = $pdo->query("SELECT location_id, name, building FROM locations WHERE is_active=1 ORDER BY name")->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<div class="card" style="max-width:760px">
  <p class="muted">The more detail you give, the better the matching works. Marks and contents only you would know are kept private and used to check ownership.</p>
  <form class="js-form" data-endpoint="<?= APP_URL ?>/api/lost/create.php" enctype="multipart/form-data" novalidate>
    <div class="form-grid">
      <div class="field">
        <label for="category_id">Category</label>
        <select id="category_id" name="category_id" required>
          <option value="">Select a category</option>
          <?php foreach ($categories as $c): ?><option value="<?= (int)$c['category_id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="name">What did you lose?</label>
        <input type="text" id="name" name="name" required maxlength="120" placeholder="Black hooded jacket">
      </div>
    </div>
    <div class="field">
      <label for="description">Describe it</label>
      <textarea id="description" name="description" required minlength="10" data-minlength="10"
                placeholder="Size, contents, stickers, scratches, anything distinctive."></textarea>
    </div>
    <div class="form-grid">
      <div class="field"><label for="brand">Brand (optional)</label><input type="text" id="brand" name="brand" maxlength="60"></div>
      <div class="field"><label for="model">Model (optional)</label><input type="text" id="model" name="model" maxlength="60"></div>
      <div class="field"><label for="color">Color (optional)</label><input type="text" id="color" name="color" maxlength="40"></div>
      <div class="field">
        <label for="lost_at">When did you lose it?</label>
        <input type="datetime-local" id="lost_at" name="lost_at" required max="<?= date('Y-m-d\TH:i') ?>">
      </div>
      <div class="field">
        <label for="location_id">Where on campus?</label>
        <select id="location_id" name="location_id" required>
          <option value="">Select a location</option>
          <?php foreach ($locations as $l): ?>
            <option value="<?= (int)$l['location_id'] ?>"><?= e($l['name']) ?><?= $l['building'] ? ' — ' . e($l['building']) : '' ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="place_detail">Exact spot (optional)</label>
        <input type="text" id="place_detail" name="place_detail" maxlength="160" placeholder="Third table from the window">
      </div>
    </div>
    <div class="field">
      <label for="unique_marks">Marks only the owner would know (optional)</label>
      <input type="text" id="unique_marks" name="unique_marks" maxlength="255" placeholder="Cracked corner, name written inside">
      <span class="hint">Kept private. Staff use it to tell the owner from a hopeful claimant.</span>
    </div>
    <div class="field">
      <label for="photo">Photo (optional)</label>
      <input type="file" id="photo" name="photo" accept="image/*" data-preview="photoPreview">
      <img class="preview" id="photoPreview" alt="Selected photo" hidden>
      <span class="hint">JPG, PNG, WEBP or GIF up to <?= e(setting('max_upload_mb','4')) ?> MB.</span>
    </div>
    <button class="btn btn-primary" type="submit">Submit report</button>
  </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
