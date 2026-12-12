<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../middleware/role.php';
require_once APP_ROOT . '/includes/announcements.php';

publish_due_announcements();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) {
    http_response_code(404);
    $PAGE_TITLE = 'Announcement not found';
    require __DIR__ . '/../includes/header.php';
    echo '<div class="card empty"><h2>Announcement not found</h2><p class="muted">This announcement is unavailable.</p><a class="btn btn-primary" href="' . e(APP_URL) . '/student/announcements.php">Back to announcements</a></div>';
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$stmt = $pdo->prepare(
    "SELECT a.announcement_id, a.title, a.summary, a.content, a.category, a.priority,
            a.cover_image, a.publish_at,
            COALESCE(NULLIF(CONCAT_WS(' ', s.first_name, s.last_name), ''), u.username) AS author_name
       FROM announcements a
       JOIN users u ON u.user_id=a.author_user_id
       LEFT JOIN students s ON s.user_id=u.user_id
      WHERE a.announcement_id=? AND a.status='PUBLISHED'
        AND a.publish_at <= NOW() AND (a.expires_at IS NULL OR a.expires_at > NOW())
      LIMIT 1"
);
$stmt->execute([$id]);
$announcement = $stmt->fetch();
if (!$announcement) {
    http_response_code(404);
    $PAGE_TITLE = 'Announcement not found';
    require __DIR__ . '/../includes/header.php';
    echo '<div class="card empty"><h2>Announcement not found</h2><p class="muted">This announcement is unavailable.</p><a class="btn btn-primary" href="' . e(APP_URL) . '/student/announcements.php">Back to announcements</a></div>';
    require __DIR__ . '/../includes/footer.php';
    exit;
}
$U = current_user();
if (!empty($U['student_id'])) {
    $read = $pdo->prepare("INSERT IGNORE INTO announcement_reads (announcement_id, student_id) VALUES (?,?)");
    $read->execute([(int)$announcement['announcement_id'], (int)$U['student_id']]);
    $pdo->prepare(
        "UPDATE notifications SET read_at=NOW()
          WHERE recipient_user_id=? AND recipient_role='student'
            AND type='ANNOUNCEMENT' AND read_at IS NULL AND link=?"
    )->execute([
        (int)$U['user_id'],
        APP_URL . '/student/announcement.php?id=' . (int)$announcement['announcement_id'],
    ]);
}
$PAGE_TITLE = $announcement['title'];
require __DIR__ . '/../includes/header.php';
?>
<article class="card announcement-detail priority-<?= e(strtolower($announcement['priority'])) ?>">
  <p><a href="<?= APP_URL ?>/student/announcements.php">← Back to announcements</a></p>
  <div class="announcement-card-meta">
    <span class="announcement-category"><?= e($announcement['category']) ?></span>
    <span class="priority-badge priority-badge-<?= e(strtolower($announcement['priority'])) ?>"><?= e(ucfirst(strtolower($announcement['priority']))) ?></span>
  </div>
  <h1 class="announcement-detail-title"><?= e($announcement['title']) ?></h1>
  <p class="muted"><?= e($announcement['summary']) ?></p>
  <p class="tiny muted">Published <?= human_date($announcement['publish_at']) ?> · Posted by <?= e($announcement['author_name']) ?></p>
  <?php if ($announcement['cover_image']): ?><img class="announcement-detail-image" src="<?= e(photo_url($announcement['cover_image'])) ?>" alt=""><?php endif; ?>
  <div class="announcement-content"><?= nl2br(e($announcement['content'])) ?></div>
</article>
<?php require __DIR__ . '/../includes/footer.php'; ?>
