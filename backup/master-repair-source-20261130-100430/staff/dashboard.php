<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['security'];
require_once __DIR__ . '/../middleware/role.php';
$U = current_user();
$PAGE_TITLE = 'Campus Security Handover Desk';
$unreadMessages = messaging_unread_count($U);
$stats = get_security_dashboard_counts((int)$U['user_id']);
$stats['released'] = $stats['released'];
$queue = $pdo->prepare("SELECT c.claim_id,c.identity_verification_status,ht.status AS handover_status,
  i.name AS item_name,i.reference_code,s.first_name,s.last_name,s.student_number,
  (SELECT cr.status FROM collection_requests cr WHERE cr.task_id=ht.task_id ORDER BY cr.request_id DESC LIMIT 1) AS collection_status
  FROM claims c JOIN handover_tasks ht ON ht.claim_id=c.claim_id JOIN found_reports fr ON fr.found_report_id=c.found_report_id
  JOIN items i ON i.item_id=fr.item_id JOIN students s ON s.user_id=c.claimant_user_id
  WHERE c.admin_approval_status IN ('APPROVED','NOT_REQUIRED') AND ht.status IN ('AWAITING_COLLECTION','READY_FOR_COLLECTION','IN_COLLECTION')
  ORDER BY FIELD(ht.status,'IN_COLLECTION','READY_FOR_COLLECTION','AWAITING_COLLECTION'),c.reviewed_at LIMIT 10");
$queue->execute(); $queue=$queue->fetchAll();
$recentStudents = $pdo->query(
  "SELECT s.student_id,s.student_number,s.first_name,s.last_name,s.program,s.year_level,u.created_at
     FROM students s JOIN users u ON u.user_id=s.user_id
    WHERE u.status='ACTIVE'
    ORDER BY u.created_at DESC,s.student_id DESC LIMIT 8"
)->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<div class="grid grid-3 mb">
  <a class="stat accent" href="<?= APP_URL ?>/staff/release.php"><span class="stat-action-dot"<?= $stats['awaiting'] > 0 ? '' : ' hidden' ?>></span><div class="n"><?= $stats['awaiting'] ?></div><div class="l">Approved handovers to receive</div></a>
  <a class="stat ok" href="<?= APP_URL ?>/staff/release.php"><span class="stat-action-dot"<?= $stats['ready'] > 0 ? '' : ' hidden' ?>></span><div class="n"><?= $stats['ready'] ?></div><div class="l">Ready for student collection</div></a>
  <a class="stat accent" href="<?= APP_URL ?>/staff/walk-ins.php"><span class="stat-action-dot"<?= $stats['walkins'] > 0 ? '' : ' hidden' ?>></span><div class="n"><?= $stats['walkins'] ?></div><div class="l">Walk-in arrival and verification</div></a>
  <a class="stat warn" href="<?= APP_URL ?>/staff/release.php?view=holds"><span class="stat-action-dot"<?= $stats['holds'] > 0 ? '' : ' hidden' ?>></span><div class="n"><?= $stats['holds'] ?></div><div class="l">Security holds</div></a>
  <a class="stat warn" href="<?= APP_URL ?>/staff/release.php?view=verification"><span class="stat-action-dot"<?= $stats['checks'] > 0 ? '' : ' hidden' ?>></span><div class="n"><?= $stats['checks'] ?></div><div class="l">Verification in progress</div></a>
  <a class="stat" href="<?= APP_URL ?>/staff/handover-history.php"><div class="n"><?= $stats['released'] ?></div><div class="l">Completed in 30 days</div></a>
  <a class="stat accent" href="<?= e(portal_context_url(APP_URL . '/staff/messages.php','security')) ?>"><span class="stat-action-dot"<?= $unreadMessages > 0 ? '' : ' hidden' ?>></span><div class="n"><?= $unreadMessages ?></div><div class="l">Unread messages</div></a>
</div>
<section class="card">
  <div class="card-head"><h2>Recently registered students</h2><a href="<?= e(portal_context_url(APP_URL.'/staff/messages.php','security')) ?>">Open student messages</a></div>
  <?php if (!$recentStudents): ?>
    <p class="muted">No enrolled student accounts are available.</p>
  <?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>Student</th><th>Student ID</th><th>Course / year</th><th>Registered</th></tr></thead>
      <tbody><?php foreach ($recentStudents as $student): ?>
        <tr><td><?= e($student['first_name'].' '.$student['last_name']) ?></td><td><?= e($student['student_number']) ?></td><td><?= e($student['program'] ?: 'Not recorded') ?><?= $student['year_level'] ? ' · Year '.(int)$student['year_level'] : '' ?></td><td class="nowrap"><?= human_date($student['created_at']) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  <?php endif; ?>
</section>
<section class="card">
  <div class="card-head"><h2>Staff-approved handovers</h2><a href="<?= APP_URL ?>/staff/release.php">Open handover desk</a></div>
  <p class="muted">Receive the handover, prepare and mark the item ready, then record student arrival, verify campus identity and the physical item, and record the actual return. No appointment is required.</p>
  <?php if (!$queue): ?><div class="empty"><h3>No active handovers</h3><p class="muted">Claims approved by Staff A will appear here for Security processing.</p></div>
  <?php else: ?><div class="table-wrap"><table><thead><tr><th>Item</th><th>Claimant</th><th>Handover</th><th>Walk-in status</th><th>Action</th></tr></thead><tbody>
    <?php foreach ($queue as $task): ?><tr>
      <td><?= e($task['item_name']) ?><br><span class="tiny muted"><?= e($task['reference_code']) ?></span></td>
      <td><?= e($task['first_name'].' '.$task['last_name']) ?><br><span class="tiny muted"><?= e($task['student_number']) ?></span></td>
      <td><?= status_badge($task['handover_status']) ?></td><td><?= $task['collection_status']?status_badge($task['collection_status']):'Not arrived' ?></td>
      <td><a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/staff/claim-details.php?claim_id=<?= (int)$task['claim_id'] ?>">Open verification</a></td>
    </tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</section>
<section class="card">
  <div class="card-head"><h2>Administrative Oversight</h2></div>
  <p class="muted">Report an exceptional transfer discrepancy, custody conflict, or unresolved operational concern. Requests are reviewed separately and do not replace Security's normal responsibilities.</p>
  <a class="btn btn-outline" href="<?= e(portal_context_url(APP_URL . '/administrative-oversight-request.php','security')) ?>">Submit Security Report</a>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
