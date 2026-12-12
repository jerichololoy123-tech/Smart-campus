<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['security'];
require_once __DIR__ . '/../middleware/role.php';
if (!user_has_permission('identity.verify')) {
    http_response_code(403);
    require __DIR__ . '/../includes/denied.php';
    exit;
}
$U = current_user();
$PAGE_TITLE = 'Student ID Verification';

$q = trim((string)($_GET['q'] ?? ''));
$filter = strtolower(trim((string)($_GET['filter'] ?? 'all')));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;
$allowedFilters = ['all', 'pending', 'verified', 'inactive', 'incomplete'];
if (!in_array($filter, $allowedFilters, true)) $filter = 'all';

$where = ["r.role_name='student'"];
$params = [];
if ($q !== '') {
    $where[] = '(LOWER(s.student_number) LIKE ? OR LOWER(s.first_name) LIKE ? OR LOWER(s.last_name) LIKE ? OR LOWER(CONCAT(s.first_name, " ", s.last_name)) LIKE ? OR LOWER(u.email) LIKE ?)';
    $search = '%' . mb_strtolower($q) . '%';
    array_push($params, $search, $search, $search, $search, $search);
}
if ($filter === 'verified') $where[] = "siv.verification_status='VERIFIED'";
if ($filter === 'pending') $where[] = "(siv.verification_status IS NULL OR siv.verification_status IN ('PENDING','REQUIRES_REVIEW'))";
if ($filter === 'inactive') $where[] = "(u.status!='ACTIVE' OR s.status!='ENROLLED')";
if ($filter === 'incomplete') $where[] = "(s.student_number IS NULL OR s.student_number='' OR (SELECT COUNT(*) FROM students sd WHERE sd.student_number=s.student_number)>1)";

$whereSql = implode(' AND ', $where);
$total = 0;
$pages = 1;
$students = [];
$registered = 0;
$verified = 0;
$pending = 0;
$completedToday = 0;
$loadError = false;
try {
    $countStmt = $pdo->prepare(
        "SELECT COUNT(*)
           FROM students s
           JOIN users u ON u.user_id=s.user_id
           JOIN roles r ON r.role_id=u.role_id
           LEFT JOIN student_id_verifications siv ON siv.student_id=s.student_id
          WHERE $whereSql"
    );
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $pages);
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare(
        "SELECT s.student_id,s.student_number,s.first_name,s.last_name,s.program,s.year_level,
                s.created_at AS registered_at,s.status AS student_status,
                u.status AS account_status,u.email,u.email_verified_at,u.created_at AS account_created_at,
                s.registration_approval_status,
                siv.verification_status,siv.verification_method,siv.verified_at,
                verifier.username AS verified_by_username,
                (SELECT COUNT(*) FROM students sd WHERE sd.student_number=s.student_number) AS number_count
           FROM students s
           JOIN users u ON u.user_id=s.user_id
           JOIN roles r ON r.role_id=u.role_id
           LEFT JOIN student_id_verifications siv ON siv.student_id=s.student_id
           LEFT JOIN users verifier ON verifier.user_id=siv.verified_by_security_id
          WHERE $whereSql
          ORDER BY s.last_name,s.first_name,s.student_number
          LIMIT $perPage OFFSET $offset"
    );
    $stmt->execute($params);
    $students = $stmt->fetchAll();

    $stats = $pdo->query(
        "SELECT COUNT(*) AS registered,
                SUM(siv.verification_status='VERIFIED') AS verified,
                SUM(siv.verification_status IS NULL OR siv.verification_status<>'VERIFIED') AS pending,
                SUM(siv.verification_status='VERIFIED' AND DATE(siv.verified_at)=CURDATE()) AS completed_today
           FROM students s
           JOIN users u ON u.user_id=s.user_id
           JOIN roles r ON r.role_id=u.role_id AND r.role_name='student'
           LEFT JOIN student_id_verifications siv ON siv.student_id=s.student_id
    "
    )->fetch();
    $registered = (int)$stats['registered'];
    $verified = (int)$stats['verified'];
    $pending = (int)$stats['pending'];
    $completedToday = (int)$stats['completed_today'];
} catch (Throwable $exception) {
    error_log('Student ID verification page could not load student records: ' . $exception->getMessage());
    $loadError = true;
}

