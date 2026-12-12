<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../middleware/role.php';
$U = current_user();
$PAGE_TITLE = 'My reports';
$reportLoadError = false;
$lost = $found = $matches = [];
$foundSuggestions = [];

try {
$stmt = $pdo->prepare(
  "SELECT lr.lost_report_id, lr.lost_at, lr.created_at AS reported_at, lr.place_detail, lr.status,
          lr.recovery_status, lr.matching_status, i.name, i.reference_code, i.status AS item_status,
          i.description,
          c.name AS category, l.name AS location,
          (SELECT p.file_reference FROM item_photos p WHERE p.item_id=i.item_id ORDER BY p.photo_id DESC LIMIT 1) AS photo,
          reporter.student_id AS reporter_student_id, reporter.first_name AS reporter_first_name,
          reporter.last_name AS reporter_last_name, reporter.profile_picture AS reporter_picture,
          reporter.program AS reporter_program, reporter.year_level AS reporter_year_level,
          (SELECT COUNT(*) FROM matches m WHERE m.lost_report_id = lr.lost_report_id AND m.status <> 'REJECTED') AS match_count
     FROM lost_reports lr
     JOIN items i ON i.item_id = lr.item_id
     JOIN categories c ON c.category_id = i.category_id
     JOIN locations l ON l.location_id = lr.location_id
     JOIN students reporter ON reporter.user_id=lr.reporter_user_id
    WHERE lr.reporter_user_id = ? ORDER BY lr.created_at DESC");
$stmt->execute([$U['user_id']]);
$lost = $stmt->fetchAll();

$stmt = $pdo->prepare(
  "SELECT fr.found_report_id, fr.found_at, fr.created_at AS reported_at, fr.place_detail,
          fr.status, fr.duplicate_status, fr.canonical_item_id, fr.physical_possession,
          fr.received_by, fr.publicly_available_at, fr.review_status, fr.information_request,
          i.status AS item_status, i.name, i.reference_code, i.description,
          (SELECT p.file_reference FROM item_photos p WHERE p.item_id=i.item_id ORDER BY p.photo_id DESC LIMIT 1) AS photo,
          EXISTS (SELECT 1 FROM custody_records cu WHERE cu.item_id=i.item_id) AS has_custody,
          EXISTS (SELECT 1 FROM custody_records cu WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY') AS has_active_custody,
          EXISTS (SELECT 1 FROM release_transactions rt WHERE rt.item_id=i.item_id) AS has_handover,
          EXISTS (SELECT 1 FROM claims c WHERE c.found_report_id=fr.found_report_id) AS has_claim,
          c.name AS category, l.name AS location
     FROM found_reports fr
     JOIN items i ON i.item_id = fr.item_id
     JOIN categories c ON c.category_id = i.category_id
     JOIN locations l ON l.location_id = fr.location_id
    WHERE fr.finder_user_id = ? ORDER BY fr.created_at DESC");
$stmt->execute([$U['user_id']]);
$found = $stmt->fetchAll();
foreach ($found as &$report) {
  $awaitingPhysicalReceipt = $report['status'] === 'OPEN'
      && $report['item_status'] === 'REPORTED'
      && !$report['received_by']
      && !$report['publicly_available_at']
      && !(int)$report['has_custody'];
  $report['display_status'] = $awaitingPhysicalReceipt
    ? match ($report['physical_possession']) {
        'DOES_NOT_HAVE' => 'PHYSICAL_ITEM_NOT_WITH_REPORTER',
        'ALREADY_TURNED_IN' => 'AWAITING_OFFICE_CONFIRMATION',
        default => 'AWAITING_PHYSICAL_TURNOVER',
      }
    : $report['status'];
}
unset($report);

$stmt = $pdo->prepare(
  "SELECT m.found_report_id, m.status, li.reference_code AS lost_reference, li.name AS lost_name
     FROM matches m
     JOIN found_reports fr ON fr.found_report_id=m.found_report_id
     JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
     JOIN items li ON li.item_id=lr.item_id
    WHERE fr.finder_user_id=?
    ORDER BY m.created_at DESC"
);
$stmt->execute([$U['user_id']]);
foreach ($stmt->fetchAll() as $suggestion) {
  $foundSuggestions[(int)$suggestion['found_report_id']][] = $suggestion;
}

$stmt = $pdo->prepare(
  "SELECT m.match_id,m.score,m.status,m.created_at AS match_suggested_at,m.reviewed_at AS match_confirmed_at,
          fi.name AS found_name,fi.reference_code AS found_reference,fr.found_report_id,fr.created_at AS found_reported_at,
          li.name AS lost_name,li.reference_code AS lost_reference,
          (SELECT fp.file_reference FROM item_photos fp
            WHERE fp.item_id=fi.item_id AND fp.visibility='PUBLIC'
            ORDER BY fp.photo_id DESC LIMIT 1) AS found_photo,
          c.status AS claim_status,c.admin_approval_status,c.created_at AS claim_created_at,
          c.review_started_at,c.reviewed_at,c.admin_approved_at,
          ht.task_id,ht.status AS handover_status,ht.created_at AS handover_created_at,
          cr.arrived_at,arrival_role.role_name AS arrival_role,
          (SELECT iv.result FROM identity_verifications iv JOIN users vu ON vu.user_id=iv.verifier_user_id JOIN roles vr ON vr.role_id=vu.role_id WHERE iv.claim_id=c.claim_id AND vr.role_name='security' ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS identity_result,
          (SELECT iv.verified_at FROM identity_verifications iv JOIN users vu ON vu.user_id=iv.verifier_user_id JOIN roles vr ON vr.role_id=vu.role_id WHERE iv.claim_id=c.claim_id AND vr.role_name='security' ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS identity_at,
          (SELECT iv.result FROM item_verifications iv JOIN users vu ON vu.user_id=iv.verifier_user_id JOIN roles vr ON vr.role_id=vu.role_id WHERE iv.claim_id=c.claim_id AND vr.role_name='security' ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS item_result,
          (SELECT iv.verified_at FROM item_verifications iv JOIN users vu ON vu.user_id=iv.verifier_user_id JOIN roles vr ON vr.role_id=vu.role_id WHERE iv.claim_id=c.claim_id AND vr.role_name='security' ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS item_at,
          (SELECT rt.release_id FROM release_transactions rt WHERE rt.claim_id=c.claim_id ORDER BY rt.release_id DESC LIMIT 1) AS release_id,
          (SELECT rt.released_at FROM release_transactions rt WHERE rt.claim_id=c.claim_id ORDER BY rt.release_id DESC LIMIT 1) AS released_at
     FROM matches m
     JOIN lost_reports lr ON lr.lost_report_id = m.lost_report_id
     JOIN items li ON li.item_id = lr.item_id
     JOIN found_reports fr ON fr.found_report_id = m.found_report_id
     JOIN items fi ON fi.item_id = fr.item_id
     LEFT JOIN claims c ON c.match_id=m.match_id AND c.found_report_id=m.found_report_id
                        AND c.claimant_user_id=lr.reporter_user_id
     LEFT JOIN handover_tasks ht ON ht.claim_id=c.claim_id
     LEFT JOIN collection_requests cr ON cr.request_id=(SELECT MAX(cx.request_id) FROM collection_requests cx WHERE cx.task_id=ht.task_id)
     LEFT JOIN users arrival_user ON arrival_user.user_id=cr.arrived_by
     LEFT JOIN roles arrival_role ON arrival_role.role_id=arrival_user.role_id
    WHERE lr.reporter_user_id = ? AND m.status <> 'REJECTED'
      AND fr.status IN ('OPEN','MATCHED')
    ORDER BY m.score DESC");
$stmt->execute([$U['user_id']]);
$matches = $stmt->fetchAll();
} catch (PDOException $ex) {
  error_log('student/my-reports query failed: ' . $ex->getMessage());
  http_response_code(503);
  $reportLoadError = true;
  $lost = $found = $matches = [];
  $foundSuggestions = [];
}

require __DIR__ . '/../includes/header.php';
?>
<?php if ($reportLoadError): ?>
<section class="card alert alert-warn" role="alert">
  <h1>My Reports is temporarily unavailable</h1>
  <p>Your reports could not be loaded. Please try again in a moment.</p>
  <a class="btn btn-outline" href="<?= APP_URL ?>/student/my-reports.php">Try again</a>
</section>
<?php else: ?>
<section class="card report-list-controls" aria-label="Filter your reports">
  <div class="form-grid">
    <div class="field">
      <label for="reportSearch">Search reports</label>
      <input type="search" id="reportSearch" placeholder="Item name or reference number">
    </div>
    <div class="field">
      <label for="reportTypeFilter">Report type</label>
      <select id="reportTypeFilter">
        <option value="ALL">All reports</option>
        <option value="LOST">Lost reports</option>
        <option value="FOUND">Found reports</option>
      </select>
    </div>
    <div class="field">
      <label for="reportStatusFilter">Status</label>
      <select id="reportStatusFilter">
        <option value="ALL">All statuses</option>
        <option value="OPEN">Pending / Open</option>
        <option value="MATCHED">Matched</option>
        <option value="UNDER_REVIEW">Under review</option>
        <option value="RESOLVED">Resolved</option>
        <option value="REJECTED">Rejected</option>
      </select>
    </div>
  </div>
  <p class="tiny muted" id="reportFilterResult" aria-live="polite"></p>
</section>
<section class="card" id="possible-matches">
  <div class="card-head"><h2>Possible matches</h2></div>
  <?php if (!$matches): ?>
    <p class="muted">No matches on your reports yet.</p>
  <?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>Your report</th><th>Item handed in</th><th data-sort>Score</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($matches as $m): ?>
        <tr>
          <td><?= e($m['lost_name']) ?><br><span class="tiny muted"><?= e($m['lost_reference']) ?></span></td>
          <td><?php if (!empty($m['found_photo'])): ?><img class="report-photo-thumb" src="<?= e(item_photo_url($m['found_photo'])) ?>" alt="Photo of <?= e($m['found_name']) ?>" loading="lazy"><?php endif; ?>
            <?= e($m['found_name']) ?><br><span class="tiny muted"><?= e($m['found_reference']) ?> · FR-<?= str_pad((string)$m['found_report_id'],6,'0',STR_PAD_LEFT) ?></span></td>
          <td><span class="score"><?= (int)$m['score'] ?><small>/100</small></span></td>
          <td><?= status_badge($m['status']) ?></td>
          <td class="right"><a class="btn btn-primary btn-sm" href="<?= APP_URL ?>/student/item.php?found=<?= (int)$m['found_report_id'] ?>&match=<?= (int)$m['match_id'] ?>">Review</a>
            <details class="mt"><summary>Return progress</summary><?php render_return_process_timeline([
                'claim_status'=>$m['claim_status'],'admin_approval_status'=>$m['admin_approval_status'],
                'found_reported_at'=>$m['found_reported_at'],'match_status'=>$m['status'],
                'match_suggested_at'=>$m['match_suggested_at'],'match_confirmed_at'=>$m['match_confirmed_at'],
                'claim_created_at'=>$m['claim_created_at'],'review_started_at'=>$m['review_started_at'],
                'reviewed_at'=>$m['reviewed_at'],'admin_approved_at'=>$m['admin_approved_at'],
                'task_id'=>$m['task_id'],'handover_status'=>$m['handover_status'],
                'handover_created_at'=>$m['handover_created_at'],'arrived_at'=>$m['arrived_at'],
                'arrival_role'=>$m['arrival_role'],'identity_result'=>$m['identity_result'],
                'identity_at'=>$m['identity_at'],'item_result'=>$m['item_result'],'item_at'=>$m['item_at'],
                'release_id'=>$m['release_id'],'released_at'=>$m['released_at'],
            ]); ?></details>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <p class="tiny muted mt">A score is a lead, not proof. Staff decide who the owner is.</p>
  <?php endif; ?>
</section>

<section class="card">
  <div class="card-head"><h2>Lost-item reports</h2>
    <a class="btn btn-primary btn-sm" href="<?= APP_URL ?>/student/report-lost.php">New report</a></div>
  <?php if (!$lost): ?>
    <div class="empty"><h3>No lost-item reports yet</h3><p class="muted">Submit a report to help staff look for your item. You will receive a notification if a possible match is found.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table>
  <thead><tr><th>Reference</th><th>Item</th><th>Category</th><th>Lost location</th><th>Date lost</th><th>Date reported</th><th>Reported by</th><th>Matches</th><th>Status</th><th>Support</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($lost as $r): ?>
        <tr id="lost-report-<?= (int)$r['lost_report_id'] ?>" data-report-row data-report-type="LOST"
            data-report-status="<?= e(strtoupper((string)$r['status'])) ?>"
            data-search="<?= e(strtolower((string)$r['name'] . ' ' . $r['reference_code'])) ?>">
          <td class="nowrap"><?= e($r['reference_code']) ?></td>
          <td><?php if ($r['photo']): ?><img class="report-photo-thumb" src="<?= e(item_photo_url($r['photo'])) ?>" alt="Photo of <?= e($r['name']) ?>" loading="lazy"><?php else: ?><span class="tiny muted">No photo available</span><?php endif; ?>
            <?= item_type_indicator('LOST') ?> <?= e($r['name']) ?>
            <details><summary>View details</summary>
              <p><strong>Description:</strong> <?= e($r['description'] ?: 'Not provided') ?></p>
              <p><strong>Exact spot:</strong> <?= e($r['place_detail'] ?: 'Not provided') ?></p>
              <a href="<?= APP_URL ?>/student/lost-item.php?id=<?= (int)$r['lost_report_id'] ?>">Open report details</a>
            </details></td>
          <td><?= e($r['category']) ?></td>
          <td><?= e($r['location']) ?></td>
          <td class="nowrap"><?= human_date($r['lost_at']) ?></td>
          <td class="nowrap"><?= human_date($r['reported_at']) ?></td>
          <td>
            <a href="<?= APP_URL ?>/student/profile-view.php?student_id=<?= (int)$r['reporter_student_id'] ?>">
              <?php if ($r['reporter_picture']): ?>
                <img class="student-avatar" src="<?= e(portal_context_url(APP_URL . '/api/files/profile-picture.php?student_id=' . (int)$r['reporter_student_id'])) ?>" alt="">
              <?php else: ?>
                <span class="student-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($r['reporter_first_name'], 0, 1) . mb_substr($r['reporter_last_name'], 0, 1))) ?></span>
              <?php endif; ?>
            </a>
            <br><a class="reporter-name" href="<?= APP_URL ?>/student/profile-view.php?student_id=<?= (int)$r['reporter_student_id'] ?>"><?= e($r['reporter_first_name'] . ' ' . $r['reporter_last_name']) ?></a>
            <br><span class="tiny muted"><?= e($r['reporter_program'] ?: 'Program not provided') ?>
              <?= $r['reporter_year_level'] ? ' · Year ' . (int)$r['reporter_year_level'] : '' ?></span>
          </td>
          <td><?= (int)$r['match_count'] ?></td>
          <td><?= status_badge($r['status']) ?><br><span class="tiny muted">Recovery: <?= status_badge($r['recovery_status']) ?></span></td>
          <td><a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(
              APP_URL . '/student/chat.php?channel=staff&case_type=LOST_REPORT&case_id=' . (int)$r['lost_report_id'],
              'student'
          )) ?>">Contact Staff</a></td>
          <td><?php if ($r['status'] === 'OPEN' && $r['item_status'] === 'REPORTED' && (int)$r['match_count'] === 0): ?>
            <div class="btn-row"><a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/student/edit-report.php?type=lost&amp;id=<?= (int)$r['lost_report_id'] ?>">Edit</a>
              <button class="btn btn-danger btn-sm" data-post="<?= APP_URL ?>/api/reports/student-manage.php"
                data-payload='<?= e(json_encode(["action"=>"cancel_own","report_type"=>"lost","report_id"=>(int)$r['lost_report_id']])) ?>'
                data-confirm="Cancel this lost-item report? It will remain in your history but will no longer be active.">Cancel</button></div>
          <?php elseif (in_array($r['status'], ['OPEN','MATCHED'], true)): ?>
            <a class="btn btn-success btn-sm" href="<?= APP_URL ?>/student/lost-item.php?id=<?= (int)$r['lost_report_id'] ?>">I Found It Myself</a>
          <?php else: ?><span class="tiny muted">Managed by the office</span><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
  <?php endif; ?>
</section>

<section class="card">
  <div class="card-head"><h2>Found-item reports</h2></div>
  <?php if (!$found): ?>
    <p class="muted">You have not reported a found item yet.</p>
  <?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>Reference</th><th>Item</th><th>Found at</th><th>When</th><th>Status</th><th>Support</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($found as $r):
        $officeReviewStatus = $r['publicly_available_at']
          ? 'Verified and published'
          : ($r['received_by'] || (int)$r['has_custody']
            ? 'Received; office review may be in progress'
            : 'Awaiting office confirmation');
        $handoverStatus = (int)$r['has_handover']
          ? 'Return recorded'
          : ((int)$r['has_active_custody']
            ? 'In office custody; no return recorded'
            : ((int)$r['has_custody']
              ? 'Prior office custody recorded; no return transaction'
              : 'No office handover recorded'));
      ?>
        <tr id="found-report-<?= (int)$r['found_report_id'] ?>" data-report-row data-report-type="FOUND"
            data-report-status="<?= e(strtoupper((string)$r['display_status'])) ?>"
            data-search="<?= e(strtolower((string)$r['name'] . ' ' . $r['reference_code'])) ?>"><td class="nowrap"><?= e($r['reference_code']) ?></td><td><?php if ($r['photo']): ?><img class="report-photo-thumb" src="<?= e(item_photo_url($r['photo'])) ?>" alt="Photo of <?= e($r['name']) ?>" loading="lazy"><?php else: ?><span class="tiny muted">No photo available</span><?php endif; ?>
            <?= item_type_indicator('FOUND') ?> <?= e($r['name']) ?>
            <details><summary>View details</summary>
              <p><strong>Category:</strong> <?= e($r['category']) ?></p>
              <p><strong>Description:</strong> <?= e($r['description'] ?: 'Not provided') ?></p>
              <p><strong>Found at:</strong> <?= e($r['location']) ?><?= $r['place_detail'] ? ' · ' . e($r['place_detail']) : '' ?></p>
              <p><strong>Date reported:</strong> <?= e(human_date($r['reported_at'])) ?></p>
              <p><strong>Office verification:</strong> <?= e($officeReviewStatus) ?></p>
              <p><strong>Handover:</strong> <?= e($handoverStatus) ?></p>
              <?php if ($r['review_status'] === 'INFORMATION_REQUIRED'): ?>
                <p><strong>Staff needs:</strong> <?= e($r['information_request'] ?: 'Additional information') ?></p>
              <?php endif; ?>
              <?php if (!empty($foundSuggestions[(int)$r['found_report_id']])): ?>
                <p><strong>Suggested Lost Reports:</strong></p>
                <ul><?php foreach ($foundSuggestions[(int)$r['found_report_id']] as $suggestion): ?>
                  <li><?= e($suggestion['lost_reference']) ?> · <?= e($suggestion['lost_name']) ?> — <?= e(strtolower(str_replace('_', ' ', $suggestion['status']))) ?></li>
                <?php endforeach; ?></ul>
              <?php endif; ?>
            </details></td>
            <td><?= e($r['location']) ?></td><td class="nowrap"><?= human_date($r['found_at']) ?></td>
            <td><?= status_badge($r['display_status']) ?><br><span class="tiny muted">Duplicate review: <?= status_badge($r['duplicate_status']) ?></span></td>
            <td><a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(
                APP_URL . '/student/chat.php?channel=staff&case_type=FOUND_REPORT&case_id=' . (int)$r['found_report_id'],
                'student'
            )) ?>">Contact Staff</a></td>
            <td><?php if ($r['review_status'] === 'INFORMATION_REQUIRED'): ?>
              <a class="btn btn-primary btn-sm" href="<?= APP_URL ?>/student/edit-report.php?type=found&amp;id=<?= (int)$r['found_report_id'] ?>">Respond</a>
            <?php elseif ($r['status'] === 'OPEN' && $r['item_status'] === 'REPORTED' && !$r['received_by'] && !$r['publicly_available_at'] && !(int)$r['has_custody'] && !(int)$r['has_claim']): ?>
              <div class="btn-row"><a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/student/edit-report.php?type=found&amp;id=<?= (int)$r['found_report_id'] ?>">Edit</a>
                <button class="btn btn-danger btn-sm" data-post="<?= APP_URL ?>/api/reports/student-manage.php"
                  data-payload='<?= e(json_encode(["action"=>"cancel_own","report_type"=>"found","report_id"=>(int)$r['found_report_id']])) ?>'
                  data-confirm="Cancel this found-item report? It will remain in your history but will no longer be active.">Cancel</button></div>
            <?php else: ?><span class="tiny muted">Managed by the office</span><?php endif; ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
  <?php endif; ?>
</section>
<script>
(() => {
  const search = document.getElementById('reportSearch');
  const typeFilter = document.getElementById('reportTypeFilter');
  const statusFilter = document.getElementById('reportStatusFilter');
  const result = document.getElementById('reportFilterResult');
  if (!search || !typeFilter || !statusFilter) return;

  const applyFilters = () => {
    const term = search.value.trim().toLowerCase();
    const type = typeFilter.value;
    const status = statusFilter.value;
    let visible = 0;
    document.querySelectorAll('[data-report-row]').forEach((row) => {
      const rowType = row.dataset.reportType || '';
      const rowStatus = row.dataset.reportStatus || '';
      const rowSearch = row.dataset.search || '';
      const typeMatches = type === 'ALL' || rowType === type;
      const statusMatches = status === 'ALL'
        || (status === 'OPEN' && ['OPEN', 'AWAITING_PHYSICAL_TURNOVER', 'AWAITING_OFFICE_CONFIRMATION', 'PHYSICAL_ITEM_NOT_WITH_REPORTER'].includes(rowStatus))
        || (status === 'UNDER_REVIEW' && ['UNDER_REVIEW', 'AWAITING_OFFICE_CONFIRMATION'].includes(rowStatus))
        || rowStatus === status;
      const searchMatches = !term || rowSearch.includes(term);
      const show = typeMatches && statusMatches && searchMatches;
      row.hidden = !show;
      if (show) visible++;
    });
    if (result) result.textContent = visible + ' report' + (visible === 1 ? '' : 's') + ' shown';
  };

  [search, typeFilter, statusFilter].forEach((control) => {
    control.addEventListener(control === search ? 'input' : 'change', applyFilters);
  });
  applyFilters();
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
