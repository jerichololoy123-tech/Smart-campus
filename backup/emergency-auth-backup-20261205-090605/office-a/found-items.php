<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Found items';

$categories = $pdo->query("SELECT category_id, name FROM categories WHERE is_active=1 ORDER BY name")->fetchAll();
$locations  = $pdo->query("SELECT location_id, name, building FROM locations WHERE is_active=1 ORDER BY name")->fetchAll();

$rows = $pdo->query(
  "SELECT fr.found_report_id, fr.finder_user_id, fr.anonymous_reporter, fr.physical_possession,
          fr.found_at, fr.status, fr.review_status, fr.information_request, fr.storage_place, fr.publicly_available_at,
          i.item_id, i.name, i.reference_code, i.status AS item_status, i.description, i.unique_marks,
          (SELECT p.file_reference FROM item_photos p
            WHERE p.item_id=i.item_id ORDER BY p.photo_id DESC LIMIT 1) AS item_photo,
          c.name AS category, l.name AS location,
          finder.username AS entered_by, finder_role.role_name AS finder_role,
          finder_student.student_id AS finder_student_id,
          finder_student.first_name AS finder_first_name,
          finder_student.last_name AS finder_last_name,
          finder_student.student_number AS finder_student_number,
          cu.custody_id, cu.status AS custody_status, cu.holder_name AS custody_holder_name,
          st.transfer_id, st.status AS transfer_status,
          (SELECT COUNT(*) FROM claims cl WHERE cl.found_report_id = fr.found_report_id
             AND cl.status IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE')) AS open_claims
     FROM found_reports fr
     JOIN items i ON i.item_id = fr.item_id
     JOIN categories c ON c.category_id = i.category_id
     JOIN locations l ON l.location_id = fr.location_id
     JOIN users finder ON finder.user_id=fr.finder_user_id
     JOIN roles finder_role ON finder_role.role_id=finder.role_id
     LEFT JOIN students finder_student ON finder_student.user_id=finder.user_id
     LEFT JOIN custody_records cu ON cu.item_id = i.item_id AND cu.status='IN_CUSTODY'
     LEFT JOIN security_transfers st ON st.found_report_id=fr.found_report_id
    ORDER BY fr.created_at DESC LIMIT 200")->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <div class="card-head"><h2>Register an item handed in</h2>
    <button class="btn btn-primary btn-sm" data-modal="newItemModal">New found item</button></div>
  <div class="field" style="max-width:340px">
    <label for="quick">Search the register</label>
    <input type="search" id="quick" data-filter-target="#foundBody tr" placeholder="Name, reference, location">
  </div>
</div>

<div class="card">
  <?php if (!$rows): ?>
    <div class="empty"><h3>Nothing registered yet</h3><p class="muted">Register the first item handed in at the desk.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table class="found-items-table">
      <thead><tr><th>Reference</th><th>Item</th><th>Found at</th><th data-sort>When</th><th>Reported by / finder</th><th>Physical item</th><th>Storage</th><th>Custody</th><th>Claims</th><th>Status</th><th></th></tr></thead>
      <tbody id="foundBody">
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="nowrap"><?= e($r['reference_code']) ?></td>
          <td>
            <?php if (!empty($r['item_photo'])): ?>
              <img src="<?= e(item_photo_url($r['item_photo'])) ?>" alt="Photo of <?= e($r['name']) ?>"
                   class="report-photo-thumb" loading="lazy">
            <?php else: ?>
              <span class="tiny muted">No photograph submitted</span><br>
            <?php endif; ?>
            <?= item_type_indicator('FOUND') ?> <?= e($r['name']) ?><br><span class="tiny muted"><?= e($r['category']) ?></span>
          </td>
          <td><?= e($r['location']) ?></td>
          <td class="nowrap"><?= human_date($r['found_at']) ?></td>
          <td>
            <?php if ($r['finder_role'] === 'student'): ?>
              <?php if ($r['finder_student_id']): ?>
                <span>Reported by:</span>
                <a class="reporter-name" href="<?= APP_URL ?>/student/profile-view.php?student_id=<?= (int)$r['finder_student_id'] ?>">
                  <?= e(trim($r['finder_first_name'] . ' ' . $r['finder_last_name'])) ?>
                </a><br><span class="tiny muted">Student Finder: <?= e($r['finder_student_number'] ?: 'Not provided') ?></span>
                <br><span class="tiny muted">Privacy: <?= (int)($r['anonymous_reporter'] ?? 0) === 1 ? 'Hidden from students' : 'Identified finder' ?></span>
              <?php else: ?>Student account unavailable<?php endif; ?>
            <?php else: ?>
              <span>Reported by <?= e(role_display_label((string)$r['finder_role'])) ?></span><br>
              <span class="tiny muted">Entered by <?= e($r['entered_by']) ?></span>
              <?php if ($r['custody_holder_name'] && $r['custody_holder_name'] !== 'Lost & Found desk'): ?>
                <br><span class="tiny muted">Found by: <?= e($r['custody_holder_name']) ?></span>
              <?php endif; ?>
            <?php endif; ?>
          </td>
          <td><?php
            $possessionLabel = match ($r['physical_possession']) {
              'HAS_ITEM' => 'Finder has it; awaiting turnover',
              'DOES_NOT_HAVE' => 'Reporter does not have item',
              'ALREADY_TURNED_IN' => 'Reported turned in; confirm receipt',
              default => 'Staff entry or not recorded',
            };
            echo e($possessionLabel);
          ?></td>
          <td><?= e($r['storage_place'] ?: '—') ?></td>
          <td><?= $r['custody_id'] ? status_badge('IN_CUSTODY') : '<span class="badge badge-muted">Not received</span>' ?></td>
          <td><?= (int)$r['open_claims'] ?></td>
          <td><?= status_badge($r['item_status']) ?>
            <?php
              $reviewLabel = match ($r['review_status']) {
                'UNDER_REVIEW' => 'Under Review',
                'INFORMATION_REQUIRED' => 'Awaiting Clarification',
                'VERIFIED' => 'Verified',
                'REJECTED' => 'Rejected',
                'UNCLAIMED' => 'Closed',
                default => 'Submitted',
              };
              $nextAction = match ($r['review_status']) {
                'INFORMATION_REQUIRED' => 'Resolve the reporter clarification request.',
                'VERIFIED' => $r['custody_id'] ? 'Proceed with matching and claim eligibility.' : 'Confirm physical receipt, then proceed with matching.',
                'REJECTED' => 'No further report review is required.',
                'UNDER_REVIEW' => 'Continue the Staff review or request information.',
                default => $r['custody_id'] ? 'Start review; the item is already in physical custody.' : 'Review the report, then confirm physical turnover.',
              };
            ?>
            <br><span class="tiny muted">Review: <?= e($reviewLabel) ?></span>
            <br><span class="tiny muted">Next: <?= e($nextAction) ?></span>
            <?php if ($r['review_status'] === 'UNDER_REVIEW' && trim((string)($r['information_request'] ?? '')) !== ''): ?>
              <br><span class="tiny muted">Reason: <?= e($r['information_request']) ?></span>
            <?php endif; ?>
          </td>
          <td class="right">
            <div class="table-action-group">
            <?php if (!in_array($r['status'], ['RELEASED','RESOLVED','ARCHIVED','REJECTED','UNCLAIMED','CLOSED'], true) && $r['review_status'] === 'NOT_REVIEWED'): ?>
              <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/found/review.php"
                data-payload='<?= e(json_encode(["action"=>"start_found_review","report_id"=>(int)$r['found_report_id']])) ?>'
                data-confirm="Start reviewing this found report?">Start review</button>
            <?php endif; ?>
            <?php if (!in_array($r['status'], ['RELEASED','RESOLVED','ARCHIVED','REJECTED','UNCLAIMED','CLOSED'], true) && !in_array($r['review_status'], ['INFORMATION_REQUIRED','VERIFIED','REJECTED'], true)): ?>
              <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/found/review.php"
                data-payload='<?= e(json_encode(["action"=>"request_found_information","report_id"=>(int)$r['found_report_id']])) ?>'
                data-prompt="What additional found-report information is needed?"
                data-confirm="Request more information from the reporter?">Request info</button>
            <?php endif; ?>
            <?php if (!in_array($r['status'], ['RELEASED','RESOLVED','ARCHIVED','REJECTED','UNCLAIMED','CLOSED'], true) && !in_array($r['review_status'], ['INFORMATION_REQUIRED','VERIFIED','REJECTED'], true)): ?>
            <button class="btn btn-success btn-sm" data-post="<?= APP_URL ?>/api/found/review.php"
              data-payload='<?= e(json_encode(["action"=>"verify_found","report_id"=>(int)$r['found_report_id']])) ?>'
              data-prompt="Verification notes (optional)"
              data-confirm="Verify this found report?">Verify report</button>
            <?php endif; ?>
            <?php if (!in_array($r['status'], ['RELEASED','RESOLVED','ARCHIVED','REJECTED','UNCLAIMED','CLOSED'], true) && !in_array($r['review_status'], ['VERIFIED','REJECTED','INFORMATION_REQUIRED'], true)): ?>
            <button class="btn btn-danger btn-sm" data-post="<?= APP_URL ?>/api/found/review.php"
              data-payload='<?= e(json_encode(["action"=>"reject_found","report_id"=>(int)$r['found_report_id']])) ?>'
              data-prompt="Rejection reason"
              data-confirm="Reject this found report?">Reject report</button>
            <?php endif; ?>
            <?php if ($r['transfer_status'] === 'PENDING' && !$r['custody_id']): ?>
              <button class="btn btn-primary btn-sm" data-post="<?= APP_URL ?>/api/items/custody.php"
                data-payload='<?= e(json_encode(["action"=>"transfer_receive","item_id"=>(int)$r['item_id'],"transfer_id"=>(int)$r['transfer_id'],"storage_place"=>"Main storage"])) ?>'
                data-prompt="Optional receipt remarks (leave blank if none)" data-prompt-optional="true"
                data-confirm="Confirm that Staff physically received this Security transfer?">Receive transfer</button>
              <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/items/custody.php"
                data-payload='<?= e(json_encode(["action"=>"transfer_discrepancy","item_id"=>(int)$r['item_id'],"transfer_id"=>(int)$r['transfer_id']])) ?>'
                data-prompt="Describe the discrepancy"
                data-confirm="Record a transfer discrepancy?">Record discrepancy</button>
            <?php endif; ?>
            <?php if (!$r['custody_id'] && !in_array($r['item_status'], ['RELEASED','RETURNED','ARCHIVED','UNCLAIMED'], true)): ?>
              <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/items/custody.php"
                data-payload='<?= e(json_encode(["action"=>"receive","item_id"=>(int)$r['item_id'],"storage_place"=>"Main storage"])) ?>'
                data-prompt="Optional receipt remarks (leave blank if none)" data-prompt-optional="true"
                data-confirm="Record that the desk now holds this item?">Take custody</button>
            <?php endif; ?>
            <?php if ($r['item_status'] !== 'UNDER_REVIEW' && !$r['publicly_available_at']): ?>
              <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/found/review.php"
                data-payload='<?= e(json_encode(["action"=>"under_found_review","report_id"=>(int)$r['found_report_id']])) ?>'
                data-prompt="Under-review reason"
                data-confirm="Mark this found report under review?">Mark under review</button>
            <?php elseif ($r['custody_id'] && $r['item_status'] === 'UNDER_REVIEW' && !$r['publicly_available_at']): ?>
              <button class="btn btn-primary btn-sm" data-post="<?= APP_URL ?>/api/items/custody.php"
                data-payload='<?= e(json_encode(["action"=>"publish","item_id"=>(int)$r['item_id']])) ?>'
                data-confirm="Publish this reviewed item for student browsing?">Make available</button>
            <?php endif; ?>
            <?php if ($r['review_status'] === 'UNDER_REVIEW'): ?>
              <button class="btn btn-primary btn-sm" data-post="<?= APP_URL ?>/api/found/review.php"
                data-payload='<?= e(json_encode(["action"=>"resolve_found_review","report_id"=>(int)$r['found_report_id']])) ?>'
                data-prompt="Resolution note"
                data-confirm="Resolve this under-review status?">Resolve review</button>
            <?php endif; ?>
            <?php if (!$r['open_claims'] && !in_array($r['item_status'], ['RELEASED','RETURNED','ARCHIVED','UNCLAIMED'], true)): ?>
              <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/items/custody.php"
                data-payload='<?= e(json_encode(["action"=>"status","item_id"=>(int)$r['item_id'],"status"=>"UNCLAIMED"])) ?>'
                data-prompt="Reason and retention confirmation"
                data-confirm="Mark this item as unclaimed and archive the record?">Unclaimed</button>
            <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
  <?php endif; ?>
</div>

<div class="modal" id="newItemModal" hidden role="dialog" aria-modal="true" aria-labelledby="niTitle">
  <h2 id="niTitle">Register a found item</h2>
  <form class="js-form" data-endpoint="<?= APP_URL ?>/api/found/create.php" data-reload="yes" enctype="multipart/form-data" novalidate>
    <div class="form-grid">
      <div class="field"><label for="f_category">Category</label>
        <select id="f_category" name="category_id" required><option value="">Select</option>
          <?php foreach ($categories as $c): ?><option value="<?= (int)$c['category_id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label for="f_name">Item</label><input type="text" id="f_name" name="name" required maxlength="120"></div>
    </div>
    <div class="field"><label for="f_desc">Public description</label>
      <textarea id="f_desc" name="description" required data-minlength="10"></textarea>
      <span class="hint">Safe details only. Anything identifying goes in the private field below.</span></div>
    <div class="field"><label for="f_marks">Private identifying marks</label>
      <input type="text" id="f_marks" name="unique_marks" maxlength="255" placeholder="Serial, lock screen, contents">
      <span class="hint">Never shown to students. This is the ownership test.</span></div>
    <div class="form-grid">
      <div class="field"><label for="f_brand">Brand</label><input type="text" id="f_brand" name="brand" maxlength="60"></div>
      <div class="field"><label for="f_color">Color</label><input type="text" id="f_color" name="color" maxlength="40"></div>
      <div class="field"><label for="f_cond">Condition</label>
        <select id="f_cond" name="item_condition"><option value="">Not stated</option><option>Good</option><option>Damaged</option><option>Wet</option><option>Incomplete</option></select></div>
      <div class="field"><label for="f_found">Found at (date and time)</label>
        <input type="datetime-local" id="f_found" name="found_at" required max="<?= date('Y-m-d\TH:i') ?>"></div>
      <div class="field"><label for="f_loc">Location</label>
        <select id="f_loc" name="location_id" required><option value="">Select</option>
          <?php foreach ($locations as $l): ?><option value="<?= (int)$l['location_id'] ?>"><?= e($l['name']) ?></option><?php endforeach; ?>
        </select></div>
      <p class="hint">Reporting an item does not record physical receipt. Use the custody action after the item is brought to the office.</p>
    </div>
    <div class="field"><label for="f_photo">Photo</label>
      <input type="file" id="f_photo" name="photo" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp" capture="environment" data-preview="fPreview" data-allowed-types="image/jpeg,image/png,image/webp" data-max-size-mb="<?= upload_size_limit_mb() ?>">
      <img class="preview" id="fPreview" alt="Selected photo" hidden>
      <div class="btn-row mt"><span class="tiny muted" data-file-name aria-live="polite"></span><button class="btn btn-outline btn-sm" type="button" data-clear-file hidden>Remove selected photo</button></div>
      <span class="hint">JPG, PNG, or WEBP up to <?= upload_size_limit_mb() ?> MB.</span></div>
    <div class="modal-actions">
      <button class="btn btn-outline" type="button" data-close-modal>Cancel</button>
      <button class="btn btn-primary" type="submit">Register item</button>
    </div>
  </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
