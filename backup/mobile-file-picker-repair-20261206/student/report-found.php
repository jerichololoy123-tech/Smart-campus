<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../middleware/role.php';
$U = current_user();
$PAGE_TITLE = 'Report a found item';
$maxUploadMb = upload_size_limit_mb();
$categories = $pdo->query("SELECT category_id, name FROM categories WHERE is_active=1 ORDER BY name")->fetchAll();
$locations  = $pdo->query("SELECT location_id, name, building FROM locations WHERE is_active=1 ORDER BY name")->fetchAll();
$proposedLostId = null;
$proposedLostReport = null;
$invalidProposedLostId = false;
$alreadyResponded = false;
if (array_key_exists('lost_report_id', $_GET)) {
  $requestedLostId = filter_var($_GET['lost_report_id'], FILTER_VALIDATE_INT);
  if (!$requestedLostId || $requestedLostId < 1) {
    $invalidProposedLostId = true;
  } else {
    $stmt = $pdo->prepare(
      "SELECT lr.lost_report_id,lr.reporter_user_id,i.name,i.reference_code,c.name AS category,
              l.name AS location
         FROM lost_reports lr
         JOIN items i ON i.item_id=lr.item_id
         JOIN categories c ON c.category_id=i.category_id
         JOIN locations l ON l.location_id=lr.location_id
         JOIN users reporter ON reporter.user_id=lr.reporter_user_id
         JOIN roles reporter_role ON reporter_role.role_id=reporter.role_id
        WHERE lr.lost_report_id=?
          AND lr.status IN ('OPEN','MATCHED')
          AND lr.student_visible=1
          AND i.kind='LOST'
          AND i.status IN ('REPORTED','POSSIBLE_MATCH','UNDER_REVIEW','CLAIM_PENDING')
          AND reporter.status='ACTIVE'
          AND reporter.email_verified_at IS NOT NULL
          AND reporter_role.role_name='student'
          AND lr.reporter_user_id<>?"
    );
    $stmt->execute([(int)$requestedLostId,(int)$U['user_id']]);
    $proposedLostReport = $stmt->fetch() ?: null;
    if ($proposedLostReport) {
      $responseCheck = $pdo->prepare(
        "SELECT 1 FROM matches m JOIN found_reports fr ON fr.found_report_id=m.found_report_id
          WHERE m.lost_report_id=? AND fr.finder_user_id=? AND m.status<>'REJECTED'
            AND fr.status NOT IN ('REJECTED','CLOSED','RESOLVED','ARCHIVED') LIMIT 1"
      );
      $responseCheck->execute([(int)$proposedLostReport['lost_report_id'], (int)$U['user_id']]);
      $alreadyResponded = (bool)$responseCheck->fetchColumn();
      if (!$alreadyResponded) $proposedLostId = (int)$proposedLostReport['lost_report_id'];
    } else $invalidProposedLostId = true;
  }
}
require __DIR__ . '/../includes/header.php';
?>
<div class="alert alert-info">Tell us where the physical item is now. If you have it, bring it to the Lost &amp; Found Office. Staff A must confirm actual receipt before it becomes inventory. Unless you choose anonymity below, students can see your name and permitted academic details on this report; authorized office staff can always see who submitted it.</div>
<?php if ($proposedLostReport): ?>
  <div class="card">
    <h2>Possible Lost Report</h2>
    <p><strong><?= e($proposedLostReport['reference_code']) ?></strong> · <?= e($proposedLostReport['name']) ?> · <?= e($proposedLostReport['category']) ?></p>
    <p class="muted">Found near <?= e($proposedLostReport['location']) ?>. This is a suggested relationship only. Staff A must review it; reporting a discovery does not make you the owner.</p>
  </div>
  <?php if ($alreadyResponded): ?><div class="alert alert-info">You have already submitted a response for this Lost Report. You can review its status in <a href="<?= APP_URL ?>/student/my-reports.php">My Reports</a>.</div><?php endif; ?>
<?php elseif ($invalidProposedLostId): ?>
  <div class="alert alert-warn">That Lost Report is no longer eligible for a finder suggestion, or it belongs to your account. You can still submit a general Found Report.</div>
