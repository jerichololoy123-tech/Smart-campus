<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
require_once __DIR__ . '/../middleware/role.php';
$U = current_user();
$PAGE_TITLE = 'Campus Security Handover Desk';
$stats = [
  'ready' => (int)$pdo->query("SELECT COUNT(*) FROM handover_tasks WHERE status IN ('AWAITING_APPOINTMENT','SCHEDULED','MISSED')")->fetchColumn(),
  'awaiting' => (int)$pdo->query("SELECT COUNT(*) FROM handover_tasks WHERE status='AWAITING_APPOINTMENT'")->fetchColumn(),
  'scheduled' => (int)$pdo->query("SELECT COUNT(*) FROM handover_tasks ht JOIN handover_appointments ha ON ha.task_id=ht.task_id WHERE ht.status='SCHEDULED' AND ha.status IN ('SCHEDULED','RESCHEDULED') AND NOT EXISTS (SELECT 1 FROM handover_appointments newer WHERE newer.task_id=ha.task_id AND newer.appointment_id>ha.appointment_id)")->fetchColumn(),
  'today' => (int)$pdo->query("SELECT COUNT(*) FROM handover_tasks ht JOIN handover_appointments ha ON ha.task_id=ht.task_id WHERE ht.status='SCHEDULED' AND ha.status IN ('SCHEDULED','RESCHEDULED') AND DATE(ha.scheduled_at)=CURDATE() AND NOT EXISTS (SELECT 1 FROM handover_appointments newer WHERE newer.task_id=ha.task_id AND newer.appointment_id>ha.appointment_id)")->fetchColumn(),
  'missed' => (int)$pdo->query("SELECT COUNT(*) FROM handover_tasks WHERE status='MISSED'")->fetchColumn(),
  'holds' => (int)$pdo->query("SELECT COUNT(*) FROM handover_tasks WHERE status='ON_HOLD'")->fetchColumn(),
  'checks' => (int)$pdo->query("SELECT COUNT(*) FROM claims c JOIN handover_tasks ht ON ht.claim_id=c.claim_id WHERE c.status='READY_FOR_RELEASE' AND ht.status='SCHEDULED' AND EXISTS (SELECT 1 FROM handover_appointments ha WHERE ha.task_id=ht.task_id AND ha.status IN ('SCHEDULED','RESCHEDULED') AND ha.attended_at IS NOT NULL AND NOT EXISTS (SELECT 1 FROM handover_appointments newer WHERE newer.task_id=ha.task_id AND newer.appointment_id>ha.appointment_id)) AND (COALESCE((SELECT iv.result FROM identity_verifications iv JOIN users u ON u.user_id=iv.verifier_user_id JOIN roles r ON r.role_id=u.role_id WHERE iv.claim_id=c.claim_id AND r.role_name='staff' ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1),'NOT_STARTED')<>'VERIFIED' OR COALESCE((SELECT iv.result FROM item_verifications iv JOIN users u ON u.user_id=iv.verifier_user_id JOIN roles r ON r.role_id=u.role_id WHERE iv.claim_id=c.claim_id AND r.role_name='staff' ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1),'NOT_STARTED')<>'VERIFIED' OR COALESCE((SELECT iv.ready_for_release FROM item_verifications iv JOIN users u ON u.user_id=iv.verifier_user_id JOIN roles r ON r.role_id=u.role_id WHERE iv.claim_id=c.claim_id AND r.role_name='staff' ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1),0)<>1)")->fetchColumn(),
  'released' => (int)$pdo->query("SELECT COUNT(*) FROM release_transactions WHERE released_at>DATE_SUB(NOW(),INTERVAL 30 DAY)")->fetchColumn(),
];
$queue = $pdo->query("SELECT c.claim_id,c.reviewed_at,c.identity_verification_status,i.name AS item_name,i.reference_code,s.first_name,s.last_name,s.student_number,
  (SELECT ha.scheduled_at FROM handover_appointments ha JOIN handover_tasks ht ON ht.task_id=ha.task_id WHERE ht.claim_id=c.claim_id AND ha.status IN ('SCHEDULED','RESCHEDULED') ORDER BY ha.appointment_id DESC LIMIT 1) AS appointment_at
  FROM claims c JOIN handover_tasks task ON task.claim_id=c.claim_id JOIN found_reports fr ON fr.found_report_id=c.found_report_id JOIN items i ON i.item_id=fr.item_id JOIN students s ON s.user_id=c.claimant_user_id
  WHERE c.status='READY_FOR_RELEASE' AND task.status IN ('AWAITING_APPOINTMENT','SCHEDULED','MISSED')
    AND NOT EXISTS (SELECT 1 FROM handover_appointments assigned_appointment
      WHERE assigned_appointment.task_id=task.task_id
        AND assigned_appointment.appointment_id=(SELECT MAX(latest_appointment.appointment_id) FROM handover_appointments latest_appointment WHERE latest_appointment.task_id=task.task_id)
        AND assigned_appointment.assigned_officer_user_id IS NOT NULL
        AND assigned_appointment.assigned_officer_user_id<>".(int)$U['user_id'].")
  ORDER BY COALESCE(task.status='MISSED',0) DESC,c.reviewed_at LIMIT 8")->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<div class="grid grid-4 mb">
  <a class="stat accent" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/staff/release.php"><div class="n"><?= $stats['ready'] ?></div><div class="l">Active handover tasks</div></a>
  <a class="stat" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/staff/release.php?view=awaiting#appointment-schedule"><div class="n"><?= $stats['awaiting'] ?></div><div class="l">Awaiting appointment scheduling</div></a>
  <a class="stat" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/staff/release.php?view=scheduled#appointment-schedule"><div class="n"><?= $stats['scheduled'] ?></div><div class="l">Scheduled appointments</div></a>
  <a class="stat" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/staff/release.php?view=today#appointment-schedule"><div class="n"><?= $stats['today'] ?></div><div class="l">Today's appointments</div></a>
  <a class="stat warn" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/staff/release.php?view=missed#appointment-schedule"><div class="n"><?= $stats['missed'] ?></div><div class="l">Missed appointments</div></a>
  <a class="stat warn" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/staff/release.php?view=holds#appointment-schedule"><div class="n"><?= $stats['holds'] ?></div><div class="l">Security holds</div></a>
  <a class="stat warn" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/staff/release.php?view=verification#appointment-schedule"><div class="n"><?= $stats['checks'] ?></div><div class="l">Awaiting identity or item checks</div></a>
  <a class="stat ok" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/staff/handover-history.php"><div class="n"><?= $stats['released'] ?></div><div class="l">Completed in 30 days</div></a>
</div>
<section class="card">
  <div class="card-head"><h2>Office A approved handovers</h2><a href="<?= APP_URL ?>/staff/release.php">Open handover queue</a></div>
  <p class="muted">Schedule pickup times, verify the claimant’s active campus ID, inspect the physical item, and record the completed transfer.</p>
  <?php if (!$queue): ?><div class="empty"><h3>No active handover tasks</h3><p class="muted">Office A approved claims will appear here.</p></div>
  <?php else: ?><div class="table-wrap"><table><thead><tr><th>Item</th><th>Claimant</th><th>Appointment</th><th>ID check</th><th>Action</th></tr></thead><tbody>
    <?php foreach ($queue as $task): ?><tr>
      <td><?= e($task['item_name']) ?><br><span class="tiny muted"><?= e($task['reference_code']) ?></span></td>
      <td><?= e($task['first_name'].' '.$task['last_name']) ?><br><span class="tiny muted"><?= e($task['student_number']) ?></span></td>
      <td><?= $task['appointment_at'] ? human_date($task['appointment_at']) : '<span class="muted">Not scheduled</span>' ?></td>
      <td><?= status_badge($task['identity_verification_status']) ?></td>
      <td><a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/staff/claim-details.php?claim_id=<?= (int)$task['claim_id'] ?>">Open verification</a></td>
    </tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
