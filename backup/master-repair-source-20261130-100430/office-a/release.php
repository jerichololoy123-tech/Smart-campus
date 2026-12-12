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
    "c.status='READY_FOR_RELEASE'",
    "c.admin_approval_status IN ('APPROVED','NOT_REQUIRED','ON_HOLD','RETURNED_FOR_CLARIFICATION')",
    "ht.status NOT IN ('COMPLETED','CANCELLED')",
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
                 WHERE iv.claim_id=c.claim_id AND ir.role_name='staff'
                 ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS identity_verifier,
               c.identity_verification_note,
               (SELECT iv.reason FROM identity_verifications iv
                  JOIN users iu ON iu.user_id=iv.verifier_user_id
                  JOIN roles ir ON ir.role_id=iu.role_id
                 WHERE iv.claim_id=c.claim_id AND ir.role_name='staff'
                 ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS identity_reason,
               (SELECT u.username FROM item_verifications iv
                  JOIN users u ON u.user_id=iv.verifier_user_id
                  JOIN roles ir ON ir.role_id=u.role_id
                 WHERE iv.claim_id=c.claim_id AND ir.role_name='staff'
                 ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS item_verifier,
               (SELECT iv.reason FROM item_verifications iv
                  JOIN users iu ON iu.user_id=iv.verifier_user_id
                  JOIN roles ir ON ir.role_id=iu.role_id
                 WHERE iv.claim_id=c.claim_id AND ir.role_name='staff'
                 ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS item_reason,
               (SELECT iv.notes FROM item_verifications iv
                  JOIN users iu ON iu.user_id=iv.verifier_user_id
                  JOIN roles ir ON ir.role_id=iu.role_id
                 WHERE iv.claim_id=c.claim_id AND ir.role_name='staff'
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
                 WHERE iv.claim_id=c.claim_id AND ir.role_name='staff'
                 ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS identity_result,
               (SELECT iv.verified_at FROM identity_verifications iv
                  JOIN users iu ON iu.user_id=iv.verifier_user_id
                  JOIN roles ir ON ir.role_id=iu.role_id
                 WHERE iv.claim_id=c.claim_id AND ir.role_name='staff'
                 ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS identity_verified_at,
               (SELECT iv.result FROM item_verifications iv
                  JOIN users iu ON iu.user_id=iv.verifier_user_id
                  JOIN roles ir ON ir.role_id=iu.role_id
                 WHERE iv.claim_id=c.claim_id AND ir.role_name='staff'
                 ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS item_result,
               (SELECT iv.verified_at FROM item_verifications iv
                  JOIN users iu ON iu.user_id=iv.verifier_user_id
                  JOIN roles ir ON ir.role_id=iu.role_id
                 WHERE iv.claim_id=c.claim_id AND ir.role_name='staff'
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
  <div><p class="eyebrow">Staff · Lost &amp; Found Office</p><h1>Handover and release</h1>
    <p class="muted">Verify the student and item, then record the actual handover after the student arrives.</p></div>
</header>
<section class="card">
  <form method="get" class="form-grid">
    <div class="field"><label for="q">Search</label><input id="q" name="q" value="<?= e($qtext) ?>" maxlength="100" placeholder="Student, claim, or item"></div>
    <div class="field" style="align-self:end"><button class="btn btn-primary" type="submit">Search</button></div>
  </form>
</section>
<section class="card">
<?php if (!$rows): ?>
  <div class="empty"><h2>No active handovers</h2><p class="muted">Approved claims will appear here for Staff A preparation and release.</p></div>
<?php else: foreach ($rows as $r):
    $identityOk = $r['identity_result'] === 'VERIFIED'
        && $r['identity_verification_status'] === 'VERIFIED'
        && (int)$r['identity_verified'] === 1;
    $itemOk = $r['item_result'] === 'VERIFIED';
    $arrived = $r['arrived_at'] !== null
        && in_array($r['collection_status'], ['ARRIVED','UNDER_VERIFICATION'], true);
    $ownershipOk = $r['claim_status'] === 'READY_FOR_RELEASE'
        && in_array($r['admin_approval_status'], ['APPROVED','NOT_REQUIRED'], true)
        && $r['ownership_assessment'] === 'SUFFICIENT';
    $custodyOk = (int)$r['active_custody_count'] === 1 && (int)$r['office_custody_count'] === 1;
    $itemAvailable = $r['item_status'] === 'READY_FOR_RELEASE'
        && in_array($r['found_status'], ['OPEN','MATCHED'], true);
    $noHold = !in_array($r['handover_status'], ['ON_HOLD','RETURNED_FOR_CLARIFICATION','CANCELLED','COMPLETED'], true)
        && !in_array($r['admin_approval_status'], ['ON_HOLD','RETURNED_FOR_CLARIFICATION','CANCELLED'], true);
    $notReleased = !(int)$r['already_released'];
    $correctStudent = (int)$r['claimant_user_id'] > 0 && (int)$r['student_id'] > 0;
    $assignedToCurrentStaff = $r['assigned_role'] !== 'staff'
        || (int)$r['assigned_officer_user_id'] === (int)$U['user_id'];
    $releaseChecks = [
        'Ownership is approved and sufficient' => $ownershipOk,
        'Student arrival is recorded' => $arrived,
        'Staff A identity verification passed' => $identityOk,
        'Staff A physical item verification passed' => $itemOk,
        'Exactly one active custody record belongs to Office A' => $custodyOk,
        'Found Report and item are available for release' => $itemAvailable,
        'No active hold blocks the handover' => $noHold,
        'No release has already been recorded' => $notReleased,
        'Handover is linked to a valid student' => $correctStudent,
        'Handover is not assigned to another Staff A officer' => $assignedToCurrentStaff,
        'Student is enrolled and has a current campus ID' => $r['student_status'] === 'ENROLLED' && (int)$r['active_campus_id'] === 1,
    ];
    $canRelease = !in_array(false, $releaseChecks, true)
        && $r['handover_status'] === 'IN_COLLECTION'
        && $r['collection_status'] === 'UNDER_VERIFICATION';
    $canVerify = $arrived && $ownershipOk && $noHold && $notReleased && $assignedToCurrentStaff
        && $custodyOk && $itemAvailable
        && $r['student_status'] === 'ENROLLED'
        && in_array($r['handover_status'], ['READY_FOR_COLLECTION','IN_COLLECTION'], true);
    $confirmText = 'Confirm you physically handed ' . $r['item_name'] . ' (' . $r['reference_code'] . ') to '
        . $r['first_name'] . ' ' . $r['last_name'] . ' (' . $r['student_number'] . ') for '
        . claim_reference((int)$r['claim_id']) . ', Found Report #' . (int)$r['found_report_id']
        . ', handover HO-' . str_pad((string)$r['task_id'], 6, '0', STR_PAD_LEFT)
        . ', and that the student acknowledged receiving it. This will permanently mark the item released.';
?>
  <article class="card" id="claim-<?= (int)$r['claim_id'] ?>" style="box-shadow:none">
    <div class="card-head"><div><h2><?= e($r['item_name']) ?> · <?= e($r['reference_code']) ?></h2>
      <p class="muted"><?= e(claim_reference((int)$r['claim_id'])) ?> · Lost Report #<?= (int)$r['matched_lost_report_id'] ?><?= $r['lost_reference']?' ('.e($r['lost_reference']).')':'' ?> · Found Report #<?= (int)$r['found_report_id'] ?> · HO-<?= str_pad((string)$r['task_id'],6,'0',STR_PAD_LEFT) ?></p></div><?= status_badge($r['handover_status']) ?></div>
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
        <p><strong>Identity check:</strong> <?= status_badge($r['identity_result'] ?: 'NOT_CHECKED') ?><?= $r['identity_verified_at'] ? ' · '.e($r['identity_verifier'] ?: 'Staff A').' · '.human_date($r['identity_verified_at']) : '' ?></p>
        <p><strong>Physical item check:</strong> <?= status_badge($r['item_result'] ?: 'NOT_CHECKED') ?><?= $r['item_verified_at'] ? ' · '.e($r['item_verifier'] ?: 'Staff A').' · '.human_date($r['item_verified_at']) : '' ?></p>
      </div>
    </div>

    <?php if ($r['item_photo']): ?>
      <img class="claim-thumb claim-detail-thumb mt" src="<?= e(item_photo_url($r['item_photo'])) ?>" alt="Photo of <?= e($r['item_name']) ?>">
    <?php endif; ?>
    <p><strong>Found item:</strong> <?= e($r['description'] ?: 'No description recorded') ?></p>
    <p><strong>Brand / model:</strong> <?= e(trim(($r['brand'] ?: '') . ' ' . ($r['model'] ?: '')) ?: 'Not recorded') ?> · <strong>Color:</strong> <?= e($r['color'] ?: 'Not recorded') ?></p>
    <p><strong>Reference:</strong> <?= e($r['reference_code']) ?> · <strong>Distinguishing marks:</strong> <?= e($r['unique_marks'] ?: 'Not recorded') ?></p>

    <?php if ($r['handover_status'] === 'AWAITING_COLLECTION' && $noHold): ?>
      <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/collection/mark-ready.php" data-reload="yes"
            data-confirm="Confirm Office A has physically received and stored <?= e($r['item_name']) ?> (<?= e($r['reference_code']) ?>) and is preparing it for walk-in collection?" novalidate>
        <input type="hidden" name="claim_id" value="<?= (int)$r['claim_id'] ?>">
        <div class="field"><label for="ready-note-<?= (int)$r['claim_id'] ?>">Readiness note (optional)</label>
          <input id="ready-note-<?= (int)$r['claim_id'] ?>" name="notes" maxlength="255"></div>
        <button class="btn btn-primary" type="submit">Mark Ready for Walk-in Collection</button>
      </form>
    <?php endif; ?>

    <section class="card mt" style="box-shadow:none">
      <h3>Student identity</h3>
      <p><strong>Registered name:</strong> <?= e($r['first_name'].' '.$r['last_name']) ?> · <strong>Student ID:</strong> <?= e($r['student_number']) ?></p>
      <p><strong>Current result:</strong> <?= status_badge($r['identity_result'] ?: 'NOT_CHECKED') ?></p>
      <?php if ($r['identity_result'] === 'FAILED'): ?><p class="alert alert-warn mt">Failure reason: <?= e($r['identity_reason'] ?: $r['identity_verification_note'] ?: 'No reason recorded') ?></p><?php endif; ?>
      <?php if (!$identityOk): ?>
        <?php if ($canVerify): ?>
          <details class="mt">
            <summary class="btn btn-outline">Verify Student Identity</summary>
            <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/students/verify.php" data-reload="yes" novalidate>
              <input type="hidden" name="claim_id" value="<?= (int)$r['claim_id'] ?>">
              <input type="hidden" name="student_number" value="<?= e($r['student_number']) ?>">
              <input type="hidden" name="method" value="CAMPUS_ID_IN_PERSON">
              <div class="field"><label for="identity-result-<?= (int)$r['claim_id'] ?>">Verification result</label>
                <select id="identity-result-<?= (int)$r['claim_id'] ?>" name="result" required>
                  <option value="VERIFIED">Verified</option><option value="FAILED">Failed</option>
                </select></div>
              <label class="check"><input type="checkbox" name="physical_id_present" value="1"> Presented campus ID is physically present</label>
              <label class="check"><input type="checkbox" name="name_matches" value="1"> Name matches the registered student</label>
              <label class="check"><input type="checkbox" name="student_id_matches" value="1"> Student ID matches the registered record</label>
              <label class="check"><input type="checkbox" name="claimant_matches" value="1"> Person present matches this approved claimant</label>
              <div class="field mt"><label for="identity-reason-<?= (int)$r['claim_id'] ?>">Verification note / failure reason</label>
                <textarea id="identity-reason-<?= (int)$r['claim_id'] ?>" name="reason" minlength="5" maxlength="255" required></textarea></div>
              <button class="btn btn-primary" type="submit">Save identity verification</button>
            </form>
          </details>
        <?php else: ?><p class="alert alert-info mt">Identity verification is available after this student has arrived and the approved handover is active.</p><?php endif; ?>
      <?php endif; ?>
    </section>

    <section class="card mt" style="box-shadow:none">
      <h3>Physical item</h3>
      <p><strong>Current result:</strong> <?= status_badge($r['item_result'] ?: 'NOT_CHECKED') ?></p>
      <?php if ($r['item_result'] === 'FAILED'): ?><p class="alert alert-warn mt">Discrepancy: <?= e(trim(($r['item_reason'] ?: '') . ' ' . ($r['item_notes'] ?: '')) ?: 'No discrepancy details recorded') ?></p><?php endif; ?>
      <?php if (!$itemOk): ?>
        <?php if ($canVerify): ?>
          <details class="mt">
            <summary class="btn btn-outline">Verify Physical Item</summary>
            <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/items/verify-release.php" data-reload="yes" novalidate>
              <input type="hidden" name="claim_id" value="<?= (int)$r['claim_id'] ?>">
              <div class="field"><label for="item-result-<?= (int)$r['claim_id'] ?>">Inspection result</label>
                <select id="item-result-<?= (int)$r['claim_id'] ?>" name="result" required>
                  <option value="VERIFIED">Verified</option><option value="FAILED">Failed / discrepancy found</option>
                </select></div>
              <label class="check"><input type="checkbox" name="item_present" value="1"> Actual item was retrieved from Office A storage</label>
              <label class="check"><input type="checkbox" name="description_matches" value="1"> Description matches the Found Report</label>
              <label class="check"><input type="checkbox" name="appearance_matches" value="1"> Brand, color, and appearance match</label>
              <label class="check"><input type="checkbox" name="identifying_marks_match" value="1"> Distinguishing marks match</label>
              <label class="check"><input type="checkbox" name="ready_for_release" value="1"> Item is available and ready for release</label>
              <div class="field mt"><label for="item-reason-<?= (int)$r['claim_id'] ?>">Discrepancy reason (required for failure)</label>
                <textarea id="item-reason-<?= (int)$r['claim_id'] ?>" name="reason" maxlength="255"></textarea></div>
              <div class="field"><label for="item-notes-<?= (int)$r['claim_id'] ?>">Inspection notes</label>
                <input id="item-notes-<?= (int)$r['claim_id'] ?>" name="notes" maxlength="255"></div>
              <button class="btn btn-primary" type="submit">Save physical item verification</button>
            </form>
          </details>
        <?php else: ?><p class="alert alert-info mt">Physical item verification is available after this student has arrived and the approved handover is active.</p><?php endif; ?>
      <?php endif; ?>
    </section>

    <section class="card mt" style="box-shadow:none">
      <h3>Handover readiness</h3>
      <?php if ($canRelease): ?>
        <p class="alert alert-ok">All release checks passed. Complete the handover only after physically giving the item to this student.</p>
      <?php else: ?>
        <p class="alert alert-warn">Complete Handover is disabled until every requirement passes:</p>
        <ul><?php foreach ($releaseChecks as $label => $passed): if (!$passed): ?><li><?= e($label) ?></li><?php endif; endforeach; ?>
          <?php if ($r['handover_status'] !== 'IN_COLLECTION' || $r['collection_status'] !== 'UNDER_VERIFICATION'): ?><li>Staff A must start verification for the arrived walk-in</li><?php endif; ?>
        </ul>
      <?php endif; ?>
      <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/releases/create.php" data-reload="yes"
            data-confirm="<?= e($confirmText) ?>" novalidate>
        <input type="hidden" name="claim_id" value="<?= (int)$r['claim_id'] ?>">
        <label class="check"><input type="checkbox" name="physical_handover_confirmed" value="1" required<?= $canRelease ? '' : ' disabled' ?>> I physically handed the recorded item to this student.</label>
        <label class="check"><input type="checkbox" name="student_acknowledged" value="1" required<?= $canRelease ? '' : ' disabled' ?>> The student acknowledged receiving the item.</label>
        <div class="field mt"><label for="handover-remarks-<?= (int)$r['claim_id'] ?>">Handover remarks (optional)</label>
          <input id="handover-remarks-<?= (int)$r['claim_id'] ?>" name="remarks" maxlength="255"<?= $canRelease ? '' : ' disabled' ?>></div>
        <button class="btn btn-success" type="submit"<?= $canRelease ? '' : ' disabled' ?>>Complete Handover</button>
      </form>
    </section>
  </article>
<?php endforeach; endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
