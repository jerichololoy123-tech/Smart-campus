<?php
/** GET /api/files/account-avatar.php — stream the authenticated user's private profile picture. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$U = current_user();
require_method('GET');

$reference = (string)($U['profile_picture'] ?? '');
if (!preg_match('#^profiles/[a-f0-9]{32}\.(jpg|png|webp|gif)$#', $reference)) {
    http_response_code(404);
    exit('Profile picture not found.');
}
$stmt = $pdo->prepare(
    "SELECT mime_type FROM file_metadata
      WHERE file_reference=? AND visibility='PRIVATE'
        AND (owner_user_id=? OR (owner_user_id IS NULL AND ?='student'))
      LIMIT 1"
);
$stmt->execute([$reference, (int)$U['user_id'], (string)$U['role_name']]);
$mime = $stmt->fetchColumn();
$allowedMimeTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
$path = UPLOAD_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $reference);
if (!in_array($mime, $allowedMimeTypes, true) || !is_file($path)) {
    http_response_code(404);
    exit('Profile picture not found.');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($path);
