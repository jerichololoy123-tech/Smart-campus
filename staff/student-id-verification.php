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
$PAGE_TITLE = 'Student Verification';
$canManageAccountAccess = user_has_permission('student.verification.manage');

$q = trim((string)($_GET['q'] ?? ''));
$filter = strtolower(trim((string)($_GET['filter'] ?? 'all')));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;
$allowedFilters = ['all', 'pending', 'verified', 'rejected', 'automatic', 'review', 'inactive', 'incomplete', 'mismatch'];
if (!in_array($filter, $allowedFilters, true)) $filter = 'all';

$where = ["r.role_name='student'"];
$params = [];
if ($q !== '') {
    $where[] = '(LOWER(s.student_number) LIKE ? OR LOWER(s.first_name) LIKE ? OR LOWER(s.last_name) LIKE ? OR LOWER(CONCAT(s.first_name, " ", s.last_name)) LIKE ? OR LOWER(u.email) LIKE ?)';
    $search = '%' . mb_strtolower($q) . '%';
    array_push($params, $search, $search, $search, $search, $search);
}
if ($filter === 'verified') $where[] = "siv.verification_status='VERIFIED' AND LOWER(siv.verification_method) NOT LIKE '%automatic%'";
if ($filter === 'pending') $where[] = "(siv.verification_status IS NULL OR siv.verification_status='PENDING')";
if ($filter === 'rejected') $where[] = "siv.verification_status='REJECTED'";
if ($filter === 'automatic') $where[] = "siv.verification_status='VERIFIED' AND LOWER(siv.verification_method) LIKE '%automatic%'";
if ($filter === 'review') $where[] = "siv.verification_status IN ('REQUIRES_REVIEW','NEEDS_MANUAL_REVIEW','MISMATCH')";
if ($filter === 'inactive') $where[] = "(u.status!='ACTIVE' OR s.status!='ENROLLED')";
if ($filter === 'incomplete') $where[] = "(s.student_number IS NULL OR s.student_number='' OR (SELECT COUNT(*) FROM students sd WHERE sd.student_number=s.student_number)>1)";
if ($filter === 'mismatch') {
    $where[] = "(EXISTS (
        SELECT 1 FROM official_student_records osr
         WHERE osr.student_number=s.student_number
           AND (LOWER(TRIM(osr.first_name))<>LOWER(TRIM(s.first_name))
             OR LOWER(TRIM(osr.last_name))<>LOWER(TRIM(s.last_name))
             OR osr.status NOT IN ('ACTIVE','INACTIVE'))
    ) OR EXISTS (
        SELECT 1 FROM official_student_records osr
         WHERE osr.student_number=s.student_number
           AND ((osr.program IS NOT NULL AND LOWER(TRIM(osr.program))<>LOWER(TRIM(COALESCE(s.program,''))))
             OR (osr.year_level IS NOT NULL AND osr.year_level<>s.year_level))
    ))";
}

