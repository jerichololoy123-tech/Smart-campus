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
$U = current_user();
$PAGE_TITLE = 'Lost & Found Office Dashboard';
$openClaims = (int)$pdo->query(
    "SELECT COUNT(*) FROM claims WHERE status IN ('PENDING','UNDER_REVIEW','MORE_INFO')"
)->fetchColumn();
$openLostReports = (int)$pdo->query(
    "SELECT COUNT(*) FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id
      WHERE lr.status IN ('OPEN','MATCHED')
        AND i.kind='LOST'
        AND i.status NOT IN ('RETURNED','RELEASED','ARCHIVED','UNCLAIMED','CLOSED','CANCELLED')"
)->fetchColumn();
$foundAwaitingReceipt = (int)$pdo->query(
    "SELECT COUNT(DISTINCT fr.found_report_id)
       FROM found_reports fr
       JOIN items i ON i.item_id=fr.item_id
      WHERE fr.status IN ('OPEN','MATCHED')
        AND i.kind='FOUND'
        AND i.status NOT IN ('RETURNED','RELEASED','ARCHIVED','UNCLAIMED','CLOSED','CANCELLED','REJECTED')
        AND fr.review_status NOT IN ('REJECTED','UNCLAIMED')
        AND NOT EXISTS (
          SELECT 1 FROM custody_records cu
           WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
        )"
)->fetchColumn();
$heldInventory = (int)$pdo->query(
    "SELECT COUNT(DISTINCT cu.item_id)
       FROM custody_records cu
       JOIN users receiver ON receiver.user_id=cu.received_by
       JOIN roles r ON r.role_id=receiver.role_id
      WHERE cu.status='IN_CUSTODY'
        AND r.role_name='staff'"
)->fetchColumn();
$unreadMessages = messaging_unread_count($U);
$recentStudents = $pdo->query(
    "SELECT s.student_id,s.student_number,s.first_name,s.last_name,s.program,s.year_level,
            s.status AS student_status,u.status AS account_status,u.created_at,
            siv.verification_status
       FROM students s JOIN users u ON u.user_id=s.user_id
      LEFT JOIN student_id_verifications siv ON siv.student_id=s.student_id
      ORDER BY u.created_at DESC,s.student_id DESC LIMIT 8"
)->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<div class="grid grid-4 mb">
  <a class="stat accent" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/office-a/lost-reports.php"><span class="stat-action-dot"<?= $openLostReports > 0 ? '' : ' hidden' ?>></span><div class="n"><?= $openLostReports ?></div><div class="l">Open lost reports</div></a>
  <a class="stat warn" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/office-a/found-items.php"><span class="stat-action-dot"<?= $foundAwaitingReceipt > 0 ? '' : ' hidden' ?>></span><div class="n"><?= $foundAwaitingReceipt ?></div><div class="l">Found reports awaiting receipt</div></a>
  <a class="stat" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/office-a/custody.php"><div class="n"><?= $heldInventory ?></div><div class="l">Items in custody</div></a>
  <a class="stat warn" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/office-a/claims.php"><div class="n"><?= $openClaims ?></div><div class="l">Claims needing review</div></a>
  <a class="stat accent" style="text-decoration:none;color:inherit" href="<?= e(portal_context_url(APP_URL . '/office-a/messages.php','staff')) ?>"><div class="n"><?= $unreadMessages ?></div><div class="l">Unread messages</div></a>
</div>
<section class="card">
  <h1>Lost &amp; Found Office</h1>
  <p class="muted">Review lost reports, receive and publish found items, confirm possible matches, and decide ownership claims. Campus Security verifies the claimant and records the physical handover.</p>
  <div class="btn-row">
    <a class="btn btn-outline" href="<?= APP_URL ?>/office-a/lost-reports.php">Lost reports</a>
    <a class="btn btn-outline" href="<?= APP_URL ?>/office-a/found-items.php">Found item intake</a>
    <a class="btn btn-outline" href="<?= APP_URL ?>/office-a/custody.php">Custody records</a>
    <a class="btn btn-outline" href="<?= APP_URL ?>/office-a/matches.php">Review matches</a>
    <a class="btn btn-outline" href="<?= APP_URL ?>/office-a/duplicate-reports.php">Duplicate found reports</a>
    <a class="btn btn-outline" href="<?= APP_URL ?>/office-a/claims.php">Review claims</a>
    <a class="btn btn-outline" href="<?= e(portal_context_url(APP_URL . '/administrative-oversight-request.php','staff')) ?>">Submit Administrative Oversight request</a>
    <a class="btn btn-primary" href="<?= e(portal_context_url(APP_URL . '/office-a/messages.php', 'staff')) ?>">Open inbox</a>
  </div>
</section>
<section class="card">
  <div class="card-head"><h2>Recently registered students</h2>
    <div class="btn-row">
      <a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(APP_URL.'/staff/student-id-status.php','staff')) ?>">View Student ID Status</a>
      <a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(APP_URL.'/office-a/messages.php','staff')) ?>">Open student messages</a>
    </div>
  </div>
  <?php if (!$recentStudents): ?>
    <p class="muted">No enrolled student accounts are available.</p>
  <?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>Student</th><th>Student ID</th><th>Course / year</th><th>Registered</th><th>Verification</th></tr></thead>
      <tbody><?php foreach ($recentStudents as $student):
        $verificationStatus = (string)($student['verification_status'] ?: 'PENDING');
        $verificationLabel = match ($verificationStatus) {
          'VERIFIED' => 'Verified',
          'REJECTED' => 'Rejected',
          'REQUIRES_REVIEW' => 'Requires review',
          default => 'Pending',
        };
      ?>
        <tr>
          <td><?= e(trim($student['first_name'].' '.$student['last_name'])) ?></td>
          <td><?= e($student['student_number']) ?></td>
          <td><?= e($student['program'] ?: 'Not recorded') ?><?= $student['year_level'] ? ' · Year '.(int)$student['year_level'] : '' ?></td>
          <td class="nowrap"><?= human_date($student['created_at']) ?></td>
          <td><span class="badge badge-<?= $verificationStatus === 'VERIFIED' ? 'ok' : ($verificationStatus === 'REJECTED' ? 'bad' : 'warn') ?>"><?= e($verificationLabel) ?></span></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/analytics-panel.php'; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
