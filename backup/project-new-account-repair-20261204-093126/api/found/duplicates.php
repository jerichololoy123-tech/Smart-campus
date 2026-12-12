<?php
/** POST /api/found/duplicates.php — Staff reviews possible duplicate found reports. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();
$duplicateId = filter_var($in['duplicate_id'] ?? null, FILTER_VALIDATE_INT);
$decision = strtoupper(trim((string)($in['decision'] ?? '')));
$note = trim((string)($in['note'] ?? ''));
$allowed = ['SAME_ITEM', 'DIFFERENT_ITEM', 'INVESTIGATE', 'FALSE_REPORT'];
if (!$duplicateId || $duplicateId < 1 || !in_array($decision, $allowed, true)
    || mb_strlen($note) < 5 || mb_strlen($note) > 255) {
    json_response(['ok' => false, 'error' => 'Choose a valid duplicate review and enter a 5 to 255 character reason.'], 422);
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT d.*, i1.item_id AS first_item_id, i1.status AS first_item_status,
                i1.reference_code AS first_reference,
                i2.item_id AS second_item_id, i2.status AS second_item_status,
                i2.reference_code AS second_reference,
                fr1.finder_user_id AS finder1_user_id,
                fr2.finder_user_id AS finder2_user_id
           FROM found_report_duplicates d
           JOIN found_reports fr1 ON fr1.found_report_id=d.first_found_report_id
           JOIN items i1 ON i1.item_id=fr1.item_id
           JOIN found_reports fr2 ON fr2.found_report_id=d.second_found_report_id
           JOIN items i2 ON i2.item_id=fr2.item_id
          WHERE d.duplicate_id=? FOR UPDATE"
    );
    $stmt->execute([$duplicateId]);
$row = $stmt->fetch();
    if (!$row) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'That duplicate review no longer exists.'], 404);
    }
    if ($row['status'] !== 'POSSIBLE_DUPLICATE' && $row['status'] !== 'UNDER_INVESTIGATION') {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This duplicate review has already been decided.'], 409);
    }

    if ($decision === 'SAME_ITEM') {
        $primaryItemId = (int)$row['canonical_item_id'] ?: (int)$row['first_item_id'];
        $supportingReportId = (int)$row['second_found_report_id'];
        $supportingItemId = (int)$row['second_item_id'];
        if ($primaryItemId === $supportingItemId) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'These reports are already linked to the same physical item.'], 409);
        }
        $lockedPrimary = $pdo->prepare('SELECT item_id,status FROM items WHERE item_id=? FOR UPDATE');
        $lockedPrimary->execute([$primaryItemId]);
        if (!$lockedPrimary->fetch()) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'The primary physical item no longer exists.'], 404);
        }
        $custodyCheck = $pdo->prepare(
            "SELECT
               (SELECT COUNT(*) FROM custody_records WHERE item_id=? AND status='IN_CUSTODY') AS primary_custody,
               (SELECT COUNT(*) FROM custody_records WHERE item_id=? AND status='IN_CUSTODY') AS supporting_custody,
               EXISTS (SELECT 1 FROM release_transactions WHERE item_id=? OR item_id=? LIMIT 1) AS released"
        );
        $custodyCheck->execute([
            $primaryItemId,
            $supportingItemId,
            $primaryItemId,
            $supportingItemId,
        ]);
        $custodyState = $custodyCheck->fetch();
        if ((int)$custodyState['released'] === 1
            || ((int)$custodyState['primary_custody'] > 0 && (int)$custodyState['supporting_custody'] > 0)) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'This duplicate merge is blocked because a physical custody or release process has already started.'], 409);
        }
        if ((int)$custodyState['supporting_custody'] > 0
            && (int)$custodyState['primary_custody'] === 0) {
            $pdo->prepare(
                "UPDATE custody_records SET item_id=? WHERE item_id=? AND status='IN_CUSTODY'"
            )->execute([$primaryItemId, $supportingItemId]);
        }
        $pdo->prepare("UPDATE found_reports SET item_id=?, canonical_item_id=?, duplicate_status='CONFIRMED_DUPLICATE' WHERE found_report_id=?")
            ->execute([$primaryItemId, $primaryItemId, $supportingReportId]);
        $pdo->prepare("UPDATE found_reports SET canonical_item_id=?, duplicate_status='CONFIRMED_DUPLICATE' WHERE found_report_id=?")
            ->execute([$primaryItemId, (int)$row['first_found_report_id']]);
        $pdo->prepare("UPDATE items SET status='ARCHIVED' WHERE item_id=? AND kind='FOUND'")
            ->execute([$supportingItemId]);
        $pdo->prepare(
            "INSERT INTO report_item_links (report_type,report_id,item_id,link_role)
             VALUES ('FOUND',?,?,'SUPPORTING')
             ON DUPLICATE KEY UPDATE link_role='SUPPORTING'"
        )->execute([$supportingReportId, $primaryItemId]);
        $pdo->prepare(
            "INSERT INTO report_item_links (report_type,report_id,item_id,link_role)
             VALUES ('FOUND',?,?,'PRIMARY')
             ON DUPLICATE KEY UPDATE link_role='PRIMARY'"
        )->execute([(int)$row['first_found_report_id'], $primaryItemId]);
        $pdo->prepare(
            "UPDATE found_report_duplicates SET status='CONFIRMED_SAME_ITEM', canonical_item_id=?,
                    reviewed_by=?, reviewed_at=NOW(), review_note=? WHERE duplicate_id=?"
        )->execute([$primaryItemId, $U['user_id'], $note, $duplicateId]);
        $oldStatus = 'POSSIBLE_DUPLICATE';
        $newStatus = 'CONFIRMED_SAME_ITEM';
    } elseif ($decision === 'DIFFERENT_ITEM') {
        $pdo->prepare(
            "UPDATE found_report_duplicates SET status='CONFIRMED_DIFFERENT_ITEM',
                    reviewed_by=?, reviewed_at=NOW(), review_note=? WHERE duplicate_id=?"
        )->execute([$U['user_id'], $note, $duplicateId]);
        $pdo->prepare("UPDATE found_reports SET duplicate_status='DIFFERENT_ITEM' WHERE found_report_id IN (?,?)")
            ->execute([(int)$row['first_found_report_id'], (int)$row['second_found_report_id']]);
        $pdo->prepare("UPDATE found_reports SET canonical_item_id=item_id WHERE found_report_id IN (?,?)")
            ->execute([(int)$row['first_found_report_id'], (int)$row['second_found_report_id']]);
        $oldStatus = 'POSSIBLE_DUPLICATE';
        $newStatus = 'CONFIRMED_DIFFERENT_ITEM';
    } elseif ($decision === 'INVESTIGATE') {
        $pdo->prepare(
            "UPDATE found_report_duplicates SET status='UNDER_INVESTIGATION',
                    reviewed_by=?, reviewed_at=NOW(), review_note=? WHERE duplicate_id=?"
        )->execute([$U['user_id'], $note, $duplicateId]);
        $pdo->prepare("UPDATE found_reports SET duplicate_status='UNDER_INVESTIGATION' WHERE found_report_id IN (?,?)")
            ->execute([(int)$row['first_found_report_id'], (int)$row['second_found_report_id']]);
        $oldStatus = 'POSSIBLE_DUPLICATE';
        $newStatus = 'UNDER_INVESTIGATION';
    } else {
        $pdo->prepare(
            "UPDATE found_report_duplicates SET status='FALSE_REPORT',
                    reviewed_by=?, reviewed_at=NOW(), review_note=? WHERE duplicate_id=?"
        )->execute([$U['user_id'], $note, $duplicateId]);
        $pdo->prepare("UPDATE found_reports SET duplicate_status='FALSE_REPORT' WHERE found_report_id=?")
            ->execute([(int)$row['second_found_report_id']]);
        $oldStatus = 'POSSIBLE_DUPLICATE';
        $newStatus = 'FALSE_REPORT';
    }

    audit('FOUND_DUPLICATE_REVIEW', 'found_report_duplicate', $duplicateId, $oldStatus,
        ['decision' => $newStatus, 'note' => $note]);
    notify((int)$row['finder1_user_id'], 'FOUND_DUPLICATE_REVIEWED', 'Found-report review updated',
        'Staff updated the possible duplicate relationship for ' . $row['first_reference'] . '.', APP_URL . '/student/my-reports.php');
    notify((int)$row['finder2_user_id'], 'FOUND_DUPLICATE_REVIEWED', 'Found-report review updated',
        'Staff updated the possible duplicate relationship for ' . $row['second_reference'] . '.', APP_URL . '/student/my-reports.php');
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('found/duplicates: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => 'The duplicate review could not be saved.'], 500);
}

json_response(['ok' => true, 'message' => 'Duplicate review decision saved.']);
