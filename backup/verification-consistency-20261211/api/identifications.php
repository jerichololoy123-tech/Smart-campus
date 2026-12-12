<?php
/** Identification document upload, review, listing and visibility operations. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$U = current_user();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $method === 'POST'
    ? (string)(request_input()['action'] ?? '')
    : (string)($_GET['action'] ?? 'mine');

if ($method === 'GET') {
    if ($action === 'directory') {
        if ($U['role_name'] !== 'student') {
            json_response(['ok' => false, 'error' => 'Forbidden.'], 403);
        }
        $stmt = $pdo->prepare(
            "SELECT u.user_id,u.display_name,u.profile_picture,u.status AS account_status,
                    d.document_id,d.document_type,d.file_reference,d.reviewed_at,d.verification_notes
               FROM users u
               JOIN roles r ON r.role_id=u.role_id
               JOIN identification_documents d
                 ON d.owner_user_id=u.user_id
                AND d.is_current=1
                AND d.status='VERIFIED'
                AND d.visibility='STUDENT_DIRECTORY'
                AND d.document_type='SECURITY_PERSONNEL_ID'
              WHERE r.role_name='security' AND u.status='ACTIVE'
              ORDER BY u.display_name,u.username"
        );
        $stmt->execute();
        json_response(['ok' => true, 'officers' => $stmt->fetchAll()]);
    }

    if ($action === 'admin' || $action === 'review') {
        if ($U['role_name'] !== 'admin' || !user_has_permission('identification.manage')) {
            json_response(['ok' => false, 'error' => 'Forbidden.'], 403);
        }
        $q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 120);
        $filter = strtolower(trim((string)($_GET['filter'] ?? 'all')));
        $allowedFilters = ['all','pending','under_review','verified','rejected','resubmission','missing'];
        if (!in_array($filter, $allowedFilters, true)) $filter = 'all';
        $where = ['1=1'];
        $params = [];
        if ($q !== '') {
            $where[] = '(LOWER(u.username) LIKE ? OR LOWER(u.display_name) LIKE ? OR LOWER(u.email) LIKE ? OR LOWER(s.student_number) LIKE ?)';
            $like = '%' . mb_strtolower($q) . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if ($filter === 'pending') $where[] = "d.status='PENDING'";
        if ($filter === 'under_review') $where[] = "d.status='UNDER_REVIEW'";
        if ($filter === 'verified') $where[] = "d.status='VERIFIED'";
        if ($filter === 'rejected') $where[] = "d.status='REJECTED'";
        if ($filter === 'resubmission') $where[] = "d.status='REQUIRES_RESUBMISSION'";
        if ($filter === 'missing') $where[] = 'd.document_id IS NULL';
        $role = trim((string)($_GET['role'] ?? 'student'));
        if (!in_array($role, ['student','security'], true)) $role = 'student';
        $where[] = 'r.role_name=?';
        $params[] = $role;
        $sql = "SELECT d.document_id,d.owner_user_id,d.document_type,d.file_reference,d.original_name,
                       d.status,d.visibility,d.submitted_at,d.reviewed_at,d.reviewer_user_id,
                       d.rejection_reason,d.verification_notes,
                       u.username,u.display_name,u.email,u.status AS account_status,
                       s.student_id,s.student_number,
                       reviewer.username AS reviewer_username
                  FROM users u
                  JOIN roles r ON r.role_id=u.role_id
                  LEFT JOIN students s ON s.user_id=u.user_id
                  LEFT JOIN identification_documents d
                    ON d.owner_user_id=u.user_id AND d.is_current=1
                  LEFT JOIN users reviewer ON reviewer.user_id=d.reviewer_user_id
                 WHERE " . implode(' AND ', $where) . "
                 ORDER BY d.submitted_at DESC,u.display_name,u.username LIMIT 300";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        json_response(['ok' => true, 'documents' => $stmt->fetchAll()]);
    }

    if ($action === 'mine') {
        $role = $U['role_name'];
        if (!in_array($role, ['student','security'], true)) {
            json_response(['ok' => false, 'error' => 'Forbidden.'], 403);
        }
        $stmt = $pdo->prepare(
            "SELECT d.*,
                    reviewer.username AS reviewer_username
               FROM identification_documents d
               LEFT JOIN users reviewer ON reviewer.user_id=d.reviewer_user_id
              WHERE d.owner_user_id=? AND d.is_current=1
              ORDER BY d.document_type,d.submitted_at DESC"
        );
        $stmt->execute([(int)$U['user_id']]);
        json_response(['ok' => true, 'documents' => $stmt->fetchAll()]);
    }

    json_response(['ok' => false, 'error' => 'Choose a valid identification action.'], 400);
}

require_method('POST');
$in = request_input();
require_csrf(is_string($in['csrf_token'] ?? null) ? $in['csrf_token'] : null);

if ($action === 'upload') {
    if (!in_array($U['role_name'], ['student','security'], true)) {
        json_response(['ok' => false, 'error' => 'Your role cannot upload identification documents.'], 403);
    }
    $documentType = strtoupper(trim((string)($in['document_type'] ?? '')));
    if ($documentType === 'CERTIFICATE_OF_REGISTRATION') {
        $documentType = 'COR';
    }
    $allowedTypes = $U['role_name'] === 'student'
        ? ['STUDENT_ID_FRONT','STUDENT_ID_BACK','COR']
        : ['SECURITY_PERSONNEL_ID','SECURITY_AUTHORIZATION','SECURITY_SUPPORTING'];
    if (!in_array($documentType, $allowedTypes, true)) {
        json_response(['ok' => false, 'error' => 'Choose a valid document type.'], 422);
    }
    $academicYear = trim((string)($in['academic_year'] ?? ''));
    $semester = trim((string)($in['semester'] ?? ''));
    if ($documentType === 'COR') {
        if (!preg_match('/^\d{4}-\d{4}$/', $academicYear)) {
            json_response(['ok' => false, 'error' => 'Enter the academic year, for example 2026-2027.'], 422);
        }
        if (!in_array($semester, ['First Semester','Second Semester','Summer'], true)) {
            json_response(['ok' => false, 'error' => 'Choose a valid semester.'], 422);
        }
    } else {
        $academicYear = '';
        $semester = '';
    }

    if (isset($_FILES['document']) && is_array($_FILES['document'])
        && (int)($_FILES['document']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $uploadedFile = $_FILES['document'];
        $tmpName = $uploadedFile['tmp_name'] ?? '';
        if (is_string($tmpName) && is_uploaded_file($tmpName) && class_exists('finfo')) {
            $uploadedMime = (new finfo(FILEINFO_MIME_TYPE))->file($tmpName);
            $allowedMimeTypes = $documentType === 'COR'
                ? ['image/jpeg','image/png','image/webp','application/pdf']
                : ['image/jpeg','image/png','image/webp'];
            if (!in_array($uploadedMime, $allowedMimeTypes, true)) {
                json_response([
                    'ok' => false,
                    'error' => $documentType === 'COR'
                        ? 'Choose a JPG, PNG, WEBP image or PDF document.'
                        : 'Student ID documents must be JPG, PNG, or WEBP images.',
                ], 422);
            }
        }
    }

    $newReference = null;
    try {
        $pdo->beginTransaction();
        $newReference = store_upload('document', 'identifications', 'PRIVATE', (int)$U['user_id']);
        if ($newReference === null) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Choose a document to upload.'], 422);
        }
        $oldStmt = $pdo->prepare(
            "SELECT document_id,status FROM identification_documents
              WHERE owner_user_id=? AND document_type=? AND is_current=1
              LIMIT 1 FOR UPDATE"
        );
        $oldStmt->execute([(int)$U['user_id'], $documentType]);
        $oldDocument = $oldStmt->fetch(PDO::FETCH_ASSOC);
        $oldDocumentId = (int)($oldDocument['document_id'] ?? 0);
        $oldStatus = (string)($oldDocument['status'] ?? '');
        if ($oldDocumentId > 0 && in_array($oldStatus, ['PENDING','UPLOADED','UNDER_REVIEW'], true)) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'This document is still pending or under review. Wait for the reviewer decision before replacing it.'], 409);
        }
        if ($oldDocumentId > 0) {
            $pdo->prepare(
                "UPDATE identification_documents
                    SET status='SUPERSEDED',is_current=0,updated_at=NOW()
                  WHERE document_id=?"
            )->execute([$oldDocumentId]);
            $pdo->prepare(
                "INSERT INTO identification_document_history
                    (document_id,owner_user_id,actor_user_id,action,old_status,new_status,note)
                 VALUES (?,?,?,?,?,?,?)"
            )->execute([
                $oldDocumentId, (int)$U['user_id'], (int)$U['user_id'],
                'DOCUMENT_SUPERSEDED', $oldStatus, 'SUPERSEDED',
                'A replacement document was submitted and became current.',
            ]);
        }
        $insert = $pdo->prepare(
            "INSERT INTO identification_documents
                (owner_user_id,subject_role,document_type,file_reference,original_name,mime_type,size_bytes,
                 academic_year,semester,status,visibility,submitted_at,replacement_of,is_current)
             VALUES (?,?,?,?,?,?,?,?,?, 'PENDING','PRIVATE',NOW(),?,1)"
        );
        $file = $_FILES['document'] ?? [];
        $insert->execute([
            (int)$U['user_id'], $U['role_name'], $documentType, $newReference,
            mb_substr((string)($file['name'] ?? 'document'), 0, 255),
            (string)(new finfo(FILEINFO_MIME_TYPE))->file(UPLOAD_PATH . '/' . $newReference),
            (int)($file['size'] ?? 0),
            $academicYear ?: null,
            $semester ?: null,
            $oldDocumentId > 0 ? $oldDocumentId : null,
        ]);
        $documentId = (int)$pdo->lastInsertId();
        $pdo->prepare(
            "INSERT INTO identification_document_history
                (document_id,owner_user_id,actor_user_id,action,old_status,new_status,note)
             VALUES (?,?,?,?,?,?,?)"
        )->execute([
            $documentId, (int)$U['user_id'], (int)$U['user_id'],
            $oldDocumentId > 0 ? 'DOCUMENT_REPLACED' : 'DOCUMENT_UPLOADED',
            $oldDocumentId > 0 ? $oldStatus : null,
            'PENDING',
            $oldDocumentId > 0 ? 'Document replaced and submitted for verification.' : 'Document submitted for verification.',
        ]);
        audit($oldDocumentId > 0 ? 'IDENTIFICATION_DOCUMENT_REPLACED' : 'IDENTIFICATION_DOCUMENT_UPLOADED',
            'identification_document', $documentId, null, $documentType);
        if ($U['role_name'] === 'student') {
            $pdo->prepare(
                "UPDATE students
                    SET registration_approval_status='PENDING',
                        registration_rejection_reason=NULL,
                        registration_reviewed_at=NOW()
                  WHERE user_id=?"
            )->execute([(int)$U['user_id']]);
        }
        notify_role('admin', 'IDENTIFICATION_DOCUMENT_PENDING',
            'Identification document submitted',
            role_display_label($U['role_name']) . ' submitted ' . str_replace('_',' ', $documentType) . ' for verification.',
            APP_URL . '/admin/identification-documents.php');
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($newReference !== null) discard_uncommitted_upload($newReference);
        error_log('identification upload: ' . $exception->getMessage());
        $isValidation = $exception instanceof RuntimeException && !($exception instanceof PDOException);
        json_response(['ok' => false,
            'error' => $isValidation ? $exception->getMessage() : 'The document could not be uploaded.'], $isValidation ? 422 : 500);
    }
    json_response(['ok' => true, 'message' => 'Document uploaded and submitted for verification.', 'document_id' => $documentId]);
}

if ($action === 'start_review') {
    if ($U['role_name'] !== 'admin' || !user_has_permission('identification.manage')) {
        json_response(['ok' => false, 'error' => 'Forbidden.'], 403);
    }
    $documentId = filter_var($in['document_id'] ?? null, FILTER_VALIDATE_INT);
    if ($documentId === false || $documentId < 1) {
        json_response(['ok' => false, 'error' => 'Choose a valid document.'], 422);
    }
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT document_id,status FROM identification_documents
          WHERE document_id=? AND is_current=1 FOR UPDATE"
    );
    $stmt->execute([(int)$documentId]);
    $document = $stmt->fetch();
    if (!$document) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Document not found.'], 404);
    }
    $oldStatus = (string)$document['status'];
    if (!in_array($oldStatus, ['PENDING','UPLOADED'], true)) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This document is not waiting for review.'], 409);
    }
    $pdo->prepare(
        "UPDATE identification_documents
            SET status='UNDER_REVIEW',reviewer_user_id=?,updated_at=NOW()
          WHERE document_id=?"
    )->execute([(int)$U['user_id'], (int)$documentId]);
    $ownerStmt = $pdo->prepare("SELECT owner_user_id FROM identification_documents WHERE document_id=?");
    $ownerStmt->execute([(int)$documentId]);
    $ownerUserId = (int)$ownerStmt->fetchColumn();
    $pdo->prepare(
        "INSERT INTO identification_document_history
            (document_id,owner_user_id,actor_user_id,action,old_status,new_status,note)
         VALUES (?,?,?,?,?,?,?)"
    )->execute([
        (int)$documentId, $ownerUserId, (int)$U['user_id'],
        'DOCUMENT_REVIEW_STARTED', $oldStatus, 'UNDER_REVIEW',
        'Authorized reviewer started the document review.',
    ]);
    audit('IDENTIFICATION_DOCUMENT_REVIEW_STARTED', 'identification_document',
        (int)$documentId, $oldStatus, 'UNDER_REVIEW');
    $pdo->commit();
    json_response(['ok' => true, 'message' => 'Document review started.']);
}

if ($action === 'review') {
    if ($U['role_name'] !== 'admin' || !user_has_permission('identification.manage')) {
        json_response(['ok' => false, 'error' => 'Forbidden.'], 403);
    }
    $documentId = filter_var($in['document_id'] ?? null, FILTER_VALIDATE_INT);
    $decision = strtoupper(trim((string)($in['decision'] ?? '')));
    $reason = trim((string)($in['reason'] ?? ''));
    $notes = mb_substr(trim((string)($in['notes'] ?? '')), 0, 255);
    if ($documentId === false || $documentId < 1 || !in_array($decision, ['VERIFIED','REJECTED','REQUIRES_RESUBMISSION'], true)) {
        json_response(['ok' => false, 'error' => 'Choose a document and valid review decision.'], 422);
    }
    if (in_array($decision, ['REJECTED','REQUIRES_RESUBMISSION'], true)
        && (mb_strlen($reason) < 5 || mb_strlen($reason) > 255)) {
        json_response(['ok' => false, 'error' => 'Provide a reason between 5 and 255 characters.'], 422);
    }
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "SELECT d.*,u.username,u.display_name,u.status AS account_status,r.role_name
               FROM identification_documents d
               JOIN users u ON u.user_id=d.owner_user_id
               JOIN roles r ON r.role_id=u.role_id
              WHERE d.document_id=? FOR UPDATE"
        );
        $stmt->execute([(int)$documentId]);
        $document = $stmt->fetch();
        if (!$document) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Document not found.'], 404);
        }
        $pdo->prepare(
            "UPDATE identification_documents
                SET status=?,reviewed_at=NOW(),reviewer_user_id=?,
                    rejection_reason=?,verification_notes=?,
                    visibility=CASE WHEN ?='VERIFIED' AND document_type='SECURITY_PERSONNEL_ID'
                                    THEN visibility ELSE 'PRIVATE' END
              WHERE document_id=?"
        )->execute([
            $decision, (int)$U['user_id'], $decision === 'VERIFIED' ? null : $reason,
            $notes ?: null, $decision, (int)$documentId,
        ]);
        if ((string)$document['document_type'] === 'STUDENT_ID_FRONT'
            && (string)$document['subject_role'] === 'student') {
            $studentStmt = $pdo->prepare(
                'SELECT student_id FROM students WHERE user_id=? LIMIT 1'
            );
            $studentStmt->execute([(int)$document['owner_user_id']]);
            $studentId = (int)($studentStmt->fetchColumn() ?: 0);
            if ($studentId > 0) {
                $verificationStatus = match ($decision) {
                    'VERIFIED' => 'VERIFIED',
                    'REJECTED' => 'REJECTED',
                    default => 'REQUIRES_REVIEW',
                };
                $verificationCheck = $pdo->prepare(
                    'SELECT verification_id FROM student_id_verifications WHERE student_id=? LIMIT 1'
                );
                $verificationCheck->execute([$studentId]);
                $verificationId = (int)($verificationCheck->fetchColumn() ?: 0);
                if ($verificationId > 0) {
                    $pdo->prepare(
                        "UPDATE student_id_verifications
                            SET verification_status=?,
                                verification_method='ADMIN_DOCUMENT_REVIEW',
                                verified_by_security_id=?,
                                rejected_by_security_id=?,
                                rejection_reason=?,
                                verified_at=?,
                                rejected_at=?
                          WHERE verification_id=?"
                    )->execute([
                        $verificationStatus,
                        $decision === 'VERIFIED' ? (int)$U['user_id'] : null,
                        $decision === 'REJECTED' ? (int)$U['user_id'] : null,
                        $decision === 'VERIFIED' ? null : $reason,
                        $decision === 'VERIFIED' ? date('Y-m-d H:i:s') : null,
                        $decision === 'REJECTED' ? date('Y-m-d H:i:s') : null,
                        $verificationId,
                    ]);
                } else {
                    $pdo->prepare(
                        "INSERT INTO student_id_verifications
                            (student_id,verification_status,verification_method,
                             verified_by_security_id,rejected_by_security_id,
                             rejection_reason,verified_at,rejected_at)
                         VALUES (?,?,?,?,?,?,?,?)"
                    )->execute([
                        $studentId,
                        $verificationStatus,
                        'ADMIN_DOCUMENT_REVIEW',
                        $decision === 'VERIFIED' ? (int)$U['user_id'] : null,
                        $decision === 'REJECTED' ? (int)$U['user_id'] : null,
                        $decision === 'VERIFIED' ? null : $reason,
                        $decision === 'VERIFIED' ? date('Y-m-d H:i:s') : null,
                        $decision === 'REJECTED' ? date('Y-m-d H:i:s') : null,
                    ]);
                }
            }
        }
        if ((string)$document['document_type'] === 'COR'
            && (string)$document['subject_role'] === 'student'
            && $document['academic_year']
            && $document['semester']) {
            $studentStmt = $pdo->prepare(
                'SELECT student_id FROM students WHERE user_id=? LIMIT 1'
            );
            $studentStmt->execute([(int)$document['owner_user_id']]);
            $studentId = (int)($studentStmt->fetchColumn() ?: 0);
            if ($studentId > 0) {
                $enrollmentStatus = $decision === 'VERIFIED'
                    ? 'ACTIVE'
                    : ($decision === 'REJECTED' ? 'NOT_ENROLLED' : 'PENDING');
                $pdo->prepare(
                    "INSERT INTO student_enrollments
                        (student_id,academic_year,semester,status,cor_document_id,
                         reviewer_user_id,reviewed_at,rejection_reason)
                     VALUES (?,?,?,?,?,?,NOW(),?)
                     ON DUPLICATE KEY UPDATE
                        status=VALUES(status),
                        cor_document_id=VALUES(cor_document_id),
                        reviewer_user_id=VALUES(reviewer_user_id),
                        reviewed_at=NOW(),
                        rejection_reason=VALUES(rejection_reason)"
                )->execute([
                    $studentId,
                    (string)$document['academic_year'],
                    (string)$document['semester'],
                    $enrollmentStatus,
                    (int)$documentId,
                    (int)$U['user_id'],
                    $decision === 'VERIFIED' ? null : $reason,
                ]);
            }
        }
        $pdo->prepare(
            "INSERT INTO identification_document_history
                (document_id,owner_user_id,actor_user_id,action,old_status,new_status,note)
             VALUES (?,?,?,?,?,?,?)"
        )->execute([
            (int)$documentId, (int)$document['owner_user_id'], (int)$U['user_id'],
            'DOCUMENT_REVIEWED', (string)$document['status'], $decision,
            $reason !== '' ? $reason : $notes,
        ]);
        audit('IDENTIFICATION_DOCUMENT_' . $decision, 'identification_document',
            (int)$documentId, (string)$document['status'], $decision);
        $title = match ($decision) {
            'VERIFIED' => 'Identification document verified',
            'REJECTED' => 'Identification document rejected',
            default => 'Identification document resubmission requested',
        };
        $message = match ($decision) {
            'VERIFIED' => str_replace('_',' ',(string)$document['document_type']) . ' was verified.',
            'REJECTED' => 'Your document was rejected. Reason: ' . $reason,
            default => 'Please replace or resubmit your document. Reason: ' . $reason,
        };
        notify((int)$document['owner_user_id'], 'IDENTIFICATION_DOCUMENT_' . $decision,
            $title, $message, APP_URL . '/' . ($document['role_name'] === 'student' ? 'student/identifications.php' : 'staff/identifications.php'));
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('identification review: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The review decision could not be saved.'], 500);
    }
    json_response(['ok' => true, 'message' => 'Document review saved.']);
}

if ($action === 'request_resubmission') {
    if ($U['role_name'] !== 'security' || !user_has_permission('identification.view')) {
        json_response(['ok' => false, 'error' => 'Forbidden.'], 403);
    }
    $documentId = filter_var($in['document_id'] ?? null, FILTER_VALIDATE_INT);
    $claimId = filter_var($in['claim_id'] ?? null, FILTER_VALIDATE_INT);
    $reason = trim((string)($in['reason'] ?? ''));
    if ($documentId === false || $documentId < 1
        || $claimId === false || $claimId < 1
        || mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
        json_response(['ok' => false, 'error' => 'Provide a valid document, claim, and reason.'], 422);
    }
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "SELECT d.document_id,d.owner_user_id,d.status,d.document_type
               FROM identification_documents d
               JOIN claims c ON c.claimant_user_id=d.owner_user_id
              WHERE d.document_id=? AND d.is_current=1 AND c.claim_id=? FOR UPDATE"
        );
        $stmt->execute([(int)$documentId, (int)$claimId]);
        $document = $stmt->fetch();
        if (!$document) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'The document is not connected to this claim.'], 404);
        }
        $pdo->prepare(
            "UPDATE identification_documents
                SET status='REQUIRES_RESUBMISSION',rejection_reason=?,reviewed_at=NOW(),reviewer_user_id=?
              WHERE document_id=?"
        )->execute([$reason, (int)$U['user_id'], (int)$documentId]);
        $pdo->prepare(
            "INSERT INTO identification_document_history
                (document_id,owner_user_id,actor_user_id,action,old_status,new_status,note,related_record_id)
             VALUES (?,?,?,?,?,?,?,?)"
        )->execute([
            (int)$documentId, (int)$document['owner_user_id'], (int)$U['user_id'],
            'RESUBMISSION_REQUESTED', (string)$document['status'], 'REQUIRES_RESUBMISSION',
            $reason, (int)$claimId,
        ]);
        audit('IDENTIFICATION_RESUBMISSION_REQUESTED', 'identification_document',
            (int)$documentId, (string)$document['status'], 'REQUIRES_RESUBMISSION');
        notify((int)$document['owner_user_id'], 'IDENTIFICATION_DOCUMENT_REQUIRES_RESUBMISSION',
            'Updated identification document required',
            str_replace('_',' ',(string)$document['document_type']) . ' requires resubmission. Reason: ' . $reason,
            APP_URL . '/student/profile.php');
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('identification resubmission: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The resubmission request could not be saved.'], 500);
    }
    json_response(['ok' => true, 'message' => 'The student was asked to resubmit the document.']);
}

if ($action === 'visibility') {
    if ($U['role_name'] !== 'admin' || !user_has_permission('identification.manage')) {
        json_response(['ok' => false, 'error' => 'Forbidden.'], 403);
    }
    $documentId = filter_var($in['document_id'] ?? null, FILTER_VALIDATE_INT);
    $visible = ($in['visible'] ?? '') === '1';
    if ($documentId === false || $documentId < 1) {
        json_response(['ok' => false, 'error' => 'Choose a valid document.'], 422);
    }
    $stmt = $pdo->prepare(
        "SELECT document_id,status,document_type,visibility,owner_user_id
           FROM identification_documents
          WHERE document_id=? AND is_current=1 FOR UPDATE"
    );
    $stmt->execute([(int)$documentId]);
    $document = $stmt->fetch();
    if (!$document || $document['document_type'] !== 'SECURITY_PERSONNEL_ID'
        || $document['status'] !== 'VERIFIED') {
        json_response(['ok' => false, 'error' => 'Only a verified security personnel ID can be listed.'], 409);
    }
    $visibility = $visible ? 'STUDENT_DIRECTORY' : 'PRIVATE';
    $pdo->prepare("UPDATE identification_documents SET visibility=? WHERE document_id=?")
        ->execute([$visibility, (int)$documentId]);
    audit('IDENTIFICATION_DIRECTORY_VISIBILITY', 'identification_document',
        (int)$documentId, (string)$document['visibility'], $visibility);
    $pdo->prepare(
        "INSERT INTO identification_document_history
            (document_id,owner_user_id,actor_user_id,action,old_status,new_status,note)
         VALUES (?,?,?,?,?,?,?)"
    )->execute([
        (int)$documentId, (int)$document['owner_user_id'], (int)$U['user_id'],
        'VISIBILITY_CHANGED', 'VERIFIED', 'VERIFIED',
        $visible ? 'Approved for student directory.' : 'Removed from student directory.',
    ]);
    json_response(['ok' => true, 'message' => $visible ? 'Document approved for the student directory.' : 'Document removed from the student directory.']);
}

json_response(['ok' => false, 'error' => 'Choose a valid identification action.'], 400);
