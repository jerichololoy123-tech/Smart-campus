<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = current_user();
if ($user) {
    header('Location: ' . dashboard_url((string)$user['role_name']));
    exit;
}

header('Location: ' . APP_URL . '/login.php');
exit;
