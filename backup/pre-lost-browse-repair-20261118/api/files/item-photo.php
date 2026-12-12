<?php
/** GET /api/files/item-photo.php?ref=... — serves an authorized item photo. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_method('GET');
$U = current_user();

$reference = (string)($_GET['ref'] ?? '');
if (!preg_match('#^items/[a-f0-9]{32}\.(jpg|png|webp|gif)$#', $reference)) {
    http_response_code(400);
    exit('Invalid item photo reference.');
}

$stmt = $pdo->prepare(
    "SELECT i.kind, p.visibility, lr.reporter_user_id, fr.finder_user_id,
            fr.status AS found_status, fr.publicly_available_at,
            (SELECT COUNT(*) FROM custody_records cu
              WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY') AS active_custody_count,
            EXISTS (SELECT 1 FROM custody_records cu
                     JOIN users receiver ON receiver.user_id=cu.received_by
                     JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
                    WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
                      AND receiver_role.role_name IN ('office_a','admin')) AS authorized_custody,
            i.status AS item_status, fm.mime_type, fm.visibility AS file_visibility
       FROM item_photos p
       JOIN items i ON i.item_id=p.item_id
       JOIN file_metadata fm ON fm.file_reference=p.file_reference
       LEFT JOIN lost_reports lr ON lr.item_id=i.item_id
       LEFT JOIN found_reports fr ON fr.item_id=i.item_id
      WHERE p.file_reference=? LIMIT 1"
);
$stmt->execute([$reference]);
$photo = $stmt->fetch();
if (!$photo) {
    http_response_code(404);
    exit('Item photo not found.');
}

$isStaff = in_array($U['role_name'], ['office_a','admin'], true);
$ownerId = $photo['kind'] === 'LOST' ? $photo['reporter_user_id'] : $photo['finder_user_id'];
$isOwner = $U['role_name'] === 'student' && (int)$ownerId === (int)$U['user_id'];
$isPublicFoundPhoto = $photo['kind'] === 'FOUND'
    && $photo['visibility'] === 'PUBLIC'
    && $photo['file_visibility'] === 'PUBLIC'
    && $photo['publicly_available_at'] !== null
    && in_array($photo['found_status'], ['OPEN','MATCHED'], true)
    && (int)$photo['active_custody_count'] === 1
    && (int)$photo['authorized_custody'] === 1
    && !in_array($photo['item_status'], ['READY_FOR_RELEASE','RELEASED','RETURNED','ARCHIVED','UNCLAIMED'], true);
if (!$isStaff && !$isOwner && !$isPublicFoundPhoto) {
    audit('ACCESS_DENIED', 'item_photo', null, null, $reference);
    http_response_code(403);
    exit('Forbidden.');
}

$path = UPLOAD_PATH . '/' . $reference;
if (!is_file($path)) {
    http_response_code(404);
    exit('Item photo not found.');
}
header('Content-Type: ' . $photo['mime_type']);
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=300');
header('X-Content-Type-Options: nosniff');
readfile($path);
