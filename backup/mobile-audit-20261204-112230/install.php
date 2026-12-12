<?php
/**
 * Read-only setup checks for a local development installation.
 * This page never changes accounts or database contents.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/middleware/role.php';

$checks = [
    'PHP 8 or newer' => version_compare(PHP_VERSION, '8.0.0', '>='),
    'PDO MySQL driver' => in_array('mysql', PDO::getAvailableDrivers(), true),
    'fileinfo extension' => extension_loaded('fileinfo'),
    'uploads/items writable' => is_writable(UPLOAD_PATH . '/items'),
    'uploads/lost-items writable' => is_writable(UPLOAD_PATH . '/lost-items'),
    'uploads/found-items writable' => is_writable(UPLOAD_PATH . '/found-items'),
    'uploads/evidence writable' => is_writable(UPLOAD_PATH . '/evidence'),
];
$tables = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")
    ->fetchColumn();
$checks['Database tables imported (24)'] = $tables >= 24;
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Setup checks · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body class="centered-page">
<main class="auth-card wide">
  <h1>Smart Campus setup checks</h1>
  <p class="muted">Read-only checks for the local installation. This page does not create or reset passwords.</p>
  <div class="table-wrap mb">
    <table>
      <thead><tr><th>Check</th><th>Result</th></tr></thead>
      <tbody>
      <?php foreach ($checks as $label => $ok): ?>
        <tr><td><?= e($label) ?></td><td><?= $ok ? status_badge('ACTIVE') : status_badge('REJECTED') ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="mt"><a href="<?= APP_URL ?>/admin/dashboard.php">Return to the admin dashboard</a></p>
</main>
</body>
</html>