require __DIR__ . '/../includes/header.php';
?>
<div class="grid grid-4 mb student-id-summary">
  <div class="stat accent"><div class="n" id="registered-count"><?= $registered ?></div><div class="l">Total Registered Students</div></div>
  <div class="stat warn"><div class="n" id="pending-count"><?= $pending ?></div><div class="l">Pending ID Verification</div></div>
  <div class="stat ok"><div class="n" id="verified-count"><?= $verified ?></div><div class="l">Verified Students</div></div>
  <div class="stat"><div class="n" id="completed-today-count"><?= $completedToday ?></div><div class="l">Verification Completed Today</div></div>
</div>

<section class="card student-id-verification-page">
  <div class="card-head"><h2>Student search</h2></div>
  <form id="student-id-search-form" class="filters student-id-search" method="get">
    <div class="field"><label for="student-id-query">Student ID, name, or email</label>
      <input id="student-id-query" type="search" name="q" value="<?= e($q) ?>" placeholder="Student ID, full name, or email"></div>
    <div class="field"><label for="student-id-filter">Status</label>
      <select id="student-id-filter" name="filter">
        <option value="all"<?= $filter === 'all' ? ' selected' : '' ?>>All Students</option>
        <option value="pending"<?= $filter === 'pending' ? ' selected' : '' ?>>Pending</option>
        <option value="verified"<?= $filter === 'verified' ? ' selected' : '' ?>>Verified</option>
        <option value="inactive"<?= $filter === 'inactive' ? ' selected' : '' ?>>Inactive</option>
        <option value="incomplete"<?= $filter === 'incomplete' ? ' selected' : '' ?>>Record Incomplete</option>
      </select></div>
    <button class="btn btn-primary" type="submit">Search</button>
    <?php if ($q !== ''): ?><a class="btn btn-outline" href="?<?= e(http_build_query(['filter' => $filter])) ?>">Clear search</a><?php endif; ?>
  </form>

  <?php if ($loadError): ?>
    <div class="alert alert-bad" role="alert">
      Unable to load students. Please try again.
      <a href="?<?= e(http_build_query(['q' => $q, 'filter' => $filter, 'page' => $page])) ?>">Retry</a>
    </div>
  <?php elseif (!$students && $registered === 0): ?>
    <div class="empty"><h3>No students have been registered yet</h3><p class="muted">Registered student accounts will appear here.</p></div>
  <?php elseif (!$students): ?>
    <div class="empty"><h3>No students match your search</h3><p class="muted">Try another Student ID, name, or email address.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table class="student-id-table">
      <thead><tr><th>Student</th><th>Student ID</th><th>Email</th><th>Program</th><th>Registration</th><th>ID Verification</th><th>Action</th></tr></thead>
      <tbody>
      <?php foreach ($students as $student):
        $duplicate = (int)$student['number_count'] !== 1;
        $numberMissing = trim((string)$student['student_number']) === '';
        $inactive = $student['account_status'] !== 'ACTIVE' || $student['student_status'] !== 'ENROLLED';
        $emailVerified = !empty($student['email_verified_at']);
        $adminApproved = ($student['registration_approval_status'] ?? 'PENDING') === 'APPROVED';
        $verifiedStatus = ($student['verification_status'] ?? '') === 'VERIFIED';
        $reviewStatus = ($student['verification_status'] ?? '') === 'REQUIRES_REVIEW';
      ?>
        <tr data-student-row="<?= (int)$student['student_id'] ?>">
          <td><strong><?= e($student['first_name'] . ' ' . $student['last_name']) ?></strong></td>
          <td data-student-id-status>
            <span class="student-number"><?= e($student['student_number'] ?: 'Not recorded') ?></span>
            <?php if ($verifiedStatus): ?>
              <span class="verified-badge">✓ Student ID Verified</span>
            <?php elseif ($numberMissing || $duplicate): ?>
              <span class="review-badge">! Verification Requires Review</span>
            <?php elseif (!$adminApproved): ?>
              <span class="review-badge">○ Admin Approval Required</span>
            <?php elseif (!$emailVerified): ?>
              <span class="review-badge">○ Email Verification Required</span>
            <?php elseif ($inactive): ?>
              <span class="review-badge">○ Verification Pending</span>
            <?php else: ?>
              <p class="tiny muted" role="status">Students successfully loaded · Showing <?= count($students) ?> of <?= $total ?> matching students.</p>
              <span class="pending-badge">○ Verification Pending</span>
            <?php endif; ?>
          </td>
          <td><?= e($student['email']) ?></td>
          <td><?= e($student['program'] ?: 'Not provided') ?><?= $student['year_level'] ? ' · Year ' . (int)$student['year_level'] : '' ?></td>
          <td>
            <?= status_badge($student['account_status']) ?>
            <span class="tiny muted student-registration-label">Registered <?= human_date($student['account_created_at']) ?></span>
            <span class="tiny muted student-registration-label">Admin: <?= e(str_replace('_', ' ', ucfirst(strtolower((string)$student['registration_approval_status'])))) ?></span>
          </td>
          <td data-verification-status>
            <?php if ($verifiedStatus): ?>
              <span class="verified-badge">✓ Verified</span>
              <span class="tiny muted"><?= human_date($student['verified_at']) ?><br>By <?= e($student['verified_by_username'] ?: 'Campus Security') ?></span>
            <?php elseif ($reviewStatus || $numberMissing || $duplicate): ?>
              <span class="review-badge">! Requires Review</span>
            <?php else: ?>
              <span class="pending-badge">○ Pending</span>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($verifiedStatus): ?>
              <button class="btn btn-outline btn-sm" type="button" disabled>Verified</button>
            <?php elseif ($inactive || $numberMissing || $duplicate || !$emailVerified || !$adminApproved): ?>
              <button class="btn btn-outline btn-sm" type="button" disabled><?= !$emailVerified ? 'Email not verified' : (!$adminApproved ? 'Awaiting Admin approval' : 'Not eligible') ?></button>
            <?php else: ?>
              <div class="student-id-actions">
                <button class="btn btn-primary btn-sm student-id-verify" type="button"
                  data-student-id="<?= (int)$student['student_id'] ?>" data-result="VERIFIED">Verify Student ID</button>
                <button class="btn btn-outline btn-sm student-id-reject" type="button"
                  data-student-id="<?= (int)$student['student_id'] ?>" data-result="REJECTED">Reject</button>
              </div>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>

  <?php if ($pages > 1): ?>
    <nav class="pagination" aria-label="Student pages">
      <?php for ($p = 1; $p <= $pages; $p++): ?>
        <a class="<?= $p === $page ? 'active' : '' ?>" href="?<?= e(http_build_query(['q'=>$q,'filter'=>$filter,'page'=>$p])) ?>"><?= $p ?></a>
      <?php endfor; ?>
    </nav>
  <?php endif; ?>
