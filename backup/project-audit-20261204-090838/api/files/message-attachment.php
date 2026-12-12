<?php
/** GET /api/files/message-attachment.php?attachment_id=... — stream an authorized private attachment. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/messaging.php';
require_once __DIR__ . '/../../middleware/auth.php';
$U = current_user();
require_method('GET');

$rawId = $_GET['attachment_id'] ?? null;
$attachmentId = is_scalar($rawId) ? filter_var((string)$rawId, FILTER_VALIDATE_INT) : false;
if ($attachmentId === false || $attachmentId < 1) {
    http_response_code(400);
    exit('Invalid attachment ID.');
}
$stmt = $pdo->prepare(
    "SELECT attachment.file_reference, attachment.original_name, attachment.mime_type,
            message.conversation_id, metadata.visibility
       FROM message_attachments attachment
       JOIN messages message ON message.message_id=attachment.message_id
       JOIN file_metadata metadata ON metadata.file_reference=attachment.file_reference
       WHERE attachment.attachment_id=? AND message.deleted_at IS NULL
         AND NOT EXISTS (
           SELECT 1 FROM message_user_visibility visibility
            WHERE visibility.message_id=message.message_id
              AND visibility.user_id=?
         )
       LIMIT 1"
);
$stmt->execute([(int)$attachmentId, (int)$U['user_id']]);
$attachment = $stmt->fetch();
if (!$attachment || $attachment['visibility'] !== 'PRIVATE'
    || !messaging_can_access((int)$attachment['conversation_id'], $U)) {
    audit('ACCESS_DENIED', 'message_attachment', (int)$attachmentId);
    http_response_code(404);
    exit('Attachment not found.');
}
$reference = (string)$attachment['file_reference'];
if (!preg_match('#^messages/[a-f0-9]{32}\.(jpg|png|webp|pdf)$#', $reference)) {
    error_log('message-attachment: invalid stored reference for attachment ' . (int)$attachmentId);
    http_response_code(404);
    exit('Attachment not found.');
}
$path = UPLOAD_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $reference);
if (!is_file($path)) {
    http_response_code(404);
    exit('Attachment not found.');
}
$mimeTypes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
if (!in_array($attachment['mime_type'], $mimeTypes, true)) {
    http_response_code(404);
    exit('Attachment not found.');
}
$downloadName = preg_replace('/[\r\n"\\\\]/', '_', (string)$attachment['original_name']);
header('Content-Type: ' . $attachment['mime_type']);
header('Content-Length: ' . filesize($path));
$inlineImage = is_string($_GET['inline'] ?? null) && $_GET['inline'] === '1'
    && str_starts_with((string)$attachment['mime_type'], 'image/');
header('Content-Disposition: ' . ($inlineImage ? 'inline' : 'attachment')
    . '; filename="' . ($downloadName ?: 'attachment') . '"');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($path);
