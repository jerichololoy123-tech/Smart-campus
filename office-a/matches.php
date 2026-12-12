<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Match review';

$status = $_GET['status'] ?? 'POSSIBLE';
if (!in_array($status, ['POSSIBLE','UNDER_REVIEW','CONFIRMED','REJECTED'], true)) $status = 'POSSIBLE';
$diagnostics = [
  'eligible_lost' => (int)$pdo->query(
    "SELECT COUNT(*) FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id
      WHERE lr.status IN ('OPEN','MATCHED') AND i.kind='LOST'
        AND i.status NOT IN ('RETURNED','RELEASED','ARCHIVED','UNCLAIMED','REJECTED')"
  )->fetchColumn(),
  'eligible_found' => (int)$pdo->query(
    "SELECT COUNT(*) FROM found_reports fr JOIN items i ON i.item_id=fr.item_id
      WHERE fr.status IN ('OPEN','MATCHED') AND i.kind='FOUND'
        AND i.status NOT IN ('RETURNED','RELEASED','ARCHIVED','UNCLAIMED','REJECTED')"
  )->fetchColumn(),
  'possible' => (int)$pdo->query("SELECT COUNT(*) FROM matches WHERE status='POSSIBLE'")->fetchColumn(),
  'under_review' => (int)$pdo->query("SELECT COUNT(*) FROM matches WHERE status='UNDER_REVIEW'")->fetchColumn(),
  'confirmed' => (int)$pdo->query("SELECT COUNT(*) FROM matches WHERE status='CONFIRMED'")->fetchColumn(),
  'rejected' => (int)$pdo->query("SELECT COUNT(*) FROM matches WHERE status='REJECTED'")->fetchColumn(),
];