</section>

<script>
document.getElementById('student-id-filter').addEventListener('change', function() {
  document.getElementById('student-id-search-form').submit();
});

function updateStudentIdStats(stats) {
  if (!stats) return;
  const values = {
    'registered-count': stats.registered,
    'pending-count': stats.pending,
    'verified-count': stats.verified,
    'completed-today-count': stats.completed_today
  };
  Object.keys(values).forEach(function(id) {
    const element = document.getElementById(id);
    if (element && Number.isFinite(Number(values[id]))) element.textContent = String(Number(values[id]));
  });
}

document.querySelectorAll('.student-id-verify').forEach(function(button) {
  button.addEventListener('click', async function() {
    if (button.disabled) return;
    button.disabled = true;
    button.classList.add('is-loading');
    button.textContent = 'Verifying Student ID...';
    try {
      const response = await fetch(<?= json_encode(APP_URL) ?> + '/api/students/id-verification.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {'Content-Type':'application/json','Accept':'application/json'},
        body: JSON.stringify({student_id:Number(button.dataset.studentId),csrf_token:window.CSRF})
      });
      let data;
      try {
        data = await response.json();
      } catch {
        throw new Error('Unable to load students. Please try again.');
      }
      if (!response.ok || !data.ok) throw new Error(data.error || 'Verification could not be completed.');
      const row = button.closest('[data-student-row]');
      const status = row.querySelector('[data-verification-status]');
      const idStatus = row.querySelector('[data-student-id-status]');
      idStatus.querySelectorAll('.pending-badge,.review-badge').forEach(function(badge) { badge.remove(); });
      const idVerifiedBadge = document.createElement('span');
      idVerifiedBadge.className = 'verified-badge';
      idVerifiedBadge.textContent = '✓ Student ID Verified';
      idStatus.appendChild(idVerifiedBadge);
      status.textContent = '';
      const verifiedBadge = document.createElement('span');
      verifiedBadge.className = 'verified-badge';
      verifiedBadge.textContent = '✓ Verified';
      const verifiedDetails = document.createElement('span');
      verifiedDetails.className = 'tiny muted';
      verifiedDetails.textContent = data.verification.verified_at + ' · By ' + data.verification.verified_by;
      status.append(verifiedBadge, verifiedDetails);
      button.textContent = 'Verified';
      button.className = 'btn btn-outline btn-sm';
      const rejectButton = row.querySelector('.student-id-reject');
      if (rejectButton) {
        rejectButton.disabled = true;
        rejectButton.hidden = true;
      }
      updateStudentIdStats(data.stats);
      if (window.toast) window.toast(data.message, 'ok');
    } catch (error) {
      button.disabled = false;
      button.classList.remove('is-loading');
      button.textContent = 'Verify Student ID';
      if (window.toast) window.toast(error.message, 'bad');
      else alert(error.message);
    }
  });
});

