<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['staff', 'admin'];
require_once __DIR__ . '/../middleware/role.php';
if (app_portal_context() === 'staff'
    && str_ends_with(str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '')), '/admin/reports.php')) {
    $query = $_GET;
    unset($query['portal']);
    $target = APP_URL . '/office-a/reports.php';
    if ($query) $target .= '?' . http_build_query($query);
    header('Location: ' . $target, true, 302);
    exit;
}
if (!user_has_permission('reports.view')) {
    http_response_code(403);
    require __DIR__ . '/../includes/denied.php';
    exit;
}
$PAGE_TITLE = 'Report management';

$type = strtoupper(trim((string)($_GET['type'] ?? '')));
$state = strtolower(trim((string)($_GET['state'] ?? '')));
$categoryId = max(0, (int)($_GET['category_id'] ?? 0));
$locationId = max(0, (int)($_GET['location_id'] ?? 0));
$from = trim((string)($_GET['date_from'] ?? ''));
$to = trim((string)($_GET['date_to'] ?? ''));
$search = trim((string)($_GET['q'] ?? ''));
$sort = strtolower(trim((string)($_GET['sort'] ?? 'newest')));
$page = min(10000, max(1, (int)($_GET['page'] ?? 1)));
$perPage = 25;

if (!in_array($type, ['', 'LOST', 'FOUND'], true)) $type = '';
if (!in_array($state, ['', 'pending', 'under_review', 'matched', 'available', 'resolved'], true)) $state = '';
if (!in_array($sort, ['newest', 'oldest'], true)) $sort = 'newest';
foreach ([$from, $to] as $index => $date) {
    if ($date !== '') {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            if ($index === 0) $from = '';
            else $to = '';
        }
    }
}
if ($from !== '' && $to !== '' && $from > $to) {
    [$from, $to] = [$to, $from];
}

