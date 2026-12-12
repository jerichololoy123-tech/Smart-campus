<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../middleware/role.php';
$user = current_user();
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id < 1) { http_response_code(404); exit('Lost item not found.'); }
$stmt = $pdo->prepare(
    "SELECT lr.lost_report_id, lr.reporter_user_id, lr.status AS report_status,
            lr.student_visible, lr.review_status, lr.lost_at,
            i.reference_code, i.name, i.status AS item_status, c.name AS category, l.name AS location,
            reporter.status AS reporter_account_status, reporter.email_verified_at,
            reporter_role.role_name AS reporter_role,
            reporter_student.student_id AS reporter_student_id,
            reporter_student.first_name AS reporter_first_name,
            reporter_student.last_name AS reporter_last_name,
            reporter_student.student_number AS reporter_student_number,
            reporter_student.program AS reporter_program,
            reporter_student.year_level AS reporter_year_level,
            reporter_student.profile_picture AS reporter_profile_picture,
            reporter_student.status AS reporter_student_status,
            (SELECT p.file_reference FROM item_photos p JOIN file_metadata fm ON fm.file_reference=p.file_reference
              WHERE p.item_id=i.item_id AND p.visibility='PUBLIC' AND fm.visibility='PUBLIC'
                AND lr.student_visible=1
              ORDER BY p.photo_id DESC LIMIT 1) AS public_photo,
            (SELECT p.file_reference FROM item_photos p WHERE p.item_id=i.item_id
              ORDER BY p.photo_id DESC LIMIT 1) AS owner_photo,
            i.description, i.brand, i.color, i.unique_marks
       FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id
       JOIN categories c ON c.category_id=i.category_id
       JOIN locations l ON l.location_id=lr.location_id
       JOIN users reporter ON reporter.user_id=lr.reporter_user_id
       JOIN roles reporter_role ON reporter_role.role_id=reporter.role_id
       LEFT JOIN students reporter_student ON reporter_student.user_id=reporter.user_id
      WHERE lr.lost_report_id=?"
);
$stmt->execute([(int)$id]);
$report = $stmt->fetch();
$isOwner = $report && (int)$report['reporter_user_id'] === (int)$user['user_id'];
$isListed = $report && in_array($report['report_status'], ['OPEN','MATCHED'], true)
    && (int)$report['student_visible'] === 1
    && in_array($report['item_status'], ['REPORTED','POSSIBLE_MATCH','UNDER_REVIEW','CLAIM_PENDING'], true)
    && $report['reporter_role'] === 'student'
    && $report['reporter_account_status'] === 'ACTIVE'
    && $report['email_verified_at'] !== null;
$priorResponse = false;
if ($report && !$isOwner && $isListed) {
    $responseCheck = $pdo->prepare(
        "SELECT 1 FROM matches m
           JOIN found_reports fr ON fr.found_report_id=m.found_report_id
          WHERE m.lost_report_id=? AND fr.finder_user_id=? AND m.status<>'REJECTED'
            AND fr.status NOT IN ('REJECTED','CLOSED','RESOLVED','ARCHIVED')
          LIMIT 1"
    );
    $responseCheck->execute([(int)$report['lost_report_id'], (int)$user['user_id']]);
    $priorResponse = (bool)$responseCheck->fetchColumn();
}
if (!$report || (!$isOwner && !$isListed)) { http_response_code(404); exit('Lost item not found.'); }
$reporterVisible = $report['reporter_role'] === 'student'
    && (int)($report['reporter_student_id'] ?? 0) > 0
    && $report['reporter_account_status'] === 'ACTIVE'
    && $report['reporter_student_status'] === 'ENROLLED';
$reporterName = $reporterVisible
    ? trim($report['reporter_first_name'] . ' ' . $report['reporter_last_name'])
    : '';
$reporterInitials = $reporterVisible
    ? mb_strtoupper(mb_substr($report['reporter_first_name'], 0, 1) . mb_substr($report['reporter_last_name'], 0, 1))
    : 'S';
$reporterPictureUrl = $reporterVisible
    ? APP_URL . '/api/files/profile-picture.php?student_id=' . (int)$report['reporter_student_id']
        . '&lost_report_id=' . (int)$report['lost_report_id']
    : '';
$canMessageReporter = $reporterVisible && !$isOwner
    && ($user['student_status'] ?? null) === 'ENROLLED'
    && user_has_permission('messages.use')
    && $report['email_verified_at'] !== null;
