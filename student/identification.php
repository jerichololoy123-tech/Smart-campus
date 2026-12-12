<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$target = APP_URL . '/student/identifications.php';
$query = $_SERVER['QUERY_STRING'] ?? '';
if (is_string($query) && $query !== '') {
    $target .= '?' . $query;
}
header('Location: ' . $target, true, 308);
exit;
