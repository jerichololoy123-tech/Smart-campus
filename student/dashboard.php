<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../middleware/role.php';
$U = current_user();
$PAGE_TITLE = 'Welcome back, ' . explode(' ', display_name($U))[0];

$count = function (string $sql) use ($pdo, $U) {
    $st = $pdo->prepare($sql); $st->execute([$U['user_id']]); return (int)$st->fetchColumn();
};
$openReports = $count("SELECT COUNT(*) FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id
                       WHERE lr.reporter_user_id=? AND lr.status IN ('OPEN','MATCHED')
                         AND i.status IN ('REPORTED','POSSIBLE_MATCH','UNDER_REVIEW','CLAIM_PENDING')");
$totalLostReports = $count("SELECT COUNT(*) FROM lost_reports WHERE reporter_user_id=?");
$totalFoundReports = $count("SELECT COUNT(*) FROM found_reports WHERE finder_user_id=?");
$matchCount  = $count("SELECT COUNT(DISTINCT m.match_id)
                         FROM matches m
                         JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
                         JOIN found_reports fr ON fr.found_report_id=m.found_report_id
                         WHERE lr.reporter_user_id=? AND m.status IN ('POSSIBLE','CONFIRMED')
                           AND fr.status NOT IN ('REJECTED','CLOSED','RELEASED','ARCHIVED','RESOLVED')");
$claimCount  = $count("SELECT COUNT(*) FROM claims
                        WHERE claimant_user_id=? AND status IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE')");
$unread      = $count("SELECT COUNT(*) FROM notifications WHERE recipient_user_id=? AND read_at IS NULL");
$readyForCollection = $count("SELECT COUNT(DISTINCT ht.claim_id)
                               FROM handover_tasks ht JOIN claims c ON c.claim_id=ht.claim_id
                              WHERE c.claimant_user_id=? 
                                AND c.admin_approval_status IN ('APPROVED','NOT_REQUIRED')
                                AND ht.status='READY_FOR_COLLECTION'");
$completedReturns = $count("SELECT COUNT(DISTINCT rt.claim_id)
                              FROM release_transactions rt
                              JOIN claims c ON c.claim_id=rt.claim_id
                             WHERE c.claimant_user_id=? AND rt.released_at IS NOT NULL");

$stmt = $pdo->prepare(
"SELECT verification_status,verification_method,verified_at,rejection_reason,rejected_at
     FROM student_id_verifications
    WHERE student_id=?"
);
$stmt->execute([(int)$U['student_id']]);
$studentIdVerification = $stmt->fetch(PDO::FETCH_ASSOC) ?: [
  'verification_status' => 'NOT_SUBMITTED',
  'verification_method' => null,
  'verified_at' => null,
];

$stmt = $pdo->prepare(
  "SELECT m.match_id, m.score, m.status, fi.name AS found_name, fi.reference_code,
          li.name AS lost_name, fl.name AS found_location, fr.found_at, fr.found_report_id,
          (SELECT fp.file_reference FROM item_photos fp
            WHERE fp.item_id=fi.item_id AND fp.visibility='PUBLIC'
            ORDER BY fp.photo_id DESC LIMIT 1) AS found_photo
     FROM matches m
     JOIN lost_reports lr ON lr.lost_report_id = m.lost_report_id
     JOIN items li ON li.item_id = lr.item_id
     JOIN found_reports fr ON fr.found_report_id = m.found_report_id
     JOIN items fi ON fi.item_id = fr.item_id
     JOIN locations fl ON fl.location_id = fr.location_id
    WHERE lr.reporter_user_id = ? AND m.status IN ('POSSIBLE','CONFIRMED')
      AND fr.status NOT IN ('REJECTED','CLOSED','RELEASED','ARCHIVED','RESOLVED')
    ORDER BY m.score DESC LIMIT 5");
$stmt->execute([$U['user_id']]);
$matches = $stmt->fetchAll();

$stmt = $pdo->prepare(
  "SELECT notification_id, title, message, created_at, read_at, link
     FROM notifications WHERE recipient_user_id = ? ORDER BY created_at DESC LIMIT 5");
$stmt->execute([$U['user_id']]);
$notes = $stmt->fetchAll();

$stmt = $pdo->prepare(
  "SELECT lr.lost_report_id, lr.created_at, lr.status, i.name
     FROM lost_reports lr
     JOIN items i ON i.item_id = lr.item_id
    WHERE lr.reporter_user_id = ?
    ORDER BY lr.created_at DESC LIMIT 3");
$stmt->execute([$U['user_id']]);
$recentLost = $stmt->fetchAll();

$stmt = $pdo->prepare(
  "SELECT c.claim_id, c.status, c.created_at, c.admin_approval_status,
          i.name AS item_name
     FROM claims c
     JOIN found_reports fr ON fr.found_report_id = c.found_report_id
     JOIN items i ON i.item_id = fr.item_id
    WHERE c.claimant_user_id = ?
    ORDER BY c.created_at DESC LIMIT 3");
$stmt->execute([$U['user_id']]);
$recentClaims = $stmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<section class="card dashboard-section" aria-label="Student ID verification status">
  <div class="card-head"><h2>Student ID verification</h2><a href="<?= APP_URL ?>/student/profile.php">View profile</a></div>
  <?php if ($studentIdVerification['verification_status'] === 'VERIFIED'): ?>
    <span class="verified-badge">✓ Student ID Verified</span>
    <p class="tiny muted mt">Method: <?= e(str_replace('_', ' ', ucfirst(strtolower((string)$studentIdVerification['verification_method'])))) ?>
      <?= $studentIdVerification['verified_at'] ? ' · ' . e(human_date($studentIdVerification['verified_at'])) : '' ?></p>
  <?php elseif ($studentIdVerification['verification_status'] === 'REJECTED'): ?>
    <span class="review-badge">! Student ID verification was rejected</span>
    <p class="tiny muted mt">Reason: <?= e($studentIdVerification['rejection_reason'] ?: 'No reason was recorded.') ?></p>
    <p class="tiny muted mt">Correct your submitted information and resubmit from My Profile.</p>
  <?php elseif ($studentIdVerification['verification_status'] === 'REQUIRES_REVIEW'): ?>
    <span class="review-badge">! Verification requires record review</span>
    <p class="tiny muted mt">Campus Security must resolve a record discrepancy.</p>
  <?php elseif ($studentIdVerification['verification_status'] === 'NOT_SUBMITTED'): ?>
    <span class="pending-badge">○ Student ID verification has not been submitted</span>
    <p class="tiny muted mt">Upload your Student ID and Certificate of Registration from My Profile.</p>
    <a class="btn btn-primary btn-sm mt" href="<?= APP_URL ?>/student/profile.php#studentIdentificationDocumentsTitle">Complete verification</a>
  <?php else: ?>
    <span class="pending-badge">○ Waiting for Campus Security to verify your Student ID</span>
    <p class="tiny muted mt">Student Portal access requires a verified email address and Student ID verification by Campus Security.</p>
  <?php endif; ?>
</section>

<section class="dashboard-section" aria-labelledby="summary-heading">
  <div class="section-heading"><h2 id="summary-heading">Summary</h2></div>
  <div class="grid grid-3 mb" id="liveStats">
  <a class="stat accent" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/student/my-reports.php"><span class="stat-action-dot"<?= $openReports > 0 ? '' : ' hidden' ?>></span><div class="n" data-stat="open_reports"><?= $openReports ?></div><div class="l">Open lost reports</div></a>
  <a class="stat" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/student/my-reports.php"><div class="n"><?= $totalLostReports ?></div><div class="l">Total lost reports</div></a>
  <a class="stat" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/student/my-reports.php"><div class="n"><?= $totalFoundReports ?></div><div class="l">Found reports submitted</div></a>
  <a class="stat warn" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/student/my-reports.php"><span class="stat-action-dot"<?= $matchCount > 0 ? '' : ' hidden' ?>></span><div class="n" data-stat="matches"><?= $matchCount ?></div><div class="l">Possible matches</div></a>
  <a class="stat ok" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/student/my-claims.php"><span class="stat-action-dot"<?= $claimCount > 0 ? '' : ' hidden' ?>></span><div class="n" data-stat="claims"><?= $claimCount ?></div><div class="l">Claims in progress</div></a>
  <a class="stat" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/student/notifications.php"><div class="n" data-stat="unread"><?= $unread ?></div><div class="l">Unread notifications</div></a>
  <a class="stat accent" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/student/my-claims.php"><div class="n"><?= $readyForCollection ?></div><div class="l">Ready for Collection</div></a>
  <a class="stat ok" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/student/my-claims.php#completed-returns"><div class="n"><?= $completedReturns ?></div><div class="l">Completed returns</div></a>
  </div>
</section>

<section class="card dashboard-section" aria-label="Quick actions">
  <div class="card-head"><h2>Quick actions</h2></div>
  <div class="btn-row dashboard-actions">
    <a class="btn btn-primary" href="<?= APP_URL ?>/student/report-lost.php">Report a Lost Item</a>
    <a class="btn btn-secondary" href="<?= APP_URL ?>/student/report-found.php">Report a Found Item</a>
    <a class="btn btn-outline" href="<?= APP_URL ?>/student/browse.php">Browse Found Items</a>
    <a class="btn btn-outline" href="<?= APP_URL ?>/student/my-reports.php">My Reports</a>
    <a class="btn btn-outline" href="<?= APP_URL ?>/student/my-claims.php">My Claims</a>
    <a class="btn btn-outline" href="<?= APP_URL ?>/student/my-claims.php?view=tracking">Return Tracking</a>
  </div>
</section>

<section class="grid grid-2 dashboard-section" aria-label="Important student information">
  <section class="card">
    <div class="card-head"><h2>Possible matches</h2><a href="<?= APP_URL ?>/student/my-reports.php">View reports</a></div>
    <?php if (!$matches): ?>
      <div class="empty"><h3>No matches yet</h3>
        <p class="muted">Possible matches appear here when an item matching one of your reports is registered as found.</p>
        <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/student/report-lost.php">Report a lost item</a></div>
    <?php else: foreach ($matches as $m): ?>
      <article class="card" style="margin-bottom:.7rem;box-shadow:none">
        <?php if (!empty($m['found_photo'])): ?>
          <img class="claim-thumb" src="<?= e(item_photo_url($m['found_photo'])) ?>" alt="Photo of <?= e($m['found_name']) ?>" loading="lazy">
        <?php else: ?>
          <div class="claim-thumb match-photo-fallback" aria-label="No photograph available">No photo</div>
        <?php endif; ?>
        <div class="card-head" style="margin-bottom:.3rem">
          <h3><?= item_type_indicator('FOUND') ?> <?= e($m['found_name']) ?></h3>
          <span class="score"><?= (int)$m['score'] ?><small>/100</small></span>
        </div>
        <p class="tiny muted">Matches your <?= item_type_indicator('LOST') ?> report for “<?= e($m['lost_name']) ?>” · handed in at <?= e($m['found_location']) ?> on <?= human_date($m['found_at']) ?></p>
        <div class="meter"><span style="width:<?= (int)$m['score'] ?>%"></span></div>
        <div class="btn-row mt">
          <a class="btn btn-primary btn-sm" href="<?= APP_URL ?>/student/item.php?found=<?= (int)$m['found_report_id'] ?>&match=<?= (int)$m['match_id'] ?>">Review and claim</a>
        </div>
      </article>
    <?php endforeach; endif; ?>
  </section>

  <section class="card">
    <div class="card-head"><h2>Recent notifications</h2><a href="<?= APP_URL ?>/student/notifications.php">View all</a></div>
    <?php if (!$notes): ?>
      <div class="empty"><h3>No recent updates</h3><p class="muted">Updates about matches and claims will appear here.</p></div>
    <?php else: foreach ($notes as $n): ?>
      <?php $notificationLink = !empty($n['link']) ? portal_context_url((string)$n['link'], 'student') : APP_URL . '/student/notifications.php'; ?>
      <article class="dashboard-notification<?= $n['read_at'] ? ' is-read' : ' is-unread' ?>">
        <div class="dashboard-notification-copy">
          <strong><?= e($n['title']) ?></strong> <?= $n['read_at'] ? '' : '<span class="pill">Unread</span>' ?>
          <p class="tiny muted"><?= e($n['message']) ?></p>
          <span class="tiny muted"><?= human_date($n['created_at']) ?></span>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= e($notificationLink) ?>">Open</a>
      </article>
    <?php endforeach; endif; ?>
  </section>
</section>

<section class="grid grid-2 dashboard-section" aria-label="Recent report and claim activity">
  <section class="card">
    <div class="card-head"><h2>Recent lost reports</h2><a href="<?= APP_URL ?>/student/my-reports.php">View reports</a></div>
    <?php if (!$recentLost): ?>
      <p class="muted">You have not submitted a lost report yet.</p>
    <?php else: foreach ($recentLost as $report): ?>
      <div class="dashboard-recent-row">
        <div><strong><?= e($report['name']) ?></strong><span class="tiny muted"><?= human_date($report['created_at']) ?></span></div>
        <?= status_badge($report['status']) ?>
      </div>
    <?php endforeach; endif; ?>
  </section>
  <section class="card">
    <div class="card-head"><h2>Recent claim updates</h2><a href="<?= APP_URL ?>/student/my-claims.php?view=tracking">Return tracking</a></div>
    <?php if (!$recentClaims): ?>
      <p class="muted">You have not submitted an ownership claim yet.</p>
    <?php else: foreach ($recentClaims as $claim): ?>
      <div class="dashboard-recent-row">
        <div><strong><?= e($claim['item_name']) ?></strong><span class="tiny muted"><?= human_date($claim['created_at']) ?></span></div>
        <?= status_badge($claim['status']) ?>
      </div>
    <?php endforeach; endif; ?>
  </section>
</section>

<?php require __DIR__ . '/../includes/analytics-panel.php'; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
