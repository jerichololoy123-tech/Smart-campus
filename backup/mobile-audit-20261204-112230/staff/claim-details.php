<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['security'];
require_once __DIR__ . '/../middleware/role.php';

$PAGE_TITLE = 'Approved claim details';
$claimId = filter_var($_GET['claim_id'] ?? null, FILTER_VALIDATE_INT);
$claim = null;
if ($claimId && $claimId > 0) {
    $stmt = $pdo->prepare(
        "SELECT c.claim_id, c.status, c.admin_approval_status, c.created_at, c.reviewed_at, c.decision_reason,
                c.identity_verified,
                CASE WHEN identity_role.role_name='security' THEN c.identity_verification_status ELSE 'NOT_CHECKED' END AS identity_verification_status,
                CASE WHEN identity_role.role_name='security' THEN c.identity_verification_note ELSE NULL END AS identity_verification_note,
                EXISTS (SELECT 1 FROM handover_tasks ht JOIN collection_requests cr ON cr.task_id=ht.task_id
                  JOIN users arrival_user ON arrival_user.user_id=cr.arrived_by JOIN roles arrival_role ON arrival_role.role_id=arrival_user.role_id
                  WHERE ht.claim_id=c.claim_id AND ht.status='IN_COLLECTION' AND cr.status='UNDER_VERIFICATION' AND cr.arrived_at IS NOT NULL
                    AND arrival_role.role_name='security' AND (cr.assigned_officer_user_id IS NULL OR cr.assigned_officer_user_id=?)) AS student_arrived,
                c.ownership_assessment, c.ownership_review_note,
                fr.status AS found_status, fr.finder_user_id,
                i.item_id, i.kind, i.name AS item_name, i.reference_code, i.description,
                i.brand, i.model, i.color, i.unique_marks, i.item_condition, i.status AS item_status,
                cat.name AS category, s.user_id AS claimant_user_id, s.student_id,
                s.first_name, s.last_name, s.student_number, s.program, s.department, s.status AS student_status,
                reviewer.username AS staff_reviewer, identity_role.role_name AS identity_verifier_role,
                (SELECT ci.id_number FROM campus_ids ci
                  WHERE ci.student_id=s.student_id AND ci.status='ACTIVE'
                  ORDER BY ci.campus_id DESC LIMIT 1) AS campus_id_number,
                (SELECT ci.expiry_date FROM campus_ids ci
                  WHERE ci.student_id=s.student_id AND ci.status='ACTIVE'
                  ORDER BY ci.campus_id DESC LIMIT 1) AS campus_id_expiry,
                (SELECT p.file_reference FROM item_photos p
                  WHERE p.item_id=i.item_id AND p.visibility='PUBLIC'
                  ORDER BY p.photo_id LIMIT 1) AS item_photo,
                (SELECT iv.result FROM item_verifications iv
                  WHERE iv.claim_id=c.claim_id
                  ORDER BY iv.verified_at DESC, iv.item_verification_id DESC LIMIT 1) AS item_verification_status,
                (SELECT iv.reason FROM item_verifications iv
                  WHERE iv.claim_id=c.claim_id
                  ORDER BY iv.verified_at DESC, iv.item_verification_id DESC LIMIT 1) AS item_verification_reason,
                (SELECT iv.notes FROM item_verifications iv
                  WHERE iv.claim_id=c.claim_id
                  ORDER BY iv.verified_at DESC, iv.item_verification_id DESC LIMIT 1) AS item_verification_notes,
                (SELECT u.username FROM item_verifications iv JOIN users u ON u.user_id=iv.verifier_user_id
                  WHERE iv.claim_id=c.claim_id
                  ORDER BY iv.verified_at DESC, iv.item_verification_id DESC LIMIT 1) AS item_verifier,
                (SELECT iv.verified_at FROM item_verifications iv
                  WHERE iv.claim_id=c.claim_id
                  ORDER BY iv.verified_at DESC, iv.item_verification_id DESC LIMIT 1) AS item_verified_at
           FROM claims c
           JOIN found_reports fr ON fr.found_report_id=c.found_report_id
           JOIN items i ON i.item_id=fr.item_id
           JOIN categories cat ON cat.category_id=i.category_id
           JOIN students s ON s.user_id=c.claimant_user_id
           LEFT JOIN users reviewer ON reviewer.user_id=c.reviewed_by
           LEFT JOIN users identity_verifier ON identity_verifier.user_id=c.identity_verified_by
           LEFT JOIN roles identity_role ON identity_role.role_id=identity_verifier.role_id
          WHERE c.claim_id=?"
            . " AND NOT EXISTS (SELECT 1 FROM collection_requests assigned_request WHERE assigned_request.task_id=(SELECT task_id FROM handover_tasks WHERE claim_id=c.claim_id LIMIT 1) AND assigned_request.status IN ('REQUESTED','ACCEPTED','READY_FOR_ARRIVAL','ARRIVED','UNDER_VERIFICATION') AND assigned_request.assigned_officer_user_id IS NOT NULL AND assigned_request.assigned_officer_user_id<>?)"
    );
    $stmt->execute([(int)current_user()['user_id'],$claimId, (int)current_user()['user_id']]);
    $claim = $stmt->fetch();
}

