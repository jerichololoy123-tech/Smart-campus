<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../middleware/role.php';
require_once APP_ROOT . '/includes/announcements.php';

publish_due_announcements();
$PAGE_TITLE = 'Announcements';
$categories = ['General', 'Lost & Found Updates', 'Campus Advisory', 'Important Notice', 'Events', 'Maintenance', 'Emergency Notice'];
$priorities = ['NORMAL', 'IMPORTANT', 'URGENT'];
$statuses = ['DRAFT', 'SCHEDULED', 'PUBLISHED', 'ARCHIVED'];
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$editing = null;
$editNotFound = false;
$viewId = filter_input(INPUT_GET, 'view', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$viewing = null;
$viewNotFound = false;
if ($editId) {
    $stmt = $pdo->prepare(
        "SELECT a.*, u.username AS author_name
           FROM announcements a JOIN users u ON u.user_id=a.author_user_id
          WHERE a.announcement_id=?"
    );
    $stmt->execute([$editId]);
    $editing = $stmt->fetch();
    if (!$editing) {
        http_response_code(404);
        $editNotFound = true;
    }
}
if ($viewId) {
    $stmt = $pdo->prepare(
        "SELECT a.*, u.username AS author_name
           FROM announcements a JOIN users u ON u.user_id=a.author_user_id
          WHERE a.announcement_id=?"
    );
    $stmt->execute([$viewId]);
    $viewing = $stmt->fetch();
    $viewNotFound = !$viewing;
}

$statusInput = $_GET['status'] ?? '';
$statusFilter = is_string($statusInput) ? strtoupper(trim($statusInput)) : '';
if (!in_array($statusFilter, ['', 'DRAFT', 'SCHEDULED', 'PUBLISHED', 'ARCHIVED'], true)) $statusFilter = '';
$searchInput = $_GET['q'] ?? '';
$search = is_string($searchInput) ? mb_substr(trim($searchInput), 0, 120) : '';
$pageInput = $_GET['page'] ?? 1;
$pageNumber = is_scalar($pageInput) ? filter_var($pageInput, FILTER_VALIDATE_INT) : false;
$page = $pageNumber !== false && $pageNumber !== null ? max(1, $pageNumber) : 1;
$perPage = 15;
$where = [];
$params = [];
if ($statusFilter !== '') {
    $where[] = 'a.status = ?';
    $params[] = $statusFilter;
}
if ($search !== '') {
    $where[] = '(a.title LIKE ? OR a.summary LIKE ? OR a.content LIKE ? OR a.category LIKE ?)';
    $term = '%' . $search . '%';
    array_push($params, $term, $term, $term, $term);
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM announcements a" . $whereSql);
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$listStmt = $pdo->prepare(
    "SELECT a.announcement_id, a.title, a.summary, a.category, a.priority, a.status,
            a.publish_at, a.created_at, a.expires_at, u.username AS author_name
       FROM announcements a JOIN users u ON u.user_id=a.author_user_id" . $whereSql .
    " ORDER BY a.created_at DESC LIMIT " . $perPage . " OFFSET " . (($page - 1) * $perPage)
);
$listStmt->execute($params);
$announcements = $listStmt->fetchAll();
$stats = array_fill_keys($statuses, 0);
foreach ($pdo->query("SELECT status, COUNT(*) AS amount FROM announcements GROUP BY status")->fetchAll() as $stat) {
    $stats[$stat['status']] = (int)$stat['amount'];
}
$imageUrl = $editing && $editing['cover_image'] ? photo_url($editing['cover_image']) : null;
$formStatus = $editing['status'] ?? 'DRAFT';
$formPublishAt = $editing && $editing['publish_at'] ? date('Y-m-d\TH:i', strtotime($editing['publish_at'])) : '';
$formExpiresAt = $editing && $editing['expires_at'] ? date('Y-m-d\TH:i', strtotime($editing['expires_at'])) : '';

require __DIR__ . '/../includes/header.php';
?>
<?php if ($editNotFound): ?>
  <div class="card empty"><h2>Announcement not found</h2>
    <p class="muted">The requested announcement may have been removed.</p>
    <a class="btn btn-primary" href="<?= APP_URL ?>/admin/announcements.php">Back to announcements</a></div>
  <?php require __DIR__ . '/../includes/footer.php'; exit; ?>
<?php endif; ?>
<?php if ($viewId): ?>
  <?php if ($viewing): ?>
    <article class="card announcement-detail priority-<?= e(strtolower($viewing['priority'])) ?>">
      <div class="card-head"><h2><?= e($viewing['title']) ?></h2>
        <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/admin/announcements.php">Close preview</a></div>
      <div class="announcement-card-meta">
        <span class="announcement-category"><?= e($viewing['category']) ?></span>
        <span class="priority-badge priority-badge-<?= e(strtolower($viewing['priority'])) ?>"><?= e(ucfirst(strtolower($viewing['priority']))) ?></span>
        <?= status_badge($viewing['status']) ?>
      </div>
      <p class="muted mt"><?= e($viewing['summary']) ?></p>
      <p class="tiny muted">Created <?= human_date($viewing['created_at']) ?> by <?= e($viewing['author_name']) ?>
        · Publication <?= $viewing['publish_at'] ? human_date($viewing['publish_at']) : 'not set' ?></p>
      <?php if ($viewing['cover_image']): ?><img class="announcement-detail-image" src="<?= e(photo_url($viewing['cover_image'])) ?>" alt=""><?php endif; ?>
      <div class="announcement-content"><?= nl2br(e($viewing['content'])) ?></div>
    </article>
  <?php else: ?>
    <div class="card empty"><h2>Announcement not found</h2><p class="muted">The requested announcement may have been removed.</p></div>
  <?php endif; ?>
<?php endif; ?>
<p class="muted">Create, publish, and manage important campus updates for students.</p>
<div class="grid grid-4 mb announcement-stats">
  <div class="stat accent"><div class="n"><?= array_sum($stats) ?></div><div class="l">Total announcements</div></div>
  <div class="stat ok"><div class="n"><?= $stats['PUBLISHED'] ?></div><div class="l">Published</div></div>
  <div class="stat"><div class="n"><?= $stats['DRAFT'] ?></div><div class="l">Drafts</div></div>
  <div class="stat warn"><div class="n"><?= $stats['SCHEDULED'] ?></div><div class="l">Scheduled</div></div>
  <div class="stat"><div class="n"><?= $stats['ARCHIVED'] ?></div><div class="l">Archived</div></div>
</div>

<section class="card announcement-form-card">
  <div class="card-head">
    <div>
      <h2><?= $editing ? 'Edit announcement' : 'Create announcement' ?></h2>
      <p class="muted tiny"><?= $editing ? 'Update the record students see when it is published.' : 'Announcements are stored centrally and appear in the Student Portal when published.' ?></p>
    </div>
    <?php if (!$editing): ?><a class="btn btn-primary" href="#announcement-form">+ Create Announcement</a>
    <?php else: ?><a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/admin/announcements.php">Cancel edit</a><?php endif; ?>
  </div>
  <form id="announcement-form" class="js-form" data-endpoint="<?= APP_URL ?>/api/announcements/manage.php" data-reload="yes" enctype="multipart/form-data" novalidate>
    <input type="hidden" name="action" value="save">
    <?php if ($editing): ?><input type="hidden" name="announcement_id" value="<?= (int)$editing['announcement_id'] ?>"><?php endif; ?>
    <div class="form-grid">
      <div class="field"><label for="announcement-title">Title</label>
        <input id="announcement-title" name="title" type="text" maxlength="255" required value="<?= e($editing['title'] ?? '') ?>"></div>
      <div class="field"><label for="announcement-category">Category</label>
        <select id="announcement-category" name="category" required>
          <?php foreach ($categories as $category): ?><option value="<?= e($category) ?>" <?= ($editing['category'] ?? 'General') === $category ? 'selected' : '' ?>><?= e($category) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label for="announcement-priority">Priority</label>
        <select id="announcement-priority" name="priority"><?php foreach ($priorities as $priority): ?>
          <option value="<?= e($priority) ?>" <?= ($editing['priority'] ?? 'NORMAL') === $priority ? 'selected' : '' ?>><?= e(ucfirst(strtolower($priority))) ?></option>
        <?php endforeach; ?></select></div>
      <div class="field"><label for="announcement-status">Publication status</label>
        <select id="announcement-status" name="status">
          <option value="DRAFT" <?= $formStatus === 'DRAFT' ? 'selected' : '' ?>>Save as draft</option>
          <option value="PUBLISHED" <?= $formStatus === 'PUBLISHED' ? 'selected' : '' ?>>Publish now</option>
          <option value="SCHEDULED" <?= $formStatus === 'SCHEDULED' ? 'selected' : '' ?>>Schedule</option>
          <?php if ($formStatus === 'ARCHIVED'): ?><option value="ARCHIVED" selected>Archived (hidden from students)</option><?php endif; ?>
        </select></div>
      <div class="field"><label for="announcement-publish-at">Publish date and time</label>
        <input id="announcement-publish-at" name="publish_at" type="datetime-local" value="<?= e($formPublishAt) ?>">
        <span class="hint">Required only when scheduling. Uses campus local time.</span></div>
      <div class="field"><label for="announcement-expires-at">Optional expiration</label>
        <input id="announcement-expires-at" name="expires_at" type="datetime-local" value="<?= e($formExpiresAt) ?>"></div>
    </div>
    <div class="field"><label for="announcement-summary">Short summary</label>
      <textarea id="announcement-summary" name="summary" rows="2" maxlength="500" required><?= e($editing['summary'] ?? '') ?></textarea></div>
    <div class="field"><label for="announcement-content">Full announcement content</label>
      <textarea id="announcement-content" name="content" rows="7" required><?= e($editing['content'] ?? '') ?></textarea>
      <span class="hint">Plain text only. HTML and scripts are displayed as text, not executed.</span></div>
    <div class="field"><label for="announcement-cover">Optional cover image</label>
      <input id="announcement-cover" name="cover_image" type="file" accept="image/jpeg,image/png,image/webp,image/gif"
        data-preview="announcementCoverSelectionPreview" data-allowed-types="image/jpeg,image/png,image/webp,image/gif"
        data-max-size-mb="<?= upload_size_limit_mb() ?>">
      <span class="tiny muted" data-file-name aria-live="polite"></span>
      <img id="announcementCoverSelectionPreview" alt="Preview of the selected announcement cover" class="announcement-cover-preview" hidden>
      <button class="btn btn-outline btn-sm mt" type="button" data-clear-file hidden>Remove selected cover</button>
      <span class="hint">JPG, PNG, WEBP, or GIF, within the configured upload size limit.</span>
      <?php if ($imageUrl): ?><div class="announcement-current-image">
        <img src="<?= e($imageUrl) ?>" alt="Current announcement cover" class="announcement-cover-preview">
        <label class="check"><input type="checkbox" name="remove_cover_image" value="1"> Remove current cover image</label>
      </div><?php endif; ?>
    </div>
    <button class="btn btn-primary" type="submit"><?= $editing ? 'Save announcement' : 'Create announcement' ?></button>
  </form>
</section>

<section class="card">
  <div class="card-head"><div><h2>All announcements</h2><p class="muted tiny"><?= $total ?> records</p></div></div>
  <form class="filters announcement-filters" method="get">
    <div class="field"><label for="announcement-search">Search title, content, or category</label>
      <input id="announcement-search" name="q" type="search" value="<?= e($search) ?>" placeholder="Search announcements"></div>
    <div class="field"><label for="announcement-filter">Status</label>
      <select id="announcement-filter" name="status"><option value="">All statuses</option>
        <?php foreach ($statuses as $status): ?><option value="<?= e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= e(ucfirst(strtolower($status))) ?></option><?php endforeach; ?>
      </select></div>
    <button class="btn btn-outline" type="submit">Apply filters</button>
  </form>
  <?php if (!$announcements): ?>
    <div class="empty"><h3>No announcements found</h3><p class="muted">Create an announcement or change your filters.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table class="announcements-table">
      <thead><tr><th>Title</th><th>Category</th><th>Author</th><th>Created</th><th>Publication</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody><?php foreach ($announcements as $announcement): ?>
        <tr>
          <td><strong><?= e($announcement['title']) ?></strong><br><span class="tiny muted"><?= e(mb_strimwidth($announcement['summary'], 0, 95, '…')) ?></span></td>
          <td><?= e($announcement['category']) ?><br><span class="badge badge-<?= $announcement['priority'] === 'URGENT' ? 'bad' : ($announcement['priority'] === 'IMPORTANT' ? 'warn' : 'muted') ?>"><?= e(ucfirst(strtolower($announcement['priority']))) ?></span></td>
          <td><?= e($announcement['author_name']) ?></td>
          <td class="tiny"><?= human_date($announcement['created_at']) ?></td>
          <td class="tiny"><?= $announcement['publish_at'] ? human_date($announcement['publish_at']) : '—' ?></td>
          <td><?= status_badge($announcement['status']) ?></td>
          <td><div class="announcement-actions">
            <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/admin/announcements.php?view=<?= (int)$announcement['announcement_id'] ?>">View</a>
            <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/admin/announcements.php?edit=<?= (int)$announcement['announcement_id'] ?>">Edit</a>
            <?php if ($announcement['status'] !== 'PUBLISHED'): ?>
              <button class="btn btn-secondary btn-sm" data-post="<?= APP_URL ?>/api/announcements/manage.php" data-payload='<?= e(json_encode(['action'=>'set_status','announcement_id'=>(int)$announcement['announcement_id'],'status'=>'PUBLISHED'])) ?>'>Publish</button>
            <?php else: ?>
              <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/announcements/manage.php" data-payload='<?= e(json_encode(['action'=>'set_status','announcement_id'=>(int)$announcement['announcement_id'],'status'=>'DRAFT'])) ?>'>Unpublish</button>
            <?php endif; ?>
            <?php if ($announcement['status'] !== 'ARCHIVED'): ?>
              <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/announcements/manage.php" data-payload='<?= e(json_encode(['action'=>'set_status','announcement_id'=>(int)$announcement['announcement_id'],'status'=>'ARCHIVED'])) ?>'>Archive</button>
            <?php endif; ?>
            <?php if ($announcement['status'] === 'DRAFT'): ?>
              <button class="btn btn-danger btn-sm" data-post="<?= APP_URL ?>/api/announcements/manage.php" data-confirm="Permanently delete this draft announcement? This cannot be undone." data-payload='<?= e(json_encode(['action'=>'delete','announcement_id'=>(int)$announcement['announcement_id']])) ?>'>Delete draft</button>
            <?php endif; ?>
          </div></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php if ($pages > 1): ?><nav class="announcement-pagination" aria-label="Announcement pages">
      <?php for ($number = 1; $number <= $pages; $number++): $query = http_build_query(array_filter(['q'=>$search,'status'=>$statusFilter,'page'=>$number], fn($value) => $value !== '' && $value !== 1)); ?>
        <a class="btn btn-sm <?= $number === $page ? 'btn-primary' : 'btn-outline' ?>" href="?<?= e($query) ?>" <?= $number === $page ? 'aria-current="page"' : '' ?>><?= $number ?></a>
      <?php endfor; ?>
    </nav><?php endif; ?>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
