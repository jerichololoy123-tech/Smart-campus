<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['student', 'staff', 'admin'];
require_once __DIR__ . '/../middleware/role.php';
$U = current_user();
$PAGE_TITLE = 'Student profile';
$studentId = filter_var($_GET['student_id'] ?? null, FILTER_VALIDATE_INT);
$requestedFoundReportId = filter_var($_GET['found_report_id'] ?? 0, FILTER_VALIDATE_INT);
$requestedMatchId = filter_var($_GET['match_id'] ?? 0, FILTER_VALIDATE_INT);
$requestedLostReportId = filter_var($_GET['lost_report_id'] ?? 0, FILTER_VALIDATE_INT);
if ($studentId === false || $studentId < 1) {
    http_response_code(404);
    exit('Student profile not found.');
}
if ($requestedFoundReportId === false || $requestedFoundReportId < 0
    || $requestedMatchId === false || $requestedMatchId < 0
    || ($requestedMatchId > 0 && $requestedFoundReportId < 1)
    || $requestedLostReportId === false || $requestedLostReportId < 0
    || ($requestedFoundReportId > 0 && $requestedLostReportId > 0)) {
    http_response_code(400);
    exit('Invalid profile case link.');
}

$stmt = $pdo->prepare(
    "SELECT s.student_id, s.user_id, s.student_number, s.first_name, s.last_name,
            s.program, s.year_level, s.department, s.profile_picture, s.status AS student_status,
            u.status AS account_status
       FROM students s JOIN users u ON u.user_id=s.user_id
      WHERE s.student_id=? AND u.status='ACTIVE' AND s.status='ENROLLED'"
);
$stmt->execute([(int)$studentId]);
$profile = $stmt->fetch();
$isOwner = $profile && (int)$profile['user_id'] === (int)$U['user_id'];
$isOffice = in_array($U['role_name'], ['staff', 'admin'], true);
$profileIdentificationDocuments = [];
if ($profile && ($isOwner || $isOffice)) {
    $documentStmt = $pdo->prepare(
        "SELECT document_id,document_type,status,submitted_at,reviewed_at,rejection_reason
           FROM identification_documents
          WHERE owner_user_id=? AND is_current=1
            AND document_type IN ('STUDENT_ID_FRONT','COR')
          ORDER BY document_type"
    );
    $documentStmt->execute([(int)$profile['user_id']]);
    foreach ($documentStmt->fetchAll(PDO::FETCH_ASSOC) as $document) {
        $profileIdentificationDocuments[$document['document_type']] = $document;
    }
}
$publicReportStmt = $pdo->prepare(
    "SELECT fr.found_report_id
       FROM found_reports fr JOIN items i ON i.item_id=fr.item_id
      WHERE fr.finder_user_id=? AND COALESCE(fr.anonymous_reporter,0)=0
        AND fr.publicly_available_at IS NOT NULL
        AND fr.status IN ('OPEN','MATCHED')
        AND i.kind='FOUND'
        AND i.status IN ('REPORTED','UNDER_REVIEW','POSSIBLE_MATCH','CLAIM_PENDING','READY_FOR_RELEASE')
      ORDER BY fr.created_at DESC LIMIT 1"
);
if ($profile) $publicReportStmt->execute([(int)$profile['user_id']]);
$messageReportId = $profile ? (int)$publicReportStmt->fetchColumn() : 0;
if ($profile && $requestedFoundReportId > 0) {
    $linkedFoundStmt = $pdo->prepare(
        "SELECT fr.found_report_id
           FROM found_reports fr JOIN items i ON i.item_id=fr.item_id
          WHERE fr.found_report_id=? AND fr.finder_user_id=?
            AND COALESCE(fr.anonymous_reporter,0)=0
            AND fr.status IN ('OPEN','MATCHED')
            AND i.kind='FOUND'
            AND i.status IN ('REPORTED','UNDER_REVIEW','POSSIBLE_MATCH','CLAIM_PENDING','READY_FOR_RELEASE')
          LIMIT 1"
    );
    $linkedFoundStmt->execute([(int)$requestedFoundReportId, (int)$profile['user_id']]);
    $linkedFoundReportId = (int)$linkedFoundStmt->fetchColumn();
    if ($linkedFoundReportId > 0) $messageReportId = $linkedFoundReportId;
}
$publicLostStmt = $pdo->prepare(
    "SELECT lr.lost_report_id
       FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id
      WHERE lr.reporter_user_id=?
        AND lr.status IN ('OPEN','MATCHED')
        AND i.kind='LOST'
        AND i.status IN ('REPORTED','POSSIBLE_MATCH','UNDER_REVIEW','CLAIM_PENDING')
      ORDER BY lr.created_at DESC LIMIT 1"
);
if ($profile) $publicLostStmt->execute([(int)$profile['user_id']]);
$messageLostReportId = $profile ? (int)$publicLostStmt->fetchColumn() : 0;
$messageMatchId = 0;
if ($profile && $requestedMatchId > 0
    && $U['role_name'] === 'student'
    && user_has_permission('messages.use')
    && ($U['student_status'] ?? null) === 'ENROLLED') {
    $matchedProfileStmt = $pdo->prepare(
        "SELECT fr.found_report_id
           FROM matches m
           JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
           JOIN items lost_item ON lost_item.item_id=lr.item_id
           JOIN found_reports fr ON fr.found_report_id=m.found_report_id
           JOIN items found_item ON found_item.item_id=fr.item_id
          WHERE m.match_id=? AND m.found_report_id=? AND m.status<>'REJECTED'
            AND lr.reporter_user_id=? AND lr.status IN ('OPEN','MATCHED')
            AND lost_item.kind='LOST'
            AND lost_item.status IN ('REPORTED','POSSIBLE_MATCH','UNDER_REVIEW','CLAIM_PENDING')
            AND fr.finder_user_id=? AND COALESCE(fr.anonymous_reporter,0)=0
            AND fr.status IN ('OPEN','MATCHED') AND found_item.kind='FOUND'
            AND found_item.status IN ('REPORTED','UNDER_REVIEW','POSSIBLE_MATCH','CLAIM_PENDING','READY_FOR_RELEASE')
          LIMIT 1"
    );
    $matchedProfileStmt->execute([
        (int)$requestedMatchId,
        (int)$requestedFoundReportId,
        (int)$U['user_id'],
        (int)$profile['user_id'],
    ]);
    $matchedFoundReportId = (int)$matchedProfileStmt->fetchColumn();
    if ($matchedFoundReportId > 0) {
        $messageReportId = $matchedFoundReportId;
        $messageMatchId = (int)$requestedMatchId;
    }
}
if ($profile && $requestedLostReportId > 0) {
    $selectedLostStmt = $pdo->prepare(
        "SELECT lr.lost_report_id
           FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id
          WHERE lr.lost_report_id=? AND lr.reporter_user_id=?
            AND lr.status IN ('OPEN','MATCHED')
            AND i.kind='LOST'
            AND i.status IN ('REPORTED','POSSIBLE_MATCH','UNDER_REVIEW','CLAIM_PENDING')
          LIMIT 1"
    );
    $selectedLostStmt->execute([(int)$requestedLostReportId, (int)$profile['user_id']]);
    $selectedLostReportId = (int)$selectedLostStmt->fetchColumn();
    if ($selectedLostReportId) $messageLostReportId = $selectedLostReportId;
}
if (!$profile || (!$isOwner && !$isOffice && !$messageReportId && !$messageLostReportId)) {
    http_response_code(404);
    exit('This student profile is not publicly available.');
}

