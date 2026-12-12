<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../middleware/role.php';
require_once APP_ROOT . '/includes/announcements.php';

publish_due_announcements();
$PAGE_TITLE = 'Campus announcements';
$searchInput = $_GET['q'] ?? '';
$categoryInput = $_GET['category'] ?? '';
$pageInput = $_GET['page'] ?? 1;
$pageNumber = is_scalar($pageInput) ? filter_var($pageInput, FILTER_VALIDATE_INT) : false;
$search = is_string($searchInput) ? mb_substr(trim($searchInput), 0, 120) : '';
$category = is_string($categoryInput) ? mb_substr(trim($categoryInput), 0, 80) : '';
$page = $pageNumber !== false && $pageNumber !== null ? max(1, $pageNumber) : 1;
$perPage = 12;
$U = current_user();
$where = ["a.status='PUBLISHED'", 'a.publish_at <= NOW()', '(a.expires_at IS NULL OR a.expires_at > NOW())'];
$params = [];
if ($search !== '') {
    $where[] = '(a.title LIKE ? OR a.summary LIKE ? OR a.content LIKE ? OR a.category LIKE ?)';
    $term = '%' . $search . '%';
    array_push($params, $term, $term, $term, $term);
}
if ($category !== '') {
    $where[] = 'a.category = ?';
    $params[] = $category;
}
$whereSql = implode(' AND ', $where);
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM announcements a WHERE " . $whereSql);
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$listStmt = $pdo->prepare(
    "SELECT a.announcement_id, a.title, a.summary, a.category, a.priority,
            a.cover_image, a.publish_at, r.read_at
       FROM announcements a
       LEFT JOIN announcement_reads r ON r.announcement_id=a.announcement_id AND r.student_id=?
      WHERE " . $whereSql . "
      ORDER BY a.publish_at DESC, a.announcement_id DESC
      LIMIT " . $perPage . " OFFSET " . (($page - 1) * $perPage)
);
$listStmt->execute(array_merge([(int)($U['student_id'] ?? 0)], $params));
$announcements = $listStmt->fetchAll();
$categoryStmt = $pdo->query(
    "SELECT DISTINCT category FROM announcements
      WHERE status='PUBLISHED' AND publish_at <= NOW()
        AND (expires_at IS NULL OR expires_at > NOW())
      ORDER BY category"
);
$categories = $categoryStmt->fetchAll(PDO::FETCH_COLUMN);
  $PAGE_TITLE = 'Campus announcements';

require __DIR__ . '/../includes/header.php';
?>
<p class="muted">Stay updated with the latest campus notices and important information.</p>
<section class="card">
  <form class="filters announcement-filters" method="get">
    <div class="field"><label for="announcement-search">Search announcements</label>
      <input id="announcement-search" name="q" type="search" value="<?= e($search) ?>" placeholder="Search title, content, or category"></div>
    <div class="field"><label for="announcement-category">Category</label>
      <select id="announcement-category" name="category">
        <option value="">All categories</option>
        <?php foreach ($categories as $value): ?><option value="<?= e($value) ?>" <?= $category === $value ? 'selected' : '' ?>><?= e($value) ?></option><?php endforeach; ?>
      </select></div>
    <button class="btn btn-primary" type="submit">Search</button>
  </form>
</section>

<?php if (!$announcements): ?>
  <section class="card empty"><h2>No announcements available</h2>
    <p class="muted"><?= $search || $category ? 'Try changing your search or category filter.' : 'Campus announcements will appear here when they are published.' ?></p></section>
<?php else: ?>
  <div class="announcement-cards">
    <?php foreach ($announcements as $announcement): ?>
      <article class="announcement-card priority-<?= e(strtolower($announcement['priority'])) ?>">
        <?php if ($announcement['cover_image']): ?>
          <img class="announcement-card-image" src="<?= e(photo_url($announcement['cover_image'])) ?>" alt="">
        <?php endif; ?>
        <div class="announcement-card-body">
          <div class="announcement-card-meta">
            <span class="announcement-category"><?= e($announcement['category']) ?></span>
            <span class="priority-badge priority-badge-<?= e(strtolower($announcement['priority'])) ?>"><?= e(ucfirst(strtolower($announcement['priority']))) ?></span>
            <?php if (!$announcement['read_at']): ?><span class="announcement-unread">New</span><?php endif; ?>
          </div>
          <h2><?= e($announcement['title']) ?></h2>
          <p class="muted"><?= e($announcement['summary']) ?></p>
          <div class="announcement-card-foot">
            <span class="tiny muted">Published <?= human_date($announcement['publish_at']) ?></span>
            <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/student/announcement.php?id=<?= (int)$announcement['announcement_id'] ?>">Read more</a>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
  <?php if ($pages > 1): ?><nav class="announcement-pagination" aria-label="Announcement pages">
    <?php for ($number = 1; $number <= $pages; $number++): $query = http_build_query(array_filter(['q'=>$search,'category'=>$category,'page'=>$number], fn($value) => $value !== '' && $value !== 1)); ?>
      <a class="btn btn-sm <?= $number === $page ? 'btn-primary' : 'btn-outline' ?>" href="?<?= e($query) ?>" <?= $number === $page ? 'aria-current="page"' : '' ?>><?= $number ?></a>
    <?php endfor; ?>
  </nav><?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
