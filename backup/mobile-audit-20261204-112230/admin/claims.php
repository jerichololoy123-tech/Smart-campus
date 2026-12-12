<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
require_once __DIR__ . '/../middleware/role.php';
if (!user_has_permission('claim.review')) {
    http_response_code(403);
    require __DIR__ . '/../includes/denied.php';
    exit;
}
$claimDetailsMode = $claimDetailsMode ?? false;
$claimIdInput = $_GET['claim_id'] ?? null;
$claimId = filter_var(is_scalar($claimIdInput) ? $claimIdInput : null, FILTER_VALIDATE_INT);
$claimId = $claimId !== false && $claimId !== null && $claimId > 0 ? (int)$claimId : null;
$claimsPageUrl = APP_URL . '/office-a/claims.php';
$PAGE_TITLE = $claimDetailsMode ? 'Claim Details' : 'Ownership Claim Review';

$statusInput = $_GET['status'] ?? 'OPEN';
$priorityInput = $_GET['priority'] ?? 'ALL';
$processingInput = $_GET['processing'] ?? 'ALL';
$searchInput = $_GET['q'] ?? '';
$pageInput = $_GET['page'] ?? 1;
$status = strtoupper(trim(is_string($statusInput) ? $statusInput : ''));
$priority = strtoupper(trim(is_string($priorityInput) ? $priorityInput : ''));
if (!in_array($priority,['ALL','EXPRESS','REGULAR'],true)) $priority='ALL';
$processing = strtoupper(trim(is_string($processingInput) ? $processingInput : ''));
if (!in_array($processing,['ALL','CRITICAL','EXPRESS','HIGH','NORMAL'],true)) $processing='ALL';
$search = mb_substr(trim(is_string($searchInput) ? $searchInput : ''), 0, 120);
$page = min(10000, max(1, is_scalar($pageInput) ? (int)$pageInput : 1));
$perPage = 25;
$validStatuses = [
    'OPEN', 'PENDING', 'UNDER_REVIEW', 'MORE_INFO', 'APPROVED',
    'READY_FOR_RELEASE', 'RETURNED_FOR_CLARIFICATION', 'REJECTED', 'COMPLETED', 'RELEASED', 'WITHDRAWN', 'DISPUTED', 'ALL',
];
if (!in_array($status, $validStatuses, true)) $status = 'OPEN';

$conditions = [];
$params = [];
if ($status === 'OPEN') $conditions[] = "UPPER(c.status) IN ('PENDING','UNDER_REVIEW','MORE_INFO')";
elseif ($status === 'RETURNED_FOR_CLARIFICATION') $conditions[] = "UPPER(c.admin_approval_status)='RETURNED_FOR_CLARIFICATION' AND UPPER(c.status)='READY_FOR_RELEASE'";
elseif ($status === 'DISPUTED') $conditions[] = "(SELECT COUNT(*) FROM claims competing
    WHERE competing.found_report_id=c.found_report_id
      AND competing.claim_id<>c.claim_id
      AND UPPER(competing.status) IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE'))>0";
