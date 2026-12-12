<?php
/** POST /api/reports/manage.php — staff review actions for lost reports. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');
if (!user_has_permission('reports.view')) {
    json_response(['ok' => false, 'error' => 'You are not allowed to manage reports.'], 403);
}

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$action = (string)($in['action'] ?? '');
$reportId = filter_var($in['report_id'] ?? null, FILTER_VALIDATE_INT);
if (!in_array($action, [
    'review_lost','start_lost_review','request_lost_information','verify_lost',
    'start_found_review','request_found_information','verify_found'
], true)
    || $reportId === false || $reportId < 1) {
    json_response(['ok' => false, 'error' => 'Choose a valid lost-report action.'], 422);
}

$U = current_user();
try {
    $pdo->beginTransaction();
    $reviewColumn = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.columns
          WHERE table_schema=DATABASE() AND table_name='lost_reports' AND column_name='review_status'"
    );
    $reviewColumn->execute();
    $hasReviewStatus = (int)$reviewColumn->fetchColumn() === 1;
    if (!$hasReviewStatus) {
        $pdo->rollBack();
        json_response([
            'ok' => false,
            'error' => 'The lost-report review migration has not been applied. Apply database/migrations/20261125_lost_report_review.sql, then retry.',
        ], 409);
    }
    $reviewSelect = $hasReviewStatus ? 'lr.review_status' : "'NOT_REVIEWED' AS review_status";
    $stmt = $pdo->prepare(
        "SELECT lr.lost_report_id, lr.status, {$reviewSelect}, lr.reporter_user_id,
                i.item_id, i.status AS item_status, i.name, i.reference_code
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
    if ($action === 'start_lost_review' && $report['review_status'] === 'UNDER_REVIEW') {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This report is already under review.'], 409);
    }
    if ($action === 'request_lost_information') {
        $request = trim((string)($in['information_request'] ?? $in['reason'] ?? ''));
        if (mb_strlen($request) < 5 || mb_strlen($request) > 500) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Enter 5 to 500 characters explaining what information is needed.'], 422);
        }
        $pdo->prepare(
            "UPDATE lost_reports SET review_status='INFORMATION_REQUIRED',
                    information_request=?, information_requested_at=NOW(),
                    information_requested_by=?, reviewed_by=NULL, reviewed_at=NULL
              WHERE lost_report_id=?"
        )->execute([$request, $U['user_id'], $reportId]);
        $pdo->prepare("UPDATE items SET status='UNDER_REVIEW' WHERE item_id=?")
            ->execute([$report['item_id']]);
        audit('LOST_REPORT_INFORMATION_REQUESTED', 'lost_report', (int)$reportId,
            $report['review_status'], 'INFORMATION_REQUIRED');
        notify((int)$report['reporter_user_id'], 'LOST_REPORT_MORE_INFO', 'More information is needed',
            $request . ' Update the report in My Reports and then the office can continue review.',
            APP_URL . '/student/edit-report.php?type=lost&id=' . (int)$reportId);
    } elseif ($action === 'verify_lost') {
        $pdo->prepare(
            "UPDATE lost_reports SET review_status='VERIFIED', information_request=NULL,
                    reviewed_by=?, reviewed_at=NOW()
              WHERE lost_report_id=?"
        )->execute([$U['user_id'], $reportId]);
        audit('LOST_REPORT_VERIFIED', 'lost_report', (int)$reportId,
            $report['review_status'], 'VERIFIED');
        notify((int)$report['reporter_user_id'], 'LOST_REPORT_VERIFIED', 'Lost report verified',
            'Staff verified ' . $report['name'] . ' (' . $report['reference_code'] . ').',
            APP_URL . '/student/my-reports.php');
    } else {
        $update = $pdo->prepare(
            "UPDATE items SET status='UNDER_REVIEW' WHERE item_id=? AND status IN ('REPORTED','POSSIBLE_MATCH','UNDER_REVIEW')"
        );
        $update->execute([$report['item_id']]);
        $pdo->prepare(
            "UPDATE lost_reports SET review_status='UNDER_REVIEW', reviewed_by=?, reviewed_at=NULL
              WHERE lost_report_id=?"
        )->execute([$U['user_id'], $reportId]);
        audit('LOST_REPORT_REVIEWED', 'lost_report', (int)$report['lost_report_id'],
            $report['review_status'], 'UNDER_REVIEW');
        notify((int)$report['reporter_user_id'], 'REPORT_UNDER_REVIEW', 'Lost report under review',
            'Staff started reviewing ' . $report['name'] . ' (' . $report['reference_code'] . ').',
            APP_URL . '/student/my-reports.php');
    }
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('reports/manage: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => 'The report could not be updated. Try again.'], 500);
}

json_response(['ok' => true, 'message' => 'Report review updated.']);