$history = [];
$identityHistory = [];
$itemHistory = [];
if ($claim) {
    $stmt = $pdo->prepare(
        "SELECT h.event_type AS event, h.note, h.created_at, u.username AS actor
           FROM claim_history h LEFT JOIN users u ON u.user_id=h.actor_user_id
          WHERE h.claim_id=? ORDER BY h.created_at"
    );
    $stmt->execute([$claimId]);
    $history = $stmt->fetchAll();
    $stmt = $pdo->prepare(
        "SELECT iv.result,iv.verification_method,iv.physical_id_present,iv.name_matches,iv.student_id_matches,
                iv.claimant_matches,iv.reason,iv.verified_at,u.username AS officer
           FROM identity_verifications iv
           JOIN users u ON u.user_id=iv.verifier_user_id
           JOIN roles role ON role.role_id=u.role_id
          WHERE iv.claim_id=? AND role.role_name='security'
          ORDER BY iv.verified_at DESC,iv.verification_id DESC"
    );
    $stmt->execute([$claimId]);
    $identityHistory = $stmt->fetchAll();
    $stmt = $pdo->prepare(
        "SELECT iv.result,iv.item_present,iv.description_matches,iv.appearance_matches,
                iv.identifying_marks_match,iv.ready_for_release,iv.reason,iv.notes,
                iv.verified_at,u.username AS officer
           FROM item_verifications iv JOIN users u ON u.user_id=iv.verifier_user_id
          WHERE iv.claim_id=? ORDER BY iv.verified_at DESC,iv.item_verification_id DESC"
    );
    $stmt->execute([$claimId]);
    $itemHistory = $stmt->fetchAll();
}

require __DIR__ . '/../includes/header.php';
?>
<?php if (!$claim): ?>
  <div class="card empty"><h2>Claim not available</h2><p class="muted">The approved claim could not be found.</p>
    <a class="btn btn-outline" href="<?= APP_URL ?>/staff/release.php">Return to the handover queue</a></div>
<?php elseif (!in_array($claim['status'], ['APPROVED','READY_FOR_RELEASE'], true)
    || !in_array($claim['admin_approval_status'], ['APPROVED','NOT_REQUIRED'], true)
    || $claim['kind'] !== 'FOUND'
    || (int)$claim['claimant_user_id'] === (int)$claim['finder_user_id']): ?>
  <div class="card empty"><h2>Claim is not eligible for Campus Security</h2><p class="muted">Only valid claims approved by the Lost &amp; Found Office can be processed here.</p>
    <a class="btn btn-outline" href="<?= APP_URL ?>/staff/release.php">Return to the handover queue</a></div>
