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
$openReports = $count("SELECT COUNT(*) FROM lost_reports WHERE reporter_user_id=? AND status='OPEN'");
$matchCount  = $count("SELECT COUNT(*) FROM matches m JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
                        WHERE lr.reporter_user_id=? AND m.status<>'REJECTED'");
$claimCount  = $count("SELECT COUNT(*) FROM claims WHERE claimant_user_id=? AND status IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE')");
$unread      = $count("SELECT COUNT(*) FROM notifications WHERE recipient_user_id=? AND read_at IS NULL");
$readyForCollection = $count("SELECT COUNT(*) FROM handover_tasks ht JOIN claims c ON c.claim_id=ht.claim_id WHERE c.claimant_user_id=? AND c.admin_approval_status IN ('APPROVED','NOT_REQUIRED') AND ht.status='READY_FOR_COLLECTION'");
$completedReturns = $count("SELECT COUNT(*) FROM release_transactions rt JOIN claims c ON c.claim_id=rt.claim_id WHERE c.claimant_user_id=?");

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
    WHERE lr.reporter_user_id = ? AND m.status <> 'REJECTED' AND fr.status <> 'RELEASED'
    ORDER BY m.score DESC LIMIT 5");
$stmt->execute([$U['user_id']]);
$matches = $stmt->fetchAll();

$stmt = $pdo->prepare(
  "SELECT notification_id, title, message, created_at, read_at, link
     FROM notifications WHERE recipient_user_id = ? ORDER BY created_at DESC LIMIT 5");
$stmt->execute([$U['user_id']]);
$notes = $stmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<?php require __DIR__ . '/../includes/analytics-panel.php'; ?>
<div class="grid grid-3 mb" id="liveStats">
  <a class="stat accent" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/student/my-reports.php"><span class="stat-action-dot"<?= $openReports > 0 ? '' : ' hidden' ?>></span><div class="n" data-stat="open_reports"><?= $openReports ?></div><div class="l">Open lost reports</div></a>
  <a class="stat warn" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/student/my-reports.php"><span class="stat-action-dot"<?= $matchCount > 0 ? '' : ' hidden' ?>></span><div class="n" data-stat="matches"><?= $matchCount ?></div><div class="l">Possible matches</div></a>
  <a class="stat ok" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/student/my-claims.php"><span class="stat-action-dot"<?= $claimCount > 0 ? '' : ' hidden' ?>></span><div class="n" data-stat="claims"><?= $claimCount ?></div><div class="l">Claims in progress</div></a>
  <a class="stat" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/student/notifications.php"><div class="n" data-stat="unread"><?= $unread ?></div><div class="l">Unread notifications</div></a>
  <a class="stat accent" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/student/my-claims.php"><div class="n"><?= $readyForCollection ?></div><div class="l">Ready for walk-in collection</div></a>
  <a class="stat ok" style="text-decoration:none;color:inherit" href="<?= APP_URL ?>/student/my-claims.php#completed-returns"><div class="n"><?= $completedReturns ?></div><div class="l">Completed returns</div></a>
</div>

<div class="card">
  <div class="card-head"><h2>Quick actions</h2></div>
  <div class="btn-row">
    <a class="btn btn-primary" href="<?= APP_URL ?>/student/report-lost.php">Report a lost item</a>
    <a class="btn btn-secondary" href="<?= APP_URL ?>/student/report-found.php">Report a found item</a>
    <a class="btn btn-outline" href="<?= APP_URL ?>/student/browse.php">Browse found items</a>
    <a class="btn btn-outline" href="<?= APP_URL ?>/student/my-reports.php">My reports</a>
    <a class="btn btn-outline" href="<?= APP_URL ?>/student/my-claims.php">My claims</a>
    <a class="btn btn-outline" href="<?= APP_URL ?>/student/my-claims.php">Return tracking</a>
  </div>
</div>

<div class="grid grid-2">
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
      <div style="padding:.6rem 0;border-bottom:1px solid var(--line)">
        <strong><?= e($n['title']) ?></strong> <?= $n['read_at'] ? '' : '<span class="pill">new</span>' ?>
        <p class="tiny muted" style="margin:.2rem 0"><?= e($n['message']) ?></p>
        <span class="tiny muted"><?= human_date($n['created_at']) ?></span>
      </div>
    <?php endforeach; endif; ?>
  </section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