$whereSql = implode(' AND ', $where);
$total = 0;
$pages = 1;
$students = [];
$registered = 0;
$verified = 0;
$pending = 0;
$rejected = 0;
$automatic = 0;
$requiresReview = 0;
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
        "SELECT s.student_id,s.user_id,s.student_number,s.first_name,s.last_name,s.program,s.year_level,
                s.created_at AS registered_at,s.status AS student_status,
                s.security_account_status,s.security_account_decided_at,
                s.security_account_rejection_reason,
                u.status AS account_status,u.email,u.email_verified_at,u.created_at AS account_created_at,
                siv.verification_status,siv.verification_method,siv.verified_at,
                siv.rejection_reason,siv.rejected_at,
                verifier.username AS verified_by_username,
                rejector.username AS rejected_by_username,
                (SELECT COUNT(*) FROM students sd WHERE sd.student_number=s.student_number) AS number_count,
                osr.first_name AS official_first_name,
                osr.last_name AS official_last_name,
                osr.program AS official_program,
                osr.year_level AS official_year_level,
                osr.status AS official_status,
                (SELECT d.document_id FROM identification_documents d
                  WHERE d.owner_user_id=s.user_id AND d.is_current=1
                    AND d.document_type='STUDENT_ID_FRONT' ORDER BY d.submitted_at DESC LIMIT 1) AS front_document_id,
                (SELECT d.document_id FROM identification_documents d
                  WHERE d.owner_user_id=s.user_id AND d.is_current=1
                    AND d.document_type='STUDENT_ID_BACK' ORDER BY d.submitted_at DESC LIMIT 1) AS back_document_id,
                (SELECT d.document_id FROM identification_documents d
                  WHERE d.owner_user_id=s.user_id AND d.is_current=1
                    AND d.document_type='COR' ORDER BY d.submitted_at DESC LIMIT 1) AS cor_document_id
           FROM students s
           JOIN users u ON u.user_id=s.user_id
           JOIN roles r ON r.role_id=u.role_id
           LEFT JOIN student_id_verifications siv ON siv.student_id=s.student_id
           LEFT JOIN users verifier ON verifier.user_id=siv.verified_by_security_id
           LEFT JOIN users rejector ON rejector.user_id=siv.rejected_by_security_id
           LEFT JOIN official_student_records osr ON osr.student_number=s.student_number
          WHERE $whereSql
          ORDER BY s.last_name,s.first_name,s.student_number
          LIMIT $perPage OFFSET $offset"
    );
    $stmt->execute($params);
    $students = $stmt->fetchAll();
    $studentIds = array_map('intval', array_column($students, 'student_id'));
    $historyByStudent = [];
    if ($studentIds) {
        $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
        $historyStmt = $pdo->prepare(
            "SELECT al.entity_id AS student_id,al.action,al.old_value,al.new_value,al.created_at,
                    actor.username AS actor_username
               FROM audit_logs al
               LEFT JOIN users actor ON actor.user_id=al.actor_user_id
              WHERE al.entity_type='student'
                AND al.entity_id IN ($placeholders)
                AND al.action IN ('STUDENT_ID_VERIFIED','STUDENT_ID_REJECTED','STUDENT_ID_AUTOMATIC_VERIFIED','STUDENT_ID_VERIFICATION_RESUBMITTED','STUDENT_ID_VERIFICATION_REVIEW','STUDENT_ID_ADMIN_REVIEW_RECONCILED','STUDENT_ID_REVIEW_STATUS_CORRECTED')
              ORDER BY al.created_at DESC,al.log_id DESC"
        );
        $historyStmt->execute($studentIds);
        foreach ($historyStmt->fetchAll() as $entry) {
            $historyByStudent[(int)$entry['student_id']][] = $entry;
        }
    }
    foreach ($students as &$studentRow) {
        $studentRow['verification_history'] = $historyByStudent[(int)$studentRow['student_id']] ?? [];
    }
    unset($studentRow);

    $stats = student_id_verification_stats($pdo);
    $registered = (int)$stats['registered'];
    $verified = (int)$stats['verified'];
    $pending = (int)$stats['pending'];
    $rejected = (int)$stats['rejected'];
    $automatic = (int)$stats['automatic'];
    $requiresReview = (int)$stats['requires_review'];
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
  <div class="stat"><div class="n" id="rejected-count"><?= $rejected ?></div><div class="l">Rejected Student IDs</div></div>
  <div class="stat"><div class="n" id="review-count"><?= $requiresReview ?></div><div class="l">Requires Record Review</div></div>
  <div class="stat"><div class="n" id="automatic-count"><?= $automatic ?></div><div class="l">Automatic Matches</div></div>
  <div class="stat"><div class="n" id="completed-today-count"><?= $completedToday ?></div><div class="l">Verification Completed Today</div></div>
</div>

