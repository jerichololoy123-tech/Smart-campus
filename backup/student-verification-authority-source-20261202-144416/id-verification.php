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
if (!user_has_permission('identity.verify')) {
    json_response(['ok' => false, 'error' => 'You do not have permission to verify Student IDs.'], 403);
}

$studentId = filter_var($in['student_id'] ?? null, FILTER_VALIDATE_INT);
if ($studentId === false || $studentId < 1) {
    json_response(['ok' => false, 'error' => 'Choose a valid Student record.'], 422);
}
$result = strtoupper(trim((string)($in['result'] ?? 'VERIFIED')));
$reason = trim((string)($in['reason'] ?? ''));
if (!in_array($result, ['VERIFIED', 'REJECTED'], true)) {
    json_response(['ok' => false, 'error' => 'Choose a valid verification result.'], 422);
}
if ($result === 'REJECTED' && (mb_strlen($reason) < 5 || mb_strlen($reason) > 255)) {
    json_response(['ok' => false, 'error' => 'Provide a rejection reason between 5 and 255 characters.'], 422);
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT s.student_id, s.user_id, s.student_number, s.first_name, s.last_name,
                s.status AS student_status,
                s.registration_approval_status,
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

    $number = trim((string)$student['student_number']);
    if ($number === '' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9.-]{2,29}$/', $number)) {
        $pdo->prepare(
            "INSERT INTO student_id_verifications
                (student_id, verification_status, verification_method, verified_by_security_id, verified_at)
             VALUES (?, 'REQUIRES_REVIEW', 'CAMPUS_ID_IN_PERSON', NULL, NULL)
             ON DUPLICATE KEY UPDATE verification_status='REQUIRES_REVIEW',
                                     verification_method='CAMPUS_ID_IN_PERSON',
                                     verified_by_security_id=NULL,
                                     verified_at=NULL"
        )->execute([(int)$studentId]);
        audit('STUDENT_ID_VERIFICATION_REVIEW', 'student', (int)$studentId, null, 'Missing or invalid Student ID');
        $pdo->commit();
        json_response(['ok' => false, 'error' => 'This Student ID is missing or invalid. Verification requires record review.'], 409);
    }

    $duplicates = $pdo->prepare('SELECT COUNT(*) FROM students WHERE student_number=?');
    $duplicates->execute([$number]);
    if ((int)$duplicates->fetchColumn() !== 1) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This Student ID is duplicated or conflicting. Verification requires review.'], 409);
    }
    if ($student['account_status'] !== 'ACTIVE' || $student['student_status'] !== 'ENROLLED') {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Only active, enrolled Student accounts can be verified.'], 409);
    }
    if (empty($student['email_verified_at'])) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Email verification must be complete before Student ID verification.'], 409);
    }
    if (($student['registration_approval_status'] ?? 'PENDING') !== 'APPROVED') {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Only Administrator-approved Students can receive Student ID verification.'], 409);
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
    if ($existing && $existing['verification_status'] === 'VERIFIED') {
        $pdo->commit();
        json_response([
            'ok' => true,
            'already_verified' => true,
            'message' => 'This Student ID is already verified.',
            'verification' => [
                'status' => 'VERIFIED',
                'verified_at' => $existing['verified_at'],
                'verified_by' => $existing['verified_by_username'] ?: 'Campus Security',
            ],
        ]);
    }

    if ($result === 'REJECTED') {
        $pdo->prepare(
            "INSERT INTO student_id_verifications
                (student_id, verification_status, verification_method, verified_by_security_id, verified_at)
             VALUES (?, 'REQUIRES_REVIEW', 'CAMPUS_ID_IN_PERSON', ?, NULL)
             ON DUPLICATE KEY UPDATE
                verification_status='REQUIRES_REVIEW',
                verification_method='CAMPUS_ID_IN_PERSON',
                verified_by_security_id=VALUES(verified_by_security_id),
                verified_at=NULL"
        )->execute([(int)$studentId, (int)$U['user_id']]);

        $pdo->prepare(
            "INSERT INTO identity_verifications
                (student_id, verifier_user_id, claim_id, result, verification_method,
                 physical_id_present, name_matches, student_id_matches, claimant_matches, reason)
             VALUES (?, ?, NULL, 'FAILED', 'CAMPUS_ID_IN_PERSON', 0, 0, 0, 0, ?)"
        )->execute([(int)$studentId, (int)$U['user_id'], $reason]);

        audit('STUDENT_ID_REJECTED', 'student', (int)$studentId, 'PENDING', 'REQUIRES_REVIEW', (int)$U['user_id']);
        notify((int)$student['user_id'], 'STUDENT_ID_REJECTED', 'Student ID verification rejected',
            'Campus Security could not verify your Student ID. Reason: ' . $reason,
            APP_URL . '/student/profile.php');
        $pdo->commit();

        json_response([
            'ok' => true,
            'message' => 'Student ID verification rejected and recorded.',
            'verification' => [
                'status' => 'REQUIRES_REVIEW',
                'rejected_by_user_id' => (int)$U['user_id'],
                'reason' => $reason,
            ],
        ]);
    }

    $pdo->prepare(
        "INSERT INTO student_id_verifications
            (student_id, verification_status, verification_method, verified_by_security_id, verified_at)
         VALUES (?, 'VERIFIED', 'CAMPUS_ID_IN_PERSON', ?, NOW())
         ON DUPLICATE KEY UPDATE
            verification_status='VERIFIED',
            verification_method='CAMPUS_ID_IN_PERSON',
            verified_by_security_id=VALUES(verified_by_security_id),
            verified_at=NOW()"
    )->execute([(int)$studentId, (int)$U['user_id']]);

    $pdo->prepare(
        "INSERT INTO identity_verifications
            (student_id, verifier_user_id, claim_id, result, verification_method,
             physical_id_present, name_matches, student_id_matches, claimant_matches, reason)
         VALUES (?, ?, NULL, 'VERIFIED', 'CAMPUS_ID_IN_PERSON', 1, 1, 1, 1, 'Campus Security verified the physical university ID in person.')"
    )->execute([(int)$studentId, (int)$U['user_id']]);

    audit('STUDENT_ID_VERIFIED', 'student', (int)$studentId, 'PENDING', 'VERIFIED', (int)$U['user_id']);
    $verifiedAt = date('Y-m-d H:i:s');
    notify((int)$student['user_id'], 'STUDENT_ID_VERIFIED', 'Student ID verified',
        'Your Student ID was verified by Campus Security on ' . date('F j, Y \a\t g:i A') . '.',
        APP_URL . '/student/profile.php');
    $stats = $pdo->query(
        "SELECT COUNT(*) AS registered,
                SUM(siv.verification_status='VERIFIED') AS verified,
                SUM(siv.verification_status IS NULL OR siv.verification_status<>'VERIFIED') AS pending,
                SUM(siv.verification_status='VERIFIED' AND DATE(siv.verified_at)=CURDATE()) AS completed_today
           FROM students s
           JOIN users u ON u.user_id=s.user_id
           JOIN roles r ON r.role_id=u.role_id AND r.role_name='student'
           LEFT JOIN student_id_verifications siv ON siv.student_id=s.student_id
          "
    )->fetch();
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
        'stats' => [
            'registered' => (int)$stats['registered'],
            'verified' => (int)$stats['verified'],
            'pending' => (int)$stats['pending'],
            'completed_today' => (int)$stats['completed_today'],
        ],
    ]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('id-verification: ' . $exception->getMessage());
    json_response(['ok' => false, 'error' => 'The verification could not be saved. The Student status is unchanged.'], 500);
}
