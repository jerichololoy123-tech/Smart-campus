<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['staff','admin'];
require_once __DIR__ . '/../middleware/role.php';
$U = current_user();
$PAGE_TITLE = 'Office B dashboard';

$one = fn(string $sql) => (int)$pdo->query($sql)->fetchColumn();
$stats = [
  'open_lost'      => $one("SELECT COUNT(*) FROM lost_reports WHERE status='OPEN'"),
  'items_held'     => $one("SELECT COUNT(*) FROM custody_records WHERE status='IN_CUSTODY'"),
  'pending_claims' => $one("SELECT COUNT(*) FROM claims WHERE status IN ('APPROVED','READY_FOR_RELEASE')"),
  'ready'          => $one("SELECT COUNT(*) FROM claims WHERE status='READY_FOR_RELEASE'"),
  'open_matches'   => $one("SELECT COUNT(*) FROM matches WHERE status='POSSIBLE'"),
  'released_30d'   => $one("SELECT COUNT(*) FROM release_transactions WHERE released_at > DATE_SUB(NOW(), INTERVAL 30 DAY)"),
];

$queue = $pdo->query(
  "SELECT c.claim_id, c.status, c.reviewed_at, c.identity_verification_status,
          i.name AS item_name, i.reference_code,
          s.first_name, s.last_name, s.student_number
     FROM claims c
     JOIN found_reports fr ON fr.found_report_id = c.found_report_id
     JOIN items i ON i.item_id = fr.item_id
     JOIN students s ON s.user_id = c.claimant_user_id
    WHERE c.status IN ('APPROVED','READY_FOR_RELEASE')
    ORDER BY c.reviewed_at ASC LIMIT 8")->fetchAll();

$topMatches = $pdo->query(
  "SELECT m.match_id, m.score, li.name AS lost_name, fi.name AS found_name,
          fi.reference_code, s.first_name, s.last_name
     FROM matches m
     JOIN lost_reports lr ON lr.lost_report_id = m.lost_report_id
     JOIN items li ON li.item_id = lr.item_id
     JOIN found_reports fr ON fr.found_report_id = m.found_report_id
     JOIN items fi ON fi.item_id = fr.item_id
     LEFT JOIN students s ON s.user_id = lr.reporter_user_id
    WHERE m.status='POSSIBLE' ORDER BY m.score DESC LIMIT 6")->fetchAll();

$stmt = $pdo->prepare("SELECT title, message, created_at FROM notifications
                        WHERE recipient_user_id=? ORDER BY created_at DESC LIMIT 6");
$stmt->execute([$U['user_id']]);
$notes = $stmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<?php require __DIR__ . '/../includes/analytics-panel.php'; ?>
<div class="grid grid-3 mb" id="liveStats">
  <div class="stat accent"><div class="n" data-stat="open_lost"><?= $stats['open_lost'] ?></div><div class="l">Open lost reports</div></div>
  <div class="stat"><div class="n" data-stat="items_held"><?= $stats['items_held'] ?></div><div class="l">Items in custody</div></div>
  <div class="stat warn"><div class="n" data-stat="pending_claims"><?= $stats['pending_claims'] ?></div><div class="l">Approved claims for Office B</div></div>
  <div class="stat ok"><div class="n" data-stat="ready"><?= $stats['ready'] ?></div><div class="l">Ready for pickup</div></div>
  <div class="stat warn"><div class="n" data-stat="open_matches"><?= $stats['open_matches'] ?></div><div class="l">Matches to review</div></div>
  <div class="stat ok"><div class="n" data-stat="released_30d"><?= $stats['released_30d'] ?></div><div class="l">Returned in 30 days</div></div>
</div>

<div class="grid grid-2">
  <section class="card">
      <div class="card-head"><h2>Approved claims awaiting Office B checks</h2><a href="<?= APP_URL ?>/staff/claims.php">View queue</a></div>
    <?php if (!$queue): ?>
      <div class="empty"><h3>Queue is clear</h3><p class="muted">No approved claim is waiting for Office B checks.</p></div>
    <?php else: ?>
      <div class="table-wrap"><table>
        <thead><tr><th>Item</th><th>Approved claimant</th><th>Identity verification</th><th>Approved</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($queue as $c): ?>
          <tr>
            <td><?= e($c['item_name']) ?><br><span class="tiny muted"><?= e($c['reference_code']) ?></span></td>
            <td><?= e($c['first_name'] . ' ' . $c['last_name']) ?><br><span class="tiny muted"><?= e($c['student_number']) ?></span></td>
            <td><?= status_badge($c['identity_verification_status']) ?></td>
            <td class="nowrap"><?= human_date($c['reviewed_at']) ?></td>
            <td><a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/staff/claim-details.php?claim_id=<?= (int)$c['claim_id'] ?>">Open checks</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="card-head"><h2>Potential matches</h2><a href="<?= APP_URL ?>/staff/matches.php">Review all</a></div>
    <?php if (!$topMatches): ?>
      <div class="empty"><h3>No open matches</h3><p class="muted">New reports are scored automatically.</p></div>
    <?php else: foreach ($topMatches as $m): ?>
      <div style="padding:.55rem 0;border-bottom:1px solid var(--line)">
        <div style="display:flex;justify-content:space-between;gap:.6rem">
          <strong><?= e($m['found_name']) ?> <span class="tiny muted"><?= e($m['reference_code']) ?></span></strong>
          <span class="score"><?= (int)$m['score'] ?><small>/100</small></span>
        </div>
        <span class="tiny muted">Against “<?= e($m['lost_name']) ?>” reported by <?= e(trim($m['first_name'] . ' ' . $m['last_name']) ?: 'a student') ?></span>
      </div>
    <?php endforeach; endif; ?>
  </section>
</div>

<section class="card">
  <h2>Recent notifications</h2>
  <?php if (!$notes): ?><p class="muted">No alerts yet.</p><?php else: foreach ($notes as $n): ?>
    <div style="padding:.5rem 0;border-bottom:1px solid var(--line)">
      <strong><?= e($n['title']) ?></strong>
      <p class="tiny muted" style="margin:.2rem 0"><?= e($n['message']) ?> · <?= human_date($n['created_at']) ?></p>
    </div>
  <?php endforeach; endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