$reportsSql = "
    SELECT 'LOST' AS report_type, lr.lost_report_id AS report_id, i.item_id, i.category_id,
           lr.location_id,
           lr.status AS report_status, i.status AS item_status, i.reference_code, i.name,
           i.description, i.brand, i.model, i.color, i.item_condition, i.unique_marks,
           c.name AS category, l.name AS location, lr.place_detail, lr.lost_at AS report_date,
           lr.created_at, s.first_name, s.last_name, s.student_number, s.program, s.year_level,
           s.student_id, u.status AS reporter_account_status, u.username AS reporter_username,
           (SELECT file_reference FROM item_photos p
             WHERE p.item_id=i.item_id LIMIT 1) AS photo,
           NULL AS publicly_available_at, 0 AS is_anonymous_reporter, 0 AS is_in_custody,
           EXISTS (SELECT 1 FROM matches m
                    WHERE m.lost_report_id=lr.lost_report_id AND m.status='CONFIRMED') AS is_matched
      FROM lost_reports lr
      JOIN items i ON i.item_id=lr.item_id
      JOIN categories c ON c.category_id=i.category_id
      JOIN locations l ON l.location_id=lr.location_id
      LEFT JOIN students s ON s.user_id=lr.reporter_user_id
      LEFT JOIN users u ON u.user_id=lr.reporter_user_id
    UNION ALL
    SELECT 'FOUND' AS report_type, fr.found_report_id AS report_id, i.item_id, i.category_id,
           fr.location_id,
           fr.status AS report_status, i.status AS item_status, i.reference_code, i.name,
           i.description, i.brand, i.model, i.color, i.item_condition, i.unique_marks,
           c.name AS category, l.name AS location, fr.place_detail, fr.found_at AS report_date,
           fr.created_at, s.first_name, s.last_name, s.student_number, s.program, s.year_level,
           s.student_id, u.status AS reporter_account_status, u.username AS reporter_username,
           (SELECT file_reference FROM item_photos p
             WHERE p.item_id=i.item_id LIMIT 1) AS photo,
           fr.publicly_available_at, fr.anonymous_reporter AS is_anonymous_reporter,
           EXISTS (SELECT 1 FROM custody_records cu
                    WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY') AS is_in_custody,
           EXISTS (SELECT 1 FROM matches m
                    WHERE m.found_report_id=fr.found_report_id AND m.status='CONFIRMED') AS is_matched
      FROM found_reports fr
      JOIN items i ON i.item_id=fr.item_id
      JOIN categories c ON c.category_id=i.category_id
      JOIN locations l ON l.location_id=fr.location_id
      LEFT JOIN students s ON s.user_id=fr.finder_user_id
      LEFT JOIN users u ON u.user_id=fr.finder_user_id";

$where = [];
$params = [];
if ($type !== '') { $where[] = 'report_type=?'; $params[] = $type; }
if ($categoryId) { $where[] = 'category_id=?'; $params[] = $categoryId; }
if ($locationId) { $where[] = 'location_id=?'; $params[] = $locationId; }
if ($search !== '') {
    $where[] = "(reference_code LIKE ? OR name LIKE ? OR first_name LIKE ? OR last_name LIKE ? OR student_number LIKE ?)";
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($from !== '') { $where[] = 'DATE(report_date)>=?'; $params[] = $from; }
if ($to !== '') { $where[] = 'DATE(report_date)<=?'; $params[] = $to; }
switch ($state) {
    case 'pending':
        $where[] = "((report_type='LOST' AND report_status='OPEN' AND item_status='REPORTED')
                     OR (report_type='FOUND' AND report_status='OPEN' AND publicly_available_at IS NULL
                         AND item_status='REPORTED'))";
        break;
    case 'under_review':
        $where[] = "item_status='UNDER_REVIEW'";
        break;
    case 'matched':
        $where[] = "(report_status='MATCHED' OR is_matched=1)";
        break;
    case 'available':
        $where[] = "report_type='FOUND' AND publicly_available_at IS NOT NULL AND is_in_custody=1
                     AND report_status IN ('OPEN','MATCHED')";
        break;
    case 'resolved':
        $where[] = "report_status IN ('CLOSED','CANCELLED','RELEASED','ARCHIVED')";
        break;
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM ($reportsSql) AS reports$whereSql");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;
$order = $sort === 'oldest' ? 'created_at ASC' : 'created_at DESC';
$stmt = $pdo->prepare(
    "SELECT * FROM ($reportsSql) AS reports$whereSql ORDER BY $order, report_id DESC LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$reports = $stmt->fetchAll();
$categories = $pdo->query("SELECT category_id,name FROM categories ORDER BY name")->fetchAll();
$locations = $pdo->query("SELECT location_id,name FROM locations ORDER BY name")->fetchAll();

$PAGE_URL = APP_URL . '/admin/reports.php';
$query = $_GET;
require __DIR__ . '/../includes/header.php';
?>
<section class="card">
  <div class="card-head"><h2>Search and filter reports</h2></div>
  <form class="filters" method="get" action="<?= e($PAGE_URL) ?>">
    <div class="field"><label for="q">Search reports</label>
      <input type="search" id="q" name="q" value="<?= e($search) ?>" placeholder="Reference, item, student number"></div>
    <div class="field"><label for="type">Report type</label>
      <select id="type" name="type">
        <option value="">All reports</option>
        <option value="LOST" <?= $type === 'LOST' ? 'selected' : '' ?>>Lost</option>
        <option value="FOUND" <?= $type === 'FOUND' ? 'selected' : '' ?>>Found</option>
      </select></div>
    <div class="field"><label for="state">Status</label>
      <select id="state" name="state">
        <option value="">All statuses</option>
        <?php foreach (['pending'=>'Pending','under_review'=>'Under review','matched'=>'Matched','available'=>'Available','resolved'=>'Resolved'] as $value=>$label): ?>
          <option value="<?= e($value) ?>" <?= $state === $value ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="field"><label for="category">Category</label>
      <select id="category" name="category_id"><option value="">All categories</option>
        <?php foreach ($categories as $category): ?>
          <option value="<?= (int)$category['category_id'] ?>" <?= $categoryId === (int)$category['category_id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="field"><label for="location">Campus location</label>
      <select id="location" name="location_id"><option value="">All locations</option>
        <?php foreach ($locations as $location): ?>
          <option value="<?= (int)$location['location_id'] ?>" <?= $locationId === (int)$location['location_id'] ? 'selected' : '' ?>><?= e($location['name']) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="field"><label for="date_from">Date from</label><input id="date_from" type="date" name="date_from" value="<?= e($from) ?>"></div>
    <div class="field"><label for="date_to">Date to</label><input id="date_to" type="date" name="date_to" value="<?= e($to) ?>"></div>
    <div class="field"><label for="sort">Sort</label>
      <select id="sort" name="sort">
        <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest first</option>
        <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest first</option>
      </select></div>
    <button class="btn btn-primary" type="submit">Apply filters</button>
    <a class="btn btn-outline" href="<?= e($PAGE_URL) ?>">Clear filters</a>
  </form>
  <p class="tiny muted mt"><?= $total ?> report<?= $total === 1 ? '' : 's' ?> found</p>
</section>

<section class="card">
  <div class="card-head">
    <div><h2>Report results</h2><p class="muted">Select “View details” to see the complete report record.</p></div>
  </div>
  <?php if (!$reports): ?>
    <div class="empty"><h3>No reports match those filters</h3><p class="muted">Try clearing one or more filters.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table class="reports-table">
      <caption class="sr-only">Filtered lost and found report results</caption>
      <thead><tr><th>Reference ID</th><th>Report type</th><th>Item name</th><th>Category</th><th>Reported by</th><th>Date lost or found</th><th>Location</th><th>Date submitted</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($reports as $report):
          $name = trim(($report['first_name'] ?? '') . ' ' . ($report['last_name'] ?? ''));
          if ($name === '') $name = (string)($report['reporter_username'] ?? '');
          $status = $report['publicly_available_at'] ? ($report['is_matched'] ? 'MATCHED' : 'PUBLISHED')
              : ($report['is_matched'] ? 'MATCHED'
              : ($report['item_status'] === 'UNDER_REVIEW' ? 'UNDER_REVIEW' : $report['report_status']));
          $photoUrl = item_photo_url($report['photo']);
          $details = [
              'title' => $report['name'], 'ref' => $report['reference_code'],
              'type' => $report['report_type'], 'description' => $report['description'],
              'brand' => $report['brand'] ?: '—', 'model' => $report['model'] ?: '—',
              'color' => $report['color'] ?: '—', 'condition' => $report['item_condition'] ?: '—',
              'date' => human_date($report['report_date']), 'location' => $report['location'],
              'place' => $report['place_detail'] ?: '—', 'marks' => $report['unique_marks'] ?: 'None recorded',
              'reporter' => $name ?: '—', 'student_number' => $report['student_number'] ?: '—',
              'program' => $report['program'] ?: '—', 'year_level' => $report['year_level'] ?: '—',
              'submitted' => human_date($report['created_at']), 'photo' => $photoUrl ?: '',
              'status' => $status,
              'custody' => $report['is_in_custody'] ? 'Physically received' : 'Not received',
              'availability' => $report['publicly_available_at'] ? 'Available to students' : 'Not public',
          ];
      ?>
        <tr>
          <td class="nowrap"><?= e($report['reference_code']) ?></td>
          <td><?= item_type_indicator($report['report_type']) ?></td>
          <td><?= e($report['name']) ?></td>
          <td><?= e($report['category']) ?></td>
          <td>
            <?php if ($report['student_id']): ?>
              <a class="reporter-name" href="<?= APP_URL ?>/student/profile-view.php?student_id=<?= (int)$report['student_id'] ?>"><?= e($name ?: 'Student') ?></a>
              <br><span class="tiny muted"><?= e($report['program'] ?: 'Program not provided') ?>
                <?= $report['year_level'] ? ' · Year ' . (int)$report['year_level'] : '' ?></span>
              <?php if ($report['student_number']): ?><br><span class="tiny muted">Student ID <?= e($report['student_number']) ?></span><?php endif; ?>
              <br><a class="tiny" href="<?= e($PAGE_URL . '?' . http_build_query(['q' => $report['student_number']])) ?>">View reports by student</a>
            <?php else: ?>
              <?= e($name ?: '—') ?>
            <?php endif; ?>
          </td>
          <td class="nowrap"><?= human_date($report['report_date']) ?></td>
          <td><?= e($report['location']) ?></td>
          <td class="nowrap"><?= human_date($report['created_at']) ?></td>
          <td><?= status_badge($status) ?></td>
          <td class="right nowrap">
            <button class="btn btn-outline btn-sm" data-modal="reportDetailModal"
              data-fill='<?= e(json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>'>View details</button>
            <?php if ($report['student_id']
                && $report['reporter_account_status'] === 'ACTIVE'
                && ($report['report_type'] === 'LOST' || (int)$report['is_anonymous_reporter'] === 0)
                && in_array($report['report_status'], ['OPEN','MATCHED'], true)): ?>
              <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/admin/messages.php?case_type=<?= $report['report_type'] === 'LOST' ? 'LOST_REPORT' : 'FOUND_REPORT' ?>&amp;case_id=<?= (int)$report['report_id'] ?>">Message Reporter</a>
            <?php endif; ?>
            <?php if ($U['role_name'] === 'staff' && $report['report_type'] === 'LOST' && $report['item_status'] !== 'UNDER_REVIEW'
                && in_array($report['report_status'], ['OPEN','MATCHED'], true)): ?>
              <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/reports/manage.php"
                data-payload='<?= e(json_encode(['action'=>'review_lost','report_id'=>(int)$report['report_id']])) ?>'>Review</button>
            <?php elseif ($report['report_type'] === 'FOUND' && $report['report_status'] === 'OPEN'): ?>
              <span class="tiny muted">Physical handling: Campus Security Office</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php if ($pages > 1): ?>
      <div class="btn-row mt">
        <?php if ($page > 1): $query['page'] = $page - 1; ?>
          <a class="btn btn-outline btn-sm" href="<?= e($PAGE_URL . '?' . http_build_query($query)) ?>">Previous</a>
        <?php endif; ?>
        <span class="tiny muted">Page <?= $page ?> of <?= $pages ?></span>
        <?php if ($page < $pages): $query['page'] = $page + 1; ?>
          <a class="btn btn-outline btn-sm" href="<?= e($PAGE_URL . '?' . http_build_query($query)) ?>">Next</a>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</section>

<div class="modal" id="reportDetailModal" hidden role="dialog" aria-modal="true" aria-labelledby="reportDetailTitle">
  <h2 id="reportDetailTitle" data-fill="title">Report details</h2>
  <p class="tiny muted"><span data-fill="type"></span> · <span data-fill="ref"></span></p>
  <img data-fill-image="photo" alt="Reported item" style="max-width:100%;max-height:260px;border-radius:var(--radius)" hidden>
  <p><strong>Description:</strong> <span data-fill="description"></span></p>
  <p><strong>Brand / model:</strong> <span data-fill="brand"></span> / <span data-fill="model"></span></p>
  <p><strong>Color:</strong> <span data-fill="color"></span> · <strong>Condition:</strong> <span data-fill="condition"></span></p>
  <p><strong>Lost / found:</strong> <span data-fill="date"></span></p>
  <p><strong>Location:</strong> <span data-fill="location"></span> · <span data-fill="place"></span></p>
  <p><strong>Reporter:</strong> <span data-fill="reporter"></span> · <span data-fill="student_number"></span></p>
  <p><strong>Submitted:</strong> <span data-fill="submitted"></span> · <strong>Status:</strong> <span data-fill="status"></span></p>
  <p><strong>Custody:</strong> <span data-fill="custody"></span> · <strong>Browse visibility:</strong> <span data-fill="availability"></span></p>
  <h3>Private ownership marks</h3><p data-fill="marks"></p>
  <div class="modal-actions"><button class="btn btn-outline" data-close-modal>Close</button></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