<?php endif; ?>
<div class="card" style="max-width:760px">
  <form class="js-form" data-image-upload data-endpoint="<?= APP_URL ?>/api/found/create.php" enctype="multipart/form-data" novalidate>
    <?php if ($proposedLostId): ?><input type="hidden" name="proposed_lost_report_id" value="<?= $proposedLostId ?>"><?php endif; ?>
    <div class="form-grid">
      <div class="field">
        <label for="category_id">Category</label>
        <select id="category_id" name="category_id" required>
          <option value="">Select a category</option>
          <?php foreach ($categories as $c): ?><option value="<?= (int)$c['category_id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label for="name">What is it?</label><input type="text" id="name" name="name" required maxlength="120"></div>
    </div>
    <div class="field">
      <label for="description">Describe what you can see</label>
      <textarea id="description" name="description" required data-minlength="10"
                placeholder="Color, size, and condition. Do not list serial numbers or item contents here."></textarea>
      <span class="hint">Leave out details only the owner should know — that is how staff confirm ownership later.</span>
    </div>
    <div class="form-grid">
      <div class="field"><label for="brand">Brand (optional)</label><input type="text" id="brand" name="brand" maxlength="60"></div>
      <div class="field"><label for="color">Color (optional)</label><input type="text" id="color" name="color" maxlength="40"></div>
      <div class="field">
        <label for="item_condition">Condition</label>
        <select id="item_condition" name="item_condition">
          <option value="">Not stated</option><option>Good</option><option>Damaged</option><option>Wet</option><option>Incomplete</option>
        </select>
      </div>
      <div class="field">
        <label for="found_at">When did you find it?</label>
        <input type="datetime-local" id="found_at" name="found_at" required max="<?= date('Y-m-d\TH:i') ?>">
      </div>
      <div class="field">
        <label for="location_id">Where did you find it?</label>
        <select id="location_id" name="location_id" required>
          <option value="">Select a location</option>
          <?php foreach ($locations as $l): ?>
            <option value="<?= (int)$l['location_id'] ?>"><?= e($l['name']) ?><?= $l['building'] ? ' — ' . e($l['building']) : '' ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="field">
      <label for="physical_possession">Where is the physical item now? (required)</label>
      <select id="physical_possession" name="physical_possession" required>
        <option value="">Choose the current situation</option>
        <option value="HAS_ITEM">I have it and can bring it (the office has not received it yet)</option>
        <option value="DOES_NOT_HAVE">I do not have the physical item (report information only)</option>
        <option value="ALREADY_TURNED_IN">I already handed it to staff (awaiting office confirmation)</option>
      </select>
      <span class="hint">Your selection is recorded in My Reports for Staff A. A submitted report never creates custody. Staff must physically inspect the item and record the receiving officer, time, and storage location before it enters inventory.</span>
    </div>
    <div class="field" data-image-dropzone>
      <label for="photo">Photo (optional)</label>
      <input type="file" id="photo" name="photo" aria-describedby="photoUploadInstructions" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp" capture="environment" data-preview="photoPreview" data-allowed-types="image/jpeg,image/png,image/webp" data-max-size-mb="<?= $maxUploadMb ?>" data-image-paste>
      <img class="preview" id="photoPreview" alt="Selected photo" hidden>
      <div class="btn-row mt"><span class="tiny muted" data-file-name aria-live="polite"></span><button class="btn btn-outline btn-sm" type="button" data-clear-file hidden>Remove selected photo</button></div>
      <span class="hint" id="photoUploadInstructions">JPG, PNG, or WEBP up to <?= $maxUploadMb ?> MB. Choose a file, drop one here, or focus this form and paste an image.</span>
    </div>
    <?php if ($U['role_name'] === 'student'): ?>
      <label class="check"><input type="checkbox" name="anonymous_reporter" value="1">
        Report anonymously to other students. Office staff can still see who submitted it.</label>
    <?php endif; ?>
    <button class="btn btn-primary" type="submit">Report the item</button>
  </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
