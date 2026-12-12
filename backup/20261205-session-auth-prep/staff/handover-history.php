<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['security'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Handover history';

$q = trim((string)($_GET['q'] ?? ''));
$from = trim((string)($_GET['from'] ?? ''));
$to = trim((string)($_GET['to'] ?? ''));
$validDate = static function (string $value): bool {
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
};
if (!$validDate($from)) $from = '';
if (!$validDate($to)) $to = '';
$page = min(10000, max(1, (int)($_GET['page'] ?? 1)));
$perPage = 25;

$where = ' WHERE 1=1';
$params = [];
if ($from !== '') { $where .= ' AND rt.released_at >= ?'; $params[] = $from . ' 00:00:00'; }
if ($to !== '') { $where .= ' AND rt.released_at < DATE_ADD(?, INTERVAL 1 DAY)'; $params[] = $to; }
if ($q !== '') {
    $where .= " AND (CAST(rt.release_id AS CHAR) LIKE ? OR CAST(rt.claim_id AS CHAR) LIKE ?
        OR i.name LIKE ? OR s.first_name LIKE ? OR s.last_name LIKE ? OR s.student_number LIKE ?
        OR u.username LIKE ?)";
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like, $like, $like);
}
$fromSql = " FROM release_transactions rt
    JOIN items i ON i.item_id=rt.item_id
    JOIN students s ON s.student_id=rt.student_id
    JOIN users u ON u.user_id=rt.staff_user_id";
$countStmt = $pdo->prepare('SELECT COUNT(*)' . $fromSql . $where);
$countStmt->execute($params);
$totalRows = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$stmt = $pdo->prepare(
    "SELECT rt.release_id, rt.claim_id, rt.item_id, rt.released_at, rt.remarks,
            i.name AS item_name, i.reference_code, s.first_name, s.last_name, s.student_number,
            u.username AS officer,
            (SELECT iv.result FROM identity_verifications iv
              JOIN users iu ON iu.user_id=iv.verifier_user_id JOIN roles ir ON ir.role_id=iu.role_id
              WHERE iv.claim_id=rt.claim_id AND ir.role_name='security' ORDER BY iv.verified_at DESC LIMIT 1) AS identity_result,
            (SELECT iv.result FROM item_verifications iv
              JOIN users iu ON iu.user_id=iv.verifier_user_id JOIN roles ir ON ir.role_id=iu.role_id
              WHERE iv.claim_id=rt.claim_id AND ir.role_name='security'
              ORDER BY iv.verified_at DESC, iv.item_verification_id DESC LIMIT 1) AS item_result"
    . $fromSql . $where . " ORDER BY rt.released_at DESC LIMIT $perPage OFFSET " . (($page - 1) * $perPage)
);
$stmt->execute($params);
$records = $stmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<section class="card">
  <h2>Search saved handovers</h2>
  <form method="get" class="filters">
    <div class="field"><label for="q">Transaction, claim, item, student, or officer</label>
      <input id="q" name="q" value="<?= e($q) ?>"></div>
    <div class="field"><label for="from">From</label><input id="from" type="date" name="from" value="<?= e($from) ?>"></div>
    <div class="field"><label for="to">Through</label><input id="to" type="date" name="to" value="<?= e($to) ?>"></div>
    <button class="btn btn-primary" type="submit">Filter</button>
    <?php if ($q !== '' || $from !== '' || $to !== ''): ?><a class="btn btn-outline" href="<?= APP_URL ?>/staff/handover-history.php">Clear</a><?php endif; ?>
  </form>
</section>
<section class="card">
  <?php if (!$records): ?><div class="empty"><h2>No handover records found</h2><p class="muted">Only saved physical transfers appear here.</p></div><?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>Transaction</th><th>Claim</th><th>Item</th><th>Student</th><th>Officer</th><th>Verification</th><th>When</th><th>Record</th></tr></thead>
      <tbody><?php foreach ($records as $r): ?>
        <tr><td class="nowrap">REL-<?= str_pad((string)$r['release_id'], 6, '0', STR_PAD_LEFT) ?></td>
          <td class="nowrap"><?= e(claim_reference((int)$r['claim_id'])) ?></td>
          <td><?= e($r['item_name']) ?><br><span class="tiny muted"><?= e($r['reference_code']) ?> · ID <?= (int)$r['item_id'] ?></span></td>
          <td><?= e($r['first_name'] . ' ' . $r['last_name']) ?><br><span class="tiny muted"><?= e($r['student_number']) ?></span></td>
          <td><?= e($r['officer']) ?></td>
          <td>Identity <?= e($r['identity_result'] ?: 'Not recorded') ?><br>Item <?= e($r['item_result'] ?: 'Not recorded') ?></td>
          <td class="nowrap"><?= human_date($r['released_at']) ?></td>
          <td><a href="<?= APP_URL ?>/staff/receipt.php?release_id=<?= (int)$r['release_id'] ?>">View / print</a></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php if ($totalPages > 1):
      $pageQuery = $_GET;
    ?>
      <div class="btn-row mt">
        <?php if ($page > 1): $pageQuery['page'] = $page - 1; ?><a class="btn btn-outline btn-sm" href="?<?= e(http_build_query($pageQuery)) ?>">Previous</a><?php endif; ?>
        <span class="tiny muted">Page <?= $page ?> of <?= $totalPages ?> · <?= $totalRows ?> records</span>
        <?php if ($page < $totalPages): $pageQuery['page'] = $page + 1; ?><a class="btn btn-outline btn-sm" href="?<?= e(http_build_query($pageQuery)) ?>">Next</a><?php endif; ?>
      </div>
    <?php else: ?><p class="tiny muted mt"><?= $totalRows ?> saved handover<?= $totalRows === 1 ? '' : 's' ?>.</p><?php endif; ?>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
