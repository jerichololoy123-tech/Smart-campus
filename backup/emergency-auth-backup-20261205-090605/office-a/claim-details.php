<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
require_once __DIR__ . '/../middleware/role.php';

if (!user_has_permission('claim.review')) {
    http_response_code(403);
    require __DIR__ . '/../includes/denied.php';
    exit;
}

$claimIdInput = $_GET['claim_id'] ?? null;
$claimId = filter_var(is_scalar($claimIdInput) ? $claimIdInput : null, FILTER_VALIDATE_INT);
if ($claimId === false || $claimId === null || $claimId < 1) {
    http_response_code(400);
    $PAGE_TITLE = 'Claim Details';
    require __DIR__ . '/../includes/header.php';
    ?>
    <section class="card empty"><h1>Invalid claim reference</h1><p class="muted">Choose a valid claim from the Staff A claims list.</p>
      <a class="btn btn-outline" href="<?= APP_URL ?>/office-a/claims.php">Return to claims</a></section>
    <?php
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$exists = $pdo->prepare('SELECT 1 FROM claims WHERE claim_id=?');
$exists->execute([(int)$claimId]);
if (!$exists->fetchColumn()) {
    http_response_code(404);
    $PAGE_TITLE = 'Claim Details';
    require __DIR__ . '/../includes/header.php';
    ?>
    <section class="card empty"><h1>Claim not available</h1><p class="muted">The requested claim does not exist or is no longer available.</p>
      <a class="btn btn-outline" href="<?= APP_URL ?>/office-a/claims.php">Return to claims</a></section>
    <?php
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$returnStatuses = [
    'OPEN', 'PENDING', 'UNDER_REVIEW', 'MORE_INFO', 'APPROVED',
    'READY_FOR_RELEASE', 'RETURNED_FOR_CLARIFICATION', 'REJECTED',
    'COMPLETED', 'RELEASED', 'WITHDRAWN', 'DISPUTED', 'ALL',
];
$returnStatusInput = $_GET['return_status'] ?? 'OPEN';
$returnStatus = strtoupper(trim(is_string($returnStatusInput) ? $returnStatusInput : ''));
if (!in_array($returnStatus, $returnStatuses, true)) $returnStatus = 'OPEN';
$returnPriorityInput = $_GET['return_priority'] ?? 'ALL';
$returnPriority = strtoupper(trim(is_string($returnPriorityInput) ? $returnPriorityInput : ''));
if (!in_array($returnPriority, ['ALL', 'EXPRESS', 'REGULAR'], true)) $returnPriority = 'ALL';
$returnProcessingInput = $_GET['return_processing'] ?? 'ALL';
$returnProcessing = strtoupper(trim(is_string($returnProcessingInput) ? $returnProcessingInput : ''));
if (!in_array($returnProcessing, ['ALL', 'CRITICAL', 'EXPRESS', 'HIGH', 'NORMAL'], true)) $returnProcessing = 'ALL';
$returnPageInput = $_GET['return_page'] ?? 1;
$returnPage = min(10000, max(1, is_scalar($returnPageInput) ? (int)$returnPageInput : 1));
$returnQuery = [
    'portal' => 'staff',
    'status' => $returnStatus,
    'priority' => $returnPriority,
    'processing' => $returnProcessing,
    'page' => $returnPage,
];
$returnSearchInput = $_GET['return_q'] ?? '';
$returnSearch = mb_substr(trim(is_string($returnSearchInput) ? $returnSearchInput : ''), 0, 120);
if ($returnSearch !== '') $returnQuery['q'] = $returnSearch;
$claimDetailsReturnUrl = APP_URL . '/office-a/claims.php?' . http_build_query($returnQuery);

$claimDetailsMode = true;
$_GET['claim_id'] = (string)(int)$claimId;
$_GET['status'] = 'ALL';
$_GET['priority'] = 'ALL';
$_GET['processing'] = 'ALL';
$_GET['q'] = '';
$_GET['page'] = '1';
require __DIR__ . '/../admin/claims.php';
