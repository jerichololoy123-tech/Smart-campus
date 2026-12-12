<?php
/**
 * GET /api/files/evidence.php?ref=... — serves private claim evidence.
 * Only the claim owner and authorized claim reviewers may read it; the folder itself is blocked.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$U = current_user();

$ref = (string)($_GET['ref'] ?? '');
if (!preg_match('#^evidence/[a-f0-9]{32}\.(jpg|png|webp|gif|pdf)$#', $ref)) {
    http_response_code(400); exit('Bad reference');
}

$stmt = $pdo->prepare(
    "SELECT ce.claim_id, c.claimant_user_id FROM claim_evidence ce
       JOIN claims c ON c.claim_id = ce.claim_id
      WHERE ce.file_reference = ? LIMIT 1"
);
$stmt->execute([$ref]);
$row = $stmt->fetch();
if (!$row) { http_response_code(404); exit('Not found'); }

$canReviewClaims = in_array($U['role_name'], ['staff', 'admin'], true)
    && user_has_permission('claim.review');
if (!$canReviewClaims && (int)$row['claimant_user_id'] !== (int)$U['user_id']) {
    audit('ACCESS_DENIED', 'evidence', (int)$row['claim_id']);
    http_response_code(403); exit('Forbidden');
}

$path = UPLOAD_PATH . '/' . $ref;
if (!is_file($path)) { http_response_code(404); exit('Not found'); }
$finfo = new finfo(FILEINFO_MIME_TYPE);
header('Content-Type: ' . $finfo->file($path));
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
readfile($path);
