<?php
/** POST /api/students/id-verification.php - Campus Security one-click Student ID verification. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['security'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();
if (($U['role_name'] ?? '') !== 'security' || !user_has_permission('identity.verify')) {
    json_response(['ok' => false, 'error' => 'You do not have permission to verify Student IDs.'], 403);
}

$studentId = filter_var($in['student_id'] ?? null, FILTER_VALIDATE_INT);
if ($studentId === false || $studentId < 1) {
    json_response(['ok' => false, 'error' => 'Choose a valid Student record.'], 422);
}
$result = strtoupper(trim((string)($in['result'] ?? 'VERIFIED')));
$reason = trim((string)($in['reason'] ?? ''));
if (!in_array($result, ['VERIFIED', 'REJECTED', 'NEEDS_MANUAL_REVIEW'], true)) {
    json_response(['ok' => false, 'error' => 'Choose a valid verification result.'], 422);
}
if (in_array($result, ['REJECTED','NEEDS_MANUAL_REVIEW'], true)
    && (mb_strlen($reason) < 5 || mb_strlen($reason) > 255)) {
    json_response(['ok' => false, 'error' => 'Provide a rejection reason between 5 and 255 characters.'], 422);
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT s.student_id, s.user_id, s.student_number, s.first_name, s.last_name,
                s.program,s.year_level,s.status AS student_status,
                u.status AS account_status,
                u.email_verified_at
           FROM students s
           JOIN users u ON u.user_id=s.user_id
          WHERE s.student_id=? FOR UPDATE"
    );
    $stmt->execute([(int)$studentId]);
    $student = $stmt->fetch();
    if (!$student) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Student record not found.'], 404);
    }

    $stmt = $pdo->prepare(
        'SELECT siv.verification_status, siv.verified_by_security_id, siv.verified_at,
                verifier.username AS verified_by_username
           FROM student_id_verifications siv
           LEFT JOIN users verifier ON verifier.user_id=siv.verified_by_security_id
          WHERE siv.student_id=? FOR UPDATE'
    );
    $stmt->execute([(int)$studentId]);
    $existing = $stmt->fetch();
    $previousStatus = $existing ? (string)$existing['verification_status'] : 'PENDING';
    $resolvableStatuses = ['PENDING','REQUIRES_REVIEW','NEEDS_MANUAL_REVIEW','MISMATCH'];
    if ($existing && !in_array($previousStatus, $resolvableStatuses, true) && $previousStatus !== 'PENDING') {
        $pdo->rollBack();
        $message = match ($previousStatus) {
            'VERIFIED' => 'This student has already been verified.',
            'REJECTED' => 'This Student ID request was already rejected. A controlled correction is required before resubmission.',
            default => 'This Student ID record requires review before it can be processed.',
        };
        json_response(['ok' => false, 'error' => $message], 409);
    }

    if ($student['account_status'] !== 'ACTIVE' || $student['student_status'] !== 'ENROLLED') {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Only active, enrolled Student accounts can be verified.'], 409);
    }
    if (empty($student['email_verified_at'])) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Email verification must be complete before Student ID verification.'], 409);
    }

    if ($result === 'VERIFIED') {
        $evidence = $pdo->prepare(
            "SELECT d.document_id,d.document_type,d.file_reference,d.status
               FROM identification_documents d
              WHERE d.owner_user_id=? AND d.subject_role='student' AND d.is_current=1
                AND d.document_type IN ('STUDENT_ID_FRONT','COR')
              ORDER BY FIELD(d.document_type,'STUDENT_ID_FRONT','COR')"
        );
        $evidence->execute([(int)$student['user_id']]);
        $evidenceRows = $evidence->fetchAll(PDO::FETCH_ASSOC);
        $usableEvidence = false;
        foreach ($evidenceRows as $evidenceRow) {
            $reference = (string)$evidenceRow['file_reference'];
            $path = UPLOAD_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $reference);
            if (in_array((string)$evidenceRow['status'], ['PENDING','UPLOADED','UNDER_REVIEW','VERIFIED'], true)
                && is_file($path) && is_readable($path)) {
                $usableEvidence = true;
                break;
            }
        }
        if (!$usableEvidence) {
            $pdo->rollBack();
            json_response([
                'ok' => false,
                'error' => 'Student ID verification cannot proceed because the required Student ID document or COR has not been submitted.',
                'error_code' => 'DOCUMENT_MISSING',
            ], 409);
        }
    }

    $number = trim((string)$student['student_number']);
    if ($number === '' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9.-]{2,29}$/', $number)) {
        $pdo->prepare(
            "INSERT INTO student_id_verifications
                (student_id, verification_status, verification_method, verified_by_security_id, verified_at)
             VALUES (?, 'REQUIRES_REVIEW', 'CAMPUS_ID_IN_PERSON', NULL, NULL)
             ON DUPLICATE KEY UPDATE verification_status='REQUIRES_REVIEW',
                                     verification_method='CAMPUS_ID_IN_PERSON',
                                     verified_by_security_id=NULL,
                                     rejected_by_security_id=NULL,
                                     rejection_reason=NULL,
                                     verified_at=NULL,
                                     rejected_at=NULL"
        )->execute([(int)$studentId]);
        audit('STUDENT_ID_VERIFICATION_REVIEW', 'student', (int)$studentId, null, 'Missing or invalid Student ID');
        $pdo->commit();
        json_response(['ok' => false, 'error' => 'This Student ID is missing or invalid. Verification requires record review.'], 409);
    }

    $duplicates = $pdo->prepare('SELECT COUNT(*) FROM students WHERE student_number=?');
    $duplicates->execute([$number]);
    if ((int)$duplicates->fetchColumn() !== 1 && $result !== 'NEEDS_MANUAL_REVIEW') {
        $reasonText = 'Duplicate or conflicting Student ID record detected.';
        $pdo->prepare(
            "INSERT INTO student_id_verifications
                (student_id,verification_status,verification_method,rejection_reason)
             VALUES (?,'NEEDS_MANUAL_REVIEW','CAMPUS_ID_IN_PERSON',?)
             ON DUPLICATE KEY UPDATE
                verification_status='NEEDS_MANUAL_REVIEW',
                verification_method='CAMPUS_ID_IN_PERSON',
                rejection_reason=VALUES(rejection_reason),
                verified_by_security_id=NULL,
                rejected_by_security_id=NULL,
                verified_at=NULL,
                rejected_at=NULL"
        )->execute([(int)$studentId, $reasonText]);
        audit('STUDENT_ID_VERIFICATION_REVIEW', 'student', (int)$studentId,
            $previousStatus, $reasonText, (int)$U['user_id']);
        notify((int)$student['user_id'], 'STUDENT_ID_REVIEW_REQUIRED',
            'Student ID record requires review',
            $reasonText,
            APP_URL . '/student-status.php');
        $pdo->commit();
        json_response([
            'ok' => false,
            'error' => 'This Student ID is duplicated or conflicting. Verification requires manual review.',
            'error_code' => 'DUPLICATE_STUDENT_ID',
        ], 409);
    }

    $official = $pdo->prepare(
        'SELECT first_name,last_name,program,year_level,status
           FROM official_student_records
          WHERE student_number=? LIMIT 1'
    );
    $official->execute([$number]);
    $officialRecord = $official->fetch(PDO::FETCH_ASSOC);
    if ($officialRecord) {
        $mismatchReasons = [];
        if (strcasecmp(trim((string)$officialRecord['first_name']), trim((string)$student['first_name'])) !== 0) {
            $mismatchReasons[] = 'first name';
        }
        if (strcasecmp(trim((string)$officialRecord['last_name']), trim((string)$student['last_name'])) !== 0) {
            $mismatchReasons[] = 'last name';
        }
        if (!empty($officialRecord['program'])
            && strcasecmp(trim((string)$officialRecord['program']), trim((string)($student['program'] ?? ''))) !== 0) {
            $mismatchReasons[] = 'program';
        }
        if (!empty($officialRecord['year_level'])
            && (int)$officialRecord['year_level'] !== (int)($student['year_level'] ?? 0)) {
            $mismatchReasons[] = 'year level';
        }
        if (!in_array((string)$officialRecord['status'], ['ACTIVE', 'INACTIVE'], true)) {
            $mismatchReasons[] = 'institutional status';
        }
        if ($mismatchReasons && $result !== 'NEEDS_MANUAL_REVIEW') {
            $reasonText = 'Official record mismatch: ' . implode(', ', $mismatchReasons) . '.';
            if ($existing) {
                $pdo->prepare(
                    "UPDATE student_id_verifications
                        SET verification_status='MISMATCH',
                            verification_method='CAMPUS_ID_IN_PERSON',
                            verified_by_security_id=NULL,
                            rejected_by_security_id=NULL,
                            rejection_reason=?,
                            verified_at=NULL,
                            rejected_at=NULL
                      WHERE student_id=?"
                )->execute([$reasonText, (int)$studentId]);
            } else {
                $pdo->prepare(
                    "INSERT INTO student_id_verifications
                        (student_id,verification_status,verification_method,rejection_reason)
                         VALUES (?,'MISMATCH','CAMPUS_ID_IN_PERSON',?)
                     ON DUPLICATE KEY UPDATE
                        verification_status='MISMATCH',
                        verification_method='CAMPUS_ID_IN_PERSON',
                        rejection_reason=VALUES(rejection_reason),
                        verified_by_security_id=NULL,
                        rejected_by_security_id=NULL,
                        verified_at=NULL,
                        rejected_at=NULL"
                )->execute([(int)$studentId, $reasonText]);
            }
            audit('STUDENT_ID_VERIFICATION_REVIEW', 'student', (int)$studentId,
                $previousStatus, $reasonText, (int)$U['user_id']);
            $pdo->commit();
            json_response([
                'ok' => false,
                'error' => $reasonText,
                'error_code' => 'STUDENT_RECORD_MISMATCH',
            ], 409);
        }
    }

    if ($result === 'NEEDS_MANUAL_REVIEW') {
        $pdo->prepare(
            "INSERT INTO student_id_verifications
                (student_id,verification_status,verification_method,rejection_reason)
             VALUES (?,'NEEDS_MANUAL_REVIEW','CAMPUS_ID_IN_PERSON',?)
             ON DUPLICATE KEY UPDATE
                verification_status='NEEDS_MANUAL_REVIEW',
                verification_method='CAMPUS_ID_IN_PERSON',
                rejection_reason=VALUES(rejection_reason),
                verified_by_security_id=NULL,
                rejected_by_security_id=NULL,
                verified_at=NULL,
                rejected_at=NULL"
        )->execute([(int)$studentId, $reason]);
        audit('STUDENT_ID_VERIFICATION_REVIEW', 'student', (int)$studentId,
            $previousStatus, 'NEEDS_MANUAL_REVIEW; ' . $reason, (int)$U['user_id']);
        notify((int)$student['user_id'], 'STUDENT_ID_REVIEW_REQUIRED',
            'Student ID record requires manual review',
            'Campus Security requested manual review. Reason: ' . $reason,
            APP_URL . '/student-status.php');
        $stats = student_id_verification_stats($pdo);
        $pdo->commit();
        json_response([
            'ok' => true,
            'message' => 'The Student ID record was marked for manual review.',
            'verification' => [
                'status' => 'NEEDS_MANUAL_REVIEW',
                'reason' => $reason,
            ],
            'stats' => $stats,
        ]);
    }

    if ($result === 'REJECTED') {
        if ($existing) {
            $update = $pdo->prepare(
                "UPDATE student_id_verifications
                    SET verification_status='REJECTED',
                        verification_method='manual_security_verification',
                        verified_by_security_id=NULL,rejected_by_security_id=?,
                        rejection_reason=?,verified_at=NULL,rejected_at=NOW()
                  WHERE student_id=? AND verification_status='PENDING'"
            );
            $update->execute([(int)$U['user_id'], $reason, (int)$studentId]);
        } else {
            $pdo->prepare(
                "INSERT INTO student_id_verifications
                    (student_id,verification_status,verification_method,rejected_by_security_id,
                     rejection_reason,rejected_at)
                 VALUES (?,'REJECTED','manual_security_verification',?,?,NOW())"
            )->execute([(int)$studentId, (int)$U['user_id'], $reason]);
            $update = null;
        }
        if ($update !== null && $update->rowCount() !== 1) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'This Student ID request is no longer pending. Refresh and try again.'], 409);
        }

        audit('STUDENT_ID_REJECTED', 'student', (int)$studentId, $previousStatus,
            'REJECTED; ' . $student['student_number'] . '; ' . $reason, (int)$U['user_id']);
        $rejectedAt = (string)$pdo->query(
            "SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s')"
        )->fetchColumn();
        notify((int)$student['user_id'], 'STUDENT_ID_REJECTED', 'Student ID Verification Rejected',
            'Campus Security rejected your Student ID verification. Reason: ' . $reason .
            ' Contact the Campus Security Office to discuss the next steps for correcting your record.',
            APP_URL . '/student-status.php');
        $stats = student_id_verification_stats($pdo);
        $pdo->commit();

        json_response([
            'ok' => true,
            'message' => 'Student ID verification rejected and recorded.',
            'verification' => [
                'status' => 'REJECTED',
                'rejected_by_user_id' => (int)$U['user_id'],
                'rejected_by' => (string)($U['username'] ?? 'Campus Security'),
                'rejected_at' => $rejectedAt,
                'reason' => $reason,
            ],
            'stats' => $stats,
        ]);
    }

    if ($existing) {
        $update = $pdo->prepare(
            "UPDATE student_id_verifications
                SET verification_status='VERIFIED',
                    verification_method='manual_security_verification',
                verified_by_security_id=?,rejected_by_security_id=NULL,
                rejection_reason=NULL,verified_at=NOW(),rejected_at=NULL
              WHERE student_id=? AND verification_status='PENDING'"
        );
        $update->execute([(int)$U['user_id'], (int)$studentId]);
    } else {
        $pdo->prepare(
            "INSERT INTO student_id_verifications
                (student_id,verification_status,verification_method,verified_by_security_id,verified_at)
             VALUES (?,'VERIFIED','manual_security_verification',?,NOW())"
        )->execute([(int)$studentId, (int)$U['user_id']]);
        $update = null;
    }
    if ($update !== null && $update->rowCount() !== 1) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This Student ID request is no longer pending. Refresh and try again.'], 409);
    }

    audit('STUDENT_ID_VERIFIED', 'student', (int)$studentId, $previousStatus,
        'VERIFIED; ' . $student['student_number'] . '; manual_security_verification', (int)$U['user_id']);
    $verifiedAtStmt = $pdo->prepare(
        'SELECT DATE_FORMAT(verified_at, \'%Y-%m-%d %H:%i:%s\')
           FROM student_id_verifications
          WHERE student_id=?'
    );
    $verifiedAtStmt->execute([(int)$studentId]);
    $verifiedAt = (string)$verifiedAtStmt->fetchColumn();
    notify((int)$student['user_id'], 'STUDENT_ID_VERIFIED', 'Student ID Verified',
        'Your Student ID has been successfully verified by the Campus Security Office. Your verification status has been updated.',
        APP_URL . '/student-status.php');
    $stats = student_id_verification_stats($pdo);
    $pdo->commit();

    json_response([
        'ok' => true,
        'already_verified' => false,
        'message' => 'Student ID verified successfully.',
        'verification' => [
            'status' => 'VERIFIED',
            'verified_by_user_id' => (int)$U['user_id'],
            'verified_by' => (string)($U['username'] ?? 'Campus Security'),
            'verified_at' => $verifiedAt,
        ],
        'stats' => $stats,
    ]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('id-verification: ' . $exception->getMessage());
    json_response(['ok' => false, 'error' => 'The verification could not be saved. The Student status is unchanged.'], 500);
}
