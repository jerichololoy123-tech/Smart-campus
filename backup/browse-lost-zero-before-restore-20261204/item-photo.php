<?php
/** GET /api/files/item-photo.php?ref=... — serves an authorized item photo. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_method('GET');
$U = current_user();

$reference = (string)($_GET['ref'] ?? '');
if (!preg_match('#^(items|lost-items|found-items)/[a-f0-9]{32}\.(jpg|jpeg|png|webp|gif)$#', $reference)) {
    http_response_code(400);
    exit('Invalid item photo reference.');
}

$stmt = $pdo->prepare(
    "SELECT i.item_id, i.kind, p.visibility, lr.reporter_user_id, lr.status AS lost_status,
            lr.student_visible AS lost_student_visible, lr.review_status AS lost_review_status, fr.finder_user_id,
            fr.status AS found_status, fr.publicly_available_at,
            (SELECT COUNT(*) FROM custody_records cu
              WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY') AS active_custody_count,
            EXISTS (SELECT 1 FROM custody_records cu
                     JOIN users receiver ON receiver.user_id=cu.received_by
                     JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
                    WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
                      AND receiver_role.role_name='staff') AS authorized_custody,
            i.status AS item_status,
            fm.mime_type, fm.visibility AS file_visibility
       FROM item_photos p
       JOIN items i ON i.item_id=p.item_id
       LEFT JOIN file_metadata fm ON fm.file_reference=p.file_reference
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

$isStaff = in_array($U['role_name'], ['staff','security','admin'], true);
$ownerId = $photo['kind'] === 'LOST' ? $photo['reporter_user_id'] : $photo['finder_user_id'];
$isOwner = $U['role_name'] === 'student' && (int)$ownerId === (int)$U['user_id'];
$isConfirmedMatchViewer = false;
if ($U['role_name'] === 'student' && $photo['kind'] === 'FOUND') {
    $matchStmt = $pdo->prepare(
        "SELECT 1
           FROM matches m
           JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
           JOIN found_reports fr ON fr.found_report_id=m.found_report_id
          WHERE fr.item_id=? AND lr.reporter_user_id=? AND m.status='CONFIRMED'
          LIMIT 1"
    );
    $matchStmt->execute([(int)$photo['item_id'], (int)$U['user_id']]);
    $isConfirmedMatchViewer = (bool)$matchStmt->fetchColumn();
}
$isPublicFoundPhoto = $photo['kind'] === 'FOUND'
    && $photo['visibility'] === 'PUBLIC'
    && $photo['file_visibility'] === 'PUBLIC'
    && (
        $photo['publicly_available_at'] !== null
        || $isConfirmedMatchViewer
    )
    && in_array($photo['found_status'], ['OPEN','MATCHED'], true)
    && (int)$photo['active_custody_count'] === 1
    && (int)$photo['authorized_custody'] === 1
    && !in_array($photo['item_status'], ['READY_FOR_RELEASE','RELEASED','RETURNED','ARCHIVED','UNCLAIMED'], true);
$lostReporterActive = false;
if ($photo['kind'] === 'LOST') {
    $reporterCheck = $pdo->prepare(
        "SELECT 1 FROM users u JOIN students s ON s.user_id=u.user_id
          WHERE u.user_id=? AND u.status='ACTIVE' AND u.email_verified_at IS NOT NULL AND s.status='ENROLLED'"
    );
    $reporterCheck->execute([(int)$photo['reporter_user_id']]);
    $lostReporterActive = (bool)$reporterCheck->fetchColumn();
}
$isPublicLostPhoto = $U['role_name'] === 'student'
    && $photo['kind'] === 'LOST'
    && $photo['visibility'] === 'PUBLIC'
    && $photo['file_visibility'] === 'PUBLIC'
    && (int)$photo['lost_student_visible'] === 1
    && $photo['lost_review_status'] === 'VERIFIED'
    && in_array($photo['lost_status'], ['OPEN','MATCHED'], true)
    && in_array($photo['item_status'], ['REPORTED','POSSIBLE_MATCH','UNDER_REVIEW','CLAIM_PENDING'], true)
    && $lostReporterActive;
if (!$isStaff && !$isOwner && !$isPublicFoundPhoto && !$isPublicLostPhoto) {
    audit('ACCESS_DENIED', 'item_photo', null, null, $reference);
    http_response_code(403);
    exit('Forbidden.');
}

$path = UPLOAD_PATH . '/' . $reference;
if (!is_file($path)) {
    error_log('Missing item photograph file: ' . $reference);
    http_response_code(404);
    exit('Photograph unavailable.');
}
if (empty($photo['mime_type'])) {
    $photo['mime_type'] = match (strtolower(pathinfo($reference, PATHINFO_EXTENSION))) {
        'jpg', 'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        default => 'application/octet-stream',
    };
}
header('Content-Type: ' . $photo['mime_type']);
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
readfile($path);
