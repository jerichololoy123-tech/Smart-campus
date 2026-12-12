<?php
/** GET /api/files/message-avatar.php — stream an authorized participant or contact avatar. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/messaging.php';
require_once __DIR__ . '/../../middleware/auth.php';
$U = current_user();
require_method('GET');

$scopeRaw = $_GET['scope'] ?? '';
$scope = is_scalar($scopeRaw) ? (string)$scopeRaw : '';
$conversationRaw = $_GET['conversation_id'] ?? null;
$userRaw = $_GET['user_id'] ?? null;
$conversationId = is_scalar($conversationRaw)
    ? filter_var((string)$conversationRaw, FILTER_VALIDATE_INT)
    : false;
$targetUserId = is_scalar($userRaw) ? filter_var((string)$userRaw, FILTER_VALIDATE_INT) : false;
if ($targetUserId === false || $targetUserId < 1
    || (in_array($scope, ['directory', 'internal'], true)
        ? $conversationRaw !== null
        : ($scope !== '' || $conversationId === false || $conversationId < 1))) {
    http_response_code(400);
    exit('Invalid avatar reference.');
}

if ($scope === 'directory') {
    if (($U['role_name'] ?? '') !== 'student'
        || !user_has_permission('messages.use')
        || ($U['student_status'] ?? null) !== 'ENROLLED') {
        http_response_code(404);
        exit('Profile picture not found.');
    }
    $targetStmt = $pdo->prepare(
        "SELECT u.status AS account_status, u.email_verified_at, role.role_name,
                u.profile_picture AS account_picture,
                student.profile_picture AS student_picture, student.status AS student_status
           FROM users u
           JOIN roles role ON role.role_id=u.role_id AND role.role_name='student'
           JOIN students student ON student.user_id=u.user_id
          WHERE u.user_id=? AND u.user_id<>? AND u.status='ACTIVE'
            AND u.email_verified_at IS NOT NULL AND student.status='ENROLLED'
            AND EXISTS (
                SELECT 1 FROM role_permissions rp
                JOIN permissions permission ON permission.permission_id=rp.permission_id
                WHERE rp.role_id=u.role_id AND permission.permission_key='messages.use'
            )
            AND NOT EXISTS (
                SELECT 1 FROM user_blocks b
                 WHERE (b.blocker_user_id=? AND b.blocked_user_id=u.user_id)
                    OR (b.blocker_user_id=u.user_id AND b.blocked_user_id=?)
            )
          LIMIT 1"
    );
    $targetStmt->execute([
        (int)$targetUserId,
        (int)$U['user_id'],
        (int)$U['user_id'],
        (int)$U['user_id'],
    ]);
    $target = $targetStmt->fetch();
} elseif ($scope === 'internal') {
    if (!messaging_is_staff($U) || !user_has_permission('messages.internal')) {
        http_response_code(404);
        exit('Profile picture not found.');
    }
    $targetStmt = $pdo->prepare(
        "SELECT u.status AS account_status, role.role_name,
                u.profile_picture AS account_picture,
                NULL AS student_picture, NULL AS student_status
           FROM users u
           JOIN roles role ON role.role_id=u.role_id
          WHERE u.user_id=? AND u.status='ACTIVE'
            AND role.role_name IN ('staff','security','admin')
            AND u.user_id<>?
            AND EXISTS (
                SELECT 1 FROM role_permissions manage_rp
                JOIN permissions manage_permission
                  ON manage_permission.permission_id=manage_rp.permission_id
                WHERE manage_rp.role_id=role.role_id
                  AND manage_permission.permission_key='messages.manage'
            )
            AND EXISTS (
                SELECT 1 FROM role_permissions internal_rp
                JOIN permissions internal_permission
                  ON internal_permission.permission_id=internal_rp.permission_id
                WHERE internal_rp.role_id=role.role_id
                  AND internal_permission.permission_key='messages.internal'
            )
          LIMIT 1"
    );
    $targetStmt->execute([(int)$targetUserId, (int)$U['user_id']]);
    $target = $targetStmt->fetch();
} else {
    if (!messaging_can_access((int)$conversationId, $U)) {
        http_response_code(404);
        exit('Profile picture not found.');
    }
    $participantStmt = $pdo->prepare(
        'SELECT 1 FROM conversation_participants WHERE conversation_id=? AND user_id=? LIMIT 1'
    );
    $participantStmt->execute([(int)$conversationId, (int)$targetUserId]);
    if (!$participantStmt->fetchColumn()) {
        http_response_code(404);
        exit('Profile picture not found.');
    }

    $targetStmt = $pdo->prepare(
        "SELECT u.status AS account_status, role.role_name,
                u.profile_picture AS account_picture,
                student.profile_picture AS student_picture, student.status AS student_status
           FROM users u
           JOIN roles role ON role.role_id=u.role_id
           LEFT JOIN students student ON student.user_id=u.user_id
          WHERE u.user_id=? LIMIT 1"
    );
    $targetStmt->execute([(int)$targetUserId]);
    $target = $targetStmt->fetch();
}
if (!$target || $target['account_status'] !== 'ACTIVE'
    || ($target['role_name'] === 'student' && $target['student_status'] !== 'ENROLLED')) {
    http_response_code(404);
    exit('Profile picture not found.');
}
$reference = (string)($target['role_name'] === 'student'
    ? $target['student_picture']
    : $target['account_picture']);
if (!preg_match('#^profiles/[a-f0-9]{32}\.(jpg|png|webp|gif)$#', $reference)) {
    http_response_code(404);
    exit('Profile picture not found.');
}
$metadataStmt = $pdo->prepare(
    "SELECT mime_type FROM file_metadata
      WHERE file_reference=? AND visibility='PRIVATE'
        AND (owner_user_id=? OR (owner_user_id IS NULL AND ?='student'))
      LIMIT 1"
);
$metadataStmt->execute([$reference, (int)$targetUserId, (string)$target['role_name']]);
$mime = $metadataStmt->fetchColumn();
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
