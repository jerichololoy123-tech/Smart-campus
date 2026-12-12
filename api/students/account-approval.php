<?php
/** POST /api/students/account-approval.php — Campus Security access decision. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['security'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();
if (($U['role_name'] ?? '') !== 'security' || !user_has_permission('student.verification.manage')) {
    json_response(['ok' => false, 'error' => 'You do not have permission to approve student account access.'], 403);
}

$studentId = filter_var($in['student_id'] ?? null, FILTER_VALIDATE_INT);
$decision = strtoupper(trim((string)($in['decision'] ?? '')));
$reason = trim((string)($in['reason'] ?? ''));
if ($studentId === false || $studentId < 1 || !in_array($decision, ['APPROVED', 'REJECTED'], true)) {
    json_response(['ok' => false, 'error' => 'Choose a valid student and account decision.'], 422);
}
if ($decision === 'REJECTED' && (mb_strlen($reason) < 5 || mb_strlen($reason) > 255)) {
    json_response(['ok' => false, 'error' => 'Provide a rejection reason between 5 and 255 characters.'], 422);
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT s.student_id,s.user_id,s.status AS student_status,s.security_account_status,
                u.status AS account_status,u.email_verified_at
           FROM students s
           JOIN users u ON u.user_id=s.user_id
           JOIN roles r ON r.role_id=u.role_id AND r.role_name='student'
          WHERE s.student_id=? FOR UPDATE"
    );
    $stmt->execute([(int)$studentId]);
    $student = $stmt->fetch();
    if (!$student) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Student record not found.'], 404);
    }

    $previousStatus = (string)$student['security_account_status'];
    if ($previousStatus === $decision) {
        $pdo->commit();
        json_response(['ok' => true, 'already_processed' => true, 'message' => 'This account decision is already recorded.']);
    }
    if ($decision === 'REJECTED' && $previousStatus === 'APPROVED') {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'An approved account cannot be rejected through this action.'], 409);
    }

    if ($decision === 'APPROVED') {
        $verification = $pdo->prepare(
            'SELECT verification_status FROM student_id_verifications WHERE student_id=? LIMIT 1'
        );
        $verification->execute([(int)$studentId]);
        $idStatus = (string)($verification->fetchColumn() ?: 'PENDING');
        if ($student['account_status'] !== 'ACTIVE' || $student['student_status'] !== 'ENROLLED'
            || empty($student['email_verified_at']) || $idStatus !== 'VERIFIED'
            || student_required_document_status($pdo, (int)$student['user_id']) !== 'VERIFIED') {
            $pdo->rollBack();
            json_response([
                'ok' => false,
                'error' => 'Email, Campus Security Student ID verification, and an Administrator-verified Student ID Front or COR are required before approving account access.',
            ], 409);
        }
    }

    $pdo->prepare(
        "UPDATE students
            SET security_account_status=?,security_account_decision_by=?,
                security_account_decided_at=NOW(),security_account_rejection_reason=?
          WHERE student_id=?"
    )->execute([
        $decision,
        (int)$U['user_id'],
        $decision === 'REJECTED' ? $reason : null,
        (int)$studentId,
    ]);

    audit(
        'STUDENT_ACCOUNT_' . $decision,
        'student',
        (int)$studentId,
        $previousStatus,
        $decision . ($decision === 'REJECTED' ? '; ' . $reason : ''),
        (int)$U['user_id']
    );
    notify(
        (int)$student['user_id'],
        'STUDENT_ACCOUNT_' . $decision,
        $decision === 'APPROVED' ? 'Student account access approved' : 'Student account access not approved',
        $decision === 'APPROVED'
            ? 'Campus Security approved your Student Portal account access.'
            : 'Campus Security did not approve your account access. Reason: ' . $reason,
        APP_URL . '/student-status.php'
    );
    $pdo->commit();
    json_response([
        'ok' => true,
        'message' => $decision === 'APPROVED'
            ? 'Student account access approved.'
            : 'Student account access decision recorded.',
    ]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Student account access decision failed: ' . $exception->getMessage());
    json_response(['ok' => false, 'error' => 'The account decision could not be saved.'], 500);
}