elseif ($status === 'APPROVED') $conditions[] = "UPPER(c.status) IN ('APPROVED','READY_FOR_RELEASE')";
elseif ($status !== 'ALL') {
    $conditions[] = 'UPPER(c.status)=?';
    $params[] = $status;
}
if ($priority !== 'ALL') {$conditions[] = 'UPPER(c.collection_priority)=?'; $params[] = $priority;}
if ($processing !== 'ALL') {$conditions[] = 'UPPER(c.processing_priority)=?'; $params[] = $processing;}
if ($claimId !== null) {
    $conditions[] = 'c.claim_id=?';
    $params[] = $claimId;
} elseif ($claimDetailsMode) {
    $conditions[] = '1=0';
}
$hasAdministrativeCases = (int)$pdo->query(
    "SELECT COUNT(*) FROM information_schema.tables
      WHERE table_schema=DATABASE() AND table_name='administrative_cases'"
)->fetchColumn() > 0;
if ($search !== '') {
    $like = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    $searchConditions = [
        "LOWER(CONCAT('CLM-', LPAD(c.claim_id, 6, '0'))) LIKE LOWER(?) ESCAPE '!'",
        "LOWER(i.name) LIKE LOWER(?) ESCAPE '!'",
        "LOWER(i.reference_code) LIKE LOWER(?) ESCAPE '!'",
        "LOWER(CONCAT('FR-', LPAD(fr.found_report_id, 6, '0'))) LIKE LOWER(?) ESCAPE '!'",
        "LOWER(s.student_number) LIKE LOWER(?) ESCAPE '!'",
        "LOWER(s.first_name) LIKE LOWER(?) ESCAPE '!'",
        "LOWER(s.last_name) LIKE LOWER(?) ESCAPE '!'",
        "LOWER(CONCAT_WS(' ', s.first_name, s.last_name)) LIKE LOWER(?) ESCAPE '!'",
        "LOWER(cat.name) LIKE LOWER(?) ESCAPE '!'",
        "LOWER(c.status) LIKE LOWER(?) ESCAPE '!'",
        "LOWER(c.admin_approval_status) LIKE LOWER(?) ESCAPE '!'",
        "LOWER(li.reference_code) LIKE LOWER(?) ESCAPE '!'",
        "LOWER(CONCAT('LR-', LPAD(lr.lost_report_id, 6, '0'))) LIKE LOWER(?) ESCAPE '!'",
    ];
    if ($hasAdministrativeCases) {
        $searchConditions[] = "EXISTS (SELECT 1 FROM administrative_cases ac
            WHERE ac.claim_id=c.claim_id AND LOWER(ac.case_reference) LIKE LOWER(?) ESCAPE '!')";
    }
    $conditions[] = '(' . implode(' OR ', $searchConditions) . ')';
    $params = array_merge($params, array_fill(0, count($searchConditions), $like));
}
$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
$countStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM claims c
       JOIN found_reports fr ON fr.found_report_id=c.found_report_id
       JOIN items i ON i.item_id=fr.item_id
       JOIN categories cat ON cat.category_id=i.category_id
       JOIN students s ON s.user_id=c.claimant_user_id
       LEFT JOIN matches m ON m.match_id=c.match_id
       LEFT JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
       LEFT JOIN items li ON li.item_id=lr.item_id
     $where"
);
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;
$stmt = $pdo->prepare(
    "SELECT c.claim_id, UPPER(c.status) AS status, c.evidence_notes, c.decision_reason,c.collection_priority,c.collection_preference,c.admin_approval_status,c.admin_decision_reason,
            c.ownership_assessment, c.ownership_review_note,
            c.created_at, c.review_started_at, c.reviewed_at,c.admin_approved_at,c.match_id,
            c.processing_priority,
            i.item_id, i.name AS item_name, i.reference_code, i.description, cat.name AS category,
            i.brand, i.model, i.color, i.unique_marks, i.item_condition,
            fr.found_report_id,fr.status AS found_status,fr.found_at,fr.place_detail AS found_place_detail,
            found_location.name AS found_location,fr.created_at AS found_reported_at,
            m.status AS match_status,m.created_at AS match_suggested_at,m.reviewed_at AS match_confirmed_at,m.score AS match_score,
            lr.lost_report_id,lr.status AS lost_status,lr.lost_at,lr.place_detail AS lost_place_detail,
            lost_location.name AS lost_location,li.name AS lost_item_name,li.reference_code AS lost_reference,
            ht.task_id,ht.status AS handover_status,ht.created_at AS handover_created_at,
            cr.arrived_at,arrival_role.role_name AS arrival_role,
            (SELECT iv.result FROM identity_verifications iv JOIN users vu ON vu.user_id=iv.verifier_user_id JOIN roles vr ON vr.role_id=vu.role_id WHERE iv.claim_id=c.claim_id AND vr.role_name='staff' ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS identity_result,
            (SELECT iv.verified_at FROM identity_verifications iv JOIN users vu ON vu.user_id=iv.verifier_user_id JOIN roles vr ON vr.role_id=vu.role_id WHERE iv.claim_id=c.claim_id AND vr.role_name='staff' ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS identity_at,
            (SELECT iv.result FROM item_verifications iv JOIN users vu ON vu.user_id=iv.verifier_user_id JOIN roles vr ON vr.role_id=vu.role_id WHERE iv.claim_id=c.claim_id AND vr.role_name='staff' ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS item_result,
            (SELECT iv.verified_at FROM item_verifications iv JOIN users vu ON vu.user_id=iv.verifier_user_id JOIN roles vr ON vr.role_id=vu.role_id WHERE iv.claim_id=c.claim_id AND vr.role_name='staff' ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS item_at,
            (SELECT rt.release_id FROM release_transactions rt WHERE rt.claim_id=c.claim_id ORDER BY rt.release_id DESC LIMIT 1) AS release_id,
            (SELECT rt.released_at FROM release_transactions rt WHERE rt.claim_id=c.claim_id ORDER BY rt.release_id DESC LIMIT 1) AS released_at,
            (SELECT cu.storage_place FROM custody_records cu
              JOIN users receiver ON receiver.user_id=cu.received_by
              JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
             WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
               AND receiver_role.role_name='staff'
             ORDER BY cu.custody_id DESC LIMIT 1) AS custody_storage,
            s.first_name, s.last_name, s.student_number, s.program, s.year_level,
            reviewer.username AS reviewer,
            (SELECT COUNT(*) FROM claims competing
              WHERE competing.found_report_id=c.found_report_id
                AND competing.claim_id<>c.claim_id
                AND UPPER(competing.status) IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE')) AS competing_claim_count,
            (SELECT COUNT(*) FROM release_transactions rt WHERE rt.claim_id=c.claim_id) AS release_count
       FROM claims c
       JOIN found_reports fr ON fr.found_report_id=c.found_report_id
       JOIN items i ON i.item_id=fr.item_id
       JOIN categories cat ON cat.category_id=i.category_id
       JOIN students s ON s.user_id=c.claimant_user_id
       LEFT JOIN matches m ON m.match_id=c.match_id
       LEFT JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
       LEFT JOIN items li ON li.item_id=lr.item_id
       LEFT JOIN locations found_location ON found_location.location_id=fr.location_id
       LEFT JOIN locations lost_location ON lost_location.location_id=lr.location_id
       LEFT JOIN handover_tasks ht ON ht.claim_id=c.claim_id
       LEFT JOIN collection_requests cr ON cr.request_id=(SELECT MAX(cx.request_id) FROM collection_requests cx WHERE cx.task_id=ht.task_id)
       LEFT JOIN users arrival_user ON arrival_user.user_id=cr.arrived_by
       LEFT JOIN roles arrival_role ON arrival_role.role_id=arrival_user.role_id
       LEFT JOIN users reviewer ON reviewer.user_id=c.reviewed_by
      $where
      ORDER BY CASE UPPER(c.status)
          WHEN 'PENDING' THEN 0 WHEN 'UNDER_REVIEW' THEN 1 WHEN 'MORE_INFO' THEN 2 ELSE 3 END,
          CASE UPPER(c.processing_priority) WHEN 'CRITICAL' THEN 0 WHEN 'EXPRESS' THEN 1 WHEN 'HIGH' THEN 2 ELSE 3 END,
          CASE UPPER(c.collection_priority) WHEN 'EXPRESS' THEN 0 ELSE 1 END,c.created_at ASC
      LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$claims = $stmt->fetchAll();

$evidence = [];
if ($claims) {
    $claimIds = array_column($claims, 'claim_id');
    $in = implode(',', array_fill(0, count($claimIds), '?'));
    $stmt = $pdo->prepare(
        "SELECT ce.claim_id, ce.type, ce.file_reference, ce.notes, ce.created_at,
                fm.original_name, fm.mime_type, fm.size_bytes
           FROM claim_evidence ce
           LEFT JOIN file_metadata fm ON fm.file_reference=ce.file_reference
          WHERE ce.claim_id IN ($in) ORDER BY ce.evidence_id"
    );
    $stmt->execute($claimIds);
    foreach ($stmt->fetchAll() as $row) $evidence[$row['claim_id']][] = $row;
}

$claimStats = $pdo->query(
    "SELECT
       COUNT(*) AS total_claims,
       SUM(UPPER(c.status) IN ('PENDING','UNDER_REVIEW','MORE_INFO')) AS open_claims,
       SUM(UPPER(c.status)='PENDING') AS pending_claims,
       SUM(UPPER(c.status)='UNDER_REVIEW') AS review_claims,
       SUM(UPPER(c.status)='MORE_INFO') AS waiting_claims,
       SUM(UPPER(c.status) IN ('APPROVED','READY_FOR_RELEASE')) AS approved_claims,
       SUM(UPPER(c.status)='REJECTED') AS rejected_claims,
       SUM(UPPER(c.status)='COMPLETED') AS completed_claims,
       SUM(UPPER(c.processing_priority) IN ('CRITICAL','EXPRESS')) AS urgent_claims,
       SUM(UPPER(c.status) IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE')
           AND EXISTS (
             SELECT 1 FROM claims competing
              WHERE competing.found_report_id=c.found_report_id
                AND competing.claim_id<>c.claim_id
                AND UPPER(competing.status) IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE')
           )) AS disputed_claims
     FROM claims c"
)->fetch();

$claimHistory = [];
if ($claimDetailsMode && $claimId !== null) {
    $historyStmt = $pdo->prepare(
        "SELECT h.event_type AS event, h.note, h.created_at, u.username AS actor
           FROM claim_history h LEFT JOIN users u ON u.user_id=h.actor_user_id
          WHERE h.claim_id=? ORDER BY h.created_at, h.history_id"
    );
    $historyStmt->execute([$claimId]);
    $claimHistory = $historyStmt->fetchAll();
}

$filterQuery = [
    'portal' => 'staff',
    'status' => $status,
    'priority' => $priority,
    'processing' => $processing,
    'page' => $page,
];
if ($search !== '') $filterQuery['q'] = $search;
$claimDetailsReturnUrl = $claimsPageUrl . '?' . http_build_query($filterQuery);

$statusLinks = [
    'OPEN' => 'Open review',
    'PENDING' => 'Pending',
    'UNDER_REVIEW' => 'In review',
    'MORE_INFO' => 'Waiting on student',
    'APPROVED' => 'Approved',
    'RETURNED_FOR_CLARIFICATION' => 'Returned for clarification',
    'REJECTED' => 'Rejected',
    'COMPLETED' => 'Completed',
    'DISPUTED' => 'Disputed',
    'RELEASED' => 'Legacy released',
    'ALL' => 'All claims',
];
require __DIR__ . '/../includes/header.php';
?>
<?php if (!$claimDetailsMode): ?>
<section class="card">
  <p class="muted">Staff A assesses ownership and verifies identity and the physical item. Campus Security records the student's physical arrival.</p>
  <div class="grid grid-4 mb">
    <a class="stat accent" style="text-decoration:none;color:inherit" href="<?= e($claimsPageUrl . '?' . http_build_query(array_merge($filterQuery, ['status'=>'OPEN']))) ?>"><div class="n"><?= (int)$claimStats['open_claims'] ?></div><div class="l">Open claims</div></a>
    <a class="stat warn" style="text-decoration:none;color:inherit" href="<?= e($claimsPageUrl . '?' . http_build_query(array_merge($filterQuery, ['status'=>'MORE_INFO']))) ?>"><div class="n"><?= (int)$claimStats['waiting_claims'] ?></div><div class="l">Waiting on student</div></a>
    <a class="stat ok" style="text-decoration:none;color:inherit" href="<?= e($claimsPageUrl . '?' . http_build_query(array_merge($filterQuery, ['status'=>'APPROVED']))) ?>"><div class="n"><?= (int)$claimStats['approved_claims'] ?></div><div class="l">Approved</div></a>
    <a class="stat warn" style="text-decoration:none;color:inherit" href="<?= e($claimsPageUrl . '?' . http_build_query(array_merge($filterQuery, ['status'=>'DISPUTED']))) ?>"><div class="n"><?= (int)$claimStats['disputed_claims'] ?></div><div class="l">Disputed claims</div></a>
  </div>
  <div class="btn-row">
    <?php foreach ($statusLinks as $key => $label): ?>
      <a class="btn <?= $status === $key ? 'btn-primary' : 'btn-outline' ?> btn-sm"
         href="<?= e($claimsPageUrl . '?' . http_build_query(array_merge($filterQuery, ['status'=>$key]))) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>
  <form class="filters mt" method="get" action="<?= e($claimsPageUrl) ?>">
    <input type="hidden" name="portal" value="staff">
    <input type="hidden" name="status" value="<?= e($status) ?>">
    <input type="hidden" name="page" value="<?= $page ?>">
    <div class="field"><label for="claim-priority">Processing priority</label><select id="claim-priority" name="priority"><option value="ALL"<?= $priority==='ALL'?' selected':'' ?>>All claims</option><option value="EXPRESS"<?= $priority==='EXPRESS'?' selected':'' ?>>Express first</option><option value="REGULAR"<?= $priority==='REGULAR'?' selected':'' ?>>Regular only</option></select></div>
    <div class="field"><label for="internal-priority">Internal priority</label><select id="internal-priority" name="processing"><option value="ALL">All priorities</option><?php foreach(['CRITICAL','EXPRESS','HIGH','NORMAL'] as $v): ?><option value="<?= $v ?>"<?= $processing===$v?' selected':'' ?>><?= e(ucfirst(strtolower($v))) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="claim-search">Search</label>
      <input type="search" id="claim-search" name="q" value="<?= e($search) ?>"
             placeholder="Claim, student ID, item or reference"></div>
    <button class="btn btn-primary" type="submit">Search claims</button>
    <a class="btn btn-outline" href="<?= e($claimsPageUrl . '?' . http_build_query([
      'portal'=>'staff','status'=>$status,'priority'=>'ALL','processing'=>'ALL'
    ])) ?>">Clear search</a>
  </form>
  <p class="tiny muted"><?= $total ?> claim<?= $total === 1 ? '' : 's' ?> match these filters.</p>
</section>
<?php else: ?>
<section class="card">
  <a class="btn btn-outline btn-sm" href="<?= e($claimDetailsReturnUrl) ?>">Back to search results</a>
  <h1 class="mt">Claim details</h1>
  <p class="muted">Detailed claim, report, match, custody, evidence, and workflow history for this Staff A review.</p>
</section>
<?php endif; ?>

<?php if (!$claims): ?>
  <div class="card empty"><h3><?= $search !== '' ? 'No claims match your search.' : ($claimDetailsMode ? 'Claim not available' : 'No claims in this queue') ?></h3>
    <p class="muted"><?= $claimDetailsMode ? 'The claim may no longer exist or is unavailable.' : 'New student claims appear in Open review.' ?></p>
    <?php if ($search !== '' && !$claimDetailsMode): ?><a class="btn btn-outline" href="<?= e($claimsPageUrl . '?' . http_build_query(['portal'=>'staff','status'=>$status,'priority'=>'ALL','processing'=>'ALL'])) ?>">Clear search</a><?php endif; ?>
  </div>
<?php else: ?>
<div id="claimBody">
<?php foreach ($claims as $claim): ?>
  <?php
    $detailQuery = [
      'claim_id' => (int)$claim['claim_id'],
      'return_status' => $status,
      'return_priority' => $priority,
      'return_processing' => $processing,
      'return_page' => $page,
    ];
    if ($search !== '') $detailQuery['return_q'] = $search;
  ?>
  <article class="card" id="claim-<?= (int)$claim['claim_id'] ?>">
    <div class="card-head">
      <div>
        <h2 style="margin:0"><?= item_type_indicator('FOUND') ?> <?= e($claim['item_name']) ?> <span class="tiny muted"><?= e($claim['reference_code']) ?></span></h2>
        <span class="tiny muted"><?= e(claim_reference((int)$claim['claim_id'])) ?> · submitted <?= human_date($claim['created_at']) ?></span>
        <?php if (!$claimDetailsMode): ?>
          <a class="btn btn-outline btn-sm mt" href="<?= e(APP_URL . '/office-a/claim-details.php?' . http_build_query($detailQuery)) ?>">View Details</a>
        <?php endif; ?>
      </div>
      <details class="mt"><summary>Connected return progress</summary><?php render_return_process_timeline([
          'claim_status'=>$claim['status'],'admin_approval_status'=>$claim['admin_approval_status'],
          'found_reported_at'=>$claim['found_reported_at'],'match_status'=>$claim['match_status'],
          'match_suggested_at'=>$claim['match_suggested_at'],'match_confirmed_at'=>$claim['match_confirmed_at'],
          'claim_created_at'=>$claim['created_at'],'review_started_at'=>$claim['review_started_at'],
          'reviewed_at'=>$claim['reviewed_at'],'admin_approved_at'=>$claim['admin_approved_at'],
          'task_id'=>$claim['task_id'],'handover_status'=>$claim['handover_status'],
          'handover_created_at'=>$claim['handover_created_at'],'arrived_at'=>$claim['arrived_at'],
          'arrival_role'=>$claim['arrival_role'],'identity_result'=>$claim['identity_result'],
          'identity_at'=>$claim['identity_at'],'item_result'=>$claim['item_result'],'item_at'=>$claim['item_at'],
          'release_id'=>$claim['release_id'],'released_at'=>$claim['released_at'],
      ]); ?></details>
        <div>
          <?= $claim['collection_priority']==='EXPRESS'?'<span class="badge badge-warn">EXPRESS PRIORITY</span>':'' ?>
          <span class="badge <?= $claim['processing_priority']==='CRITICAL'?'badge-danger':($claim['processing_priority']==='NORMAL'?'badge-muted':'badge-warn') ?>">
            <?= e($claim['processing_priority']) ?> INTERNAL
          </span>
          <?= (int)$claim['competing_claim_count']>0?'<span class="badge badge-danger">COMPETING CLAIMS: '.(int)$claim['competing_claim_count'].'</span>':'' ?>
          <?= status_badge($claim['status']) ?>
        </div>
    </div>

    <div class="grid grid-2">
      <section>
        <h3>Claimant and item record</h3>
        <table>
          <tr><th>Student</th><td><?= e($claim['first_name'] . ' ' . $claim['last_name']) ?></td></tr>
          <tr><th>Student ID</th><td><?= e($claim['student_number']) ?></td></tr>
          <tr><th>Item category</th><td><?= e($claim['category']) ?></td></tr>
          <tr><th>Found report</th><td><?= e($claim['reference_code']) ?> (FR-<?= str_pad((string)$claim['found_report_id'],6,'0',STR_PAD_LEFT) ?>) · <?= e($claim['found_status']) ?><br><span class="tiny muted"><?= human_date($claim['found_at']) ?> · <?= e(trim(($claim['found_location'] ?: '') . ($claim['found_place_detail'] ? ' · ' . $claim['found_place_detail'] : '')) ?: 'Location not recorded') ?></span></td></tr>
          <tr><th>Lost report</th><td><?= e($claim['lost_reference'] ?: 'Not linked') ?><?= $claim['lost_report_id'] ? ' (LR-'.str_pad((string)$claim['lost_report_id'],6,'0',STR_PAD_LEFT).') · '.e($claim['lost_status']) : '' ?>
            <?php if ($claim['lost_report_id']): ?><br><span class="tiny muted"><?= e($claim['lost_item_name']) ?> · <?= human_date($claim['lost_at']) ?> · <?= e(trim(($claim['lost_location'] ?: '') . ($claim['lost_place_detail'] ? ' · ' . $claim['lost_place_detail'] : '')) ?: 'Location not recorded') ?></span><?php endif; ?>
          </td></tr>
          <tr><th>Match / custody</th><td><?= e($claim['match_status'] ?: 'Not linked') ?><?= $claim['match_score']!==null ? ' · '.$claim['match_score'].'/100' : '' ?> · <?= e($claim['custody_storage'] ? 'In custody: '.$claim['custody_storage'] : 'No active Staff custody') ?></td></tr>
          <tr><th>Collection preference</th><td><?= e(ucwords(strtolower(str_replace('_',' ',$claim['collection_preference'] ?: 'not selected')))) ?></td></tr>
          <tr><th>Program / year</th><td><?= e($claim['program'] ?: '—') ?> · <?= e($claim['year_level'] ?: '—') ?></td></tr>
          <tr><th>Item description</th><td><?= e($claim['description'] ?: '—') ?></td></tr>
          <tr><th>Brand / model</th><td><?= e(trim(($claim['brand'] ?: '') . ' ' . ($claim['model'] ?: '')) ?: '—') ?></td></tr>
          <tr><th>Color / condition</th><td><?= e($claim['color'] ?: '—') ?> · <?= e($claim['item_condition'] ?: '—') ?></td></tr>
          <tr><th>Private ownership details</th><td><?= e($claim['unique_marks'] ?: 'None recorded') ?></td></tr>
        </table>
      </section>

      <section>
        <h3>Ownership evidence</h3>
        <p><?= nl2br(e($claim['evidence_notes'] ?: 'No written evidence provided.')) ?></p>
        <?php $hasSubmittedPhoto = false; ?>
        <?php foreach (($evidence[$claim['claim_id']] ?? []) as $entry): ?>
          <?php if ($entry['file_reference']): ?>
            <?php
              $evidenceUrl = APP_URL . '/api/files/evidence.php?ref=' . urlencode($entry['file_reference']);
              $isImage = in_array(strtolower((string)$entry['mime_type']), ['image/jpeg','image/png','image/webp','image/gif'], true);
              $uploadedAt = $entry['created_at'] ? human_date($entry['created_at']) : null;
              if ($isImage) $hasSubmittedPhoto = true;
            ?>
            <?php if ($isImage): ?>
              <figure class="evidence-preview">
                <img src="<?= e($evidenceUrl) ?>" alt="Supporting <?= e(strtolower($entry['type'])) ?> evidence"
                     class="claim-evidence-preview" loading="lazy">
                <figcaption class="tiny muted">
                  <?= e($entry['original_name'] ?: basename($entry['file_reference'])) ?>
                  <?= $uploadedAt ? ' · Uploaded ' . e($uploadedAt) : '' ?>
                </figcaption>
              </figure>
            <?php endif; ?>
            <p>
              <a href="<?= e($evidenceUrl) ?>" target="_blank" rel="noopener">Open supporting <?= e(strtolower($entry['type'])) ?> evidence</a>
              <?= $isImage ? '' : ' (document)' ?>
            </p>
          <?php endif; ?>
        <?php endforeach; ?>
        <?php if (!$hasSubmittedPhoto): ?>
          <p class="tiny muted">No photograph submitted.</p>
        <?php endif; ?>
        <p class="tiny muted">Assessment: <?= status_badge($claim['ownership_assessment']) ?>
          <?php if ($claim['ownership_review_note']): ?> · <?= e($claim['ownership_review_note']) ?><?php endif; ?>
        </p>
        <?php if ($claim['decision_reason']): ?><p class="tiny muted">Decision note: <?= e($claim['decision_reason']) ?></p><?php endif; ?>
        <?php if ($claim['reviewer']): ?><p class="tiny muted">Decision recorded by <?= e($claim['reviewer']) ?>.</p><?php endif; ?>
      </section>
    </div>

    <?php if (in_array($claim['status'], ['PENDING', 'UNDER_REVIEW', 'MORE_INFO', 'APPROVED', 'READY_FOR_RELEASE'], true)): ?>
      <div class="btn-row mt">
        <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/office-a/messages.php?case_type=CLAIM&amp;case_id=<?= (int)$claim['claim_id'] ?>">Message claimant</a>
      </div>
    <?php endif; ?>

    <?php if (in_array($claim['status'], ['PENDING', 'UNDER_REVIEW', 'MORE_INFO'], true)): ?>
      <div class="btn-row mt">
        <button class="btn btn-outline btn-sm" data-modal="ownershipModal"
          data-fill='<?= e(json_encode(['claim_id'=>(string)$claim['claim_id'],'item'=>$claim['item_name'],'decision'=>'START_REVIEW'])) ?>'>Start / continue review</button>
        <button class="btn btn-success btn-sm" data-modal="ownershipModal"
          data-fill='<?= e(json_encode(['claim_id'=>(string)$claim['claim_id'],'item'=>$claim['item_name'],'decision'=>'APPROVED'])) ?>'>Approve ownership</button>
        <button class="btn btn-outline btn-sm" data-modal="ownershipModal"
          data-fill='<?= e(json_encode(['claim_id'=>(string)$claim['claim_id'],'item'=>$claim['item_name'],'decision'=>'MORE_INFO'])) ?>'>Request more information</button>
        <button class="btn btn-danger btn-sm" data-modal="ownershipModal"
          data-fill='<?= e(json_encode(['claim_id'=>(string)$claim['claim_id'],'item'=>$claim['item_name'],'decision'=>'REJECTED'])) ?>'>Reject claim</button>
      </div>
    <?php elseif (in_array($claim['status'], ['READY_FOR_RELEASE', 'APPROVED'], true)): ?>
      <div class="alert alert-info mt">Staff A approved ownership. Campus Security can process the handover without an additional Administrative Oversight approval. No appointment is required for collection.</div>
      <?php if (($claim['admin_approval_status'] ?? '') === 'RETURNED_FOR_CLARIFICATION'): ?>
        <div class="alert alert-warn mt">Admin requested clarification: <?= e($claim['admin_decision_reason'] ?: 'Review the claim details.') ?></div>
        <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/claims/resubmit-admin.php" data-reload="yes" novalidate>
          <input type="hidden" name="claim_id" value="<?= (int)$claim['claim_id'] ?>">
          <div class="field"><label for="admin-clarification-<?= (int)$claim['claim_id'] ?>">Clarification completed</label><input id="admin-clarification-<?= (int)$claim['claim_id'] ?>" name="reason" required minlength="5" maxlength="255"></div>
          <button class="btn btn-primary btn-sm" type="submit">Resubmit to Admin</button>
        </form>
      <?php endif; ?>
    <?php elseif (in_array($claim['status'], ['COMPLETED', 'RELEASED'], true)): ?>
      <div class="alert alert-ok mt">Handover recorded<?= $claim['release_count'] ? '.' : ' (legacy claim record).' ?></div>
    <?php endif; ?>
  </article>
  <?php if ($claimDetailsMode): ?>
    <section class="card">
      <h2>Claim history</h2>
      <?php if (!$claimHistory): ?><p class="muted">No claim history has been recorded.</p><?php else: ?>
        <div class="table-wrap"><table><thead><tr><th>When</th><th>Event</th><th>Actor</th><th>Notes</th></tr></thead><tbody>
          <?php foreach ($claimHistory as $event): ?>
            <tr><td class="nowrap"><?= human_date($event['created_at']) ?></td>
              <td><?= e(ucwords(strtolower(str_replace('_', ' ', $event['event'])))) ?></td>
              <td><?= e($event['actor'] ?: 'system') ?></td><td><?= e($event['note'] ?: '—') ?></td></tr>
          <?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>
    </section>
  <?php endif; ?>
<?php endforeach; ?>
</div>
<?php if (!$claimDetailsMode && $pages > 1): $query = array_merge($filterQuery, ['page' => $page]); ?>
  <div class="btn-row mt">
    <?php if ($page > 1): $query['page'] = $page - 1; ?>
      <a class="btn btn-outline btn-sm" href="<?= e($claimsPageUrl . '?' . http_build_query($query)) ?>">Previous</a>
    <?php endif; ?>
    <span class="tiny muted">Page <?= $page ?> of <?= $pages ?></span>
    <?php if ($page < $pages): $query['page'] = $page + 1; ?>
      <a class="btn btn-outline btn-sm" href="<?= e($claimsPageUrl . '?' . http_build_query($query)) ?>">Next</a>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php endif; ?>

<div class="modal" id="ownershipModal" hidden role="dialog" aria-modal="true" aria-labelledby="ownershipTitle">
  <h2 id="ownershipTitle">Staff ownership decision</h2>
  <p class="muted">Claim for <strong data-fill="item"></strong>. This note is recorded in the claim history and shared with the student when a decision is made.</p>
  <form class="js-form" data-endpoint="<?= APP_URL ?>/api/claims/review.php" data-reload="yes" novalidate>
    <input type="hidden" name="claim_id" data-value="claim_id">
    <input type="hidden" name="decision" data-value="decision">
    <div class="field">
      <label for="ownership-reason">Ownership assessment / explanation</label>
      <textarea id="ownership-reason" name="reason" required data-minlength="5" maxlength="255"
                placeholder="Explain what evidence supports the decision or what additional detail is needed."></textarea>
    </div>
    <div class="modal-actions">
      <button class="btn btn-outline" type="button" data-close-modal>Cancel</button>
      <button class="btn btn-primary" type="submit">Save Staff review</button>
    </div>
  </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
