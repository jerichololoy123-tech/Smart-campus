<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Return schedule and handover monitoring';
$canManageAppointments = user_has_permission('appointment.manage');
$assignedOfficers = $canManageAppointments ? $pdo->query("SELECT u.user_id,u.username,COALESCE(u.display_name,u.username) AS display_name FROM users u JOIN roles r ON r.role_id=u.role_id WHERE r.role_name='staff' AND u.status='ACTIVE' ORDER BY display_name")->fetchAll() : [];
$createClaimId = filter_var($_GET['create_claim'] ?? 0,FILTER_VALIDATE_INT);
$createHandover = null;
if ($canManageAppointments && $createClaimId && $createClaimId>0) {
    $createStmt=$pdo->prepare("SELECT c.claim_id,c.reviewed_at,c.ownership_review_note,ht.task_id,ht.status AS handover_status,ht.received_at,
        s.first_name,s.last_name,s.student_number,s.program,s.year_level,i.name AS item_name,i.reference_code,cat.name AS category
        FROM claims c JOIN handover_tasks ht ON ht.claim_id=c.claim_id JOIN students s ON s.user_id=c.claimant_user_id
        JOIN items i ON i.item_id=ht.item_id JOIN categories cat ON cat.category_id=i.category_id
        WHERE c.claim_id=? AND c.status='READY_FOR_RELEASE' AND ht.received_at IS NOT NULL
          AND ht.status IN ('AWAITING_APPOINTMENT','MISSED')
          AND NOT EXISTS (SELECT 1 FROM handover_appointments ha WHERE ha.task_id=ht.task_id AND ha.status IN ('SCHEDULED','RESCHEDULED'))
          AND NOT EXISTS (SELECT 1 FROM release_transactions rt WHERE rt.claim_id=c.claim_id)");
    $createStmt->execute([$createClaimId]); $createHandover=$createStmt->fetch() ?: null;
}

$view = strtolower(trim((string)($_GET['view'] ?? 'upcoming')));
$validViews = ['upcoming','today','week','month','scheduled','missed','cancelled','rescheduled','verification','ready','completed','overdue','all'];
if (!in_array($view, $validViews, true)) $view = 'upcoming';
$verificationCheck = strtolower(trim((string)($_GET['check'] ?? 'identity')));
if (!in_array($verificationCheck,['identity','item'],true)) $verificationCheck='identity';
$search = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
$conditions = [];
$params = [];
if ($view === 'upcoming') $conditions[] = "ha.status IN ('SCHEDULED','RESCHEDULED') AND ha.scheduled_at >= NOW() AND NOT EXISTS (SELECT 1 FROM handover_appointments newer WHERE newer.task_id=ha.task_id AND newer.appointment_id>ha.appointment_id)";
elseif ($view === 'today') $conditions[] = "DATE(ha.scheduled_at)=CURDATE() AND ha.status IN ('SCHEDULED','RESCHEDULED') AND NOT EXISTS (SELECT 1 FROM handover_appointments newer WHERE newer.task_id=ha.task_id AND newer.appointment_id>ha.appointment_id)";
elseif ($view === 'week') $conditions[] = "ha.scheduled_at >= CURDATE() AND ha.scheduled_at < DATE_ADD(CURDATE(), INTERVAL 7 DAY) AND ha.status IN ('SCHEDULED','RESCHEDULED') AND NOT EXISTS (SELECT 1 FROM handover_appointments newer WHERE newer.task_id=ha.task_id AND newer.appointment_id>ha.appointment_id)";
elseif ($view === 'month') $conditions[] = "ha.scheduled_at >= DATE_FORMAT(CURDATE(),'%Y-%m-01') AND ha.scheduled_at < DATE_ADD(LAST_DAY(CURDATE()), INTERVAL 1 DAY) AND NOT EXISTS (SELECT 1 FROM handover_appointments newer WHERE newer.task_id=ha.task_id AND newer.appointment_id>ha.appointment_id)";
elseif ($view === 'scheduled') $conditions[] = "ha.status IN ('SCHEDULED','RESCHEDULED') AND ht.status='SCHEDULED' AND NOT EXISTS (SELECT 1 FROM handover_appointments newer WHERE newer.task_id=ha.task_id AND newer.appointment_id>ha.appointment_id)";
elseif ($view === 'missed') $conditions[] = "ha.status='MISSED'";
elseif ($view === 'cancelled') $conditions[] = "ha.status='CANCELLED'";
elseif ($view === 'rescheduled') $conditions[] = "ha.status='RESCHEDULED'";
elseif ($view === 'completed') $conditions[] = "ha.status='COMPLETED'";
elseif ($view === 'overdue') $conditions[] = "ha.status IN ('SCHEDULED','RESCHEDULED') AND ht.status='SCHEDULED' AND ha.scheduled_at<NOW() AND NOT EXISTS (SELECT 1 FROM handover_appointments newer WHERE newer.task_id=ha.task_id AND newer.appointment_id>ha.appointment_id) AND NOT EXISTS (SELECT 1 FROM release_transactions rt WHERE rt.claim_id=c.claim_id)";
elseif ($view === 'ready') $conditions[] = "ht.status='SCHEDULED' AND ha.status IN ('SCHEDULED','RESCHEDULED') AND NOT EXISTS (SELECT 1 FROM handover_appointments newer WHERE newer.task_id=ha.task_id AND newer.appointment_id>ha.appointment_id) AND EXISTS (SELECT 1 FROM claim_history ch WHERE ch.claim_id=c.claim_id AND ch.event_type='READY_FOR_COLLECTION') AND NOT EXISTS (SELECT 1 FROM release_transactions rt WHERE rt.claim_id=c.claim_id)";
elseif ($view === 'verification') {
    $latestIdentity="COALESCE((SELECT iv.result FROM identity_verifications iv JOIN users u ON u.user_id=iv.verifier_user_id JOIN roles r ON r.role_id=u.role_id WHERE iv.claim_id=c.claim_id AND r.role_name='staff' ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1),'NOT_STARTED')";
    $latestItem="COALESCE((SELECT iv.result FROM item_verifications iv JOIN users u ON u.user_id=iv.verifier_user_id JOIN roles r ON r.role_id=u.role_id WHERE iv.claim_id=c.claim_id AND r.role_name='staff' ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1),'NOT_STARTED')";
    $latestItemReady="COALESCE((SELECT iv.ready_for_release FROM item_verifications iv JOIN users u ON u.user_id=iv.verifier_user_id JOIN roles r ON r.role_id=u.role_id WHERE iv.claim_id=c.claim_id AND r.role_name='staff' ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1),0)";
    $missingCheck=$verificationCheck==='item' ? "($latestIdentity='VERIFIED' AND ($latestItem<>'VERIFIED' OR $latestItemReady<>1))" : "$latestIdentity<>'VERIFIED'";
    $conditions[]="ha.status IN ('SCHEDULED','RESCHEDULED') AND ht.status='SCHEDULED' AND ha.attended_at IS NOT NULL AND NOT EXISTS (SELECT 1 FROM handover_appointments newer WHERE newer.task_id=ha.task_id AND newer.appointment_id>ha.appointment_id) AND NOT EXISTS (SELECT 1 FROM release_transactions rt WHERE rt.claim_id=c.claim_id) AND $missingCheck";
}
if ($search !== '') {
    $conditions[] = "(i.name LIKE ? OR i.reference_code LIKE ? OR s.student_number LIKE ? OR s.first_name LIKE ? OR s.last_name LIKE ? OR CAST(c.claim_id AS CHAR) LIKE ? OR CAST(ht.task_id AS CHAR) LIKE ?)";
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like, $like, $like);
}
$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
$stmt = $pdo->prepare(
  "SELECT ha.appointment_id, ha.scheduled_at, ha.location, ha.status AS appointment_status,
          ha.notes, ha.outcome_reason, ha.attended_at, ha.created_at,
          c.claim_id, c.status AS claim_status, c.reviewed_at,
          ht.task_id, ht.status AS handover_status, ht.received_at,
          i.name AS item_name, i.reference_code,
          s.first_name, s.last_name, s.student_number,
          scheduler.username AS scheduled_by,
          assignee.username AS assigned_officer,
          attendee.username AS attended_by,
          rt.release_id, rt.released_at
     FROM handover_appointments ha
     JOIN handover_tasks ht ON ht.task_id=ha.task_id
     JOIN claims c ON c.claim_id=ht.claim_id
     JOIN items i ON i.item_id=ht.item_id
     JOIN students s ON s.user_id=c.claimant_user_id
     LEFT JOIN users scheduler ON scheduler.user_id=ha.scheduled_by
     LEFT JOIN users assignee ON assignee.user_id=ha.assigned_officer_user_id
     LEFT JOIN users attendee ON attendee.user_id=ha.attended_by
     LEFT JOIN release_transactions rt ON rt.claim_id=c.claim_id
    $where
    ORDER BY ha.scheduled_at DESC, ha.appointment_id DESC
    LIMIT 500"
);
$stmt->execute($params);
$appointments = $stmt->fetchAll();
$selectedAppointmentId = filter_var($_GET['appointment'] ?? 0, FILTER_VALIDATE_INT);
$selectedAppointment = null;
if ($selectedAppointmentId && $selectedAppointmentId > 0) {
    $detail = $pdo->prepare(
      "SELECT ha.appointment_id,ha.scheduled_at,ha.location,ha.status AS appointment_status,ha.notes,ha.outcome_reason,
              ha.attended_at,ha.created_at,ha.assigned_officer_user_id,ha.admin_notes,c.claim_id,c.status AS claim_status,ht.task_id,
              ht.status AS handover_status,ht.received_at,i.name AS item_name,i.reference_code,i.description,i.brand,i.model,i.color,i.unique_marks,i.item_condition,cat.name AS category,
              s.first_name,s.last_name,s.student_number,s.program,s.year_level,s.contact_number,scheduler.username AS scheduled_by,
              fr.found_at,fr.place_detail,found_location.name AS found_location,
              (SELECT p.file_reference FROM item_photos p WHERE p.item_id=i.item_id ORDER BY p.photo_id DESC LIMIT 1) AS item_photo,
              (SELECT cu.storage_place FROM custody_records cu WHERE cu.item_id=i.item_id ORDER BY cu.custody_id DESC LIMIT 1) AS storage_place,
              (SELECT cu.received_at FROM custody_records cu WHERE cu.item_id=i.item_id ORDER BY cu.custody_id DESC LIMIT 1) AS custody_received_at,
              c.ownership_review_note,
              assignee.username AS assigned_officer,
              reviewer.username AS approved_by,receiver.username AS received_by,
              attendee.username AS attended_by,rt.release_id,rt.released_at,release_staff.username AS releasing_officer,
              (SELECT iv.result FROM identity_verifications iv WHERE iv.claim_id=c.claim_id ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS identity_result,
              (SELECT verifier.username FROM identity_verifications iv JOIN users verifier ON verifier.user_id=iv.verifier_user_id WHERE iv.claim_id=c.claim_id ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS identity_verifier,
              (SELECT iv.reason FROM identity_verifications iv WHERE iv.claim_id=c.claim_id ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS identity_note,
              (SELECT pv.result FROM item_verifications pv WHERE pv.claim_id=c.claim_id ORDER BY pv.verified_at DESC,pv.item_verification_id DESC LIMIT 1) AS item_result,
              (SELECT verifier.username FROM item_verifications pv JOIN users verifier ON verifier.user_id=pv.verifier_user_id WHERE pv.claim_id=c.claim_id ORDER BY pv.verified_at DESC,pv.item_verification_id DESC LIMIT 1) AS item_verifier,
              (SELECT COALESCE(pv.reason,pv.notes) FROM item_verifications pv WHERE pv.claim_id=c.claim_id ORDER BY pv.verified_at DESC,pv.item_verification_id DESC LIMIT 1) AS item_note
         FROM handover_appointments ha JOIN handover_tasks ht ON ht.task_id=ha.task_id
         JOIN claims c ON c.claim_id=ht.claim_id JOIN items i ON i.item_id=ht.item_id
         JOIN found_reports fr ON fr.found_report_id=c.found_report_id
         JOIN categories cat ON cat.category_id=i.category_id
         LEFT JOIN locations found_location ON found_location.location_id=fr.location_id
         JOIN students s ON s.user_id=c.claimant_user_id
         LEFT JOIN users reviewer ON reviewer.user_id=c.reviewed_by
         LEFT JOIN users receiver ON receiver.user_id=ht.received_by
         LEFT JOIN users scheduler ON scheduler.user_id=ha.scheduled_by
         LEFT JOIN users assignee ON assignee.user_id=ha.assigned_officer_user_id
         LEFT JOIN users attendee ON attendee.user_id=ha.attended_by
         LEFT JOIN release_transactions rt ON rt.claim_id=c.claim_id
         LEFT JOIN users release_staff ON release_staff.user_id=rt.staff_user_id
        WHERE ha.appointment_id=? LIMIT 1"
    );
    $detail->execute([$selectedAppointmentId]);
    $selectedAppointment = $detail->fetch() ?: null;
}
$selectedHistory=[];
if ($selectedAppointment) {
    $historyStmt=$pdo->prepare("SELECT h.event_type,h.old_status,h.new_status,h.note,h.created_at,u.username
        FROM claim_history h LEFT JOIN users u ON u.user_id=h.actor_user_id
        WHERE h.claim_id=? ORDER BY h.created_at,h.history_id");
    $historyStmt->execute([(int)$selectedAppointment['claim_id']]); $selectedHistory=$historyStmt->fetchAll();
}

$awaitingStmt = $pdo->query(
  "SELECT ht.task_id, ht.status AS handover_status, ht.received_at, ht.created_at,
          c.claim_id, c.reviewed_at, i.name AS item_name, i.reference_code,
          s.first_name, s.last_name, s.student_number
     FROM handover_tasks ht
     JOIN claims c ON c.claim_id=ht.claim_id
     JOIN items i ON i.item_id=ht.item_id
     JOIN students s ON s.user_id=c.claimant_user_id
    WHERE c.status='READY_FOR_RELEASE' AND ht.status NOT IN ('COMPLETED','CANCELLED','ON_HOLD')
      AND NOT EXISTS (SELECT 1 FROM handover_appointments ha
                       WHERE ha.task_id=ht.task_id AND ha.status IN ('SCHEDULED','RESCHEDULED'))
    ORDER BY ht.updated_at ASC LIMIT 300"
);
$awaiting = $awaitingStmt->fetchAll();
$overdueStmt=$pdo->query("SELECT ht.task_id,ht.status AS handover_status,ht.updated_at,ht.received_at,c.claim_id,s.first_name,s.last_name,s.student_number,
        i.name AS item_name,i.reference_code
    FROM handover_tasks ht JOIN claims c ON c.claim_id=ht.claim_id JOIN items i ON i.item_id=ht.item_id
    JOIN students s ON s.user_id=c.claimant_user_id
    WHERE c.status='READY_FOR_RELEASE' AND ht.received_at<NOW()-INTERVAL 1 DAY
      AND ht.status IN ('AWAITING_APPOINTMENT','MISSED')
      AND NOT EXISTS (SELECT 1 FROM handover_appointments ha WHERE ha.task_id=ht.task_id AND ha.status IN ('SCHEDULED','RESCHEDULED'))
    ORDER BY ht.updated_at LIMIT 100");
$overdue=$overdueStmt->fetchAll();
$completedStmt = $pdo->query(
  "SELECT rt.release_id,rt.released_at,rt.remarks,rt.student_acknowledged,
          c.claim_id,i.name AS item_name,i.reference_code,
          s.first_name,s.last_name,s.student_number,u.username AS releasing_officer
     FROM release_transactions rt JOIN claims c ON c.claim_id=rt.claim_id
     JOIN items i ON i.item_id=rt.item_id JOIN students s ON s.student_id=rt.student_id
     JOIN users u ON u.user_id=rt.staff_user_id
    ORDER BY rt.released_at DESC LIMIT 50"
);
$completedReturns=$completedStmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<section class="card">
  <div class="card-head"><div><h2>Shared return schedule</h2><p class="muted">Monitor Office B appointments and manage authorized schedule changes on the shared records.</p></div>
    <div class="btn-row"><a class="btn btn-primary btn-sm" href="#awaiting-appointments">+ Create appointment</a>
    <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/admin/claims-monitor.php?status=READY_FOR_RELEASE">Approved claims</a></div></div>
  <form method="get" class="form-grid">
    <div class="field"><label for="schedule-view">Schedule view</label><select id="schedule-view" name="view">
      <?php foreach (['upcoming'=>'Upcoming','today'=>'Today','week'=>'Next 7 days','month'=>'This month','scheduled'=>'All scheduled','missed'=>'Missed','cancelled'=>'Cancelled','rescheduled'=>'Rescheduled history','verification'=>'Awaiting verification','ready'=>'Ready for collection','completed'=>'Completed appointments','overdue'=>'Overdue scheduling','all'=>'All appointment history'] as $value=>$label): ?>
        <option value="<?= e($value) ?>"<?= $view===$value?' selected':'' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select></div>
    <?php if ($view==='verification'): ?><div class="field"><label for="check-type">Verification needed</label><select name="check" id="check-type"><option value="identity"<?= $verificationCheck==='identity'?' selected':'' ?>>Identity</option><option value="item"<?= $verificationCheck==='item'?' selected':'' ?>>Physical item</option></select></div><?php endif; ?>
    <div class="field"><label for="schedule-search">Search student, item, claim, or handover</label><input id="schedule-search" name="q" value="<?= e($search) ?>" maxlength="100"></div>
    <div class="field" style="align-self:end"><button class="btn btn-primary" type="submit">Apply filters</button></div>
  </form>
  <?php if ($selectedAppointment): ?><article class="card" id="appointment-details" style="box-shadow:none">
    <div class="card-head"><h3>Appointment AP-<?= str_pad((string)$selectedAppointment['appointment_id'],6,'0',STR_PAD_LEFT) ?></h3><?= status_badge($selectedAppointment['appointment_status']) ?></div>
    <div class="grid grid-2">
      <div><p><strong>Student:</strong> <?= e($selectedAppointment['first_name'].' '.$selectedAppointment['last_name']) ?> (<?= e($selectedAppointment['student_number']) ?>)</p>
        <p><strong>Program / year:</strong> <?= e($selectedAppointment['program'] ?: 'Not recorded') ?><?= $selectedAppointment['year_level'] ? ' · '.e($selectedAppointment['year_level']) : '' ?></p>
        <p><strong>Item:</strong> <?= e($selectedAppointment['item_name']) ?> · <?= e($selectedAppointment['category']) ?> · <?= e($selectedAppointment['reference_code']) ?></p>
        <?php if ($selectedAppointment['item_photo']): ?><img class="report-photo-thumb" src="<?= e(item_photo_url($selectedAppointment['item_photo'])) ?>" alt="Photo of <?= e($selectedAppointment['item_name']) ?>"><?php endif; ?>
        <p><strong>Description:</strong> <?= e($selectedAppointment['description'] ?: 'None recorded') ?></p>
        <p><strong>Found:</strong> <?= $selectedAppointment['found_at'] ? human_date($selectedAppointment['found_at']) : 'Date not recorded' ?> · <?= e($selectedAppointment['found_location'] ?: 'Location not recorded') ?><?= $selectedAppointment['place_detail'] ? ' · '.e($selectedAppointment['place_detail']) : '' ?></p>
        <p><strong>Physical custody:</strong> <?= $selectedAppointment['custody_received_at'] ? human_date($selectedAppointment['custody_received_at']) : 'Receipt not recorded' ?> · <?= e($selectedAppointment['storage_place'] ?: 'Storage location not recorded') ?></p>
        <p><strong>Office A approval note:</strong> <?= e($selectedAppointment['ownership_review_note'] ?: 'None recorded') ?></p>
        <p><strong>Claim / handover:</strong> <?= e(claim_reference((int)$selectedAppointment['claim_id'])) ?> / HO-<?= str_pad((string)$selectedAppointment['task_id'],6,'0',STR_PAD_LEFT) ?></p>
        <p><strong>Office A approval:</strong> <?= $selectedAppointment['approved_by'] ? e($selectedAppointment['approved_by']).' · ' : '' ?><?= $selectedAppointment['reviewed_at'] ? human_date($selectedAppointment['reviewed_at']) : 'Not recorded' ?></p>
        <p><strong>Office B receipt:</strong> <?= $selectedAppointment['received_by'] ? e($selectedAppointment['received_by']).' · ' : '' ?><?= $selectedAppointment['received_at'] ? human_date($selectedAppointment['received_at']) : 'Not recorded' ?></p>
        <p><strong>Handover status:</strong> <?= status_badge($selectedAppointment['handover_status']) ?></p></div>
      <div><p><strong>Scheduled:</strong> <?= human_date($selectedAppointment['scheduled_at']) ?> at <?= e($selectedAppointment['location'] ?: 'location not recorded') ?></p>
        <p><strong>Instructions:</strong> <?= e($selectedAppointment['notes'] ?: 'None recorded') ?></p>
        <?php if ($selectedAppointment['outcome_reason']): ?><p><strong>Appointment outcome reason:</strong> <?= e($selectedAppointment['outcome_reason']) ?></p><?php endif; ?>
        <p><strong>Scheduled by:</strong> <?= e($selectedAppointment['scheduled_by'] ?: 'Unknown') ?></p>
        <p><strong>Assigned Office B officer:</strong> <?= e($selectedAppointment['assigned_officer'] ?: 'Not assigned') ?></p>
        <?php if ($selectedAppointment['admin_notes']): ?><p><strong>Internal Admin notes:</strong> <?= e($selectedAppointment['admin_notes']) ?></p><?php endif; ?>
        <p><strong>Arrival:</strong> <?= $selectedAppointment['attended_at'] ? human_date($selectedAppointment['attended_at']).' · '.e($selectedAppointment['attended_by'] ?: 'Officer not recorded') : 'Not recorded' ?></p></div>
    </div>
    <p><strong>Identity verification:</strong> <?= e($selectedAppointment['identity_result'] ?: 'not started') ?><?php if ($selectedAppointment['identity_verifier']): ?> · <?= e($selectedAppointment['identity_verifier']) ?><?php endif; ?><?php if ($selectedAppointment['identity_note']): ?> · <?= e($selectedAppointment['identity_note']) ?><?php endif; ?></p>
    <p><strong>Physical-item verification:</strong> <?= e($selectedAppointment['item_result'] ?: 'not started') ?><?php if ($selectedAppointment['item_verifier']): ?> · <?= e($selectedAppointment['item_verifier']) ?><?php endif; ?><?php if ($selectedAppointment['item_note']): ?> · <?= e($selectedAppointment['item_note']) ?><?php endif; ?></p>
    <?php if ($selectedAppointment['release_id']): ?><p><strong>Return:</strong> REL-<?= str_pad((string)$selectedAppointment['release_id'],6,'0',STR_PAD_LEFT) ?> · <?= human_date($selectedAppointment['released_at']) ?> · <?= e($selectedAppointment['releasing_officer'] ?: 'Officer not recorded') ?></p><?php endif; ?>
    <?php if ($canManageAppointments && !$selectedAppointment['release_id'] && !in_array($selectedAppointment['handover_status'],['COMPLETED','CANCELLED'],true)): ?>
      <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/handover/hold.php" data-reload="yes" novalidate>
        <input type="hidden" name="claim_id" value="<?= (int)$selectedAppointment['claim_id'] ?>">
        <input type="hidden" name="action" value="<?= $selectedAppointment['handover_status']==='ON_HOLD'?'RESUME':'HOLD' ?>">
        <div class="field"><label for="admin-hold-reason"><?= $selectedAppointment['handover_status']==='ON_HOLD'?'Resume handover (resolution reason)':'Place handover on hold (reason)' ?></label><input id="admin-hold-reason" name="reason" required minlength="5" maxlength="255"></div>
        <button class="btn btn-outline btn-sm" type="submit"><?= $selectedAppointment['handover_status']==='ON_HOLD'?'Release administrative hold':'Place administrative hold' ?></button>
      </form>
    <?php endif; ?>
    <?php if ($canManageAppointments && !$selectedAppointment['release_id'] && $selectedAppointment['handover_status']!=='ON_HOLD' && !$selectedAppointment['attended_at'] && in_array($selectedAppointment['appointment_status'],['SCHEDULED','RESCHEDULED'],true)): ?>
      <details class="mt"><summary>Edit / reschedule appointment</summary>
        <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/admin/return-appointments.php" data-reload="yes" novalidate>
          <input type="hidden" name="action" value="EDIT"><input type="hidden" name="appointment_id" value="<?= (int)$selectedAppointment['appointment_id'] ?>">
          <div class="form-grid">
            <div class="field"><label for="edit-appt-at">Date and time</label><input id="edit-appt-at" type="datetime-local" name="scheduled_at" min="<?= date('Y-m-d\\TH:i',time()+300) ?>" value="<?= date('Y-m-d\\TH:i',strtotime($selectedAppointment['scheduled_at'])) ?>" required></div>
            <div class="field"><label for="edit-appt-location">Location</label><input id="edit-appt-location" name="location" maxlength="160" value="<?= e($selectedAppointment['location']) ?>" required></div>
            <div class="field"><label for="edit-appt-officer">Assigned Office B officer</label><select id="edit-appt-officer" name="assigned_officer_user_id" required><option value="">Select officer</option><?php foreach($assignedOfficers as $officer): ?><option value="<?= (int)$officer['user_id'] ?>"<?= (int)$selectedAppointment['assigned_officer_user_id']===(int)$officer['user_id']?' selected':'' ?>><?= e($officer['display_name']) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label for="edit-appt-notes">Student instructions</label><input id="edit-appt-notes" name="notes" maxlength="255" value="<?= e($selectedAppointment['notes']) ?>"></div>
            <div class="field"><label for="edit-appt-admin-notes">Internal administrative notes</label><input id="edit-appt-admin-notes" name="admin_notes" maxlength="255" value="<?= e($selectedAppointment['admin_notes']) ?>"></div>
            <div class="field"><label for="edit-appt-reason">Reason for change</label><input id="edit-appt-reason" name="reason" minlength="5" maxlength="255" required></div>
          </div><button class="btn btn-primary btn-sm" type="submit">Save appointment changes</button>
        </form>
      </details>
      <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/admin/return-appointments.php" data-reload="yes" data-confirm="Cancel this appointment? The approved claim and handover will stay open." novalidate>
        <input type="hidden" name="action" value="CANCEL"><input type="hidden" name="appointment_id" value="<?= (int)$selectedAppointment['appointment_id'] ?>">
        <div class="field"><label for="cancel-appt-reason">Cancel appointment (reason required)</label><input id="cancel-appt-reason" name="reason" minlength="5" maxlength="255" required></div>
        <button class="btn btn-outline btn-sm" type="submit">Cancel appointment</button>
      </form>
    <?php elseif ($canManageAppointments && !$selectedAppointment['release_id'] && $selectedAppointment['handover_status']!=='ON_HOLD' && $selectedAppointment['appointment_status']==='CANCELLED'): ?>
      <details class="mt"><summary>Restore cancelled appointment</summary>
        <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/admin/return-appointments.php" data-reload="yes" novalidate>
          <input type="hidden" name="action" value="RESTORE"><input type="hidden" name="appointment_id" value="<?= (int)$selectedAppointment['appointment_id'] ?>">
          <div class="form-grid">
            <div class="field"><label for="restore-appt-at">New date and time</label><input id="restore-appt-at" type="datetime-local" name="scheduled_at" min="<?= date('Y-m-d\\TH:i',time()+300) ?>" required></div>
            <div class="field"><label for="restore-appt-location">Location</label><input id="restore-appt-location" name="location" maxlength="160" value="<?= e($selectedAppointment['location']) ?>" required></div>
            <div class="field"><label for="restore-appt-officer">Assigned Office B officer</label><select id="restore-appt-officer" name="assigned_officer_user_id" required><option value="">Select officer</option><?php foreach($assignedOfficers as $officer): ?><option value="<?= (int)$officer['user_id'] ?>"<?= (int)$selectedAppointment['assigned_officer_user_id']===(int)$officer['user_id']?' selected':'' ?>><?= e($officer['display_name']) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label for="restore-appt-notes">Student instructions</label><input id="restore-appt-notes" name="notes" maxlength="255" value="<?= e($selectedAppointment['notes']) ?>"></div>
            <div class="field"><label for="restore-appt-admin-notes">Internal administrative notes</label><input id="restore-appt-admin-notes" name="admin_notes" maxlength="255" value="<?= e($selectedAppointment['admin_notes']) ?>"></div>
            <div class="field"><label for="restore-appt-reason">Restore reason</label><input id="restore-appt-reason" name="reason" minlength="5" maxlength="255" required></div>
          </div><button class="btn btn-primary btn-sm" type="submit">Restore and schedule</button>
        </form>
      </details>
    <?php endif; ?>
    <details class="mt"><summary>Appointment and return history</summary>
      <?php if (!$selectedHistory): ?><p class="muted">No claim history has been recorded.</p><?php else: ?><ol class="return-event-list"><?php foreach($selectedHistory as $event): ?><li><strong><?= e(ucwords(strtolower(str_replace('_',' ',$event['event_type'])))) ?></strong> · <?= human_date($event['created_at']) ?><?php if ($event['username']): ?> · <?= e($event['username']) ?><?php endif; ?><?php if ($event['note']): ?><p class="tiny muted"><?= e($event['note']) ?></p><?php endif; ?></li><?php endforeach; ?></ol><?php endif; ?>
    </details>
  </article><?php elseif ($selectedAppointmentId): ?><div class="alert alert-warn">That appointment could not be found.</div><?php endif; ?>
  <?php if (!$appointments): ?><div class="empty"><h3>No appointments in this view</h3><p class="muted">Appointment changes made by Office B will appear here automatically.</p></div>
  <?php else: ?><div class="table-wrap"><table><thead><tr><th>Date and time</th><th>Student</th><th>Item</th><th>References</th><th>Location and instructions</th><th>Appointment status</th><th>Workflow</th><th>Officer</th></tr></thead><tbody>
    <?php foreach ($appointments as $a): ?><tr>
      <td class="nowrap"><?= human_date($a['scheduled_at']) ?></td>
      <td><?= e($a['first_name'].' '.$a['last_name']) ?><br><span class="tiny muted"><?= e($a['student_number']) ?></span></td>
      <td><?= e($a['item_name']) ?><br><span class="tiny muted"><?= e($a['reference_code']) ?></span></td>
      <td><a href="<?= APP_URL ?>/admin/return-schedule.php?view=all&amp;appointment=<?= (int)$a['appointment_id'] ?>#appointment-details"><?= e(claim_reference((int)$a['claim_id'])) ?></a><br><span class="tiny muted">HO-<?= str_pad((string)$a['task_id'],6,'0',STR_PAD_LEFT) ?> · AP-<?= str_pad((string)$a['appointment_id'],6,'0',STR_PAD_LEFT) ?></span></td>
      <td><?= e($a['location'] ?: 'Not recorded') ?><?= $a['notes'] ? '<br><span class="tiny muted">'.e($a['notes']).'</span>' : '' ?><?= $a['outcome_reason'] ? '<br><span class="tiny muted">Reason: '.e($a['outcome_reason']).'</span>' : '' ?></td>
      <td><?= status_badge($a['appointment_status']) ?><?php if ($a['attended_at']): ?><br><span class="tiny muted">Arrived <?= human_date($a['attended_at']) ?></span><?php endif; ?></td>
      <td><?= $a['release_id'] ? 'Returned '.human_date($a['released_at']) : e(ucwords(strtolower(str_replace('_',' ',$a['handover_status'])))) ?></td>
      <td><?= e($a['assigned_officer'] ?: 'Unassigned') ?><br><span class="tiny muted">Scheduled by <?= e($a['scheduled_by'] ?: 'Unknown') ?></span><?php if ($a['attended_by']): ?><br><span class="tiny muted">Arrival: <?= e($a['attended_by']) ?></span><?php endif; ?></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>

<?php if ($createClaimId): ?><section class="card" id="appointment-create">
  <?php if (!$canManageAppointments): ?><div class="alert alert-warn">Your account does not have appointment management permission.</div>
  <?php elseif (!$createHandover): ?><div class="alert alert-warn">This handover is not eligible for a new appointment. Verify approval, Office B receipt, hold status, and existing appointments.</div>
  <?php else: ?>
    <div class="card-head"><div><h2>Create return appointment</h2><p class="muted">This appointment will be linked to the approved claim and Office B handover shown below.</p></div>
      <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/admin/return-schedule.php#awaiting-appointments">Cancel</a></div>
    <p><strong>Student:</strong> <?= e($createHandover['first_name'].' '.$createHandover['last_name']) ?> · <?= e($createHandover['student_number']) ?> · <?= e($createHandover['program'] ?: 'Program not recorded') ?><?= $createHandover['year_level'] ? ' · Year '.e($createHandover['year_level']) : '' ?></p>
    <p><strong>Item:</strong> <?= e($createHandover['item_name']) ?> · <?= e($createHandover['category']) ?> · <?= e($createHandover['reference_code']) ?></p>
    <p><strong>Claim / handover:</strong> <?= e(claim_reference((int)$createHandover['claim_id'])) ?> / HO-<?= str_pad((string)$createHandover['task_id'],6,'0',STR_PAD_LEFT) ?> · approved <?= $createHandover['reviewed_at'] ? human_date($createHandover['reviewed_at']) : 'date not recorded' ?></p>
    <form class="js-form" data-endpoint="<?= APP_URL ?>/api/admin/return-appointments.php" data-reload="yes" novalidate>
      <input type="hidden" name="action" value="CREATE"><input type="hidden" name="claim_id" value="<?= (int)$createHandover['claim_id'] ?>">
      <div class="form-grid">
        <div class="field"><label for="create-appointment-at">Appointment date and time</label><input id="create-appointment-at" type="datetime-local" name="scheduled_at" min="<?= date('Y-m-d\\TH:i',time()+300) ?>" required></div>
        <div class="field"><label for="create-appointment-location">Collection location</label><input id="create-appointment-location" name="location" maxlength="160" required placeholder="Campus Security Office"></div>
        <div class="field"><label for="create-appointment-officer">Assigned Office B officer</label><select id="create-appointment-officer" name="assigned_officer_user_id" required><option value="">Select an active officer</option><?php foreach($assignedOfficers as $officer): ?><option value="<?= (int)$officer['user_id'] ?>"><?= e($officer['display_name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="create-appointment-notes">Student instructions</label><input id="create-appointment-notes" name="notes" maxlength="255" placeholder="Bring your active campus ID"></div>
        <div class="field"><label for="create-appointment-admin-notes">Internal administrative note</label><input id="create-appointment-admin-notes" name="admin_notes" maxlength="255"></div>
        <div class="field"><label for="create-appointment-reason">Scheduling reason</label><input id="create-appointment-reason" name="reason" required minlength="5" maxlength="255"></div>
      </div><button class="btn btn-primary" type="submit">Create appointment</button>
    </form>
  <?php endif; ?>
</section><?php endif; ?>

<section class="card">
  <span id="awaiting-appointments"></span>
  <h2>Awaiting an appointment</h2>
  <p class="muted">These approved, active handovers do not currently have a scheduled or rescheduled appointment.</p>
  <?php if (!$awaiting): ?><p>No handovers are waiting for scheduling.</p>
  <?php else: ?><div class="table-wrap"><table><thead><tr><th>Approved</th><th>Student</th><th>Item</th><th>Claim</th><th>Handover</th><th>Status</th><th>Action</th></tr></thead><tbody>
    <?php foreach ($awaiting as $a): ?><tr><td class="nowrap"><?= human_date($a['reviewed_at'] ?: $a['created_at']) ?></td>
      <td><?= e($a['first_name'].' '.$a['last_name']) ?><br><span class="tiny muted"><?= e($a['student_number']) ?></span></td>
      <td><?= e($a['item_name']) ?><br><span class="tiny muted"><?= e($a['reference_code']) ?></span></td>
      <td><?= e(claim_reference((int)$a['claim_id'])) ?></td><td>HO-<?= str_pad((string)$a['task_id'],6,'0',STR_PAD_LEFT) ?></td><td><?= status_badge($a['handover_status']) ?></td>
      <td><?php if ($canManageAppointments && $a['received_at']): ?><a class="btn btn-primary btn-sm" href="<?= APP_URL ?>/admin/return-schedule.php?create_claim=<?= (int)$a['claim_id'] ?>#appointment-create">Create appointment</a><?php elseif (!$a['received_at']): ?><span class="tiny muted">Waiting for Office B receipt</span><?php else: ?>Scheduling is with Office B<?php endif; ?></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>

<section class="card" id="overdue-appointments">
  <h2>Overdue scheduling requests</h2>
  <p class="muted">Office B has received these approved handovers, but no active appointment has been recorded within 24 hours.</p>
  <?php if (!$overdue): ?><p class="muted">No overdue handovers.</p>
  <?php else: ?><div class="table-wrap"><table><thead><tr><th>Office B received</th><th>Student</th><th>Item</th><th>Claim / handover</th><th>Current status</th><th>Action</th></tr></thead><tbody>
    <?php foreach($overdue as $o): ?><tr><td class="nowrap"><?= human_date($o['received_at']) ?></td>
      <td><?= e($o['first_name'].' '.$o['last_name']) ?><br><span class="tiny muted"><?= e($o['student_number']) ?></span></td>
      <td><?= e($o['item_name']) ?><br><span class="tiny muted"><?= e($o['reference_code']) ?></span></td>
      <td><?= e(claim_reference((int)$o['claim_id'])) ?><br><span class="tiny muted">HO-<?= str_pad((string)$o['task_id'],6,'0',STR_PAD_LEFT) ?></span></td>
      <td><?= status_badge($o['handover_status']) ?></td>
      <td><?php if ($canManageAppointments): ?><a class="btn btn-primary btn-sm" href="<?= APP_URL ?>/admin/return-schedule.php?create_claim=<?= (int)$o['claim_id'] ?>#appointment-create">Create appointment</a><?php else: ?>Contact Office B<?php endif; ?></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>

<section class="card" id="completed-returns">
  <h2>Completed physical returns</h2>
  <?php if (!$completedReturns): ?><p class="muted">No completed physical returns have been recorded.</p>
  <?php else: ?><div class="table-wrap"><table><thead><tr><th>Return reference</th><th>Returned at</th><th>Student</th><th>Item</th><th>Claim</th><th>Released by</th><th>Receipt</th></tr></thead><tbody>
    <?php foreach ($completedReturns as $r): ?><tr>
      <td>REL-<?= str_pad((string)$r['release_id'],6,'0',STR_PAD_LEFT) ?></td><td class="nowrap"><?= human_date($r['released_at']) ?></td>
      <td><?= e($r['first_name'].' '.$r['last_name']) ?><br><span class="tiny muted"><?= e($r['student_number']) ?></span></td>
      <td><?= e($r['item_name']) ?><br><span class="tiny muted"><?= e($r['reference_code']) ?></span></td>
      <td><?= e(claim_reference((int)$r['claim_id'])) ?></td><td><?= e($r['releasing_officer']) ?></td>
      <td><?= (int)$r['student_acknowledged']===1 ? 'Acknowledged' : 'Historical record' ?><?= $r['remarks'] ? '<br><span class="tiny muted">'.e($r['remarks']).'</span>' : '' ?></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
