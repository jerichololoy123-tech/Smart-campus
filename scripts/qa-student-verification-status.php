<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/bootstrap.php';

$base = [
    'account_status' => 'ACTIVE',
    'student_status' => 'ENROLLED',
    'security_account_status' => 'APPROVED',
    'email_verified_at' => '2026-01-01 00:00:00',
    'student_id_verification_status' => 'VERIFIED',
    'required_document_status' => 'VERIFIED',
];
$cases = [
    ['All independent checks complete', $base, 'ELIGIBLE'],
    ['Legacy Admin status does not gate Security approval', $base + ['registration_approval_status' => 'PENDING'], 'ELIGIBLE'],
    ['Unreviewed required document blocks access', array_replace($base, ['required_document_status' => 'PENDING']), 'DOCUMENTS_PENDING'],
    ['Missing required document blocks access', array_replace($base, ['required_document_status' => 'NOT_SUBMITTED']), 'DOCUMENTS_INCOMPLETE'],
    ['Rejected required document requests resubmission', array_replace($base, ['required_document_status' => 'RESUBMISSION_REQUIRED']), 'RESUBMISSION_REQUIRED'],
    ['Identity verification remains independent', array_replace($base, ['student_id_verification_status' => 'PENDING']), 'SECURITY_STUDENT_ID_PENDING'],
    ['A genuine Security record review blocks access', array_replace($base, ['student_id_verification_status' => 'REQUIRES_REVIEW']), 'UNDER_REVIEW'],
    ['Security account decision remains independent', array_replace($base, ['security_account_status' => 'PENDING']), 'SECURITY_ACCOUNT_PENDING'],
    ['Email verification remains mandatory', array_replace($base, ['email_verified_at' => null]), 'EMAIL_NOT_VERIFIED'],
    ['Rejected Security account is denied', array_replace($base, ['security_account_status' => 'REJECTED']), 'ACCOUNT_REJECTED'],
];

$failed = 0;
foreach ($cases as [$label, $account, $expected]) {
    $actual = student_portal_access_state($account);
    $passed = $actual === $expected;
    echo ($passed ? 'PASS ' : 'FAIL ') . $label . ': expected ' . $expected . ', got ' . $actual . PHP_EOL;
    if (!$passed) $failed++;
}

$missingDocumentCheck = $pdo->prepare(
    "SELECT u.user_id
       FROM users u
       JOIN roles r ON r.role_id=u.role_id AND r.role_name='student'
       LEFT JOIN identification_documents d
         ON d.owner_user_id=u.user_id AND d.is_current=1
        AND d.subject_role='student'
        AND d.document_type IN ('STUDENT_ID_FRONT','COR')
      WHERE d.document_id IS NULL
      ORDER BY u.user_id
      LIMIT 1"
);
$missingDocumentCheck->execute();
$missingUserId = (int)$missingDocumentCheck->fetchColumn();
if ($missingUserId > 0) {
    $missingStatus = student_required_document_status($pdo, $missingUserId);
    $passed = $missingStatus === 'NOT_SUBMITTED';
    echo ($passed ? 'PASS ' : 'FAIL ') . 'Legacy registration approval never substitutes for a missing document: expected NOT_SUBMITTED, got ' . $missingStatus . PHP_EOL;
    if (!$passed) $failed++;
    $snapshot = student_verification_snapshot($pdo, $missingUserId);
    $snapshotPassed = $snapshot['required_document_status'] === 'NOT_SUBMITTED'
        && $snapshot['account_access_status'] === 'RESTRICTED';
    echo ($snapshotPassed ? 'PASS ' : 'FAIL ') . 'Central verification snapshot separates missing documents from account access.' . PHP_EOL;
    if (!$snapshotPassed) $failed++;
} else {
    echo "SKIP No live student currently lacks an identification document record." . PHP_EOL;
}

exit($failed === 0 ? 0 : 1);
