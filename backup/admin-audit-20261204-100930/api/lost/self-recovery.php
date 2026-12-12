<?php
/** POST /api/lost/self-recovery.php — student records that they recovered their own reported item. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();
$lostReportId = filter_var($in['lost_report_id'] ?? null, FILTER_VALIDATE_INT);
$whereFound = trim((string)($in['where_found'] ?? ''));
$recoveredAt = trim((string)($in['recovered_at'] ?? ''));
$confirmation = ($in['confirmation'] ?? '') === '1';
$notes = trim((string)($in['notes'] ?? ''));

if (!$lostReportId || $lostReportId < 1) {
    json_response(['ok' => false, 'error' => 'Choose a valid lost-item report.'], 422);
}
if (!$confirmation) {
    json_response(['ok' => false, 'error' => 'Confirm that the item is physically back in your possession.'], 422);
}
if (mb_strlen($whereFound) > 160 || mb_strlen($notes) > 255) {
    json_response(['ok' => false, 'error' => 'Recovery details are too long.'], 422);
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT lr.lost_report_id, lr.reporter_user_id, lr.status AS report_status,
                i.item_id, i.reference_code, i.name, i.status AS item_status
           FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id
          WHERE lr.lost_report_id=? FOR UPDATE"
    );
    $stmt->execute([$lostReportId]);
    $report = $stmt->fetch();
    if (!$report || (int)$report['reporter_user_id'] !== (int)$U['user_id']) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'That lost-item report could not be found.'], 404);
    }
    if (!in_array($report['report_status'], ['OPEN', 'MATCHED'], true)
        || in_array($report['item_status'], ['ARCHIVED', 'RELEASED', 'RETURNED', 'UNCLAIMED'], true)) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This report is no longer active.'], 409);
    }

    $conflictStmt = $pdo->prepare(
        "SELECT
          EXISTS (SELECT 1 FROM custody_records cu
                   JOIN found_reports fr ON fr.item_id=cu.item_id
                   JOIN matches m ON m.found_report_id=fr.found_report_id
                  WHERE m.lost_report_id=? AND m.status<>'REJECTED' AND cu.status='IN_CUSTODY') AS in_custody,
          EXISTS (SELECT 1 FROM claims c
                   JOIN found_reports fr ON fr.found_report_id=c.found_report_id
                   JOIN matches m ON m.found_report_id=fr.found_report_id
                  WHERE m.lost_report_id=? AND m.status<>'REJECTED' AND c.status IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE')) AS active_claim,
          EXISTS (SELECT 1 FROM handover_tasks ht
                   JOIN claims c ON c.claim_id=ht.claim_id
                   JOIN found_reports fr ON fr.found_report_id=c.found_report_id
                   JOIN matches m ON m.found_report_id=fr.found_report_id
                  WHERE m.lost_report_id=? AND m.status<>'REJECTED' AND ht.status NOT IN ('COMPLETED','CANCELLED')) AS active_handover"
    );
    $conflictStmt->execute([$lostReportId, $lostReportId, $lostReportId]);
    $conflict = $conflictStmt->fetch();
    if ((int)$conflict['in_custody'] || (int)$conflict['active_claim'] || (int)$conflict['active_handover']) {
        $pdo->rollBack();
        $message = 'This item has custody or recovery processing in progress. Staff must review the situation before it can be self-recovered.';
        audit('SELF_RECOVERY_BLOCKED', 'lost_report', $lostReportId, $report['report_status'], 'REVIEW_REQUIRED');
        notify_role('staff', 'SELF_RECOVERY_REVIEW_REQUIRED', 'Student reported a possible conflict',
            $report['reference_code'] . ' was reported self-recovered while custody or a handover process is active.',
            APP_URL . '/office-a/lost-reports.php');
        notify_role('security', 'SELF_RECOVERY_REVIEW_REQUIRED', 'Student reported a possible conflict',
            $report['reference_code'] . ' was reported self-recovered while custody or a handover process is active.',
            APP_URL . '/staff/release.php');
        json_response(['ok' => false, 'error' => $message], 409);
    }

    $timestamp = $recoveredAt !== '' ? strtotime($recoveredAt) : time();
    if ($recoveredAt !== '' && (!$timestamp || $timestamp > time() + 300)) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Enter a valid recovery date and time that is not in the future.'], 422);
    }

    $pdo->prepare(
        "UPDATE lost_reports
            SET status='RESOLVED', resolution_method='SELF_RECOVERED',
                resolution_date=FROM_UNIXTIME(?),
                resolution_note=?,
                recovery_status='SELF_RECOVERED',
                recovery_date=FROM_UNIXTIME(?),
                matching_status='NO_MATCH'
          WHERE lost_report_id=? AND reporter_user_id=? AND status IN ('OPEN','MATCHED')"
    )->execute([(int)$timestamp, trim(($whereFound ? 'Found at: ' . $whereFound . '. ' : '') . $notes),
                (int)$timestamp, $lostReportId, $U['user_id']]);
    $pdo->prepare("UPDATE items SET status='RETURNED' WHERE item_id=? AND kind='LOST'")
        ->execute([$report['item_id']]);
    $pdo->prepare("UPDATE matches SET status='REJECTED', reviewed_by=?, reviewed_at=NOW()
                    WHERE lost_report_id=? AND status='POSSIBLE'")
        ->execute([$U['user_id'], $lostReportId]);
    audit('SELF_RECOVERY_REPORTED', 'lost_report', $lostReportId, $report['report_status'], 'RESOLVED');
    notify_role('staff', 'SELF_RECOVERY_REPORTED', 'Student reported recovering a lost item',
        display_name($U) . ' marked ' . $report['reference_code'] . ' (' . $report['name'] . ') as recovered by the owner.',
        APP_URL . '/office-a/lost-reports.php');
    notify_role('admin', 'SELF_RECOVERY_REPORTED', 'Student reported self-recovery',
        $report['reference_code'] . ' was marked recovered by the owner.',
        APP_URL . '/admin/reports.php?type=LOST');
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('lost/self-recovery: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => 'The self-recovery could not be recorded. Try again.'], 500);
}

json_response([
    'ok' => true,
    'message' => 'Recovery recorded. Your lost report is resolved as self-recovered.',
    'redirect' => APP_URL . '/student/my-reports.php',
]);