$counts = [];
$countQueries = [
    'found' => "SELECT COUNT(*) FROM found_reports WHERE finder_user_id=? AND COALESCE(anonymous_reporter,0)=0",
    'lost' => "SELECT COUNT(*) FROM lost_reports WHERE reporter_user_id=?",
    'active_lost' => "SELECT COUNT(*) FROM lost_reports WHERE reporter_user_id=? AND status IN ('OPEN','MATCHED')",
    'turned_over' => "SELECT COUNT(DISTINCT rt.release_id) FROM release_transactions rt
                       JOIN found_reports fr ON fr.item_id=rt.item_id
                      WHERE fr.finder_user_id=? AND COALESCE(fr.anonymous_reporter,0)=0",
    'resolved' => "SELECT
        (SELECT COUNT(*) FROM found_reports fr
          WHERE fr.finder_user_id=? AND COALESCE(fr.anonymous_reporter,0)=0 AND fr.status IN ('RELEASED','ARCHIVED'))
        +
        (SELECT COUNT(*) FROM lost_reports lr
          WHERE lr.reporter_user_id=? AND lr.status='CLOSED')",
    'active' => "SELECT
        (SELECT COUNT(*) FROM found_reports fr
          WHERE fr.finder_user_id=? AND COALESCE(fr.anonymous_reporter,0)=0 AND fr.status IN ('OPEN','MATCHED'))
        +
        (SELECT COUNT(*) FROM lost_reports lr
          WHERE lr.reporter_user_id=? AND lr.status IN ('OPEN','MATCHED'))",
];
foreach ($countQueries as $key => $query) {
    $params = $key === 'resolved' || $key === 'active'
        ? [(int)$profile['user_id'], (int)$profile['user_id']]
        : [(int)$profile['user_id']];
    $countStmt = $pdo->prepare($query);
    $countStmt->execute($params);
    $counts[$key] = (int)$countStmt->fetchColumn();
}
$activityStmt = $pdo->prepare(
    "SELECT fr.found_report_id, fr.created_at, fr.status AS report_status,
            i.name, i.reference_code
       FROM found_reports fr JOIN items i ON i.item_id=fr.item_id
      WHERE fr.finder_user_id=? AND COALESCE(fr.anonymous_reporter,0)=0
        AND fr.publicly_available_at IS NOT NULL AND fr.status IN ('OPEN','MATCHED')
        AND i.kind='FOUND'
        AND i.status IN ('REPORTED','UNDER_REVIEW','POSSIBLE_MATCH','CLAIM_PENDING','READY_FOR_RELEASE')
      ORDER BY fr.created_at DESC LIMIT 5"
);
$activityStmt->execute([(int)$profile['user_id']]);
$activity = $activityStmt->fetchAll();
$studentNumber = $profile['student_number'] ?: 'Not provided';
$recipientCanReceive = false;
if ($profile && !$isOwner && $U['role_name'] === 'student'
    && user_has_permission('messages.use')
    && ($U['student_status'] ?? null) === 'ENROLLED') {
    $recipientStmt = $pdo->prepare(
        "SELECT 1
           FROM users target
           JOIN roles target_role ON target_role.role_id=target.role_id
           JOIN students target_student ON target_student.user_id=target.user_id
          WHERE target.user_id=? AND target.status='ACTIVE'
            AND target.email_verified_at IS NOT NULL
            AND target_role.role_name='student' AND target_student.status='ENROLLED'
            AND EXISTS (SELECT 1 FROM role_permissions rp
                         JOIN permissions permission ON permission.permission_id=rp.permission_id
                        WHERE rp.role_id=target.role_id AND permission.permission_key='messages.use')
            AND NOT EXISTS (SELECT 1 FROM user_blocks b
                             WHERE (b.blocker_user_id=? AND b.blocked_user_id=target.user_id)
                                OR (b.blocker_user_id=target.user_id AND b.blocked_user_id=?))
          LIMIT 1"
    );
    $recipientStmt->execute([(int)$profile['user_id'], (int)$U['user_id'], (int)$U['user_id']]);
    $recipientCanReceive = (bool)$recipientStmt->fetchColumn();
}
$canMessage = $U['role_name'] === 'student' && !$isOwner && $recipientCanReceive
    && ($messageReportId > 0 || $messageLostReportId > 0);
