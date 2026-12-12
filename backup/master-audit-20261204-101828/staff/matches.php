<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Match review';

$status = $_GET['status'] ?? 'POSSIBLE';
if (!in_array($status, ['POSSIBLE','UNDER_REVIEW','CONFIRMED','REJECTED'], true)) $status = 'POSSIBLE';

$stmt = $pdo->prepare(
  "SELECT m.match_id, m.score, m.status, m.created_at,
          li.name AS lost_name, li.description AS lost_desc, li.brand AS lost_brand, li.color AS lost_color,
          li.reference_code AS lost_ref, lr.lost_at, ll.name AS lost_location,
          fi.name AS found_name, fi.description AS found_desc, fi.brand AS found_brand, fi.color AS found_color,
          fi.reference_code AS found_ref, fi.unique_marks, fr.found_at, fl.name AS found_location,
          s.first_name, s.last_name, s.student_number
     FROM matches m
     JOIN lost_reports lr ON lr.lost_report_id = m.lost_report_id
     JOIN items li ON li.item_id = lr.item_id
     JOIN locations ll ON ll.location_id = lr.location_id
     JOIN found_reports fr ON fr.found_report_id = m.found_report_id
     JOIN items fi ON fi.item_id = fr.item_id
     JOIN locations fl ON fl.location_id = fr.location_id
     LEFT JOIN students s ON s.user_id = lr.reporter_user_id
    WHERE m.status = ? ORDER BY m.score DESC, m.created_at DESC LIMIT 100");
$stmt->execute([$status]);
$rows = $stmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <div class="btn-row">
    <?php foreach (['POSSIBLE' => 'To review', 'UNDER_REVIEW' => 'Under review', 'CONFIRMED' => 'Confirmed', 'REJECTED' => 'Rejected'] as $key => $label): ?>
      <a class="btn <?= $status === $key ? 'btn-primary' : 'btn-outline' ?> btn-sm" href="?status=<?= $key ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </div>
  <p class="tiny muted mt">Match scores compare category, location, date, brand, color, and item description. Confirming a match invites the student to submit an ownership claim; it does not complete a handover.</p>
</div>

<?php if (!$rows): ?>
  <div class="card empty"><h3>Nothing in this list</h3><p class="muted">New reports are scored as soon as they are filed.</p></div>
<?php else: foreach ($rows as $m): ?>
  <article class="card">
    <div class="card-head">
      <h2 style="margin:0"><?= e($m['found_name']) ?> <span class="tiny muted"><?= e($m['found_ref']) ?></span></h2>
      <div style="text-align:right">
        <span class="score"><?= (int)$m['score'] ?><small>/100</small></span>
        <div class="meter"><span style="width:<?= (int)$m['score'] ?>%"></span></div>
      </div>
    </div>
    <div class="grid grid-2">
      <div>
        <h3><?= item_type_indicator('LOST') ?> Reported lost</h3>
        <p class="tiny muted"><?= e($m['lost_ref']) ?> · <?= e(trim($m['first_name'] . ' ' . $m['last_name']) ?: 'Unknown student') ?>
           <?= $m['student_number'] ? '(' . e($m['student_number']) . ')' : '' ?></p>
        <table>
          <tr><th>Item</th><td><?= e($m['lost_name']) ?></td></tr>
          <tr><th>Where</th><td><?= e($m['lost_location']) ?></td></tr>
          <tr><th>When</th><td><?= human_date($m['lost_at']) ?></td></tr>
          <tr><th>Brand / color</th><td><?= e(($m['lost_brand'] ?: '—') . ' / ' . ($m['lost_color'] ?: '—')) ?></td></tr>
          <tr><th>Description</th><td><?= e($m['lost_desc']) ?></td></tr>
        </table>
      </div>
      <div>
        <h3><?= item_type_indicator('FOUND') ?> Handed in</h3>
        <p class="tiny muted"><?= human_date($m['found_at']) ?></p>
        <table>
          <tr><th>Item</th><td><?= e($m['found_name']) ?></td></tr>
          <tr><th>Where</th><td><?= e($m['found_location']) ?></td></tr>
          <tr><th>Brand / color</th><td><?= e(($m['found_brand'] ?: '—') . ' / ' . ($m['found_color'] ?: '—')) ?></td></tr>
          <tr><th>Description</th><td><?= e($m['found_desc']) ?></td></tr>
          <tr><th>Private marks</th><td><?= e($m['unique_marks'] ?: 'None recorded') ?></td></tr>
        </table>
      </div>
    </div>
    <?php if ($m['status'] === 'POSSIBLE'): ?>
      <div class="btn-row mt">
        <button class="btn btn-success btn-sm" data-post="<?= APP_URL ?>/api/matches/review.php"
          data-payload='<?= e(json_encode(["match_id"=>(int)$m['match_id'],"decision"=>"CONFIRMED"])) ?>'
          data-confirm="Confirm this match and invite the student to claim it?">Confirm match</button>
        <button class="btn btn-danger btn-sm" data-post="<?= APP_URL ?>/api/matches/review.php"
          data-payload='<?= e(json_encode(["match_id"=>(int)$m['match_id'],"decision"=>"REJECTED"])) ?>'
          data-confirm="Reject this match?">Not a match</button>
      </div>
    <?php else: ?>
      <p class="mt"><?= status_badge($m['status']) ?></p>
    <?php endif; ?>
  </article>
<?php endforeach; endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
