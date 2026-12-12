<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['admin', 'office_a'];
require_once __DIR__ . '/../middleware/role.php';
$U = current_user();
require __DIR__ . '/../includes/notifications-center.php';
