<?php
/** POST /api/students/verify.php — Campus Security verifies a claimant in person. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['security'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();
if (($U['role_name'] ?? '') !== 'security' || !user_has_permission('identity.verify')) {
    json_response(['ok' => false, 'error' => 'Only authorized Campus Security staff can verify student identity.'], 403);
}

$studentNumber = strtoupper(trim((string)($in['student_number'] ?? '')));
$claimId = filter_var($in['claim_id'] ?? null, FILTER_VALIDATE_INT);
$claimId = $claimId === false || $claimId < 1 ? null : $claimId;
$result = strtoupper(trim((string)($in['result'] ?? 'VERIFIED')));
$verificationMethod = strtoupper(trim((string)($in['method'] ?? '')));
$allowedMethods = ['CAMPUS_ID_IN_PERSON', 'REGISTRAR_RECORD'];
$reason = trim((string)($in['reason'] ?? ''));
$checks = [
    'physical_id_present' => ($in['physical_id_present'] ?? '') === '1',
    'name_matches' => ($in['name_matches'] ?? '') === '1',
    'student_id_matches' => ($in['student_id_matches'] ?? '') === '1',
    'claimant_matches' => ($in['claimant_matches'] ?? '') === '1',
];

if ($studentNumber === '' || !in_array($result, ['VERIFIED', 'FAILED'], true)
    || !in_array($verificationMethod, $allowedMethods, true)
    || mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
    json_response(['ok' => false, 'error' => 'Provide a student number, approved verification method, result and notes.'], 422);
}
if ($result === 'VERIFIED' && in_array(false, $checks, true)) {
    json_response(['ok' => false, 'error' => 'All four in-person identity checks must pass before verification.'], 422);
}

$stmt = $pdo->prepare(
    "SELECT s.student_id, s.student_number, s.first_name, s.last_name, s.program,
            s.year_level, s.status, s.user_id, account.status AS account_status,
            ci.id_number, ci.status AS id_status, ci.expiry_date
       FROM students s
       JOIN users account ON account.user_id=s.user_id
       LEFT JOIN campus_ids ci ON ci.student_id=s.student_id AND ci.status='ACTIVE'
      WHERE s.student_number=? LIMIT 1"
);
$stmt->execute([$studentNumber]);
$student = $stmt->fetch();
if (!$student) json_response(['ok' => false, 'error' => 'No student record with that number.'], 404);

$idOk = $student['id_status'] === 'ACTIVE'
    && (!$student['expiry_date'] || $student['expiry_date'] >= date('Y-m-d'));
if ($result === 'VERIFIED' && (!$idOk || $student['status'] !== 'ENROLLED' || $student['account_status'] !== 'ACTIVE')) {
    json_response(['ok' => false,
        'error' => 'The student record or campus ID is not active. Refer the student to the registrar.'], 409);
}

try {
    $pdo->beginTransaction();
    $claim = null;
    if ($claimId) {
        $stmt = $pdo->prepare(
            "SELECT c.claim_id, c.status, c.admin_approval_status, c.ownership_assessment, c.claimant_user_id,
                    fr.finder_user_id, fr.status AS found_status, i.kind, i.item_id, i.status AS item_status,
                    ht.task_id, ht.status AS handover_status,
                    cr.request_id, cr.status AS collection_status, cr.arrived_at, cr.assigned_officer_user_id,
                    arrival_role.role_name AS arrival_role, assigned_role.role_name AS assigned_role,
                    (SELECT COUNT(*) FROM custody_records cu
                      WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY') AS active_custody_count,
                    (SELECT COUNT(*) FROM custody_records cu
                       JOIN users receiver ON receiver.user_id=cu.received_by
                       JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
                      WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
                        AND receiver_role.role_name='staff') AS office_custody_count
               FROM claims c
               JOIN found_reports fr ON fr.found_report_id=c.found_report_id
               JOIN items i ON i.item_id=fr.item_id
               JOIN handover_tasks ht ON ht.claim_id=c.claim_id AND ht.item_id=i.item_id
               LEFT JOIN collection_requests cr
                 ON cr.request_id=(SELECT MAX(cx.request_id) FROM collection_requests cx WHERE cx.task_id=ht.task_id)
               LEFT JOIN users arrival_user ON arrival_user.user_id=cr.arrived_by
               LEFT JOIN roles arrival_role ON arrival_role.role_id=arrival_user.role_id
               LEFT JOIN users assigned_user ON assigned_user.user_id=cr.assigned_officer_user_id
               LEFT JOIN roles assigned_role ON assigned_role.role_id=assigned_user.role_id
              WHERE c.claim_id=? FOR UPDATE"
        );
        $stmt->execute([$claimId]);
        $claim = $stmt->fetch();
        if (!$claim) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'That claim no longer exists.'], 404);
        }
        if ((int)$claim['claimant_user_id'] !== (int)$student['user_id']) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'That student number does not match the approved claimant.'], 409);
        }
        if (!in_array($claim['status'], ['APPROVED', 'READY_FOR_RELEASE'], true)
            || !in_array($claim['admin_approval_status'], ['APPROVED','NOT_REQUIRED'], true)
            || $claim['ownership_assessment'] !== 'SUFFICIENT'
            || $claim['kind'] !== 'FOUND'
            || (int)$claim['claimant_user_id'] === (int)$claim['finder_user_id']) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Only an Office A-approved claim can receive an identity check.'], 409);
        }
        if (!$claim['arrived_at']
            || !in_array($claim['collection_status'], ['ARRIVED','UNDER_VERIFICATION'], true)
            || $claim['arrival_role'] !== 'security'
            || !in_array($claim['handover_status'], ['READY_FOR_COLLECTION','IN_COLLECTION'], true)) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'A Campus Security arrival record is required before identity verification.'], 409);
        }
        if ($claim['assigned_role'] === 'security'
            && (int)$claim['assigned_officer_user_id'] !== (int)$U['user_id']) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'This handover is assigned to another Campus Security officer.'], 403);
        }
        if ($claim['item_status'] !== 'READY_FOR_RELEASE'
            || !in_array($claim['found_status'], ['OPEN','MATCHED'], true)
            || (int)$claim['active_custody_count'] !== 1
            || (int)$claim['office_custody_count'] !== 1) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'The item must be available in exactly one active Staff A custody record before verification.'], 409);
        }

        if ($claim['collection_status'] === 'ARRIVED' || $claim['handover_status'] === 'READY_FOR_COLLECTION') {
            $pdo->prepare("UPDATE collection_requests SET status='UNDER_VERIFICATION' WHERE request_id=? AND status='ARRIVED'")
                ->execute([$claim['request_id']]);
            $pdo->prepare("UPDATE handover_tasks SET status='IN_COLLECTION' WHERE task_id=? AND status='READY_FOR_COLLECTION'")
                ->execute([$claim['task_id']]);
        }
    }

    $pdo->prepare(
        "INSERT INTO identity_verifications
            (student_id, verifier_user_id, claim_id, result, verification_method, physical_id_present,
             name_matches, student_id_matches, claimant_matches, reason)
         VALUES (?,?,?,?,?,?,?,?,?,?)"
    )->execute([
        $student['student_id'], $U['user_id'], $claimId, $result, $verificationMethod,
        (int)$checks['physical_id_present'], (int)$checks['name_matches'],
        (int)$checks['student_id_matches'], (int)$checks['claimant_matches'], $reason,
    ]);

    if ($claimId) {
        $pdo->prepare(
            "UPDATE claims SET identity_verified=?, identity_verification_status=?,
                    identity_verified_by=?, identity_verified_at=NOW(),
                    identity_verification_note=?
              WHERE claim_id=?"
        )->execute([
            $result === 'VERIFIED' ? 1 : 0, $result, $U['user_id'], $reason, $claimId,
        ]);
        record_claim_history((int)$claimId, 'SECURITY_IDENTITY_' . $result,
            $claim['status'], $claim['status'], $reason);
        if ($result === 'VERIFIED') {
            notify_return_ready_for_collection((int)$claimId);
        }
        if ($result === 'FAILED') {
            notify_role('admin', 'STAFF_A_IDENTITY_VERIFICATION_FAILED', 'Identity check failed',
                claim_reference((int)$claimId) . ': ' . $reason, APP_URL . '/admin/claims-monitor.php?status=READY_FOR_RELEASE');
        }
    }
    audit('IDENTITY_' . $result, 'student', (int)$student['student_id'],
        null, $result . ($claimId ? ' claim#' . $claimId : ''));
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('students/verify: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => 'The identity check could not be recorded.'], 500);
}

json_response([
    'ok' => true,
    'message' => $result === 'VERIFIED'
        ? 'Campus Security verified the identity of ' . $student['first_name'] . ' ' . $student['last_name'] . '.'
        : 'Failed identity check recorded. Do not release the item.',
    'student' => [
        'name' => $student['first_name'] . ' ' . $student['last_name'],
        'student_number' => $student['student_number'],
        'program' => $student['program'],
        'year_level' => $student['year_level'],
        'campus_id' => $student['id_number'],
        'campus_id_status' => $student['id_status'] ?? 'NONE',
    ],
]);
