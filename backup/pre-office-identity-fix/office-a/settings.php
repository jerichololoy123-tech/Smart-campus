<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['office_a', 'admin'];
require_once __DIR__ . '/../middleware/role.php';
$U = current_user();
$PAGE_TITLE = 'Settings';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/user-settings-content.php';
require __DIR__ . '/../includes/footer.php';