$photo = $isOwner ? ($report['owner_photo'] ?: $report['public_photo']) : $report['public_photo'];
$PAGE_TITLE = 'Lost item details';
require __DIR__ . '/../includes/header.php';
?>
<section class="card lost-item-detail">
  <div class="card-head"><div><span class="item-type item-type-lost">LOST</span><h2><?= e($report['name']) ?></h2></div><?= status_badge($report['report_status']) ?></div>
  <?php if ($photo): ?><img class="lost-item-photo" src="<?= e(item_photo_url($photo)) ?>" alt="<?= e(($isOwner || $report['public_photo']) ? 'Photo of ' . $report['name'] : 'Private photo') ?>"><?php else: ?><div class="lost-item-photo-placeholder">No photo has been shared for this item.</div><?php endif; ?>
  <dl class="settings-detail-list"><dt>Reference</dt><dd><?= e($report['reference_code']) ?></dd><dt>Category</dt><dd><?= e($report['category']) ?></dd><dt>Last known area</dt><dd><?= e($report['location']) ?></dd><dt>Lost</dt><dd><?= e(human_date($report['lost_at'])) ?></dd></dl>
  <?php if ($isOwner): ?><section class="settings-divider"><h3>Your private report details</h3><p><?= e($report['description']) ?></p><p class="muted">Brand: <?= e($report['brand'] ?: 'Not provided') ?> · Color: <?= e($report['color'] ?: 'Not provided') ?></p><p class="muted">Private identifying marks: <?= e($report['unique_marks'] ?: 'Not provided') ?></p></section>
  <?php else: ?><p class="muted mt">The reporter's detailed description and identifying marks are kept private for ownership verification.</p><?php endif; ?>
  <section class="settings-divider">
    <h3>Student Reporter</h3>
    <?php if ($reporterVisible): ?>
      <div class="reporter-card">
        <div class="reporter-line">
          <?php if ($report['reporter_profile_picture']): ?>
            <img class="student-avatar"
                 src="<?= e(portal_context_url($reporterPictureUrl)) ?>"
                 alt="Profile picture of <?= e($reporterName) ?>"
                 referrerpolicy="same-origin" data-student-avatar
                 data-avatar-initials="<?= e($reporterInitials) ?>">
          <?php else: ?>
            <span class="student-avatar" aria-hidden="true"><?= e($reporterInitials) ?></span>
          <?php endif; ?>
          <div class="reporter-identity">
            <strong><?= e($reporterName) ?></strong>
            <span class="tiny muted"><?= e($report['reporter_program'] ?: 'Program not provided') ?>
              <?= $report['reporter_year_level'] ? ' · Year ' . (int)$report['reporter_year_level'] : '' ?></span>
            <span class="tiny muted">Student Number <?= e($report['reporter_student_number'] ?: 'Not provided') ?></span>
          </div>
        </div>
        <div class="btn-row mt">
          <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/student/profile-view.php?student_id=<?= (int)$report['reporter_student_id'] ?>&amp;lost_report_id=<?= (int)$report['lost_report_id'] ?>">View Student Profile</a>
          <?php if ($canMessageReporter): ?><a class="btn btn-primary btn-sm" href="<?= APP_URL ?>/student/chat.php?lost=<?= (int)$report['lost_report_id'] ?>">Message Student</a><?php endif; ?>
        </div>
      </div>
    <?php else: ?>
      <p class="badge badge-muted">Student reporter profile is not available.</p>
    <?php endif; ?>
  </section>
  <div class="btn-row mt"><a class="btn btn-outline" href="<?= APP_URL ?>/student/browse-lost.php">Back to Browse Lost</a><?php if ($isOwner): ?><a class="btn btn-primary" href="<?= APP_URL ?>/student/my-reports.php#lost-report-<?= (int)$report['lost_report_id'] ?>">My Reports</a><?php elseif ($isListed && $priorResponse): ?><span class="badge badge-info">Response submitted</span><a class="btn btn-outline" href="<?= APP_URL ?>/student/my-reports.php">View My Reports</a><?php elseif ($isListed): ?><a class="btn btn-primary" href="<?= APP_URL ?>/student/report-found.php?lost_report_id=<?= (int)$report['lost_report_id'] ?>">I Found This Item</a><?php endif; ?></div>
  <?php if ($isOwner && in_array($report['report_status'], ['OPEN','MATCHED'], true)): ?>
    <section class="settings-divider">
      <h3>I Found It Myself</h3>
      <p class="muted">Use this only if the item is physically back in your possession. If custody or an ownership/handover process is active, Staff will be asked to review it.</p>
      <form class="js-form" data-endpoint="<?= APP_URL ?>/api/lost/self-recovery.php" data-reload="yes" novalidate>
        <input type="hidden" name="lost_report_id" value="<?= (int)$report['lost_report_id'] ?>">
        <div class="form-grid">
          <div class="field">
            <label for="recovered_at">When was it found?</label>
            <input type="datetime-local" id="recovered_at" name="recovered_at" required max="<?= date('Y-m-d\TH:i') ?>">
          </div>
          <div class="field">
            <label for="where_found">Where was it found?</label>
            <input type="text" id="where_found" name="where_found" maxlength="160" required>
          </div>
        </div>
        <div class="field">
          <label for="self_recovery_notes">Optional explanation or photograph details</label>
          <textarea id="self_recovery_notes" name="notes" maxlength="255"></textarea>
        </div>
        <label class="check"><input type="checkbox" name="confirmation" value="1" required> I confirm this item is physically back in my possession and is the same item described in this report.</label>
        <button class="btn btn-success" type="submit">Record self-recovery</button>
      </form>
    </section>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