$loadError = null;
try {
  $stmt = $pdo->prepare(
    "SELECT m.match_id, m.score, m.classification, m.match_reasons, m.review_notes, m.status, m.created_at,
            lr.lost_report_id, fr.found_report_id, fr.status AS found_status, fi.item_id,
            li.name AS lost_name, li.description AS lost_desc, li.brand AS lost_brand, li.model AS lost_model,
            li.color AS lost_color, li.unique_marks AS lost_marks, li.reference_code AS lost_ref,
            lost_category.name AS lost_category,
            lr.lost_at, ll.name AS lost_location,
            (SELECT lp.file_reference FROM item_photos lp
              WHERE lp.item_id=li.item_id
              ORDER BY lp.photo_id DESC LIMIT 1) AS lost_photo,
            fi.name AS found_name, fi.description AS found_desc, fi.brand AS found_brand, fi.model AS found_model,
            fi.color AS found_color, fi.reference_code AS found_ref, fi.unique_marks, found_category.name AS found_category,
            fr.found_at, fl.name AS found_location,
            (SELECT fp.file_reference FROM item_photos fp
              WHERE fp.item_id=fi.item_id
              ORDER BY fp.photo_id DESC LIMIT 1) AS found_photo,
            s.first_name, s.last_name, s.student_number,
            COALESCE(NULLIF(CONCAT_WS(' ', finder_student.first_name, finder_student.last_name), ''),
                     NULLIF(finder.display_name, ''), finder.username) AS finder_name,
            finder_student.student_number AS finder_student_number, finder_role.role_name AS finder_role,
            (SELECT COUNT(*) FROM custody_records cu
              JOIN users receiver ON receiver.user_id=cu.received_by
              JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
             WHERE cu.item_id=fi.item_id AND cu.status='IN_CUSTODY'
               AND receiver_role.role_name='staff') AS office_custody_count,
            (SELECT cu.storage_place FROM custody_records cu
              JOIN users receiver ON receiver.user_id=cu.received_by
              JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
             WHERE cu.item_id=fi.item_id AND cu.status='IN_CUSTODY'
               AND receiver_role.role_name='staff'
             ORDER BY cu.custody_id DESC LIMIT 1) AS custody_storage,
            (SELECT c.claim_id FROM claims c WHERE c.match_id=m.match_id
             ORDER BY c.claim_id DESC LIMIT 1) AS claim_id,
            (SELECT c.status FROM claims c WHERE c.match_id=m.match_id
             ORDER BY c.claim_id DESC LIMIT 1) AS claim_status,
            (SELECT ht.status FROM claims c JOIN handover_tasks ht ON ht.claim_id=c.claim_id
             WHERE c.match_id=m.match_id ORDER BY c.claim_id DESC LIMIT 1) AS handover_status,
            (SELECT cr.status FROM claims c JOIN handover_tasks ht ON ht.claim_id=c.claim_id
               JOIN collection_requests cr ON cr.task_id=ht.task_id
             WHERE c.match_id=m.match_id ORDER BY cr.request_id DESC LIMIT 1) AS collection_status,
            (SELECT COUNT(*) FROM release_transactions rt
              JOIN claims c ON c.claim_id=rt.claim_id WHERE c.match_id=m.match_id) AS release_count
       FROM matches m
       JOIN lost_reports lr ON lr.lost_report_id = m.lost_report_id
       JOIN items li ON li.item_id = lr.item_id
       JOIN categories lost_category ON lost_category.category_id=li.category_id
       JOIN locations ll ON ll.location_id = lr.location_id
       JOIN found_reports fr ON fr.found_report_id = m.found_report_id
       JOIN items fi ON fi.item_id = fr.item_id
       JOIN categories found_category ON found_category.category_id=fi.category_id
       JOIN locations fl ON fl.location_id = fr.location_id
       JOIN users finder ON finder.user_id=fr.finder_user_id
       JOIN roles finder_role ON finder_role.role_id=finder.role_id
       LEFT JOIN students s ON s.user_id = lr.reporter_user_id
       LEFT JOIN students finder_student ON finder_student.user_id=finder.user_id
      WHERE m.status = ? ORDER BY m.score DESC, m.created_at DESC");
  $stmt->execute([$status]);
  $rows = $stmt->fetchAll();
} catch (Throwable $exception) {
  error_log('office-a/matches: ' . $exception->getMessage());
  $loadError = 'Match records could not be loaded. Please refresh or contact an administrator if this continues.';
  $rows = [];
}

require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <div class="btn-row">
    <?php foreach (['POSSIBLE' => 'To review', 'UNDER_REVIEW' => 'Under review', 'CONFIRMED' => 'Confirmed', 'REJECTED' => 'Rejected'] as $key => $label): ?>
      <a class="btn <?= $status === $key ? 'btn-primary' : 'btn-outline' ?> btn-sm" href="?status=<?= $key ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </div>
  <p class="tiny muted mt">Scores compare normalized item details, category, location, and date. A match is a suggestion only: confirming it does not approve ownership or confirm physical custody.</p>
  <div class="mt tiny">
    <strong>Match diagnostics:</strong>
    <?= (int)$diagnostics['eligible_lost'] ?> eligible lost reports ·
    <?= (int)$diagnostics['eligible_found'] ?> eligible found reports ·
    <?= (int)$diagnostics['possible'] ?> to review ·
    <?= (int)$diagnostics['under_review'] ?> under review ·
    <?= (int)$diagnostics['confirmed'] ?> confirmed ·
    <?= (int)$diagnostics['rejected'] ?> rejected
  </div>
  <button class="btn btn-outline btn-sm mt" type="button"
    data-post="<?= APP_URL ?>/api/matches/regenerate.php"
    data-payload='{}'
    data-reload="yes"
    data-confirm="Refresh match suggestions from eligible active Lost and Found reports?">
    Refresh match suggestions
  </button>
</div>

<?php if ($loadError): ?>
  <div class="card alert alert-bad" role="alert"><?= e($loadError) ?></div>
<?php elseif (!$rows): ?>
  <div class="card empty"><h3>Nothing in this list</h3><p class="muted">No matches with this status are available. New and verified reports are evaluated against eligible active reports; candidates below the configured threshold are not listed. Review completed decisions in the other tabs.</p></div>
<?php else: foreach ($rows as $m): ?>
  <?php
    $matchClaimId=(int)($m['claim_id']??0);
    if(in_array($m['status'],['POSSIBLE','UNDER_REVIEW'],true)){
      $continueHref=APP_URL.'/office-a/matches.php?status='.rawurlencode($m['status']).'#match-'.(int)$m['match_id'];
      $continueLabel='Continue Match Review';
    }elseif($matchClaimId>0&&in_array($m['claim_status'],['PENDING','UNDER_REVIEW','MORE_INFO'],true)){
      $continueHref=APP_URL.'/office-a/claims.php?status=OPEN&q='.$matchClaimId.'#claim-'.$matchClaimId;
      $continueLabel=$m['claim_status']==='MORE_INFO'?'Waiting on Student':'Review Ownership Claim';
    }elseif($matchClaimId>0&&(int)$m['release_count']>0){
      $continueHref=APP_URL.'/office-a/claims.php?status=COMPLETED&q='.$matchClaimId.'#claim-'.$matchClaimId;
      $continueLabel='Handover Completed';
    }elseif($matchClaimId>0&&in_array($m['claim_status'],['READY_FOR_RELEASE','APPROVED'],true)){
      $continueHref=APP_URL.'/office-a/release.php#claim-'.$matchClaimId;
      $continueLabel=match($m['collection_status']){
        'READY_FOR_ARRIVAL'=>'Awaiting Staff B Arrival',
        'ACCEPTED'=>'Continue Handover Preparation',
        'ARRIVED','UNDER_VERIFICATION'=>'Continue Staff A Verification',
        'COMPLETED'=>'Handover Completed',
        default=>$m['handover_status']==='READY_FOR_COLLECTION'?'Awaiting Staff B Arrival':'Prepare Handover',
      };
    }elseif($matchClaimId>0){
      $continueHref=APP_URL.'/office-a/claims.php?status='.rawurlencode((string)$m['claim_status']).'&q='.$matchClaimId.'#claim-'.$matchClaimId;
      $continueLabel='View Claim Status';
    }else{
      $continueHref=APP_URL.'/office-a/matches.php?status=CONFIRMED#match-'.(int)$m['match_id'];
      $continueLabel='Awaiting Student Claim';
    }
  ?>
  <article class="card" id="match-<?= (int)$m['match_id'] ?>">
    <?php if (!empty($m['match_reasons'])): ?>
      <p class="tiny muted"><strong>Matching reasons:</strong> <?= e($m['match_reasons']) ?></p>
    <?php endif; ?>
    <div class="card-head">
      <h2 style="margin:0"><?= e($m['found_name']) ?> <span class="tiny muted"><?= e($m['found_ref']) ?></span></h2>
      <div style="text-align:right">
        <span class="score"><?= (int)$m['score'] ?><small>/100</small></span>
        <?php if (!empty($m['classification'])): ?><div class="tiny muted"><?= e($m['classification']) ?> match</div><?php endif; ?>
        <div class="meter"><span style="width:<?= (int)$m['score'] ?>%"></span></div>
      </div>
    </div>
    <div class="grid grid-2">
      <div>
        <h3><?= item_type_indicator('LOST') ?> Reported lost</h3>
        <p class="tiny muted"><?= e($m['lost_ref']) ?> · <?= e(trim($m['first_name'] . ' ' . $m['last_name']) ?: 'Unknown student') ?>
           <?= $m['student_number'] ? '(' . e($m['student_number']) . ')' : '' ?></p>
        <?php if (!empty($m['lost_photo'])): ?>
          <img src="<?= e(item_photo_url($m['lost_photo'])) ?>" alt="Lost item photo"
               class="match-review-photo" loading="lazy">
        <?php else: ?>
          <p class="tiny muted">No photograph submitted.</p>
        <?php endif; ?>
        <table>
          <tr><th>Item</th><td><?= e($m['lost_name']) ?></td></tr>
          <tr><th>Category</th><td><?= e($m['lost_category']) ?></td></tr>
          <tr><th>Where</th><td><?= e($m['lost_location']) ?></td></tr>
          <tr><th>When</th><td><?= human_date($m['lost_at']) ?></td></tr>
          <tr><th>Brand / model / color</th><td><?= e(($m['lost_brand'] ?: '—') . ' / ' . ($m['lost_model'] ?: '—') . ' / ' . ($m['lost_color'] ?: '—')) ?></td></tr>
          <tr><th>Description</th><td><?= e($m['lost_desc']) ?></td></tr>
          <tr><th>Private marks</th><td><?= e($m['lost_marks'] ?: 'None recorded') ?></td></tr>
        </table>
      </div>
      <div>
        <h3><?= item_type_indicator('FOUND') ?> Handed in</h3>
        <p class="tiny muted"><?= e($m['found_ref']) ?> · Reported by <?= e($m['finder_name']) ?>
          <?= $m['finder_student_number'] ? '(' . e($m['finder_student_number']) . ')' : '(' . e(role_display_label((string)$m['finder_role'])) . ')' ?>
          · <?= human_date($m['found_at']) ?></p>
        <?php if (!empty($m['found_photo'])): ?>
          <img src="<?= e(item_photo_url($m['found_photo'])) ?>" alt="Found item photo"
               class="match-review-photo" loading="lazy">
        <?php else: ?>
          <p class="tiny muted">No photograph submitted.</p>
        <?php endif; ?>
        <table>
          <tr><th>Item</th><td><?= e($m['found_name']) ?></td></tr>
          <tr><th>Category</th><td><?= e($m['found_category']) ?></td></tr>
          <tr><th>Where</th><td><?= e($m['found_location']) ?></td></tr>
          <tr><th>Brand / model / color</th><td><?= e(($m['found_brand'] ?: '—') . ' / ' . ($m['found_model'] ?: '—') . ' / ' . ($m['found_color'] ?: '—')) ?></td></tr>
          <tr><th>Description</th><td><?= e($m['found_desc']) ?></td></tr>
          <tr><th>Private marks</th><td><?= e($m['unique_marks'] ?: 'None recorded') ?></td></tr>
        </table>
      </div>
    </div>
    <div class="grid grid-2 mt">
      <p><strong>Physical custody:</strong>
        <?= (int)$m['office_custody_count']===1?'Office A received and stored '.e($m['custody_storage']?:'location not recorded'):'Awaiting Office A receipt' ?>
      </p>
      <p><strong>Ownership claim:</strong> <?= e($m['claim_status'] ?: 'No claim submitted') ?></p>
    </div>
    <?php if (!empty($m['review_notes'])): ?>
      <p class="tiny muted mt"><strong>Review notes:</strong> <?= e($m['review_notes']) ?></p>
    <?php endif; ?>
    <?php if (in_array($m['status'], ['POSSIBLE','UNDER_REVIEW'], true)): ?>
      <div class="btn-row mt">
        <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/matches/review.php"
          data-payload='<?= e(json_encode(["match_id"=>(int)$m['match_id'],"decision"=>"START_REVIEW"])) ?>'
          data-confirm="Start reviewing this possible match?">Start review</button>
        <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/matches/review.php"
          data-payload='<?= e(json_encode(["match_id"=>(int)$m['match_id'],"decision"=>"REQUEST_INFORMATION"])) ?>'
          data-prompt="What information should the Lost Report owner provide?"
          data-confirm="Request more information from the student?">Request information</button>
        <button class="btn btn-success btn-sm" data-post="<?= APP_URL ?>/api/matches/review.php"
          data-payload='<?= e(json_encode(["match_id"=>(int)$m['match_id'],"decision"=>"CONFIRMED"])) ?>'
          data-confirm="Confirm this match and invite the student to claim it?">Confirm match</button>
        <button class="btn btn-danger btn-sm" data-post="<?= APP_URL ?>/api/matches/review.php"
          data-payload='<?= e(json_encode(["match_id"=>(int)$m['match_id'],"decision"=>"REJECTED"])) ?>'
          data-prompt="Why is this not a match?"
          data-confirm="Reject this match?">Not a match</button>
      </div>
    <?php else: ?>
      <p class="mt"><?= status_badge($m['status']) ?></p>
    <?php endif; ?>
    <div class="btn-row mt">
      <a class="btn btn-primary btn-sm" href="<?= e($continueHref) ?>"><?= e($continueLabel) ?></a>
      <?php if($matchClaimId): ?>
        <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/office-a/claims.php?status=ALL&amp;q=<?= $matchClaimId ?>#claim-<?= $matchClaimId ?>">View Claim</a>
      <?php endif; ?>
      <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/office-a/custody.php#custody-item-<?= (int)$m['item_id'] ?>">View Custody</a>
    </div>
  </article>
<?php endforeach; endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
