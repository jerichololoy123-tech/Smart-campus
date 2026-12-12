<?php
/** POST /api/items/custody.php — staff log custody, storage or status of a found item. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['office_a'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();

$action  = (string)($in['action'] ?? '');
$itemId  = (int)($in['item_id'] ?? 0);
if ($itemId < 1) json_response(['ok' => false, 'error' => 'Choose a valid item.'], 422);

$stmt = $pdo->prepare("SELECT i.*, fr.found_report_id, fr.finder_user_id, fr.status AS found_status,
                              fr.publicly_available_at
                         FROM items i
                        LEFT JOIN found_reports fr ON fr.item_id = i.item_id
                       WHERE i.item_id = ?");
$stmt->execute([$itemId]);
$item = $stmt->fetch();
if (!$item) json_response(['ok' => false, 'error' => 'That item no longer exists.'], 404);
if (in_array($item['status'], ['RELEASED','RETURNED','ARCHIVED','UNCLAIMED'], true)) {
    json_response(['ok' => false, 'error' => 'This item is already closed.'], 409);
}

if ($action === 'receive') {
    if ($item['kind'] !== 'FOUND' || !$item['found_report_id']) {
        json_response(['ok' => false, 'error' => 'Only found items can be received into custody.'], 409);
    }
    $holder  = trim((string)($in['holder_name'] ?? 'Lost & Found desk'));
    $storage = trim((string)($in['storage_place'] ?? 'Main storage'));
    if (mb_strlen($holder) > 120 || mb_strlen($storage) > 120) {
        json_response(['ok' => false, 'error' => 'Holder and storage details must be 120 characters or fewer.'], 422);
    }
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT kind, status FROM items WHERE item_id=? FOR UPDATE");
        $stmt->execute([$itemId]);
        $lockedItem = $stmt->fetch();
        if (!$lockedItem) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'That item no longer exists.'], 404);
        }
        if ($lockedItem['kind'] !== 'FOUND'
            || in_array($lockedItem['status'], ['RELEASED','RETURNED','ARCHIVED','UNCLAIMED'], true)) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'This item is not eligible for custody.'], 409);
        }
        $stmt = $pdo->prepare("SELECT 1 FROM custody_records WHERE item_id=? AND status='IN_CUSTODY'");
        $stmt->execute([$itemId]);
        if ($stmt->fetchColumn()) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'This item is already in custody.'], 409);
        }
        $pdo->prepare("INSERT INTO custody_records (item_id, holder_name, storage_place, received_by)
                       VALUES (?,?,?,?)")->execute([$itemId, $holder ?: 'Lost & Found desk', $storage, $U['user_id']]);
        $pdo->prepare("UPDATE found_reports SET received_by=?, storage_place=? WHERE found_report_id=?")
            ->execute([$U['user_id'], $storage, $item['found_report_id']]);
        notify((int)$item['finder_user_id'], 'FOUND_ITEM_RECEIVED', 'Office A received the found item',
            $item['name'] . ' (' . $item['reference_code'] . ') has been physically received by Office A and recorded in custody.',
            APP_URL . '/student/my-reports.php');
        notify_role('admin', 'FOUND_ITEM_RECEIVED', 'Found item received into custody',
            $item['reference_code'] . ' has been physically received by Office A and recorded in custody.',
            APP_URL . '/admin/reports.php?type=FOUND');
        audit('CUSTODY_RECEIVED', 'item', $itemId, 'AWAITING_PHYSICAL_SUBMISSION', [
            'custody_status' => 'IN_CUSTODY',
            'receiving_office' => 'Office A',
            'storage_place' => $storage,
        ]);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('items/custody receive: ' . $ex->getMessage());
        json_response(['ok' => false, 'error' => 'Custody could not be recorded. Try again.'], 500);
    }
    json_response(['ok' => true, 'message' => 'Custody recorded.']);
}

if ($action === 'storage_update') {
    $storage = trim((string)($in['storage_place'] ?? ''));
    if ($storage === '' || mb_strlen($storage) > 120) {
        json_response(['ok' => false, 'error' => 'Enter a storage location up to 120 characters.'], 422);
    }
    try {
        $pdo->beginTransaction();
        $custodyStmt = $pdo->prepare(
            "SELECT custody_id, storage_place FROM custody_records
              WHERE item_id=? AND status='IN_CUSTODY' ORDER BY custody_id DESC LIMIT 1 FOR UPDATE"
        );
        $custodyStmt->execute([$itemId]);
        $custody = $custodyStmt->fetch();
        if (!$custody) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Only items currently in custody can have their storage location changed.'], 409);
        }
        $pdo->prepare('UPDATE custody_records SET storage_place=? WHERE custody_id=?')
            ->execute([$storage, (int)$custody['custody_id']]);
        $pdo->prepare('UPDATE found_reports SET storage_place=? WHERE item_id=?')
            ->execute([$storage, $itemId]);
        audit('CUSTODY_STORAGE_UPDATED', 'custody', (int)$custody['custody_id'], $custody['storage_place'], $storage);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('items/custody storage_update: ' . $ex->getMessage());
        json_response(['ok' => false, 'error' => 'The storage location could not be updated.'], 500);
    }
    json_response(['ok' => true, 'message' => 'Storage location updated.']);
}

if ($action === 'publish') {
    if (!$item['found_report_id']) {
        json_response(['ok' => false, 'error' => 'Only found reports can be published.'], 409);
    }

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "SELECT fr.found_report_id, fr.status, fr.publicly_available_at, fr.finder_user_id,
                    i.status AS item_status, i.name, i.reference_code,
                    EXISTS (SELECT 1 FROM custody_records cu
                             WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY') AS in_custody
               FROM found_reports fr JOIN items i ON i.item_id=fr.item_id
              WHERE i.item_id=? FOR UPDATE"
        );
        $stmt->execute([$itemId]);
        $report = $stmt->fetch();
        if (!$report || !in_array($report['status'], ['OPEN','MATCHED'], true)
            || $report['item_status'] !== 'UNDER_REVIEW'
            || $report['publicly_available_at'] !== null
            || !(int)$report['in_custody']) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Confirm custody and review this item before publishing it.'], 409);
        }

        $pdo->prepare(
            "UPDATE found_reports SET publicly_available_at=NOW()
              WHERE found_report_id=? AND publicly_available_at IS NULL"
        )->execute([$report['found_report_id']]);
        $matches = run_matching_for_found((int)$report['found_report_id']);
        audit('FOUND_ITEM_PUBLISHED', 'found_report', (int)$report['found_report_id'], null, 'PUBLISHED');
        if ($report['finder_user_id']) {
            notify((int)$report['finder_user_id'], 'FOUND_ITEM_PUBLISHED', 'Found item reviewed',
                $report['name'] . ' (' . $report['reference_code'] . ') has been reviewed and made available to students.',
                APP_URL . '/student/my-reports.php');
        }
        $studentStmt = $pdo->prepare(
            "SELECT student_user.user_id
               FROM users student_user
               JOIN roles student_role ON student_role.role_id=student_user.role_id
               JOIN students student ON student.user_id=student_user.user_id
              WHERE student_role.role_name='student'
                AND student_user.status='ACTIVE'
                AND student.status='ENROLLED'
                AND student_user.user_id<>?
                AND NOT EXISTS (
                    SELECT 1
                      FROM matches found_match
                      JOIN lost_reports matched_lost
                        ON matched_lost.lost_report_id=found_match.lost_report_id
                     WHERE found_match.found_report_id=?
                       AND matched_lost.reporter_user_id=student_user.user_id
                )"
        );
        $studentStmt->execute([
            (int)($report['finder_user_id'] ?? 0),
            (int)$report['found_report_id'],
        ]);
        foreach ($studentStmt->fetchAll(PDO::FETCH_COLUMN) as $studentUserId) {
            notify((int)$studentUserId, 'FOUND_ITEM_AVAILABLE', 'New found item available',
                $report['name'] . ' (' . $report['reference_code'] . ') is now available to browse.',
                APP_URL . '/student/browse.php', 'student');
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('items/custody publish: ' . $ex->getMessage());
        json_response(['ok' => false, 'error' => 'The item could not be published. Try again.'], 500);
    }

    json_response([
        'ok' => true,
        'message' => $matches
            ? 'Item published and ' . $matches . ' possible lost-item match' . ($matches === 1 ? '' : 'es') . ' found.'
            : 'Item published and is now available for student browsing.',
    ]);
}

if ($action === 'status') {
    $status = strtoupper(trim((string)($in['status'] ?? '')));
    $allowed = ['UNDER_REVIEW','POSSIBLE_MATCH','UNCLAIMED','ARCHIVED','REPORTED'];
    if (!in_array($status, $allowed, true)) json_response(['ok' => false, 'error' => 'That status is not allowed here.'], 422);
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "SELECT i.kind, i.status, fr.found_report_id
               FROM items i LEFT JOIN found_reports fr ON fr.item_id=i.item_id
              WHERE i.item_id=? FOR UPDATE"
        );
        $stmt->execute([$itemId]);
        $lockedItem = $stmt->fetch();
        if (!$lockedItem || $lockedItem['kind'] !== 'FOUND' || !$lockedItem['found_report_id']) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Only found items can use this status action.'], 409);
        }
        if (in_array($lockedItem['status'], ['RELEASED','RETURNED','ARCHIVED','UNCLAIMED'], true)) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'This item is already closed.'], 409);
        }
        if ($status === 'UNDER_REVIEW') {
            if (!in_array($lockedItem['status'], ['REPORTED','POSSIBLE_MATCH','CLAIM_PENDING','UNDER_REVIEW'], true)) {
                $pdo->rollBack();
                json_response(['ok' => false, 'error' => 'This item cannot move back to review from its current state.'], 409);
            }
            $stmt = $pdo->prepare("SELECT 1 FROM custody_records WHERE item_id=? AND status='IN_CUSTODY'");
            $stmt->execute([$itemId]);
            if (!$stmt->fetchColumn()) {
                $pdo->rollBack();
                json_response(['ok' => false, 'error' => 'Record physical custody before reviewing this item.'], 409);
            }
        }
        if (in_array($status, ['UNCLAIMED','ARCHIVED'], true)) {
            $stmt = $pdo->prepare(
                "SELECT 1 FROM claims WHERE found_report_id=?
                  AND status IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE') LIMIT 1"
            );
            $stmt->execute([$lockedItem['found_report_id']]);
            if ($stmt->fetchColumn()) {
                $pdo->rollBack();
                json_response(['ok' => false, 'error' => 'Resolve active claims before archiving this item.'], 409);
            }
        }
        $pdo->prepare("UPDATE items SET status=? WHERE item_id=?")->execute([$status, $itemId]);
        if (in_array($status, ['UNCLAIMED','ARCHIVED'], true)) {
            $pdo->prepare("UPDATE found_reports SET status='ARCHIVED' WHERE found_report_id=?")
                ->execute([$lockedItem['found_report_id']]);
        }
        audit('ITEM_UPDATED', 'item', $itemId, $lockedItem['status'], $status);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('items/custody status: ' . $ex->getMessage());
        json_response(['ok' => false, 'error' => 'The item status could not be updated.'], 500);
    }
    json_response(['ok' => true, 'message' => 'Item status updated.']);
}

json_response(['ok' => false, 'error' => 'Unknown action.'], 422);
