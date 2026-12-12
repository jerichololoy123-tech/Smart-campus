<?php
/** GET /api/files/identification-document.php?document_id=... — authorized identification viewer. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$U = current_user();

$documentId = filter_var($_GET['document_id'] ?? null, FILTER_VALIDATE_INT);
$claimId = filter_var($_GET['claim_id'] ?? null, FILTER_VALIDATE_INT);
$studentId = filter_var($_GET['student_id'] ?? null, FILTER_VALIDATE_INT);
if ($documentId === false || $documentId < 1) {
    http_response_code(400);
    exit('Invalid document ID.');
}
if ($claimId !== false && $claimId !== null && $claimId < 1) {
    http_response_code(400);
    exit('Invalid claim ID.');
}
if ($studentId !== false && $studentId !== null && $studentId < 1) {
    http_response_code(400);
    exit('Invalid student ID.');
}

$stmt = $pdo->prepare(
    "SELECT d.document_id,d.owner_user_id,d.subject_role,d.document_type,d.file_reference,
            d.mime_type,d.status,d.visibility,d.reviewer_user_id
       FROM identification_documents d
      WHERE d.document_id=? LIMIT 1"
);
$stmt->execute([(int)$documentId]);
$document = $stmt->fetch();
if (!$document) {
    http_response_code(404);
    exit('Document not found.');
}

$isOwner = (int)$document['owner_user_id'] === (int)$U['user_id'];
$isAdmin = $U['role_name'] === 'admin' && user_has_permission('identification.manage');
$directoryVisible = $document['subject_role'] === 'security'
    && $document['document_type'] === 'SECURITY_PERSONNEL_ID'
    && $document['status'] === 'VERIFIED'
    && $document['visibility'] === 'STUDENT_DIRECTORY'
    && $U['role_name'] === 'student';
$authorizedReviewer = false;
if (in_array($U['role_name'], ['staff','security'], true)
    && user_has_permission('identification.view')) {
    if ($claimId !== false && $claimId !== null) {
        $claimStmt = $pdo->prepare(
            "SELECT 1 FROM claims c
              WHERE c.claim_id=? AND c.claimant_user_id=? LIMIT 1"
        );
        $claimStmt->execute([(int)$claimId, (int)$document['owner_user_id']]);
        $authorizedReviewer = (bool)$claimStmt->fetchColumn();
    } elseif ($studentId !== false && $studentId !== null) {
        $studentStmt = $pdo->prepare(
            "SELECT s.student_id
               FROM students s
               JOIN users u ON u.user_id=s.user_id
              WHERE s.student_id=? AND s.user_id=? AND u.status='ACTIVE'
              LIMIT 1"
        );
        $studentStmt->execute([(int)$studentId, (int)$document['owner_user_id']]);
        $validStudent = (bool)$studentStmt->fetchColumn();
        if ($validStudent && $U['role_name'] === 'security') {
            $authorizedReviewer = true;
        } elseif ($validStudent && $U['role_name'] === 'staff') {
            $linkedStmt = $pdo->prepare(
                "SELECT 1
                   FROM (
                     SELECT claimant_user_id AS owner_user_id FROM claims WHERE claimant_user_id=?
                     UNION ALL
                     SELECT reporter_user_id AS owner_user_id FROM lost_reports WHERE reporter_user_id=?
                     UNION ALL
                     SELECT finder_user_id AS owner_user_id FROM found_reports WHERE finder_user_id=?
                   ) linked LIMIT 1"
            );
            $linkedStmt->execute([
                (int)$document['owner_user_id'],
                (int)$document['owner_user_id'],
                (int)$document['owner_user_id'],
            ]);
            $authorizedReviewer = (bool)$linkedStmt->fetchColumn();
        }
    }
}
if (!$isOwner && !$isAdmin && !$directoryVisible && !$authorizedReviewer) {
    audit('IDENTIFICATION_DOCUMENT_ACCESS_DENIED', 'identification_document',
        (int)$documentId, null, 'viewer=' . (int)$U['user_id']);
    http_response_code(403);
    exit('Forbidden.');
}

$reference = (string)$document['file_reference'];
if (!preg_match('#^identifications/[a-f0-9]{32}\.(jpg|jpeg|png|webp|pdf)$#', $reference)) {
    http_response_code(404);
    exit('Document not found.');
}
$metadataStmt = $pdo->prepare(
    "SELECT mime_type,size_bytes FROM file_metadata
      WHERE file_reference=? AND owner_user_id=? LIMIT 1"
);
$metadataStmt->execute([$reference, (int)$document['owner_user_id']]);
$metadata = $metadataStmt->fetch();
$path = UPLOAD_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $reference);
if (!$metadata || !is_file($path) || !is_readable($path)) {
    http_response_code(404);
    exit('Document file unavailable.');
}
$mime = (string)$metadata['mime_type'];
if (!in_array($mime, ['image/jpeg','image/png','image/webp','application/pdf'], true)) {
    http_response_code(403);
    exit('Unsupported document type.');
}

audit('IDENTIFICATION_DOCUMENT_VIEWED', 'identification_document',
    (int)$documentId, null, 'viewer=' . (int)$U['user_id']);
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline');
readfile($path);
