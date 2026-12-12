<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$U = current_user();
$PAGE_TITLE = 'My reports';

$stmt = $pdo->prepare(
  "SELECT lr.lost_report_id, lr.lost_at, lr.created_at AS reported_at, lr.status, i.name, i.reference_code, i.status AS item_status,
          c.name AS category, l.name AS location,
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
  "SELECT fr.found_report_id, fr.found_at, fr.status, fr.received_by, fr.publicly_available_at,
          i.status AS item_status, i.name, i.reference_code,
          EXISTS (SELECT 1 FROM custody_records cu WHERE cu.item_id=i.item_id) AS has_custody,
          EXISTS (SELECT 1 FROM claims c WHERE c.found_report_id=fr.found_report_id) AS has_claim,
          c.name AS category, l.name AS location
     FROM found_reports fr
     JOIN items i ON i.item_id = fr.item_id
     JOIN categories c ON c.category_id = i.category_id
     JOIN locations l ON l.location_id = fr.location_id
    WHERE fr.finder_user_id = ? ORDER BY fr.created_at DESC");
$stmt->execute([$U['user_id']]);
$found = $stmt->fetchAll();

$stmt = $pdo->prepare(
  "SELECT m.match_id, m.score, m.status, fi.name AS found_name, fr.found_report_id, li.name AS lost_name
     FROM matches m
     JOIN lost_reports lr ON lr.lost_report_id = m.lost_report_id
     JOIN items li ON li.item_id = lr.item_id
     JOIN found_reports fr ON fr.found_report_id = m.found_report_id
     JOIN items fi ON fi.item_id = fr.item_id
    WHERE lr.reporter_user_id = ? AND m.status <> 'REJECTED'
      AND fr.status IN ('OPEN','MATCHED')
    ORDER BY m.score DESC");
$stmt->execute([$U['user_id']]);
$matches = $stmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<section class="card">
  <div class="card-head"><h2>Possible matches</h2></div>
  <?php if (!$matches): ?>
    <p class="muted">No matches on your reports yet.</p>
  <?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>Your report</th><th>Item handed in</th><th data-sort>Score</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($matches as $m): ?>
        <tr>
          <td><?= e($m['lost_name']) ?></td>
          <td><?= e($m['found_name']) ?></td>
          <td><span class="score"><?= (int)$m['score'] ?><small>/100</small></span></td>
          <td><?= status_badge($m['status']) ?></td>
          <td class="right"><a class="btn btn-primary btn-sm" href="<?= APP_URL ?>/student/item.php?found=<?= (int)$m['found_report_id'] ?>&match=<?= (int)$m['match_id'] ?>">Review</a></td>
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
        <tr id="lost-report-<?= (int)$r['lost_report_id'] ?>">
          <td class="nowrap"><?= e($r['reference_code']) ?></td>
          <td><?= item_type_indicator('LOST') ?> <?= e($r['name']) ?></td>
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
          <td><?= status_badge($r['status']) ?></td>
          <td><a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(
              APP_URL . '/student/chat.php?channel=office_a&case_type=LOST_REPORT&case_id=' . (int)$r['lost_report_id'],
              'student'
          )) ?>">Contact Office A</a></td>
          <td><?php if ($r['status'] === 'OPEN' && $r['item_status'] === 'REPORTED' && (int)$r['match_count'] === 0): ?>
            <div class="btn-row"><a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/student/edit-report.php?type=lost&amp;id=<?= (int)$r['lost_report_id'] ?>">Edit</a>
              <button class="btn btn-danger btn-sm" data-post="<?= APP_URL ?>/api/reports/student-manage.php"
                data-payload='<?= e(json_encode(["action"=>"cancel_own","report_type"=>"lost","report_id"=>(int)$r['lost_report_id']])) ?>'
                data-confirm="Cancel this lost-item report? It will remain in your history but will no longer be active.">Cancel</button></div>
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
      <?php foreach ($found as $r): ?>
        <tr id="found-report-<?= (int)$r['found_report_id'] ?>"><td class="nowrap"><?= e($r['reference_code']) ?></td><td><?= item_type_indicator('FOUND') ?> <?= e($r['name']) ?></td>
            <td><?= e($r['location']) ?></td><td class="nowrap"><?= human_date($r['found_at']) ?></td>
            <td><?= status_badge($r['status']) ?></td>
            <td><a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(
                APP_URL . '/student/chat.php?channel=office_a&case_type=FOUND_REPORT&case_id=' . (int)$r['found_report_id'],
                'student'
            )) ?>">Contact Office A</a></td>
            <td><?php if ($r['status'] === 'OPEN' && $r['item_status'] === 'REPORTED' && !$r['received_by'] && !$r['publicly_available_at'] && !(int)$r['has_custody'] && !(int)$r['has_claim']): ?>
              <div class="btn-row"><a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/student/edit-report.php?type=found&amp;id=<?= (int)$r['found_report_id'] ?>">Edit</a>
                <button class="btn btn-danger btn-sm" data-post="<?= APP_URL ?>/api/reports/student-manage.php"
                  data-payload='<?= e(json_encode(["action"=>"cancel_own","report_type"=>"found","report_id"=>(int)$r['found_report_id']])) ?>'
                  data-confirm="Cancel this found-item report? It will remain in your history but will no longer be active.">Cancel</button></div>
            <?php else: ?><span class="tiny muted">Managed by the office</span><?php endif; ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
