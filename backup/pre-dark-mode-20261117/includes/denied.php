<?php if (!defined('SMART_CAMPUS')) { exit; } $u = current_user(); ?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Access denied · <?= APP_NAME ?></title>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head><body class="centered-page">
<main class="auth-card">
  <h1>This area is closed to your account</h1>
  <p class="muted">Your role does not include this page. If you need access, contact the Lost &amp; Found desk.</p>
  <a class="btn btn-primary" href="<?= dashboard_url($u['role_name']) ?>">Back to my dashboard</a>
</main>
</body></html>
