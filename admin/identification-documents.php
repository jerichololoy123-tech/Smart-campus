<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../middleware/role.php';
if (!user_has_permission('identification.manage')) {
    http_response_code(403);
    require __DIR__ . '/../includes/denied.php';
    exit;
}
$U = current_user();
$PAGE_TITLE = 'ID & Document Verification';
$role = (string)($_GET['role'] ?? 'student');
if (!in_array($role, ['student','security'], true)) $role = 'student';
$q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 120);
$filter = strtolower(trim((string)($_GET['filter'] ?? 'all')));
$allowed = ['all','pending','under_review','verified','rejected','resubmission','missing'];
if (!in_array($filter, $allowed, true)) $filter = 'all';

$where = ["r.role_name=?"];
$params = [$role];
if ($q !== '') {
    $where[] = '(LOWER(u.username) LIKE ? OR LOWER(u.display_name) LIKE ? OR LOWER(u.email) LIKE ? OR LOWER(s.student_number) LIKE ?)';
    $like = '%' . mb_strtolower($q) . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($filter === 'pending') $where[] = "d.status='PENDING'";
if ($filter === 'under_review') $where[] = "d.status='UNDER_REVIEW'";
if ($filter === 'verified') $where[] = "d.status='VERIFIED'";
if ($filter === 'rejected') $where[] = "d.status='REJECTED'";
if ($filter === 'resubmission') $where[] = "d.status='REQUIRES_RESUBMISSION'";
if ($filter === 'missing') $where[] = 'd.document_id IS NULL';

$sql = "SELECT d.document_id,d.owner_user_id,d.document_type,d.status,d.visibility,d.submitted_at,d.reviewed_at,d.academic_year,d.semester,
               d.rejection_reason,d.verification_notes,
               u.username,u.display_name,u.email,u.status AS account_status,
               s.student_id,s.student_number,
               reviewer.username AS reviewer_username
          FROM users u
          JOIN roles r ON r.role_id=u.role_id
          LEFT JOIN students s ON s.user_id=u.user_id
          LEFT JOIN identification_documents d
            ON d.owner_user_id=u.user_id AND d.is_current=1
          LEFT JOIN users reviewer ON reviewer.user_id=d.reviewer_user_id
         WHERE " . implode(' AND ', $where) . "
         ORDER BY d.submitted_at DESC,u.display_name,u.username LIMIT 300";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();
 $stats = [
  'submitted' => (int)$pdo->query("SELECT COUNT(*) FROM identification_documents")->fetchColumn(),
  'pending' => (int)$pdo->query("SELECT COUNT(*) FROM identification_documents WHERE status='PENDING'")->fetchColumn(),
  'under_review' => (int)$pdo->query("SELECT COUNT(*) FROM identification_documents WHERE status='UNDER_REVIEW'")->fetchColumn(),
  'verified' => (int)$pdo->query("SELECT COUNT(*) FROM identification_documents WHERE status='VERIFIED'")->fetchColumn(),
  'rejected' => (int)$pdo->query("SELECT COUNT(*) FROM identification_documents WHERE status IN ('REJECTED','REQUIRES_RESUBMISSION')")->fetchColumn(),
];

require __DIR__ . '/../includes/header.php';
?>
<header class="user-page-heading">
  <div><p class="user-page-kicker">Administration <span aria-hidden="true">/</span> Identification</p><p class="muted">Review student and security personnel identification documents.</p></div>
</header>

<div class="grid grid-3 mb">
  <div class="stat"><div class="n"><?= $stats['submitted'] ?></div><div class="l">Submitted documents</div></div>
  <div class="stat warn"><div class="n"><?= $stats['pending'] ?></div><div class="l">Pending review</div></div>
  <div class="stat"><div class="n"><?= $stats['under_review'] ?></div><div class="l">Under review</div></div>
  <div class="stat ok"><div class="n"><?= $stats['verified'] ?></div><div class="l">Verified documents</div></div>
  <div class="stat bad"><div class="n"><?= $stats['rejected'] ?></div><div class="l">Rejected / resubmission</div></div>
</div>

<section class="card mb">
  <form method="get" class="filters">
    <div class="field"><label for="identification-role">Account type</label>
      <select id="identification-role" name="role">
        <option value="student"<?= $role === 'student' ? ' selected' : '' ?>>Students</option>
        <option value="security"<?= $role === 'security' ? ' selected' : '' ?>>Campus Security personnel</option>
      </select>
    </div>
    <div class="field"><label for="identification-filter">Status</label>
      <select id="identification-filter" name="filter">
        <option value="all"<?= $filter === 'all' ? ' selected' : '' ?>>All Documents</option>
        <option value="pending"<?= $filter === 'pending' ? ' selected' : '' ?>>Pending</option>
        <option value="under_review"<?= $filter === 'under_review' ? ' selected' : '' ?>>Under review</option>
        <option value="verified"<?= $filter === 'verified' ? ' selected' : '' ?>>Verified</option>
        <option value="rejected"<?= $filter === 'rejected' ? ' selected' : '' ?>>Rejected</option>
        <option value="resubmission"<?= $filter === 'resubmission' ? ' selected' : '' ?>>Requires Resubmission</option>
        <option value="missing"<?= $filter === 'missing' ? ' selected' : '' ?>>Missing Documents</option>
      </select>
    </div>
    <div class="field"><label for="identification-query">Search</label><input id="identification-query" type="search" name="q" value="<?= e($q) ?>" maxlength="120"></div>
    <button class="btn btn-outline" type="submit">Filter</button>
  </form>
</section>

<section class="card">
  <?php if (!$rows): ?>
    <div class="empty"><h3>No identification records match this filter</h3></div>
  <?php else: ?>
  <div class="table-wrap"><table class="mobile-card-table identification-documents-table" aria-label="Identification documents">
    <thead><tr><th>Account</th><th>Document</th><th>Academic period</th><th>Status</th><th>Submitted / Reviewed</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
      <tr>
        <td class="account-cell"><strong class="account-name"><?= e($row['display_name'] ?: $row['username']) ?></strong><span class="account-meta"><?= e($row['email']) ?></span><?php if ($row['student_number']): ?><span class="account-meta">Student no. <?= e($row['student_number']) ?></span><?php endif; ?></td>
        <td><?= e(str_replace('_',' ', (string)($row['document_type'] ?: 'Missing'))) ?></td>
        <td><?= $row['academic_year'] && $row['semester'] ? e($row['academic_year'].' · '.$row['semester']) : 'Not applicable' ?></td>
        <td class="identification-status-cell">
          <?php if ($row['document_id']): ?>
            <span class="badge"><?= e(str_replace('_',' ', $row['status'])) ?></span>
            <?php if ($row['visibility'] === 'STUDENT_DIRECTORY'): ?><span class="tiny muted">Visible in security directory</span><?php endif; ?>
            <?php if ($row['rejection_reason']): ?><span class="tiny">Reason: <?= e($row['rejection_reason']) ?></span><?php endif; ?>
          <?php else: ?>
            <span class="badge">NOT UPLOADED</span>
          <?php endif; ?>
        </td>
        <td>
          <?= $row['submitted_at'] ? human_date($row['submitted_at']) : 'No submission' ?>
          <?php if ($row['reviewed_at']): ?><span class="tiny muted">Reviewed <?= human_date($row['reviewed_at']) ?><?= $row['reviewer_username'] ? ' by ' . e($row['reviewer_username']) : '' ?></span><?php endif; ?>
        </td>
        <td class="identification-actions-cell">
          <?php if ($row['document_id']): ?>
            <div class="identification-actions">
              <div class="identification-action-buttons">
              <a class="btn btn-outline" href="<?= e(APP_URL . '/api/files/identification-document.php?document_id=' . (int)$row['document_id']) ?>" target="_blank" rel="noopener">View</a>
              <?php if (in_array($row['status'], ['PENDING','UPLOADED'], true)): ?>
              <form class="js-form" data-endpoint="<?= e(APP_URL . '/api/identifications.php') ?>" data-reload="yes">
                <input type="hidden" name="action" value="start_review">
                <input type="hidden" name="document_id" value="<?= (int)$row['document_id'] ?>">
                <button class="btn btn-outline" type="submit">Start Review</button>
              </form>
              <?php endif; ?>
              <?php if (in_array($row['status'], ['PENDING','UPLOADED','UNDER_REVIEW'], true)): ?>
                <form class="js-form" data-endpoint="<?= e(APP_URL . '/api/identifications.php') ?>" data-reload="yes">
                  <input type="hidden" name="action" value="review"><input type="hidden" name="document_id" value="<?= (int)$row['document_id'] ?>"><input type="hidden" name="decision" value="VERIFIED">
                  <button class="btn btn-primary" type="submit">Verify</button>
                </form>
              <?php endif; ?>
              </div>
              <?php if (in_array($row['status'], ['PENDING','UPLOADED','UNDER_REVIEW'], true)): ?>
              <form class="js-form identification-review-form" data-endpoint="<?= e(APP_URL . '/api/identifications.php') ?>" data-reload="yes">
                <input type="hidden" name="action" value="review"><input type="hidden" name="document_id" value="<?= (int)$row['document_id'] ?>">
                <div class="field"><label>Review reason</label><input name="reason" maxlength="255" placeholder="Reason or resubmission instructions"></div>
                <div class="identification-review-decisions">
                  <button class="btn btn-outline" name="decision" value="REJECTED" type="submit">Reject</button>
                  <button class="btn btn-outline" name="decision" value="REQUIRES_RESUBMISSION" type="submit">Request Resubmission</button>
                </div>
              </form>
              <?php endif; ?>
              <?php if ($role === 'security' && $row['document_type'] === 'SECURITY_PERSONNEL_ID' && $row['status'] === 'VERIFIED'): ?>
                <form class="js-form identification-visibility-form" data-endpoint="<?= e(APP_URL . '/api/identifications.php') ?>" data-reload="yes">
                  <input type="hidden" name="action" value="visibility"><input type="hidden" name="document_id" value="<?= (int)$row['document_id'] ?>">
                  <input type="hidden" name="visible" value="<?= $row['visibility'] === 'STUDENT_DIRECTORY' ? '0' : '1' ?>">
                  <button class="btn btn-outline" type="submit"><?= $row['visibility'] === 'STUDENT_DIRECTORY' ? 'Revoke Student Visibility' : 'Approve Student Visibility' ?></button>
                </form>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