<section class="card student-id-verification-page">
  <div class="card-head"><h2>Student search</h2></div>
  <p class="tiny muted">Email verification is required before Campus Security can process a Student ID. Only authorized Campus Security Staff can verify or reject Student ID records; email verification never verifies an ID automatically.</p>
  <form id="student-id-search-form" class="filters student-id-search" method="get">
    <div class="field"><label for="student-id-query">Student ID, name, or email</label>
      <input id="student-id-query" type="search" name="q" value="<?= e($q) ?>" placeholder="Student ID, full name, or email"></div>
    <div class="field"><label for="student-id-filter">Status</label>
      <select id="student-id-filter" name="filter">
        <option value="all"<?= $filter === 'all' ? ' selected' : '' ?>>All Students</option>
        <option value="pending"<?= $filter === 'pending' ? ' selected' : '' ?>>Pending</option>
        <option value="verified"<?= $filter === 'verified' ? ' selected' : '' ?>>Verified</option>
        <option value="rejected"<?= $filter === 'rejected' ? ' selected' : '' ?>>Rejected</option>
        <option value="automatic"<?= $filter === 'automatic' ? ' selected' : '' ?>>Automatic matches</option>
        <option value="review"<?= $filter === 'review' ? ' selected' : '' ?>>Requires review</option>
        <option value="inactive"<?= $filter === 'inactive' ? ' selected' : '' ?>>Inactive</option>
        <option value="incomplete"<?= $filter === 'incomplete' ? ' selected' : '' ?>>Record Incomplete</option>
        <option value="mismatch"<?= $filter === 'mismatch' ? ' selected' : '' ?>>Official Record Mismatch</option>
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
      <thead><tr><th>Student</th><th>Student ID</th><th>Email</th><th>Program</th><th>Account &amp; email</th><th>ID Verification</th><th>Account access</th><th>Action</th></tr></thead>
      <tbody>
      <?php foreach ($students as $student):
        $duplicate = (int)$student['number_count'] !== 1;
        $numberMissing = trim((string)$student['student_number']) === '';
        $inactive = $student['account_status'] !== 'ACTIVE' || $student['student_status'] !== 'ENROLLED';
        $emailVerified = !empty($student['email_verified_at']);
        $verifiedStatus = ($student['verification_status'] ?? '') === 'VERIFIED';
        $rejectedStatus = ($student['verification_status'] ?? '') === 'REJECTED';
        $reviewStatus = ($student['verification_status'] ?? '') === 'REQUIRES_REVIEW';
        $automaticStatus = $verifiedStatus && stripos((string)$student['verification_method'], 'automatic') !== false;
        $pendingStatus = empty($student['verification_status'])
          || in_array((string)$student['verification_status'], ['PENDING','REQUIRES_REVIEW','NEEDS_MANUAL_REVIEW','MISMATCH'], true);
        $accountApprovalStatus = (string)$student['security_account_status'];
        $requiredDocumentReady = student_required_document_status($pdo, (int)$student['user_id']) === 'VERIFIED';
        $mismatchReasons = [];
        if (!empty($student['official_first_name']) && strcasecmp(trim((string)$student['official_first_name']), trim((string)$student['first_name'])) !== 0) {
          $mismatchReasons[] = 'First name differs from the official record';
        }
        if (!empty($student['official_last_name']) && strcasecmp(trim((string)$student['official_last_name']), trim((string)$student['last_name'])) !== 0) {
          $mismatchReasons[] = 'Last name differs from the official record';
        }
        if (!empty($student['official_program']) && strcasecmp(trim((string)$student['official_program']), trim((string)($student['program'] ?? ''))) !== 0) {
          $mismatchReasons[] = 'Program differs from the official record';
        }
        if (!empty($student['official_year_level']) && (int)$student['official_year_level'] !== (int)($student['year_level'] ?? 0)) {
          $mismatchReasons[] = 'Year level differs from the official record';
        }
        if (!empty($student['official_status']) && !in_array((string)$student['official_status'], ['ACTIVE','INACTIVE'], true)) {
          $mismatchReasons[] = 'Official institutional status requires review';
        }
        $canApproveAccount = $canManageAccountAccess && $accountApprovalStatus !== 'APPROVED'
          && $verifiedStatus && $requiredDocumentReady
          && $emailVerified && !$inactive && !$mismatchReasons;
        $history = $student['verification_history'];
        $latestHistory = $history[0] ?? null;
      ?>
        <tr data-student-row="<?= (int)$student['student_id'] ?>">
          <td><strong><?= e($student['first_name'] . ' ' . $student['last_name']) ?></strong></td>
          <td data-student-id-status>
            <span class="student-number"><?= e($student['student_number'] ?: 'Not recorded') ?></span>
            <?php if ($mismatchReasons): ?>
              <span class="review-badge">! Official Record Mismatch</span>
              <?php foreach ($mismatchReasons as $mismatchReason): ?>
                <span class="tiny">Record mismatch: <?= e($mismatchReason) ?></span>
              <?php endforeach; ?>
            <?php endif; ?>
            <?php if (!empty($student['front_document_id']) || !empty($student['back_document_id']) || !empty($student['cor_document_id'])): ?>
              <span class="tiny muted">Submitted documents:</span>
              <?php if (!empty($student['front_document_id'])): ?>
                <a class="tiny" target="_blank" rel="noopener" href="<?= e(APP_URL . '/api/files/identification-document.php?document_id=' . (int)$student['front_document_id'] . '&student_id=' . (int)$student['student_id']) ?>">View Student ID Front</a>
              <?php endif; ?>
              <?php if (!empty($student['back_document_id'])): ?>
                <a class="tiny" target="_blank" rel="noopener" href="<?= e(APP_URL . '/api/files/identification-document.php?document_id=' . (int)$student['back_document_id'] . '&student_id=' . (int)$student['student_id']) ?>">View Student ID Back</a>
              <?php endif; ?>
              <?php if (!empty($student['cor_document_id'])): ?>
                <a class="tiny" target="_blank" rel="noopener" href="<?= e(APP_URL . '/api/files/identification-document.php?document_id=' . (int)$student['cor_document_id'] . '&student_id=' . (int)$student['student_id']) ?>">View COR</a>
              <?php endif; ?>
            <?php endif; ?>
            <?php if ($verifiedStatus): ?>
              <span class="verified-badge">✓ Student ID Verified</span>
            <?php elseif ($rejectedStatus): ?>
              <span class="review-badge">! Student ID Rejected</span>
            <?php elseif ($numberMissing || $duplicate): ?>
              <span class="review-badge">! Verification Requires Review</span>
            <?php elseif (!$emailVerified): ?>
              <span class="review-badge">○ Email Verification Required</span>
            <?php elseif ($inactive): ?>
              <span class="review-badge">○ Verification Pending</span>
            <?php else: ?>
              <span class="pending-badge">○ Verification Pending</span>
            <?php endif; ?>
          </td>
          <td><?= e($student['email']) ?></td>
          <td><?= e($student['program'] ?: 'Not provided') ?><?= $student['year_level'] ? ' · Year ' . (int)$student['year_level'] : '' ?></td>
          <td>
            <?= status_badge($student['account_status']) ?>
            <span class="tiny muted student-registration-label">Registered <?= human_date($student['account_created_at']) ?></span>
            <span class="tiny muted">Email <?= $emailVerified ? 'verified' : 'not verified' ?></span>
          </td>
          <td data-verification-status>
            <?php if ($verifiedStatus): ?>
              <span class="verified-badge">✓ <?= $automaticStatus ? 'Automatically verified' : 'Verified' ?></span>
              <span class="tiny muted"><?= human_date($student['verified_at']) ?><br><?= $automaticStatus ? 'Method: ' . e($student['verification_method']) : 'By ' . e($student['verified_by_username'] ?: 'Campus Security') ?></span>
            <?php elseif ($rejectedStatus): ?>
              <span class="review-badge">! Rejected</span>
              <span class="tiny muted"><?= human_date($student['rejected_at']) ?><br>By <?= e($student['rejected_by_username'] ?: 'Campus Security') ?></span>
              <span class="tiny">Reason: <?= e($student['rejection_reason'] ?: 'No reason recorded.') ?></span>
            <?php elseif ($reviewStatus || $numberMissing || $duplicate): ?>
              <span class="review-badge">! Requires Review</span>
            <?php else: ?>
              <span class="pending-badge">○ Pending</span>
            <?php endif; ?>
            <?php if ($history): ?>
              <details class="student-verification-history">
                <summary>Verification history (<?= count($history) ?>)</summary>
                <ul>
                  <?php foreach ($history as $event):
                    $eventLabel = match ($event['action']) {
                      'STUDENT_ID_VERIFIED' => 'Verified',
                      'STUDENT_ID_REJECTED' => 'Rejected',
                      'STUDENT_ID_AUTOMATIC_VERIFIED' => 'Automatically verified',
                      'STUDENT_ID_VERIFICATION_RESUBMITTED' => 'Resubmitted',
                      'STUDENT_ID_VERIFICATION_REVIEW' => 'Sent for record review',
                      'STUDENT_ID_ADMIN_REVIEW_RECONCILED' => 'Admin document review separated from Security ID review',
                      'STUDENT_ID_REVIEW_STATUS_CORRECTED' => 'Admin-only ID status cleared; Security review required',
                      default => 'Updated',
                    };
                    $systemEvent = in_array($event['action'], [
                      'STUDENT_ID_ADMIN_REVIEW_RECONCILED',
                      'STUDENT_ID_REVIEW_STATUS_CORRECTED',
                    ], true);
                    $eventActor = $event['actor_username'] ?: ($systemEvent ? 'System' : 'Security');
                    $eventDetail = match ($event['action']) {
                      'STUDENT_ID_ADMIN_REVIEW_RECONCILED' => 'Admin document review does not determine Campus Security ID status.',
                      'STUDENT_ID_REVIEW_STATUS_CORRECTED' => 'This status was returned to Pending so Campus Security can make the identity decision.',
                      default => $event['new_value'] ?: $event['old_value'] ?: '',
                    };
                  ?>
                    <li><strong><?= e($eventLabel) ?></strong> · <?= human_date($event['created_at']) ?> · <?= e($eventActor) ?><br><span class="tiny muted"><?= e($eventDetail) ?></span></li>
                  <?php endforeach; ?>
                </ul>
              </details>
            <?php endif; ?>
          </td>
          <td data-account-access-status>
            <?php if ($accountApprovalStatus === 'APPROVED'): ?>
              <span class="verified-badge">Approved</span>
              <?php if ($student['security_account_decided_at']): ?><span class="tiny muted"><?= human_date($student['security_account_decided_at']) ?></span><?php endif; ?>
            <?php elseif ($accountApprovalStatus === 'REJECTED'): ?>
              <span class="review-badge">Rejected</span>
              <?php if ($student['security_account_rejection_reason']): ?><span class="tiny">Reason: <?= e($student['security_account_rejection_reason']) ?></span><?php endif; ?>
            <?php else: ?>
              <span class="pending-badge">Pending Security approval</span>
            <?php endif; ?>
            <?php if ($canApproveAccount): ?>
              <div class="student-id-actions">
                <button class="btn btn-primary btn-sm student-account-decision" type="button"
                  data-student-id="<?= (int)$student['student_id'] ?>" data-decision="APPROVED">Approve Account</button>
                <button class="btn btn-outline btn-sm student-account-decision" type="button"
                  data-student-id="<?= (int)$student['student_id'] ?>" data-decision="REJECTED">Reject Account</button>
              </div>
            <?php elseif ($accountApprovalStatus === 'PENDING' && $canManageAccountAccess): ?>
              <span class="tiny muted">Requires verified email, Student ID, and Student ID Front or COR.</span>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($verifiedStatus): ?>
              <button class="btn btn-outline btn-sm" type="button" disabled>Verified</button>
            <?php elseif ($rejectedStatus): ?>
              <button class="btn btn-outline btn-sm" type="button" disabled>Rejected</button>
            <?php elseif (!$pendingStatus): ?>
              <button class="btn btn-outline btn-sm" type="button" disabled>Not pending</button>
            <?php elseif ($inactive || $numberMissing || $duplicate || !$emailVerified || $mismatchReasons): ?>
              <button class="btn btn-outline btn-sm" type="button" disabled><?= $mismatchReasons ? 'Official record mismatch' : (!$emailVerified ? 'Email not verified' : 'Not eligible') ?></button>
            <?php else: ?>
              <div class="student-id-actions">
                <button class="btn btn-primary btn-sm student-id-verify" type="button"
                  data-student-id="<?= (int)$student['student_id'] ?>" data-result="VERIFIED">Verify Student ID</button>
                <button class="btn btn-outline btn-sm student-id-reject" type="button"
                  data-student-id="<?= (int)$student['student_id'] ?>" data-result="REJECTED">Reject</button>
                <button class="btn btn-outline btn-sm student-id-review" type="button"
                  data-student-id="<?= (int)$student['student_id'] ?>" data-result="NEEDS_MANUAL_REVIEW">Requires Record Review</button>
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
    'rejected-count': stats.rejected,
    'review-count': stats.requires_review,
    'automatic-count': stats.automatic,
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
      window.location.reload();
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
      status.textContent = '';
      const rejectedBadge = document.createElement('span');
      rejectedBadge.className = 'review-badge';
      rejectedBadge.textContent = '! Rejected';
      const rejectionDetails = document.createElement('span');
      rejectionDetails.className = 'tiny muted';
      rejectionDetails.textContent = data.verification.rejected_at + ' · By ' + data.verification.rejected_by;
      const reasonDetails = document.createElement('span');
      reasonDetails.className = 'tiny';
      reasonDetails.textContent = 'Reason: ' + data.verification.reason;
      status.append(rejectedBadge, rejectionDetails, reasonDetails);
      const idRejectedBadge = document.createElement('span');
      idRejectedBadge.className = 'review-badge';
      idRejectedBadge.textContent = '! Student ID Rejected';
      idStatus.querySelectorAll('.pending-badge,.review-badge').forEach(function(badge) { badge.remove(); });
      idStatus.appendChild(idRejectedBadge);
      button.textContent = 'Rejected';
      button.className = 'btn btn-outline btn-sm';
      const verifyButton = row.querySelector('.student-id-verify');
      if (verifyButton) {
        verifyButton.disabled = true;
        verifyButton.hidden = true;
      }
      button.disabled = true;
      updateStudentIdStats(data.stats);
      if (window.toast) window.toast(data.message, 'ok');
      window.location.reload();
    } catch (error) {
      button.disabled = false;
      button.textContent = 'Reject';
      if (window.toast) window.toast(error.message, 'bad');
      else alert(error.message);
    }
  });
});

