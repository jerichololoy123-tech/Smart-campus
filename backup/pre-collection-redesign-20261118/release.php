<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Handover desk';

$selectedClaimId = filter_var($_GET['claim_id'] ?? 0, FILTER_VALIDATE_INT);
$selectedClaimId = $selectedClaimId && $selectedClaimId > 0 ? $selectedClaimId : 0;
$queueView = strtolower(trim((string)($_GET['view'] ?? 'all')));
$validQueueViews = ['all','awaiting','scheduled','today','upcoming','missed','holds','verification'];
if (!in_array($queueView,$validQueueViews,true)) $queueView='all';
$queueFilter = match ($queueView) {
  'awaiting' => "AND EXISTS (SELECT 1 FROM handover_tasks qht WHERE qht.claim_id=c.claim_id AND qht.status='AWAITING_APPOINTMENT')",
  'scheduled' => "AND EXISTS (SELECT 1 FROM handover_tasks qht JOIN handover_appointments qha ON qha.task_id=qht.task_id WHERE qht.claim_id=c.claim_id AND qht.status='SCHEDULED' AND qha.status IN ('SCHEDULED','RESCHEDULED') AND NOT EXISTS (SELECT 1 FROM handover_appointments qnew WHERE qnew.task_id=qha.task_id AND qnew.appointment_id>qha.appointment_id))",
  'today' => "AND EXISTS (SELECT 1 FROM handover_tasks qht JOIN handover_appointments qha ON qha.task_id=qht.task_id WHERE qht.claim_id=c.claim_id AND qht.status='SCHEDULED' AND DATE(qha.scheduled_at)=CURDATE() AND qha.status IN ('SCHEDULED','RESCHEDULED') AND NOT EXISTS (SELECT 1 FROM handover_appointments qnew WHERE qnew.task_id=qha.task_id AND qnew.appointment_id>qha.appointment_id))",
  'upcoming' => "AND EXISTS (SELECT 1 FROM handover_tasks qht JOIN handover_appointments qha ON qha.task_id=qht.task_id WHERE qht.claim_id=c.claim_id AND qht.status='SCHEDULED' AND qha.scheduled_at>=NOW() AND qha.status IN ('SCHEDULED','RESCHEDULED') AND NOT EXISTS (SELECT 1 FROM handover_appointments qnew WHERE qnew.task_id=qha.task_id AND qnew.appointment_id>qha.appointment_id))",
  'missed' => "AND EXISTS (SELECT 1 FROM handover_tasks qht WHERE qht.claim_id=c.claim_id AND qht.status='MISSED')",
  'holds' => "AND EXISTS (SELECT 1 FROM handover_tasks qht WHERE qht.claim_id=c.claim_id AND qht.status='ON_HOLD')",
  'verification' => "AND EXISTS (SELECT 1 FROM handover_tasks qht JOIN handover_appointments qha ON qha.task_id=qht.task_id WHERE qht.claim_id=c.claim_id AND qht.status='SCHEDULED' AND qha.status IN ('SCHEDULED','RESCHEDULED') AND qha.attended_at IS NOT NULL AND NOT EXISTS (SELECT 1 FROM handover_appointments qnew WHERE qnew.task_id=qha.task_id AND qnew.appointment_id>qha.appointment_id)) AND (COALESCE((SELECT qi.result FROM identity_verifications qi JOIN users qu ON qu.user_id=qi.verifier_user_id JOIN roles qr ON qr.role_id=qu.role_id WHERE qi.claim_id=c.claim_id AND qr.role_name='staff' ORDER BY qi.verified_at DESC,qi.verification_id DESC LIMIT 1),'NOT_STARTED')<>'VERIFIED' OR COALESCE((SELECT qp.result FROM item_verifications qp JOIN users qu ON qu.user_id=qp.verifier_user_id JOIN roles qr ON qr.role_id=qu.role_id WHERE qp.claim_id=c.claim_id AND qr.role_name='staff' ORDER BY qp.verified_at DESC,qp.item_verification_id DESC LIMIT 1),'NOT_STARTED')<>'VERIFIED' OR COALESCE((SELECT qp.ready_for_release FROM item_verifications qp JOIN users qu ON qu.user_id=qp.verifier_user_id JOIN roles qr ON qr.role_id=qu.role_id WHERE qp.claim_id=c.claim_id AND qr.role_name='staff' ORDER BY qp.verified_at DESC,qp.item_verification_id DESC LIMIT 1),0)<>1)",
  default => '',
};
$readyStmt = $pdo->prepare(
  "SELECT c.claim_id, c.identity_verified,
          COALESCE(
            (SELECT iv.result FROM identity_verifications iv
               JOIN users verifier ON verifier.user_id=iv.verifier_user_id
               JOIN roles vr ON vr.role_id=verifier.role_id
              WHERE iv.claim_id=c.claim_id AND vr.role_name='staff'
              ORDER BY iv.verified_at DESC, iv.verification_id DESC LIMIT 1),
            c.identity_verification_status
          ) AS identity_verification_status,
          c.reviewed_at,
          (SELECT ht.status FROM handover_tasks ht WHERE ht.claim_id=c.claim_id LIMIT 1) AS handover_status,
          (SELECT ht.received_at FROM handover_tasks ht WHERE ht.claim_id=c.claim_id LIMIT 1) AS handover_received_at,
          (SELECT receiver.username FROM handover_tasks ht JOIN users receiver ON receiver.user_id=ht.received_by WHERE ht.claim_id=c.claim_id LIMIT 1) AS handover_received_by,
          (SELECT ha.scheduled_at FROM handover_appointments ha JOIN handover_tasks ht ON ht.task_id=ha.task_id
            WHERE ht.claim_id=c.claim_id AND ha.status IN ('SCHEDULED','RESCHEDULED')
            ORDER BY ha.appointment_id DESC LIMIT 1) AS appointment_at,
          (SELECT ha.location FROM handover_appointments ha JOIN handover_tasks ht ON ht.task_id=ha.task_id
            WHERE ht.claim_id=c.claim_id AND ha.status IN ('SCHEDULED','RESCHEDULED')
            ORDER BY ha.appointment_id DESC LIMIT 1) AS appointment_location,
          (SELECT assigned.username FROM handover_appointments ha JOIN handover_tasks ht ON ht.task_id=ha.task_id
             JOIN users assigned ON assigned.user_id=ha.assigned_officer_user_id
            WHERE ht.claim_id=c.claim_id AND ha.status IN ('SCHEDULED','RESCHEDULED')
            ORDER BY ha.appointment_id DESC LIMIT 1) AS assigned_officer,
          (SELECT ha.attended_at FROM handover_appointments ha JOIN handover_tasks ht ON ht.task_id=ha.task_id
            WHERE ht.claim_id=c.claim_id AND ha.status IN ('SCHEDULED','RESCHEDULED')
            ORDER BY ha.appointment_id DESC LIMIT 1) AS appointment_attended_at,
          (SELECT ha.status FROM handover_appointments ha JOIN handover_tasks ht ON ht.task_id=ha.task_id
            WHERE ht.claim_id=c.claim_id ORDER BY ha.appointment_id DESC LIMIT 1) AS latest_appointment_status,
          i.item_id, i.name AS item_name, i.reference_code, i.status AS item_status,
          s.first_name, s.last_name, s.student_number,
          (SELECT ci.id_number FROM campus_ids ci
            WHERE ci.student_id = s.student_id AND ci.status='ACTIVE'
            ORDER BY ci.campus_id DESC LIMIT 1) AS id_number,
          (SELECT ci.status FROM campus_ids ci
            WHERE ci.student_id = s.student_id AND ci.status='ACTIVE'
            ORDER BY ci.campus_id DESC LIMIT 1) AS id_status,
          (SELECT ci.expiry_date FROM campus_ids ci
            WHERE ci.student_id = s.student_id AND ci.status='ACTIVE'
            ORDER BY ci.campus_id DESC LIMIT 1) AS expiry_date,
          (SELECT cu.storage_place FROM custody_records cu
            WHERE cu.item_id = i.item_id AND cu.status='IN_CUSTODY'
            ORDER BY cu.custody_id DESC LIMIT 1) AS storage_place,
          (SELECT iv.result FROM item_verifications iv
            JOIN users verifier ON verifier.user_id=iv.verifier_user_id
            JOIN roles vr ON vr.role_id=verifier.role_id
            WHERE iv.claim_id=c.claim_id AND vr.role_name='staff'
            ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS item_verification_status
     FROM claims c
     JOIN found_reports fr ON fr.found_report_id = c.found_report_id
     JOIN items i ON i.item_id = fr.item_id
     JOIN students s ON s.user_id = c.claimant_user_id
    WHERE c.status = 'READY_FOR_RELEASE'
      $queueFilter
      AND (?=0 OR c.claim_id=?)
      AND NOT EXISTS (
        SELECT 1 FROM handover_tasks assigned_task
        JOIN handover_appointments assigned_appointment ON assigned_appointment.task_id=assigned_task.task_id
        WHERE assigned_task.claim_id=c.claim_id
          AND assigned_appointment.appointment_id=(SELECT MAX(latest_appointment.appointment_id)
            FROM handover_appointments latest_appointment WHERE latest_appointment.task_id=assigned_task.task_id)
          AND assigned_appointment.assigned_officer_user_id IS NOT NULL
          AND assigned_appointment.assigned_officer_user_id<>?
      )
    ORDER BY c.reviewed_at ASC");
$readyStmt->execute([$selectedClaimId, $selectedClaimId, (int)current_user()['user_id']]);
$ready = $readyStmt->fetchAll();

$recent = $pdo->query(
  "SELECT rt.released_at, rt.remarks, i.name, i.reference_code,
          s.first_name, s.last_name, s.student_number, u.username AS staff
     FROM release_transactions rt
     JOIN items i ON i.item_id = rt.item_id
     JOIN students s ON s.student_id = rt.student_id
     JOIN users u ON u.user_id = rt.staff_user_id
    ORDER BY rt.released_at DESC LIMIT 15")->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="alert alert-info">Check the campus ID against the claimant’s name before handover. Each item can be handed over only once.</div>

<section class="card" id="appointment-schedule" tabindex="-1">
  <div class="card-head"><h2><?= count($ready) ?> handovers<?= $queueView==='all'?' in the queue':' · '.e(ucwords($queueView)) ?></h2></div>
  <form method="get" class="form-grid mb">
    <?php if ($selectedClaimId): ?><input type="hidden" name="claim_id" value="<?= (int)$selectedClaimId ?>"><?php endif; ?>
    <div class="field"><label for="handover-view">Work queue</label><select id="handover-view" name="view">
      <?php foreach (['all'=>'All active handovers','awaiting'=>'Awaiting scheduling','scheduled'=>'Scheduled','today'=>'Today','upcoming'=>'Upcoming','missed'=>'Missed appointments','holds'=>'On hold','verification'=>'Awaiting verification'] as $value=>$label): ?>
        <option value="<?= e($value) ?>"<?= $queueView===$value?' selected':'' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select></div><div class="field" style="align-self:end"><button class="btn btn-outline btn-sm" type="submit">Filter queue</button></div>
  </form>
  <?php if ($selectedClaimId || $queueView!=='all'): ?><p><a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/staff/release.php">Show the full queue</a></p><?php endif; ?>
  <?php if (!$ready): ?>
    <div class="empty"><h3>Nothing to hand over</h3><p class="muted">Approved claims appear here.</p></div>
  <?php else: foreach ($ready as $r):
    $idOk = $r['id_status'] === 'ACTIVE'
        && $r['identity_verification_status'] === 'VERIFIED'
        && (!$r['expiry_date'] || strtotime($r['expiry_date']) >= strtotime(date('Y-m-d')));
    $itemOk = $r['item_verification_status'] === 'VERIFIED';
  ?>
    <article class="card" style="box-shadow:none">
      <div class="card-head">
        <div><h3 style="margin:0"><?= item_type_indicator('FOUND') ?> <?= e($r['item_name']) ?> <span class="tiny muted"><?= e($r['reference_code']) ?></span></h3>
          <span class="tiny muted">Claim #<?= (int)$r['claim_id'] ?> · approved <?= human_date($r['reviewed_at']) ?> · shelf: <?= e($r['storage_place'] ?: 'not recorded') ?></span></div>
        <?= status_badge('READY_FOR_RELEASE') ?>
      </div>
      <table>
        <?php if ($r['handover_received_at']): ?><tr><th>Office B receipt</th><td><?= e($r['handover_received_by'] ?: 'Staff officer') ?> · <?= human_date($r['handover_received_at']) ?></td></tr><?php endif; ?>
        <tr><th>Collect by</th><td><?= e($r['first_name'] . ' ' . $r['last_name']) ?> (<?= e($r['student_number']) ?>)</td></tr>
        <tr><th>Campus ID to check</th><td><?= e($r['id_number'] ?: 'none on file') ?> <?= $r['id_status'] ? status_badge($r['id_status']) : '' ?></td></tr>
        <tr><th>Identity verified</th><td><?= status_badge($r['identity_verification_status']) ?></td></tr>
        <tr><th>Physical item check</th><td><?= status_badge($r['item_verification_status'] ?: 'NOT_CHECKED') ?></td></tr>
      </table>
      <a class="btn btn-outline btn-sm mt" href="<?= APP_URL ?>/staff/claim-details.php?claim_id=<?= (int)$r['claim_id'] ?>">Open Office B verification</a>
      <?php if ($r['handover_status'] === 'ON_HOLD'): ?>
        <div class="alert alert-warn mt">This handover is on hold. Resolve the issue before scheduling or release.</div>
      <?php endif; ?>
      <?php if ($r['handover_status'] !== 'ON_HOLD'): ?>
      <?php if (empty($r['handover_received_at'])): ?>
        <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/handover/appointment.php" data-reload="yes" novalidate>
          <input type="hidden" name="claim_id" value="<?= (int)$r['claim_id'] ?>">
          <input type="hidden" name="action" value="RECEIVE">
          <button class="btn btn-primary btn-sm" type="submit">Receive handover into Office B</button>
        </form>
      <?php else: ?>
      <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/handover/appointment.php" data-reload="yes" novalidate>
        <input type="hidden" name="claim_id" value="<?= (int)$r['claim_id'] ?>">
        <input type="hidden" name="action" value="SCHEDULE">
        <div class="form-grid">
          <div class="field"><label for="appointment-<?= (int)$r['claim_id'] ?>">Appointment time</label>
            <input type="datetime-local" id="appointment-<?= (int)$r['claim_id'] ?>" name="scheduled_at" min="<?= date('Y-m-d\TH:i', time()+300) ?>" value="<?= $r['appointment_at'] ? date('Y-m-d\TH:i', strtotime($r['appointment_at'])) : '' ?>"></div>
          <div class="field"><label for="appointment-location-<?= (int)$r['claim_id'] ?>">Appointment location</label>
            <input type="text" id="appointment-location-<?= (int)$r['claim_id'] ?>" name="location" maxlength="160" placeholder="Campus Security Office" value="<?= e($r['appointment_location'] ?: '') ?>"></div>
          <div class="field"><label for="appointment-notes-<?= (int)$r['claim_id'] ?>">Student instructions</label>
            <input type="text" id="appointment-notes-<?= (int)$r['claim_id'] ?>" name="notes" maxlength="255" placeholder="Bring active campus ID"></div>
          <div class="field"><label for="appointment-reason-<?= (int)$r['claim_id'] ?>">Reschedule or cancellation reason</label>
            <input type="text" id="appointment-reason-<?= (int)$r['claim_id'] ?>" name="reason" maxlength="255" placeholder="Required for rescheduling or cancellation"></div>
        </div>
        <?php if ($r['appointment_at']): ?><p class="tiny muted">Scheduled at <?= e($r['appointment_location'] ?: 'location not recorded') ?>: <?= human_date($r['appointment_at']) ?><?php if ($r['assigned_officer']): ?> · Assigned officer <?= e($r['assigned_officer']) ?><?php endif; ?><?php if ($r['appointment_attended_at']): ?> · Student arrived <?= human_date($r['appointment_attended_at']) ?><?php endif; ?></p><?php elseif ($r['latest_appointment_status']): ?><p class="tiny muted">Most recent appointment: <?= e(ucwords(strtolower(str_replace('_',' ',$r['latest_appointment_status'])))) ?></p><?php endif; ?>
        <div class="btn-row"><?php if (!$r['appointment_attended_at']): ?><button class="btn btn-primary btn-sm" type="button" data-submit-field="action" data-submit-value="SCHEDULE">Schedule / reschedule</button><?php endif; ?>
          <?php if ($r['appointment_at'] && !$r['appointment_attended_at'] && strtotime($r['appointment_at']) <= time()+300): ?><button class="btn btn-outline btn-sm" type="button" data-submit-field="action" data-submit-value="ATTENDED">Record student arrived</button><button class="btn btn-outline btn-sm" type="button" data-submit-field="action" data-submit-value="MISSED">Mark missed</button><?php endif; ?>
          <?php if ($r['appointment_at'] && !$r['appointment_attended_at']): ?><button class="btn btn-outline btn-sm" type="button" data-submit-field="action" data-submit-value="CANCEL">Cancel appointment</button><?php endif; ?></div>
      </form>
      <?php endif; ?>
      <?php endif; ?>
      <?php if ($r['handover_status'] === 'ON_HOLD'): ?>
        <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/handover/hold.php" data-reload="yes" novalidate>
          <input type="hidden" name="claim_id" value="<?= (int)$r['claim_id'] ?>">
          <input type="hidden" name="action" value="RESUME">
          <div class="field"><label for="hold-resolution-<?= (int)$r['claim_id'] ?>">Resolution note</label>
            <input id="hold-resolution-<?= (int)$r['claim_id'] ?>" name="reason" required minlength="5" maxlength="255" placeholder="Explain how the hold was resolved"></div>
          <button class="btn btn-outline btn-sm" type="submit">Resume handover</button>
        </form>
      <?php else: ?>
        <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/handover/hold.php" data-reload="yes" novalidate>
          <input type="hidden" name="claim_id" value="<?= (int)$r['claim_id'] ?>">
          <input type="hidden" name="action" value="HOLD">
          <div class="field"><label for="hold-reason-<?= (int)$r['claim_id'] ?>">Place on hold (reason)</label>
            <input id="hold-reason-<?= (int)$r['claim_id'] ?>" name="reason" required minlength="5" maxlength="255" placeholder="Record the issue requiring a pause"></div>
          <button class="btn btn-outline btn-sm" type="submit">Place on hold</button>
        </form>
      <?php endif; ?>
      <?php if ($r['handover_status'] === 'ON_HOLD'): ?>
        <div class="alert alert-warn mt">Release is blocked while this handover is on hold.</div>
      <?php elseif (empty($r['handover_received_at'])): ?>
        <div class="alert alert-warn mt">Record Office B receipt before arranging an appointment.</div>
      <?php elseif (!$r['appointment_attended_at']): ?>
        <div class="alert alert-warn mt">Record the student's arrival at the scheduled appointment before completing a return.</div>
      <?php elseif (!$idOk || !$itemOk): ?>
        <div class="alert alert-warn mt">Do not release yet — complete both Office B verification checklists first.</div>
      <?php else: ?>
        <div class="btn-row mt">
          <button class="btn btn-success btn-sm" data-modal="releaseModal"
            data-fill='<?= e(json_encode(["claim_id"=>(string)$r['claim_id'],"item"=>$r['item_name'],"who"=>$r['first_name'] . ' ' . $r['last_name']])) ?>'>Record handover</button>
        </div>
      <?php endif; ?>
    </article>
  <?php endforeach; endif; ?>
</section>

<section class="card">
  <h2>Recent handovers</h2>
  <?php if (!$recent): ?><p class="muted">No handovers have been recorded yet.</p><?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>Reference</th><th>Item</th><th>Claimant</th><th>Recorded by</th><th>Handover date</th><th>Remarks</th></tr></thead>
      <tbody><?php foreach ($recent as $r): ?>
        <tr><td class="nowrap"><?= e($r['reference_code']) ?></td><td><?= e($r['name']) ?></td>
            <td><?= e($r['first_name'] . ' ' . $r['last_name']) ?><br><span class="tiny muted"><?= e($r['student_number']) ?></span></td>
            <td><?= e($r['staff']) ?></td><td class="nowrap"><?= human_date($r['released_at']) ?></td>
            <td><?= e($r['remarks'] ?: '—') ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</section>

<div class="modal" id="releaseModal" hidden role="dialog" aria-modal="true" aria-labelledby="rmTitle">
  <h2 id="rmTitle">Record physical handover</h2>
  <p class="muted">Handing <strong data-fill="item"></strong> to <strong data-fill="who"></strong>. This closes the claim and the custody record.</p>
  <form class="js-form" data-endpoint="<?= APP_URL ?>/api/releases/create.php" data-reload="yes" novalidate>
    <input type="hidden" name="claim_id" data-value="claim_id">
    <label class="check"><input type="checkbox" name="student_acknowledged" value="1" required>
      I confirm the verified claimant acknowledges receiving the item.</label>
    <div class="field"><label for="remarks">Remarks (optional)</label>
      <input type="text" id="remarks" name="remarks" maxlength="255" placeholder="Signed the logbook, ID photo matched"></div>
    <div class="modal-actions">
      <button class="btn btn-outline" type="button" data-close-modal>Cancel</button>
      <button class="btn btn-success" type="submit">Confirm handover</button>
    </div>
  </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
