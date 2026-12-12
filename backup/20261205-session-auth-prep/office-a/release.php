<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Handover and release';
$U = current_user();

$qtext = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
$params = [];
$where = [
    "c.status IN ('READY_FOR_RELEASE','COMPLETED','RELEASED')",
    "c.admin_approval_status IN ('APPROVED','NOT_REQUIRED','ON_HOLD','RETURNED_FOR_CLARIFICATION')",
    "ht.status<>'CANCELLED'",
];
if ($qtext !== '') {
    $where[] = "(s.first_name LIKE ? OR s.last_name LIKE ? OR s.student_number LIKE ? OR i.name LIKE ? OR i.reference_code LIKE ?)";
    $like = '%' . $qtext . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
$sql = "SELECT c.claim_id,c.status AS claim_status,c.admin_approval_status,c.ownership_assessment,
               c.created_at AS claim_created_at,c.review_started_at,c.reviewed_at,c.admin_approved_at,c.match_id,
               c.identity_verification_status,c.identity_verified,
               ht.task_id,ht.status AS handover_status,ht.created_at AS handover_created_at,ht.received_at,
               i.item_id,i.name AS item_name,i.reference_code,i.description,i.brand,i.model,i.color,
               i.unique_marks,i.item_condition,i.status AS item_status,
               (SELECT u.username FROM identity_verifications iv
                  JOIN users u ON u.user_id=iv.verifier_user_id
                  JOIN roles ir ON ir.role_id=u.role_id
                 WHERE iv.claim_id=c.claim_id AND ir.role_name='security'
                 ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS identity_verifier,
               c.identity_verification_note,
               (SELECT iv.reason FROM identity_verifications iv
                  JOIN users iu ON iu.user_id=iv.verifier_user_id
                  JOIN roles ir ON ir.role_id=iu.role_id
                 WHERE iv.claim_id=c.claim_id AND ir.role_name='security'
                 ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS identity_reason,
               (SELECT u.username FROM item_verifications iv
                  JOIN users u ON u.user_id=iv.verifier_user_id
                  JOIN roles ir ON ir.role_id=u.role_id
                 WHERE iv.claim_id=c.claim_id AND ir.role_name='security'
                 ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS item_verifier,
               (SELECT iv.reason FROM item_verifications iv
                  JOIN users iu ON iu.user_id=iv.verifier_user_id
                  JOIN roles ir ON ir.role_id=iu.role_id
                 WHERE iv.claim_id=c.claim_id AND ir.role_name='security'
                 ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS item_reason,
               (SELECT iv.notes FROM item_verifications iv
                  JOIN users iu ON iu.user_id=iv.verifier_user_id
                  JOIN roles ir ON ir.role_id=iu.role_id
                 WHERE iv.claim_id=c.claim_id AND ir.role_name='security'
                 ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS item_notes,
               s.student_id,s.user_id AS claimant_user_id,s.first_name,s.last_name,s.student_number,s.status AS student_status,
               fr.found_report_id,fr.created_at AS found_reported_at,fr.status AS found_status,
               m.status AS match_status,m.lost_report_id AS matched_lost_report_id,
               lost_item.reference_code AS lost_reference,m.created_at AS match_suggested_at,m.reviewed_at AS match_confirmed_at,
               cr.request_code,cr.status AS collection_status,cr.arrived_at,cr.assigned_officer_user_id,
               arrival_role.role_name AS arrival_role,
               (SELECT rt.release_id FROM release_transactions rt WHERE rt.claim_id=c.claim_id ORDER BY rt.release_id DESC LIMIT 1) AS release_id,
               (SELECT rt.released_at FROM release_transactions rt WHERE rt.claim_id=c.claim_id ORDER BY rt.release_id DESC LIMIT 1) AS released_at,
               arrival_user.username AS arrival_officer,assigned_role.role_name AS assigned_role,
               (SELECT p.file_reference FROM item_photos p
                 WHERE p.item_id=i.item_id AND p.visibility='PUBLIC'
                 ORDER BY p.photo_id LIMIT 1) AS item_photo,
               (SELECT cu.storage_place FROM custody_records cu
                 WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
                 ORDER BY cu.custody_id DESC LIMIT 1) AS storage_place,
               (SELECT COUNT(*) FROM custody_records cu
                 WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY') AS active_custody_count,
               (SELECT COUNT(*) FROM custody_records cu
                  JOIN users receiver ON receiver.user_id=cu.received_by
                  JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
                 WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
                   AND receiver_role.role_name='staff') AS office_custody_count,
               EXISTS (SELECT 1 FROM release_transactions rt
                        WHERE rt.claim_id=c.claim_id OR rt.item_id=i.item_id) AS already_released,
               EXISTS (SELECT 1 FROM campus_ids ci
                        WHERE ci.student_id=s.student_id AND ci.status='ACTIVE'
                          AND (ci.expiry_date IS NULL OR ci.expiry_date>=CURRENT_DATE())) AS active_campus_id,
               (SELECT iv.result FROM identity_verifications iv
                  JOIN users iu ON iu.user_id=iv.verifier_user_id
                  JOIN roles ir ON ir.role_id=iu.role_id
                 WHERE iv.claim_id=c.claim_id AND ir.role_name='security'
                 ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS identity_result,
               (SELECT iv.verified_at FROM identity_verifications iv
                  JOIN users iu ON iu.user_id=iv.verifier_user_id
                  JOIN roles ir ON ir.role_id=iu.role_id
                 WHERE iv.claim_id=c.claim_id AND ir.role_name='security'
                 ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS identity_verified_at,
               (SELECT iv.result FROM item_verifications iv
                  JOIN users iu ON iu.user_id=iv.verifier_user_id
                  JOIN roles ir ON ir.role_id=iu.role_id
                 WHERE iv.claim_id=c.claim_id AND ir.role_name='security'
                 ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS item_result,
               (SELECT iv.verified_at FROM item_verifications iv
                  JOIN users iu ON iu.user_id=iv.verifier_user_id
                  JOIN roles ir ON ir.role_id=iu.role_id
                 WHERE iv.claim_id=c.claim_id AND ir.role_name='security'
                 ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS item_verified_at
          FROM claims c
          JOIN handover_tasks ht ON ht.claim_id=c.claim_id
          JOIN found_reports fr ON fr.found_report_id=c.found_report_id
          JOIN items i ON i.item_id=ht.item_id AND i.item_id=fr.item_id
          LEFT JOIN matches m ON m.match_id=c.match_id
          LEFT JOIN lost_reports matched_lost ON matched_lost.lost_report_id=m.lost_report_id
          LEFT JOIN items lost_item ON lost_item.item_id=matched_lost.item_id
          JOIN students s ON s.user_id=c.claimant_user_id
          LEFT JOIN collection_requests cr
            ON cr.request_id=(SELECT MAX(cx.request_id) FROM collection_requests cx WHERE cx.task_id=ht.task_id)
          LEFT JOIN users arrival_user ON arrival_user.user_id=cr.arrived_by
          LEFT JOIN roles arrival_role ON arrival_role.role_id=arrival_user.role_id
          LEFT JOIN users assigned_user ON assigned_user.user_id=cr.assigned_officer_user_id
          LEFT JOIN roles assigned_role ON assigned_role.role_id=assigned_user.role_id
         WHERE " . implode(' AND ', $where) . "
         ORDER BY ht.updated_at ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<header class="page-header">
  <div><p class="eyebrow">Staff · Lost &amp; Found Office</p><h1>Handover progress</h1>
    <p class="muted">Review approved handovers, Security verification results, and completed return records.</p></div>
</header>
<section class="card">
  <form method="get" class="form-grid">
    <div class="field"><label for="q">Search</label><input id="q" name="q" value="<?= e($qtext) ?>" maxlength="100" placeholder="Student, claim, or item"></div>
    <div class="field" style="align-self:end"><button class="btn btn-primary" type="submit">Search</button></div>
  </form>
</section>
<section class="card">
<?php if (!$rows): ?>
  <div class="empty"><h2>No handovers to show</h2><p class="muted">Approved claims and completed return records will appear here.</p></div>
<?php else: foreach ($rows as $r):
    $custodyOk = (int)$r['active_custody_count'] === 1
        && (int)$r['office_custody_count'] === 1
        && trim((string)($r['storage_place'] ?? '')) !== '';
    $noHold = !in_array($r['handover_status'], ['ON_HOLD','RETURNED_FOR_CLARIFICATION','CANCELLED','COMPLETED'], true)
        && !in_array($r['admin_approval_status'], ['ON_HOLD','RETURNED_FOR_CLARIFICATION','CANCELLED'], true);
    if ($r['release_id']) {
        $progressLabel = 'Completed';
    } elseif (!$noHold) {
        $progressLabel = 'On hold';
    } elseif ($r['handover_status'] === 'AWAITING_COLLECTION') {
        $progressLabel = 'Approved – Waiting for Office A preparation';
    } elseif ($r['handover_status'] === 'READY_FOR_COLLECTION') {
        $progressLabel = 'Approved – Waiting for Security';
    } elseif ($r['handover_status'] === 'IN_COLLECTION'
        && $r['identity_result'] === 'VERIFIED' && $r['item_result'] === 'VERIFIED') {
        $progressLabel = 'Ready for physical handover';
    } elseif ($r['handover_status'] === 'IN_COLLECTION') {
        $progressLabel = 'Security verification in progress';
    } else {
        $progressLabel = ucwords(strtolower(str_replace('_', ' ', $r['handover_status'])));
    }
?>
  <article class="card" id="claim-<?= (int)$r['claim_id'] ?>" style="box-shadow:none">
    <div class="card-head"><div><h2><?= e($r['item_name']) ?> · <?= e($r['reference_code']) ?></h2>
      <p class="muted"><?= e(claim_reference((int)$r['claim_id'])) ?> · Lost Report #<?= (int)$r['matched_lost_report_id'] ?><?= $r['lost_reference']?' ('.e($r['lost_reference']).')':'' ?> · Found Report #<?= (int)$r['found_report_id'] ?> · HO-<?= str_pad((string)$r['task_id'],6,'0',STR_PAD_LEFT) ?></p></div><?= status_badge($progressLabel) ?></div>
    <details class="mt"><summary>Connected return progress</summary><?php render_return_process_timeline([
        'claim_status'=>$r['claim_status'],'admin_approval_status'=>$r['admin_approval_status'],
        'found_reported_at'=>$r['found_reported_at'],'match_status'=>$r['match_status'],
        'match_suggested_at'=>$r['match_suggested_at'],'match_confirmed_at'=>$r['match_confirmed_at'],
        'claim_created_at'=>$r['claim_created_at'],'review_started_at'=>$r['review_started_at'],
        'reviewed_at'=>$r['reviewed_at'],'admin_approved_at'=>$r['admin_approved_at'],
        'task_id'=>$r['task_id'],'handover_status'=>$r['handover_status'],
        'handover_created_at'=>$r['handover_created_at'],'arrived_at'=>$r['arrived_at'],
        'arrival_role'=>$r['arrival_role'],'identity_result'=>$r['identity_result'],
        'identity_at'=>$r['identity_verified_at'],'item_result'=>$r['item_result'],
        'item_at'=>$r['item_verified_at'],'release_id'=>$r['release_id'],'released_at'=>$r['released_at'],
    ]); ?></details>
    <div class="grid grid-2">
      <div><p><strong>Student:</strong> <?= e($r['first_name'].' '.$r['last_name']) ?> (<?= e($r['student_number']) ?>)</p>
        <p><strong>Student status:</strong> <?= status_badge($r['student_status']) ?></p>
        <p><strong>Walk-in:</strong> <?= e($r['request_code'] ?: 'Not requested') ?> · <?= e($r['collection_status'] ?: 'Not recorded') ?></p>
        <p><strong>Student arrival:</strong> <?= $r['arrived_at'] ? human_date($r['arrived_at']).' · '.e($r['arrival_officer'] ?: 'Officer') : 'Not recorded' ?></p>
      </div>
      <div><p><strong>Ownership:</strong> <?= status_badge($r['ownership_assessment']) ?></p>
        <p><strong>Office A storage:</strong> <?= e($r['storage_place'] ?: 'Not recorded') ?></p>
      </div>
    </div>

    <?php if ($r['item_photo']): ?>
      <img class="claim-thumb claim-detail-thumb mt" src="<?= e(item_photo_url($r['item_photo'])) ?>" alt="Photo of <?= e($r['item_name']) ?>">
    <?php endif; ?>
    <p><strong>Found item:</strong> <?= e($r['description'] ?: 'No description recorded') ?></p>
    <p><strong>Brand / model:</strong> <?= e(trim(($r['brand'] ?: '') . ' ' . ($r['model'] ?: '')) ?: 'Not recorded') ?> · <strong>Color:</strong> <?= e($r['color'] ?: 'Not recorded') ?></p>
    <p><strong>Reference:</strong> <?= e($r['reference_code']) ?> · <strong>Distinguishing marks:</strong> <?= e($r['unique_marks'] ?: 'Not recorded') ?></p>

    <?php if ($r['handover_status'] === 'AWAITING_COLLECTION' && $noHold): ?>
      <?php if (!$custodyOk): ?>
      <div class="alert alert-warn">Cannot mark ready: the item must have exactly one active Lost &amp; Found Office custody record with a valid storage location.</div>
      <?php endif; ?>
      <?php if ($custodyOk): ?>
      <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/collection/mark-ready.php" data-reload="yes"
            data-confirm="Confirm Office A has physically received and stored <?= e($r['item_name']) ?> (<?= e($r['reference_code']) ?>) and is preparing it for collection?" novalidate>
        <input type="hidden" name="claim_id" value="<?= (int)$r['claim_id'] ?>">
        <div class="field"><label for="ready-note-<?= (int)$r['claim_id'] ?>">Readiness note (optional)</label>
          <input id="ready-note-<?= (int)$r['claim_id'] ?>" name="notes" maxlength="255"></div>
        <button class="btn btn-primary" type="submit">Mark as Ready for Collection</button>
      </form>
      <?php endif; ?>
    <?php endif; ?>


    <section class="card mt" style="box-shadow:none">
      <h3>Security verification and handover</h3>
      <p><strong>Student ID verification:</strong> <?= status_badge($r['identity_result'] ?: 'NOT_CHECKED') ?>
        <?= $r['identity_verifier'] ? ' · '.e($r['identity_verifier']).' · '.human_date($r['identity_verified_at']) : '' ?><?= $r['identity_reason'] ? ' · '.e($r['identity_reason']) : '' ?></p>
      <p><strong>Physical item verification:</strong> <?= status_badge($r['item_result'] ?: 'NOT_CHECKED') ?>
        <?= $r['item_verifier'] ? ' · '.e($r['item_verifier']).' · '.human_date($r['item_verified_at']) : '' ?><?= $r['item_reason'] ? ' · '.e($r['item_reason']) : '' ?><?= $r['item_notes'] ? ' · '.e($r['item_notes']) : '' ?></p>
      <?php if ($r['item_result'] === 'FAILED' || $r['identity_result'] === 'FAILED'): ?><p class="alert alert-warn">Security recorded a verification issue. Review the notes above and coordinate with Campus Security.</p><?php endif; ?>
      <?php if ($r['release_id']): ?><p class="alert alert-ok">Completed by Campus Security · receipt REL-<?= str_pad((string)$r['release_id'],6,'0',STR_PAD_LEFT) ?> · <?= human_date($r['released_at']) ?>.</p>
      <?php else: ?><p class="muted">Only Campus Security verifies the student and item and records the physical handover.</p><a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/staff/release.php?claim_id=<?= (int)$r['claim_id'] ?>">Open Security handover queue</a><?php endif; ?>
    </section>
  </article>
<?php endforeach; endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