document.querySelectorAll('.student-id-reject').forEach(function(button) {
  button.addEventListener('click', async function() {
    if (button.disabled) return;
    const reason = window.prompt('Enter a rejection reason for the Student:', '');
    if (reason === null) return;
    if (reason.trim().length < 5 || reason.trim().length > 255) {
      if (window.toast) window.toast('Provide a rejection reason between 5 and 255 characters.', 'bad');
      else alert('Provide a rejection reason between 5 and 255 characters.');
      return;
    }
    button.disabled = true;
    button.textContent = 'Rejecting...';
    try {
      const response = await fetch(<?= json_encode(APP_URL) ?> + '/api/students/id-verification.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {'Content-Type':'application/json','Accept':'application/json'},
        body: JSON.stringify({
          student_id: Number(button.dataset.studentId),
          result: 'REJECTED',
          reason: reason.trim(),
          csrf_token: window.CSRF
        })
      });
      let data;
      try {
        data = await response.json();
      } catch {
        throw new Error('The server returned an invalid response. Please try again.');
      }
      if (!response.ok || !data.ok) throw new Error(data.error || 'Rejection could not be completed.');
      const row = button.closest('[data-student-row]');
      const status = row.querySelector('[data-verification-status]');
      const idStatus = row.querySelector('[data-student-id-status]');
      idStatus.querySelectorAll('.pending-badge,.review-badge').forEach(function(badge) { badge.remove(); });
      const idReviewBadge = document.createElement('span');
      idReviewBadge.className = 'review-badge';
      idReviewBadge.textContent = '! Verification Requires Review';
      idStatus.appendChild(idReviewBadge);
      status.innerHTML = '<span class="review-badge">! Verification Rejected</span><span class="tiny muted">Campus Security review required</span>';
      button.textContent = 'Rejected';
      button.className = 'btn btn-outline btn-sm';
      const verifyButton = row.querySelector('.student-id-verify');
      if (verifyButton) {
        verifyButton.disabled = true;
        verifyButton.textContent = 'Verify Student ID';
      }
      if (window.toast) window.toast(data.message, 'ok');
    } catch (error) {
      button.disabled = false;
      button.textContent = 'Reject';
      if (window.toast) window.toast(error.message, 'bad');
      else alert(error.message);
    }
  });
});
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
