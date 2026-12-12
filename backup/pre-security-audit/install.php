<?php
/**
 * Controlled one-time setup helper.
 * Access is restricted to authenticated administrators only.
 * The page is intentionally disabled for anonymous visitors and should not remain
 * accessible in a live deployment after the setup phase is completed.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/middleware/role.php';

$currentUser = current_user();
$demoPassword = 'Campus@2026';
$done = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf($_POST['csrf_token'] ?? null);
    $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE email = ?");
    foreach (['admin@demo.local', 'staff@demo.local', 'student@demo.local', 'student2@demo.local'] as $email) {
        $stmt->execute([password_hash($demoPassword, PASSWORD_DEFAULT), $email]);
        $done[] = $email;
    }
    audit('SETUP_DEMO_PASSWORDS', 'install', null, null, 'admin demo password reset');
}

// Environment checks
$checks = [
    'PHP 8 or newer'            => version_compare(PHP_VERSION, '8.0.0', '>='),
    'PDO MySQL driver'          => in_array('mysql', PDO::getAvailableDrivers(), true),
    'fileinfo extension'        => extension_loaded('fileinfo'),
    'uploads/items writable'    => is_writable(UPLOAD_PATH . '/items'),
    'uploads/evidence writable' => is_writable(UPLOAD_PATH . '/evidence'),
];
$tables = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables
                             WHERE table_schema = DATABASE()")->fetchColumn();
$checks['Database tables imported (24)'] = $tables >= 24;
$pending = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE password_hash = 'NEEDS_INSTALL'")->fetchColumn();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Setup · <?= APP_NAME ?></title>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body class="centered-page">
<main class="auth-card wide">
  <h1>Smart Campus setup</h1>
  <p class="muted">Administrator-only setup for the initial demo account password reset.</p>

  <?php if ($done): ?>
    <div class="alert alert-ok">
      Demo passwords were reset for <?= count($done) ?> accounts. Password: <strong><?= e($demoPassword) ?></strong><br>
      Remove this page from the public web root once setup is complete.
    </div>
  <?php endif; ?>

  <div class="table-wrap mb">
    <table>
      <thead><tr><th>Check</th><th>Result</th></tr></thead>
      <tbody>
      <?php foreach ($checks as $label => $ok): ?>
        <tr><td><?= e($label) ?></td><td><?= $ok ? status_badge('ACTIVE') : status_badge('REJECTED') ?></td></tr>
      <?php endforeach; ?>
      <tr><td>Accounts still needing a password</td><td><?= $pending ?></td></tr>
      </tbody>
    </table>
  </div>

  <?php if ($pending || !$done): ?>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <button class="btn btn-primary" type="submit">Set demo account passwords</button>
    </form>
  <?php endif; ?>

  <p class="mt"><a href="<?= APP_URL ?>/admin/dashboard.php">Return to the admin dashboard</a></p>
</main>
</body>
</html>
