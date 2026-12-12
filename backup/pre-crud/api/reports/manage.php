<?php
/** POST /api/reports/manage.php — staff review actions for lost reports. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['office_a','admin'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');
if (!user_has_permission('reports.view')) {
    json_response(['ok' => false, 'error' => 'You are not allowed to manage reports.'], 403);
}

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$action = (string)($in['action'] ?? '');
$reportId = filter_var($in['report_id'] ?? null, FILTER_VALIDATE_INT);
if ($action !== 'review_lost' || $reportId === false || $reportId < 1) {
    json_response(['ok' => false, 'error' => 'Choose a valid lost-report action.'], 422);
}

$U = current_user();
try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT lr.lost_report_id, lr.status, lr.reporter_user_id, i.item_id, i.status AS item_status,
                i.name, i.reference_code
           FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id
          WHERE lr.lost_report_id=? FOR UPDATE"
    );
    $stmt->execute([$reportId]);
    $report = $stmt->fetch();
    if (!$report) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'That lost report no longer exists.'], 404);
    }
    if (!in_array($report['status'], ['OPEN','MATCHED'], true)) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This report is no longer active.'], 409);
    }
    if ($report['item_status'] === 'UNDER_REVIEW') {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This report is already under review.'], 409);
    }
    $update = $pdo->prepare(
        "UPDATE items SET status='UNDER_REVIEW' WHERE item_id=? AND status IN ('REPORTED','POSSIBLE_MATCH')"
    );
    $update->execute([$report['item_id']]);
    if ($update->rowCount() !== 1) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'The report status changed. Refresh and try again.'], 409);
    }
    audit('LOST_REPORT_REVIEWED', 'lost_report', (int)$report['lost_report_id'],
        $report['item_status'], 'UNDER_REVIEW');
    notify((int)$report['reporter_user_id'], 'REPORT_UNDER_REVIEW', 'Lost report under review',
        'Staff started reviewing ' . $report['name'] . ' (' . $report['reference_code'] . ').',
        APP_URL . '/student/my-reports.php');
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('reports/manage: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => 'The report could not be updated. Try again.'], 500);
}

json_response(['ok' => true, 'message' => 'Lost report marked under review.']);