<?php else:
  $identityOk = $claim['identity_verification_status'] === 'VERIFIED';
  $itemOk = $claim['item_verification_status'] === 'VERIFIED';
  $attendanceOk = (int)$claim['student_arrived'] === 1;
  $idValid = $claim['campus_id_number'] && (!$claim['campus_id_expiry'] || $claim['campus_id_expiry'] >= date('Y-m-d'));
?>
  <div class="card">
    <div class="card-head"><div><h2><?= item_type_indicator($claim['kind']) ?> <?= e($claim['item_name']) ?></h2>
      <span class="tiny muted"><?= e(claim_reference((int)$claim['claim_id'])) ?> · <?= e($claim['reference_code']) ?></span></div>
      <?= status_badge($claim['status']) ?></div>
    <a class="btn btn-outline btn-sm mt" href="<?= APP_URL ?>/staff/messages.php?case_type=CLAIM&amp;case_id=<?= (int)$claim['claim_id'] ?>">Message claimant</a>
    <p class="muted">Approved <?= human_date($claim['reviewed_at']) ?> by <?= e($claim['staff_reviewer'] ?: 'Staff') ?>.</p>
  </div>

  <div class="grid grid-2">
    <section class="card">
      <h2>Claimant and identity</h2>
      <table>
        <tr><th>Student</th><td><?= e($claim['first_name'] . ' ' . $claim['last_name']) ?></td></tr>
        <tr><th>Student ID</th><td><?= e($claim['student_number']) ?></td></tr>
        <tr><th>Program / department</th><td><?= e($claim['program'] ?: '—') ?><?= $claim['department'] ? ' · ' . e($claim['department']) : '' ?></td></tr>
        <tr><th>Enrolment</th><td><?= status_badge($claim['student_status']) ?></td></tr>
        <tr><th>Campus ID record</th><td><?= e($claim['campus_id_number'] ?: 'Not recorded') ?> · <?= $idValid ? 'Current' : 'Missing or expired' ?></td></tr>
        <tr><th>Identity result</th><td><?= status_badge($claim['identity_verification_status']) ?></td></tr>
        <tr><th>Identity note</th><td><?= e($claim['identity_verification_note'] ?: 'No verification recorded') ?></td></tr>
      </table>
      <?php if (!$attendanceOk): ?><p class="alert alert-info mt">Record the student's walk-in arrival at Campus Security before starting identity verification.</p>
      <?php elseif (!$identityOk): ?>
      <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/students/verify.php" data-reload="yes" novalidate>
        <input type="hidden" name="claim_id" value="<?= (int)$claim['claim_id'] ?>">
        <input type="hidden" name="student_number" value="<?= e($claim['student_number']) ?>">
        <h3>Verify claimant in person</h3>
        <div class="field"><label for="id-result">Result</label>
          <select id="id-result" name="result" required>
            <option value="VERIFIED">Verified</option><option value="FAILED">Failed</option>
          </select></div>
        <div class="field"><label for="id-method">Evidence checked</label>
        <select id="id-method" name="method" required>
            <option value="">Choose one</option><option value="CAMPUS_ID_IN_PERSON">Campus ID checked in person</option>
            <option value="REGISTRAR_RECORD">Student record checked with registrar</option>
          </select></div>
        <label class="check"><input type="checkbox" name="physical_id_present" value="1"> Physical campus ID presented</label>
        <label class="check"><input type="checkbox" name="name_matches" value="1"> Name matches the student record</label>
        <label class="check"><input type="checkbox" name="student_id_matches" value="1"> Student ID matches</label>
        <label class="check"><input type="checkbox" name="claimant_matches" value="1"> Presenter matches the approved claimant</label>
        <div class="field mt"><label for="identity-reason">Notes / failure reason</label>
          <textarea id="identity-reason" name="reason" required data-minlength="5" maxlength="255"></textarea></div>
        <button class="btn btn-primary" type="submit">Save identity result</button>
      </form>
      <?php endif; ?>
    </section>

    <section class="card">
      <h2>Physical item</h2>
      <?php if ($claim['item_photo']): ?>
        <img class="claim-thumb claim-detail-thumb" src="<?= e(item_photo_url($claim['item_photo'])) ?>" alt="Photo of <?= e($claim['item_name']) ?>">
      <?php endif; ?>
      <table>
        <tr><th>Item ID</th><td><?= (int)$claim['item_id'] ?></td></tr>
        <tr><th>Category</th><td><?= e($claim['category']) ?></td></tr>
        <tr><th>Description</th><td><?= e($claim['description'] ?: '—') ?></td></tr>
        <tr><th>Brand / model</th><td><?= e(trim(($claim['brand'] ?: '') . ' ' . ($claim['model'] ?: '')) ?: '—') ?></td></tr>
        <tr><th>Color / condition</th><td><?= e($claim['color'] ?: '—') ?> · <?= e($claim['item_condition'] ?: '—') ?></td></tr>
        <tr><th>Distinguishing marks</th><td><?= e($claim['unique_marks'] ?: '—') ?></td></tr>
        <tr><th>Staff ownership result</th><td><?= status_badge($claim['ownership_assessment']) ?> · <?= e($claim['ownership_review_note'] ?: 'No note') ?></td></tr>
        <tr><th>Latest item inspection</th><td><?= status_badge($claim['item_verification_status'] ?: 'NOT_CHECKED') ?>
          <?php if ($claim['item_verifier']): ?> · <?= e($claim['item_verifier']) ?> · <?= human_date($claim['item_verified_at']) ?><?php endif; ?></td></tr>
      </table>
      <?php if (!$attendanceOk): ?><p class="alert alert-info mt">Record the student's walk-in arrival at Campus Security before inspecting the item.</p>
      <?php elseif (!$itemOk): ?>
      <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/items/verify-release.php" data-reload="yes" novalidate>
        <input type="hidden" name="claim_id" value="<?= (int)$claim['claim_id'] ?>">
        <h3>Inspect physical item</h3>
        <div class="field"><label for="item-result">Result</label>
          <select id="item-result" name="result" required>
            <option value="VERIFIED">Verified</option><option value="FAILED">Mismatch / failed</option>
          </select></div>
        <label class="check"><input type="checkbox" name="item_present" value="1"> Actual item is present</label>
        <label class="check"><input type="checkbox" name="description_matches" value="1"> Description matches</label>
        <label class="check"><input type="checkbox" name="appearance_matches" value="1"> Appearance matches the record</label>
        <label class="check"><input type="checkbox" name="identifying_marks_match" value="1"> Identifying marks match</label>
        <label class="check"><input type="checkbox" name="ready_for_release" value="1"> Item is ready for release</label>
        <div class="field mt"><label for="item-reason">Mismatch reason (required for failure)</label>
          <textarea id="item-reason" name="reason" maxlength="255"></textarea></div>
        <div class="field"><label for="item-notes">Inspection notes</label>
          <input id="item-notes" name="notes" maxlength="255"></div>
        <button class="btn btn-primary" type="submit">Save item inspection</button>
      </form>
      <?php endif; ?>
    </section>
  </div>

  <section class="card">
    <h2>Handover readiness</h2>
    <?php if ($attendanceOk && $identityOk && $itemOk && $claim['ownership_assessment'] === 'SUFFICIENT'): ?>
      <p class="alert alert-ok">Both Campus Security checks passed. Recheck the claimant and item, then record the release only after you physically hand the item to the student.</p>
      <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/releases/create.php" data-redirect="<?= e(portal_context_url(APP_URL . '/staff/handover-history.php?q=' . (int)$claim['claim_id'], 'security')) ?>" data-confirm="Confirm that you physically handed this item to the verified student and that the student acknowledged receiving it? This will permanently mark the item released." novalidate>
        <input type="hidden" name="claim_id" value="<?= (int)$claim['claim_id'] ?>">
        <label class="check"><input type="checkbox" name="physical_handover_confirmed" value="1" required> I physically handed the recorded item to this student.</label>
        <label class="check"><input type="checkbox" name="student_acknowledged" value="1" required> The student acknowledged receiving the item.</label>
        <div class="field mt"><label for="handover-remarks">Handover remarks (optional)</label><input id="handover-remarks" name="remarks" maxlength="255"></div>
        <button class="btn btn-success" type="submit">Record completed handover</button>
      </form>
    <?php else: ?>
      <p class="alert alert-warn">Handover is blocked until Staff ownership review and both Campus Security verification checks pass.</p>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Workflow history</h2>
    <?php if (!$history): ?><p class="muted">No events recorded.</p><?php else: ?>
      <div class="table-wrap"><table><thead><tr><th>When</th><th>Event</th><th>Officer</th><th>Notes</th></tr></thead><tbody>
      <?php foreach ($history as $event): ?>
        <tr><td class="nowrap"><?= human_date($event['created_at']) ?></td>
          <td><?= e(ucwords(strtolower(str_replace('_',' ',$event['event']))) ) ?></td>
          <td><?= e($event['actor'] ?: 'system') ?></td><td><?= e($event['note'] ?: '—') ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Verification history</h2>
    <h3>Claimant identity verifications</h3>
    <?php if (!$identityHistory): ?><p class="muted">No identity verifications are recorded for this claim.</p><?php else: ?>
      <div class="table-wrap"><table><thead><tr><th>When / officer</th><th>Result</th><th>Method</th><th>ID presented</th><th>Name matches</th><th>Student ID matches</th><th>Claimant matches</th><th>Notes</th></tr></thead><tbody>
      <?php foreach ($identityHistory as $check): ?>
        <tr><td><?= human_date($check['verified_at']) ?><br><?= e($check['officer']) ?></td>
          <td><?= status_badge($check['result']) ?></td><td><?= e($check['verification_method'] === 'REGISTRAR_RECORD' ? 'Registrar record' : ($check['verification_method'] === 'CAMPUS_ID_IN_PERSON' ? 'Campus ID in person' : 'Not recorded')) ?></td><td><?= $check['physical_id_present'] ? 'Yes' : 'No' ?></td>
          <td><?= $check['name_matches'] ? 'Yes' : 'No' ?></td><td><?= $check['student_id_matches'] ? 'Yes' : 'No' ?></td>
          <td><?= $check['claimant_matches'] ? 'Yes' : 'No' ?></td><td><?= e($check['reason'] ?: '—') ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
    <h3 class="mt">Physical item inspections</h3>
    <?php if (!$itemHistory): ?><p class="muted">No physical item inspections recorded.</p><?php else: ?>
      <div class="table-wrap"><table><thead><tr><th>When / officer</th><th>Result</th><th>Present</th><th>Description</th><th>Appearance</th><th>Marks</th><th>Ready</th><th>Reason / notes</th></tr></thead><tbody>
      <?php foreach ($itemHistory as $check): ?>
        <tr><td><?= human_date($check['verified_at']) ?><br><?= e($check['officer']) ?></td>
          <td><?= status_badge($check['result']) ?></td><td><?= $check['item_present'] ? 'Yes' : 'No' ?></td>
          <td><?= $check['description_matches'] ? 'Yes' : 'No' ?></td><td><?= $check['appearance_matches'] ? 'Yes' : 'No' ?></td>
          <td><?= $check['identifying_marks_match'] ? 'Yes' : 'No' ?></td><td><?= $check['ready_for_release'] ? 'Yes' : 'No' ?></td>
          <td><?= e(trim(($check['reason'] ?: '') . ' ' . ($check['notes'] ?: '')) ?: '—') ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </section>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