$profilePictureUrl = APP_URL . '/api/files/profile-picture.php?student_id=' . (int)$profile['student_id'];
if ($requestedFoundReportId > 0 && $messageReportId === (int)$requestedFoundReportId) {
    $profilePictureUrl .= '&found_report_id=' . (int)$requestedFoundReportId;
    if ($messageMatchId > 0) $profilePictureUrl .= '&match_id=' . $messageMatchId;
} elseif ($requestedLostReportId > 0 && $messageLostReportId === (int)$requestedLostReportId) {
    $profilePictureUrl .= '&lost_report_id=' . (int)$requestedLostReportId;
}

require __DIR__ . '/../includes/header.php';
?>
<section class="card public-student-profile">
  <div class="student-profile-heading">
    <?php if ($profile['profile_picture']): ?>
      <img class="student-avatar student-avatar-large"
           src="<?= e(portal_context_url($profilePictureUrl)) ?>"
           alt="Profile picture of <?= e($profile['first_name'] . ' ' . $profile['last_name']) ?>"
           referrerpolicy="same-origin" data-student-avatar
           data-avatar-initials="<?= e(mb_strtoupper(mb_substr($profile['first_name'], 0, 1) . mb_substr($profile['last_name'], 0, 1))) ?>">
    <?php else: ?>
      <span class="student-avatar student-avatar-large" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($profile['first_name'], 0, 1) . mb_substr($profile['last_name'], 0, 1))) ?></span>
    <?php endif; ?>
    <div>
      <span class="badge badge-info">Student profile</span>
      <h1><?= e($profile['first_name'] . ' ' . $profile['last_name']) ?></h1>
      <p class="muted"><?= e($profile['program'] ?: 'Program not provided') ?>
        <?= $profile['year_level'] ? ' · Year ' . (int)$profile['year_level'] : '' ?></p>
    </div>
  </div>

  <div class="grid grid-2 mt">
    <section>
      <h2>Student information</h2>
      <table class="profile-summary">
        <tr><th>Student Number</th><td><?= e($studentNumber) ?></td></tr>
        <tr><th>Program / course</th><td><?= e($profile['program'] ?: 'Not provided') ?></td></tr>
        <tr><th>Year level</th><td><?= $profile['year_level'] ? 'Year ' . (int)$profile['year_level'] : 'Not provided' ?></td></tr>
        <?php if ($profile['department']): ?><tr><th>College / department</th><td><?= e($profile['department']) ?></td></tr><?php endif; ?>
        <tr><th>Campus</th><td>NEMSU Cantilan Campus</td></tr>
        <tr><th>Student status</th><td>Enrolled</td></tr>
      </table>
      <p class="tiny muted mt">Email addresses, phone numbers, and section details are kept private.</p>
    </section>
    <section>
      <h2>Lost &amp; Found activity</h2>
      <div class="claim-summary-grid">
        <div class="claim-summary-card"><span>Found reports</span><strong><?= $counts['found'] ?></strong></div>
        <div class="claim-summary-card"><span>Lost reports</span><strong><?= $counts['lost'] ?></strong></div>
        <div class="claim-summary-card"><span>Active lost reports</span><strong><?= $counts['active_lost'] ?></strong></div>
        <div class="claim-summary-card"><span>Items turned over</span><strong><?= $counts['turned_over'] ?></strong></div>
        <div class="claim-summary-card"><span>Resolved reports</span><strong><?= $counts['resolved'] ?></strong></div>
        <div class="claim-summary-card"><span>Active reports</span><strong><?= $counts['active'] ?></strong></div>
      </div>
    </section>
  </div>

  <?php if ($isOwner || $isOffice): ?>
  <section class="mt card" aria-labelledby="profileIdentificationTitle">
    <h2 id="profileIdentificationTitle">Student Identification Information</h2>
    <div class="grid grid-2">
      <?php foreach (['STUDENT_ID_FRONT'=>'Student ID','COR'=>'Certificate of Registration'] as $documentType=>$label):
        $document = $profileIdentificationDocuments[$documentType] ?? null;
      ?>
      <article>
        <h3><?= e($label) ?></h3>
        <?php if (!$document): ?>
          <p class="muted"><?= e($label) ?> not uploaded.</p>
        <?php else: ?>
          <p class="tiny muted">Uploaded <?= human_date($document['submitted_at']) ?> · <?= e(str_replace('_',' ', $document['status'])) ?></p>
          <?php if ($document['rejection_reason']): ?><p class="tiny">Reason: <?= e($document['rejection_reason']) ?></p><?php endif; ?>
          <?php if ($isOffice): ?>
            <a class="btn btn-outline btn-sm" href="<?= e(APP_URL . '/api/files/identification-document.php?document_id=' . (int)$document['document_id'] . '&amp;student_id=' . (int)$profile['student_id']) ?>" target="_blank" rel="noopener">View Document</a>
          <?php else: ?>
            <a class="btn btn-outline btn-sm" href="<?= e(APP_URL . '/api/files/identification-document.php?document_id=' . (int)$document['document_id']) ?>" target="_blank" rel="noopener">View Document</a>
          <?php endif; ?>
        <?php endif; ?>
      </article>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="mt">
    <h2>Recent public activity</h2>
    <?php if (!$activity): ?>
      <p class="muted">No public Lost &amp; Found activity to show.</p>
    <?php else: ?>
      <ul class="public-activity">
        <?php foreach ($activity as $entry): ?>
          <li>
            <span>Reported a found item: <strong><?= e($entry['name']) ?></strong></span>
            <span class="tiny muted"><?= e($entry['reference_code']) ?> · <?= human_date($entry['created_at']) ?>
              · <?= e(strtolower(str_replace('_', ' ', $entry['report_status']))) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <div class="btn-row mt">
    <?php if ($canMessage): ?>
      <?php if ($messageMatchId > 0): ?>
        <a class="btn btn-primary" href="<?= APP_URL ?>/student/chat.php?found=<?= $messageReportId ?><?= $messageMatchId > 0 ? '&amp;match=' . $messageMatchId : '' ?>">Message Student</a>
      <?php elseif ($messageLostReportId): ?>
        <a class="btn btn-primary" href="<?= APP_URL ?>/student/chat.php?lost=<?= $messageLostReportId ?>">Message Student</a>
      <?php else: ?>
        <a class="btn btn-primary" href="<?= APP_URL ?>/student/chat.php?found=<?= $messageReportId ?>">Message Student</a>
      <?php endif; ?>
    <?php endif; ?>
    <?php if ($messageReportId): ?>
      <a class="btn btn-outline" href="<?= APP_URL ?>/student/browse.php?finder_id=<?= (int)$profile['user_id'] ?>">View Found Reports</a>
    <?php endif; ?>
    <?php if ($isOwner): ?>
      <a class="btn btn-outline" href="<?= APP_URL ?>/student/my-reports.php">View My Lost Reports</a>
    <?php endif; ?>
    <a class="btn btn-outline" href="<?= APP_URL ?>/student/browse.php">Close Profile</a>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
