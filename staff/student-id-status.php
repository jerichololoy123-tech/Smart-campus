<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Student ID status';

$q = trim((string)($_GET['q'] ?? ''));
$filter = strtolower(trim((string)($_GET['filter'] ?? 'all')));
$allowedFilters = ['all', 'pending', 'verified', 'rejected', 'review'];
if (!in_array($filter, $allowedFilters, true)) $filter = 'all';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;

$where = ["r.role_name='student'"];
$params = [];
if ($q !== '') {
    $where[] = "(LOWER(s.student_number) LIKE ? OR LOWER(s.first_name) LIKE ? OR LOWER(s.last_name) LIKE ? OR LOWER(CONCAT(s.first_name,' ',s.last_name)) LIKE ?)";
    $search = '%' . mb_strtolower($q) . '%';
    array_push($params, $search, $search, $search, $search);
}
if ($filter === 'pending') $where[] = "(siv.verification_status IS NULL OR siv.verification_status='PENDING')";
if ($filter === 'verified') $where[] = "siv.verification_status='VERIFIED'";
if ($filter === 'rejected') $where[] = "siv.verification_status='REJECTED'";
if ($filter === 'review') $where[] = "siv.verification_status='REQUIRES_REVIEW'";
$whereSql = implode(' AND ', $where);

$loadError = false;
$students = [];
$total = 0;
$pages = 1;
try {
    $count = $pdo->prepare(
        "SELECT COUNT(*)
           FROM students s
           JOIN users u ON u.user_id=s.user_id
           JOIN roles r ON r.role_id=u.role_id
           LEFT JOIN student_id_verifications siv ON siv.student_id=s.student_id
          WHERE $whereSql"
    );
    $count->execute($params);
    $total = (int)$count->fetchColumn();
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $pages);
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare(
        "SELECT s.student_id,s.user_id,s.student_number,s.first_name,s.last_name,s.program,s.year_level,
                    u.created_at AS registered_at,
                    siv.verification_status,siv.verification_method,siv.verified_at,siv.rejected_at,
                    siv.rejection_reason
           FROM students s
           JOIN users u ON u.user_id=s.user_id
           JOIN roles r ON r.role_id=u.role_id
           LEFT JOIN student_id_verifications siv ON siv.student_id=s.student_id
          WHERE $whereSql
          ORDER BY s.last_name,s.first_name,s.student_number
          LIMIT $perPage OFFSET $offset"
    );
    $stmt->execute($params);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $exception) {
    error_log('Staff student ID status page could not load student records: ' . $exception->getMessage());
    $loadError = true;
}

require __DIR__ . '/../includes/header.php';
?>
<section class="card">
  <div class="card-head"><h2>Student ID verification status</h2></div>
  <p class="tiny muted">Read-only view. Only Campus Security can verify or reject Student IDs.</p>
  <form class="filters" method="get">
    <div class="field"><label for="student-search">Student name or ID</label>
      <input id="student-search" name="q" type="search" value="<?= e($q) ?>" placeholder="Search name or Student ID"></div>
    <div class="field"><label for="status-filter">Verification status</label>
      <select id="status-filter" name="filter">
        <option value="all"<?= $filter === 'all' ? ' selected' : '' ?>>All</option>
        <option value="pending"<?= $filter === 'pending' ? ' selected' : '' ?>>Pending</option>
        <option value="verified"<?= $filter === 'verified' ? ' selected' : '' ?>>Verified</option>
        <option value="rejected"<?= $filter === 'rejected' ? ' selected' : '' ?>>Rejected</option>
        <option value="review"<?= $filter === 'review' ? ' selected' : '' ?>>Requires review</option>
      </select></div>
    <button class="btn btn-primary" type="submit">Search</button>
  </form>

  <?php if ($loadError): ?>
    <div class="alert alert-bad" role="alert">Unable to load Student ID statuses. Please try again.</div>
  <?php elseif (!$students): ?>
    <div class="empty"><h3>No matching student records</h3><p class="muted">Try another search or status filter.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table class="student-id-table">
      <thead><tr><th>Student</th><th>Student ID</th><th>Program</th><th>Registered</th><th>ID Status</th><th>COR Status</th><th>Method / date</th></tr></thead>
      <tbody>
      <?php foreach ($students as $student):
        $status = $student['verification_status'] ?: 'PENDING';
        $corStatus = $pdo->prepare(
          "SELECT status FROM identification_documents
            WHERE owner_user_id=? AND document_type='COR' AND is_current=1 LIMIT 1"
        );
        $corStatus->execute([(int)$student['user_id']]);
        $corStatusValue = (string)($corStatus->fetchColumn() ?: 'NOT_UPLOADED');
        [$label, $tone] = match ($status) {
          'VERIFIED' => ['Verified', 'ok'],
          'REJECTED' => ['Rejected', 'bad'],
          'REQUIRES_REVIEW' => ['Requires review', 'warn'],
          default => ['Pending', 'warn'],
        };
      ?>
        <tr>
          <td><?= e(trim($student['first_name'] . ' ' . $student['last_name'])) ?></td>
          <td><?= e($student['student_number']) ?></td>
          <td><?= e($student['program'] ?: 'Not recorded') ?><?= $student['year_level'] ? ' · Year ' . (int)$student['year_level'] : '' ?></td>
          <td class="nowrap"><?= e(human_date($student['registered_at'])) ?></td>
          <td><span class="badge badge-<?= e($tone) ?>"><?= e($label) ?></span></td>
          <td><span class="badge"><?= e(str_replace('_',' ', $corStatusValue)) ?></span></td>
          <td>
            <?php if ($status === 'VERIFIED'): ?>
              <?= e(str_replace('_', ' ', ucfirst(strtolower((string)($student['verification_method'] ?: 'Security verification'))))) ?><?= $student['verified_at'] ? ' · ' . human_date($student['verified_at']) : '' ?>
            <?php elseif ($status === 'REJECTED'): ?>
              Campus Security review<?= $student['rejected_at'] ? ' · ' . human_date($student['rejected_at']) : '' ?>
              <?php if (!empty($student['rejection_reason'])): ?>
                <br><span class="tiny muted">Reason: <?= e($student['rejection_reason']) ?></span>
              <?php endif; ?>
            <?php else: ?>
              —
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="tiny muted">Showing <?= count($students) ?> of <?= $total ?> matching students.</p>
  <?php endif; ?>

  <?php if ($pages > 1): ?>
    <nav class="pagination" aria-label="Student pages">
      <?php for ($p = 1; $p <= $pages; $p++): ?>
        <a class="<?= $p === $page ? 'active' : '' ?>" href="?<?= e(http_build_query(['q'=>$q,'filter'=>$filter,'page'=>$p])) ?>"><?= $p ?></a>
      <?php endfor; ?>
    </nav>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