document.querySelectorAll('.student-id-review').forEach(function(button) {
  button.addEventListener('click', async function() {
    if (button.disabled) return;
    const reason = window.prompt('Describe the discrepancy or record information requiring manual review:', '');
    if (reason === null) return;
    if (reason.trim().length < 5 || reason.trim().length > 255) {
      if (window.toast) window.toast('Provide a review reason between 5 and 255 characters.', 'bad');
      else alert('Provide a review reason between 5 and 255 characters.');
      return;
    }
    button.disabled = true;
    button.textContent = 'Flagging...';
    try {
      const response = await fetch(<?= json_encode(APP_URL) ?> + '/api/students/id-verification.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {'Content-Type':'application/json','Accept':'application/json'},
        body: JSON.stringify({
          student_id: Number(button.dataset.studentId),
          result: 'NEEDS_MANUAL_REVIEW',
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
      if (!response.ok || !data.ok) throw new Error(data.error || 'Manual review could not be recorded.');
      updateStudentIdStats(data.stats);
      if (window.toast) window.toast(data.message, 'ok');
      window.location.reload();
    } catch (error) {
      button.disabled = false;
      button.textContent = 'Requires Record Review';
      if (window.toast) window.toast(error.message, 'bad');
      else alert(error.message);
    }
  });
});

document.querySelectorAll('.student-account-decision').forEach(function(button) {
  button.addEventListener('click', async function() {
    if (button.disabled) return;
    const decision = button.dataset.decision;
    const reason = decision === 'REJECTED'
      ? window.prompt('Enter a reason for not approving account access:', '')
      : '';
    if (reason === null) return;
    if (decision === 'REJECTED' && (reason.trim().length < 5 || reason.trim().length > 255)) {
      if (window.toast) window.toast('Provide a reason between 5 and 255 characters.', 'bad');
      return;
    }

    const row = button.closest('[data-student-row]');
    const buttons = row.querySelectorAll('.student-account-decision');
    buttons.forEach(function(actionButton) {
      actionButton.disabled = true;
      actionButton.classList.add('is-loading');
    });
    try {
      const response = await fetch(<?= json_encode(APP_URL) ?> + '/api/students/account-approval.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {'Content-Type':'application/json','Accept':'application/json'},
        body: JSON.stringify({
          student_id: Number(button.dataset.studentId),
          decision: decision,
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
      if (!response.ok || !data.ok) throw new Error(data.error || 'The account decision could not be saved.');
      if (window.toast) window.toast(data.message, 'ok');
      window.location.reload();
    } catch (error) {
      buttons.forEach(function(actionButton) {
        actionButton.disabled = false;
        actionButton.classList.remove('is-loading');
      });
      if (window.toast) window.toast(error.message, 'bad');
      else alert(error.message);
    }
  });
});

</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
