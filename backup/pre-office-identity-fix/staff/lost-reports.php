<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['staff','admin'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Lost reports';

$status     = $_GET['status'] ?? '';
$categoryId = (int)($_GET['category_id'] ?? 0);

$sql = "SELECT lr.lost_report_id, lr.lost_at, lr.status, lr.place_detail,
               i.item_id, i.name, i.reference_code, i.brand, i.color, i.description, i.unique_marks,
               c.name AS category, l.name AS location,
               s.student_id, s.first_name, s.last_name, s.student_number,
               s.program, s.year_level, s.profile_picture,
               u.username AS reporter_username, reporter_role.role_name AS reporter_role,
               (SELECT COUNT(*) FROM matches m WHERE m.lost_report_id = lr.lost_report_id) AS match_count
          FROM lost_reports lr
          JOIN items i ON i.item_id = lr.item_id
          JOIN categories c ON c.category_id = i.category_id
          JOIN locations l ON l.location_id = lr.location_id
          LEFT JOIN students s ON s.user_id = lr.reporter_user_id
          JOIN users u ON u.user_id=lr.reporter_user_id
          JOIN roles reporter_role ON reporter_role.role_id=u.role_id
         WHERE 1=1";
$params = [];
if (in_array($status, ['OPEN','MATCHED','CLOSED','CANCELLED'], true)) { $sql .= " AND lr.status=?"; $params[] = $status; }
if ($categoryId) { $sql .= " AND i.category_id=?"; $params[] = $categoryId; }
$sql .= " ORDER BY lr.created_at DESC LIMIT 200";
$stmt = $pdo->prepare($sql); $stmt->execute($params);
$rows = $stmt->fetchAll();
$categories = $pdo->query("SELECT category_id, name FROM categories ORDER BY name")->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <form class="filters" method="get">
    <div class="field"><label for="statusSel">Status</label>
      <select id="statusSel" name="status">
        <option value="">All</option>
        <?php foreach (['OPEN','MATCHED','CLOSED','CANCELLED'] as $s): ?>
          <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst(strtolower($s)) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="field"><label for="catSel">Category</label>
      <select id="catSel" name="category_id"><option value="">All</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= (int)$c['category_id'] ?>" <?= $categoryId === (int)$c['category_id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="field"><label for="quick">Filter the table</label>
      <input type="search" id="quick" data-filter-target="#lostBody tr" data-filter-count="shownCount" placeholder="Name, student, reference"></div>
    <button class="btn btn-primary" type="submit">Apply filters</button>
  </form>
  <p class="tiny muted mt"><span id="shownCount"><?= count($rows) ?> shown</span> of <?= count($rows) ?> loaded</p>
</div>

<div class="card">
  <?php if (!$rows): ?>
    <div class="empty"><h3>No reports match those filters</h3><p class="muted">Clear the filters to see everything.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>Reference</th><th>Item</th><th>Category</th><th>Lost at</th><th data-sort>When</th><th>Reported by</th><th>Matches</th><th>Status</th><th></th></tr></thead>
      <tbody id="lostBody">
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="nowrap"><?= e($r['reference_code']) ?></td>
          <td><?= item_type_indicator('LOST') ?> <?= e($r['name']) ?><br><span class="tiny muted"><?= e(mb_strimwidth($r['description'], 0, 70, '…')) ?></span></td>
          <td><?= e($r['category']) ?></td>
          <td><?= e($r['location']) ?><?= $r['place_detail'] ? '<br><span class="tiny muted">' . e($r['place_detail']) . '</span>' : '' ?></td>
          <td class="nowrap"><?= human_date($r['lost_at']) ?></td>
          <td>
          <?php if ($r['student_id']): ?>
            <a href="<?= APP_URL ?>/student/profile-view.php?student_id=<?= (int)$r['student_id'] ?>"
               aria-label="View profile of <?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?>">
              <?php if ($r['profile_picture']): ?>
                <img class="student-avatar" src="<?= e(portal_context_url(APP_URL . '/api/files/profile-picture.php?student_id=' . (int)$r['student_id'])) ?>" alt="">
              <?php else: ?>
                <span class="student-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($r['first_name'], 0, 1) . mb_substr($r['last_name'], 0, 1))) ?></span>
              <?php endif; ?>
            </a>
            <a class="reporter-name" href="<?= APP_URL ?>/student/profile-view.php?student_id=<?= (int)$r['student_id'] ?>">
              <?= e(trim($r['first_name'] . ' ' . $r['last_name']) ?: '—') ?>
            </a><br>
            <span class="tiny muted"><?= e($r['program'] ?: 'Program not provided') ?>
              <?= $r['year_level'] ? ' · Year ' . (int)$r['year_level'] : '' ?></span><br>
            <span class="tiny muted">Student ID <?= e($r['student_number'] ?: '—') ?></span>
          <?php else: ?>
            <span>Reported by <?= $r['reporter_role'] === 'admin' ? 'Office A' : 'Office B' ?></span><br>
            <span class="tiny muted">Account <?= e($r['reporter_username']) ?></span>
          <?php endif; ?>
          </td>
          <td><?= (int)$r['match_count'] ?></td>
          <td><?= status_badge($r['status']) ?></td>
          <td class="right">
            <button class="btn btn-outline btn-sm" data-modal="detailModal"
              data-fill='<?= e(json_encode([
                 "title" => $r['name'],
                 "ref" => $r['reference_code'],
                 "marks" => $r['unique_marks'] ?: 'No private marks recorded',
                 "desc" => $r['description'],
                 "brand" => trim(($r['brand'] ?: '—') . ' / ' . ($r['color'] ?: '—')),
               ], JSON_UNESCAPED_UNICODE)) ?>'>Details</button>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
  <?php endif; ?>
</div>

<div class="modal" id="detailModal" hidden role="dialog" aria-modal="true" aria-labelledby="dmTitle">
  <h2 id="dmTitle" data-fill="title">Report</h2>
  <p class="tiny muted" data-fill="ref"></p>
  <h3>Description</h3><p data-fill="desc"></p>
  <h3>Brand / color</h3><p data-fill="brand"></p>
  <h3>Private marks given by the owner</h3><p data-fill="marks"></p>
  <p class="tiny muted">Use these to test a claimant. Never read them out before they describe the item themselves.</p>
  <div class="modal-actions"><button class="btn btn-outline" data-close-modal>Close</button></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
