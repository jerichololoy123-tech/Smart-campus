<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['admin', 'office_a'];
require_once __DIR__ . '/../middleware/role.php';
if (!user_has_permission('claim.review')) {
    http_response_code(403);
    require __DIR__ . '/../includes/denied.php';
    exit;
}
$PAGE_TITLE = 'Office A claim review';

$status = strtoupper(trim((string)($_GET['status'] ?? 'OPEN')));
$search = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 120);
$page = min(10000, max(1, (int)($_GET['page'] ?? 1)));
$perPage = 25;
$validStatuses = [
    'OPEN', 'PENDING', 'UNDER_REVIEW', 'MORE_INFO', 'APPROVED',
    'READY_FOR_RELEASE', 'REJECTED', 'COMPLETED', 'RELEASED', 'WITHDRAWN', 'ALL',
];
if (!in_array($status, $validStatuses, true)) $status = 'OPEN';

$conditions = [];
$params = [];
if ($status === 'OPEN') $conditions[] = "c.status IN ('PENDING','UNDER_REVIEW','MORE_INFO')";
elseif ($status !== 'ALL') {
    $conditions[] = 'c.status=?';
    $params[] = $status;
}
if ($search !== '') {
    $conditions[] = "(i.name LIKE ? OR i.reference_code LIKE ? OR s.student_number LIKE ?
                      OR s.first_name LIKE ? OR s.last_name LIKE ? OR CAST(c.claim_id AS CHAR) LIKE ?)";
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like, $like);
}
$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
$countStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM claims c
       JOIN found_reports fr ON fr.found_report_id=c.found_report_id
       JOIN items i ON i.item_id=fr.item_id
       JOIN students s ON s.user_id=c.claimant_user_id
     $where"
);
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;
$stmt = $pdo->prepare(
    "SELECT c.claim_id, c.status, c.evidence_notes, c.decision_reason,
            c.ownership_assessment, c.ownership_review_note,
            c.created_at, c.review_started_at, c.reviewed_at,
            i.item_id, i.name AS item_name, i.reference_code, i.description,
            i.brand, i.model, i.color, i.unique_marks, i.item_condition,
            s.first_name, s.last_name, s.student_number, s.program, s.year_level,
            reviewer.username AS reviewer,
            (SELECT COUNT(*) FROM release_transactions rt WHERE rt.claim_id=c.claim_id) AS release_count
       FROM claims c
       JOIN found_reports fr ON fr.found_report_id=c.found_report_id
       JOIN items i ON i.item_id=fr.item_id
       JOIN students s ON s.user_id=c.claimant_user_id
       LEFT JOIN users reviewer ON reviewer.user_id=c.reviewed_by
      $where
      ORDER BY CASE c.status
          WHEN 'PENDING' THEN 0 WHEN 'UNDER_REVIEW' THEN 1 WHEN 'MORE_INFO' THEN 2 ELSE 3 END,
          c.created_at ASC
      LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$claims = $stmt->fetchAll();

$evidence = [];
if ($claims) {
    $claimIds = array_column($claims, 'claim_id');
    $in = implode(',', array_fill(0, count($claimIds), '?'));
    $stmt = $pdo->prepare(
        "SELECT claim_id, type, file_reference, notes
           FROM claim_evidence WHERE claim_id IN ($in) ORDER BY evidence_id"
    );
    $stmt->execute($claimIds);
    foreach ($stmt->fetchAll() as $row) $evidence[$row['claim_id']][] = $row;
}

$statusLinks = [
    'OPEN' => 'Open review',
    'PENDING' => 'Pending',
    'UNDER_REVIEW' => 'In review',
    'MORE_INFO' => 'Waiting on student',
    'READY_FOR_RELEASE' => 'Approved',
    'REJECTED' => 'Rejected',
    'COMPLETED' => 'Completed',
    'RELEASED' => 'Legacy released',
    'ALL' => 'All claims',
];
require __DIR__ . '/../includes/header.php';
?>
<section class="card">
  <p class="muted">Office A alone assesses ownership evidence and decides claims. Office B performs identity and physical-item checks only after approval.</p>
  <div class="btn-row">
    <?php foreach ($statusLinks as $key => $label): ?>
      <a class="btn <?= $status === $key ? 'btn-primary' : 'btn-outline' ?> btn-sm"
         href="?status=<?= e($key) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>
  <form class="filters mt" method="get" action="<?= APP_URL ?>/admin/claims.php">
    <input type="hidden" name="status" value="<?= e($status) ?>">
    <div class="field"><label for="claim-search">Search</label>
      <input type="search" id="claim-search" name="q" value="<?= e($search) ?>"
             placeholder="Claim, student ID, item or reference"></div>
    <button class="btn btn-primary" type="submit">Search claims</button>
    <a class="btn btn-outline" href="<?= APP_URL ?>/admin/claims.php?status=<?= e($status) ?>">Clear search</a>
  </form>
  <p class="tiny muted"><?= $total ?> claim<?= $total === 1 ? '' : 's' ?> match these filters.</p>
</section>

<?php if (!$claims): ?>
  <div class="card empty"><h3>No claims in this queue</h3><p class="muted">New student claims appear in Open review.</p></div>
<?php else: ?>
<div id="claimBody">
<?php foreach ($claims as $claim): ?>
  <article class="card">
    <div class="card-head">
      <div>
        <h2 style="margin:0"><?= item_type_indicator('FOUND') ?> <?= e($claim['item_name']) ?> <span class="tiny muted"><?= e($claim['reference_code']) ?></span></h2>
        <span class="tiny muted"><?= e(claim_reference((int)$claim['claim_id'])) ?> · submitted <?= human_date($claim['created_at']) ?></span>
      </div>
      <?= status_badge($claim['status']) ?>
    </div>

    <div class="grid grid-2">
      <section>
        <h3>Claimant and item record</h3>
        <table>
          <tr><th>Student</th><td><?= e($claim['first_name'] . ' ' . $claim['last_name']) ?></td></tr>
          <tr><th>Student ID</th><td><?= e($claim['student_number']) ?></td></tr>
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
        <?php foreach (($evidence[$claim['claim_id']] ?? []) as $entry): ?>
          <?php if ($entry['type'] === 'PHOTO' && $entry['file_reference']): ?>
            <p><a href="<?= APP_URL ?>/api/files/evidence.php?ref=<?= e(urlencode($entry['file_reference'])) ?>"
                  target="_blank" rel="noopener">Open supporting evidence photo</a></p>
          <?php endif; ?>
        <?php endforeach; ?>
        <p class="tiny muted">Assessment: <?= status_badge($claim['ownership_assessment']) ?>
          <?php if ($claim['ownership_review_note']): ?> · <?= e($claim['ownership_review_note']) ?><?php endif; ?>
        </p>
        <?php if ($claim['decision_reason']): ?><p class="tiny muted">Decision note: <?= e($claim['decision_reason']) ?></p><?php endif; ?>
        <?php if ($claim['reviewer']): ?><p class="tiny muted">Decision recorded by <?= e($claim['reviewer']) ?>.</p><?php endif; ?>
      </section>
    </div>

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
      <div class="alert alert-info mt">Office A approved ownership. Identity verification, item inspection and handover remain with Office B.</div>
    <?php elseif (in_array($claim['status'], ['COMPLETED', 'RELEASED'], true)): ?>
      <div class="alert alert-ok mt">Handover recorded<?= $claim['release_count'] ? '.' : ' (legacy claim record).' ?></div>
    <?php endif; ?>
  </article>
<?php endforeach; ?>
</div>
<?php if ($pages > 1): $query = ['status' => $status, 'q' => $search]; ?>
  <div class="btn-row mt">
    <?php if ($page > 1): $query['page'] = $page - 1; ?>
      <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/admin/claims.php?<?= e(http_build_query($query)) ?>">Previous</a>
    <?php endif; ?>
    <span class="tiny muted">Page <?= $page ?> of <?= $pages ?></span>
    <?php if ($page < $pages): $query['page'] = $page + 1; ?>
      <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/admin/claims.php?<?= e(http_build_query($query)) ?>">Next</a>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php endif; ?>

<div class="modal" id="ownershipModal" hidden role="dialog" aria-modal="true" aria-labelledby="ownershipTitle">
  <h2 id="ownershipTitle">Office A ownership decision</h2>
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
      <button class="btn btn-primary" type="submit">Save Office A review</button>
    </div>
  </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
