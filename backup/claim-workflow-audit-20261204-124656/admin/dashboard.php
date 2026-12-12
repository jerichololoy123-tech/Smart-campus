<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'System Administration Dashboard';
$U = current_user();

$one = fn(string $sql) => (int)$pdo->query($sql)->fetchColumn();
$stats = [
  'Students' => [$one("SELECT COUNT(*) FROM students s JOIN users u ON u.user_id=s.user_id JOIN roles r ON r.role_id=u.role_id WHERE r.role_name='student'"), APP_URL . '/admin/users.php?role=student'],
  'New students (7 days)' => [$one("SELECT COUNT(*) FROM users u JOIN roles r ON r.role_id=u.role_id WHERE r.role_name='student' AND u.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"), APP_URL . '/admin/users.php?role=student'],
  'Unread support messages' => [messaging_unread_count($U), APP_URL . '/admin/messages.php'],
  'Campus Security accounts' => [$one("SELECT COUNT(*) FROM users u JOIN roles r ON r.role_id=u.role_id WHERE r.role_name='security' AND u.status='ACTIVE'"), APP_URL . '/admin/users.php?role=security'],
  'Disabled accounts' => [$one("SELECT COUNT(*) FROM users WHERE status='DISABLED'"), APP_URL . '/admin/users.php?status=DISABLED'],
  'Items on record' => [$one("SELECT COUNT(*) FROM items WHERE kind IN ('LOST','FOUND') AND status NOT IN ('ARCHIVED','CLOSED','CANCELLED','UNCLAIMED')"), APP_URL . '/admin/reports.php'],
  'Open Staff claims' => [$one("SELECT COUNT(*) FROM claims WHERE status IN ('PENDING','UNDER_REVIEW','MORE_INFO')"), APP_URL . '/admin/claims-monitor.php?status=OPEN'],
  'Express claims awaiting review' => [$one("SELECT COUNT(*) FROM claims WHERE collection_priority='EXPRESS' AND status IN ('PENDING','UNDER_REVIEW','MORE_INFO')"), APP_URL . '/admin/claims-monitor.php?status=OPEN&priority=EXPRESS'],
  'Staff approved' => [$one("SELECT COUNT(*) FROM claims WHERE status IN ('APPROVED','READY_FOR_RELEASE','COMPLETED','RELEASED')"), APP_URL . '/admin/claims-monitor.php?status=APPROVED'],
  'Awaiting Security processing' => [$one("SELECT COUNT(*) FROM handover_tasks WHERE status='AWAITING_COLLECTION'"), APP_URL . '/admin/claims-monitor.php?status=AWAITING_HANDOVER'],
  'Ready for collection' => [$one("SELECT COUNT(*) FROM handover_tasks WHERE status='READY_FOR_COLLECTION'"), APP_URL . '/admin/claims-monitor.php?status=READY_COLLECTION'],
  'Walk-in arrivals' => [$one("SELECT COUNT(*) FROM collection_requests WHERE status IN ('ARRIVED','UNDER_VERIFICATION')"), APP_URL . '/admin/claims-monitor.php?status=VERIFYING'],
  'Verification in progress' => [$one("SELECT COUNT(*) FROM handover_tasks WHERE status='IN_COLLECTION'"), APP_URL . '/admin/claims-monitor.php?status=VERIFYING'],
  'Completed physical returns' => [$one("SELECT COUNT(*) FROM release_transactions"), APP_URL . '/admin/claims-monitor.php?status=COMPLETED'],
  'Rejected or cancelled' => [$one("SELECT COUNT(*) FROM claims WHERE status IN ('REJECTED','WITHDRAWN','CANCELLED')"), APP_URL . '/admin/claims-monitor.php?status=REJECTED'],
];
$failedLogins = $pdo->query(
  "SELECT identifier, COUNT(*) AS n, MAX(attempted_at) AS last_try
     FROM login_attempts WHERE success=0 AND attempted_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
    GROUP BY identifier HAVING n >= 3 ORDER BY n DESC LIMIT 10")->fetchAll();
$recentAudit = $pdo->query(
  "SELECT a.action, a.entity_type, a.entity_id, a.created_at, u.username
     FROM audit_logs a LEFT JOIN users u ON u.user_id=a.actor_user_id
    ORDER BY a.log_id DESC LIMIT 12")->fetchAll();
$recentStudents = $pdo->query(
  "SELECT s.student_id,s.student_number,s.first_name,s.last_name,s.program,s.year_level,u.created_at,u.status,
          siv.verification_status
    FROM students s JOIN users u ON u.user_id=s.user_id
    LEFT JOIN student_id_verifications siv ON siv.student_id=s.student_id
    ORDER BY u.created_at DESC,s.student_id DESC LIMIT 10"
)->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="grid grid-3 mb">
  <?php foreach ($stats as $label => [$n,$url]): ?>
    <a class="stat" style="text-decoration:none;color:inherit" href="<?= e($url) ?>"><div class="n"><?= $n ?></div><div class="l"><?= e($label) ?></div></a>
  <?php endforeach; ?>
</div>

<div class="grid grid-2">
  <section class="card">
    <div class="card-head"><h2>Repeated failed logins (24h)</h2><a href="<?= APP_URL ?>/admin/audit-logs.php">Audit logs</a></div>
    <?php if (!$failedLogins): ?>
      <p class="muted">Nothing unusual in the last day.</p>
    <?php else: ?>
      <div class="table-wrap"><table>
        <thead><tr><th>Identifier tried</th><th>Attempts</th><th>Last try</th></tr></thead>
        <tbody><?php foreach ($failedLogins as $f): ?>
          <tr><td><?= e($f['identifier']) ?></td><td><?= (int)$f['n'] ?></td><td class="nowrap"><?= human_date($f['last_try']) ?></td></tr>
        <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="card-head"><h2>Latest recorded actions</h2></div>
    <div class="table-wrap"><table>
      <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Record</th></tr></thead>
      <tbody><?php foreach ($recentAudit as $r): ?>
        <tr><td class="nowrap"><?= human_date($r['created_at']) ?></td><td><?= e($r['username'] ?: 'system') ?></td>
            <td><?= e(ucwords(strtolower(str_replace('_',' ',$r['action'])))) ?></td>
            <td><?= e($r['entity_type'] ?: '—') ?><?= $r['entity_id'] ? ' #' . (int)$r['entity_id'] : '' ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
  </section>
</div>
<section class="card">
  <div class="card-head"><h2>Recently registered students</h2><a href="<?= APP_URL ?>/admin/users.php?role=student">View students</a></div>
  <?php if (!$recentStudents): ?>
    <p class="muted">No student accounts are registered.</p>
  <?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>Student</th><th>Student ID</th><th>Course / year</th><th>Registered</th><th>Student ID status</th></tr></thead>
      <tbody><?php foreach ($recentStudents as $student): ?>
        <tr>
          <td><?= e($student['first_name'].' '.$student['last_name']) ?></td>
          <td><?= e($student['student_number']) ?></td>
          <td><?= e($student['program'] ?: 'Not recorded') ?><?= $student['year_level'] ? ' · Year '.(int)$student['year_level'] : '' ?></td>
          <td class="nowrap"><?= human_date($student['created_at']) ?></td>
          <td><?= status_badge($student['verification_status'] ?: 'PENDING') ?></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
  <?php endif; ?>
</section>

<div class="card">
  <h2>Desk operations</h2>
  <p class="muted">Monitor shared claim and return records here. Ownership decisions remain with Staff, while Campus Security assists with arrival and verification before Staff records the actual handover.</p>
  <div class="btn-row">
    <a class="btn btn-outline" href="<?= APP_URL ?>/admin/claims-monitor.php">Claims monitoring</a>
    <a class="btn btn-outline" href="<?= APP_URL ?>/admin/reports.php">Report management</a>
    <a class="btn btn-outline" href="<?= APP_URL ?>/admin/analytics.php">Reports and analytics</a>
  </div>
</div>
<?php require __DIR__ . '/../includes/analytics-panel.php'; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
