<?php
/** POST /api/items/custody.php — staff log custody, storage or status of a found item. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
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

if ($action === 'transfer_discrepancy') {
    $transferId=(int)($in['transfer_id'] ?? 0);
    $note=trim((string)($in['discrepancy_note'] ?? ''));
    if($transferId<1||mb_strlen($note)<5||mb_strlen($note)>255){
        json_response(['ok'=>false,'error'=>'Enter a transfer discrepancy of 5 to 255 characters.'],422);
    }
    try{
        $pdo->beginTransaction();
        $stmt=$pdo->prepare("SELECT st.*,i.name,i.reference_code FROM security_transfers st JOIN items i ON i.item_id=st.item_id WHERE st.transfer_id=? AND st.item_id=? FOR UPDATE");
        $stmt->execute([$transferId,$itemId]);$transfer=$stmt->fetch();
        if(!$transfer||$transfer['status']!=='PENDING'){
            $pdo->rollBack();json_response(['ok'=>false,'error'=>'This transfer is not pending.'],409);
        }
        $pdo->prepare("UPDATE security_transfers SET discrepancy_note=?,updated_at=NOW() WHERE transfer_id=?")
            ->execute([$note,$transferId]);
        audit('SECURITY_TRANSFER_DISCREPANCY','security_transfer',$transferId,'PENDING','PENDING');
        notify((int)$transfer['transferring_user_id'],'SECURITY_TRANSFER_DISCREPANCY','Security transfer discrepancy',
            'Staff could not accept transfer '.$transfer['reference_code'].' for '.$transfer['name'].': '.$note,
            APP_URL.'/staff/handover-history.php');
        $pdo->commit();
    }catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        error_log('items/custody transfer_discrepancy: '.$e->getMessage());
        json_response(['ok'=>false,'error'=>'The discrepancy could not be recorded.'],500);
    }
    json_response(['ok'=>true,'message'=>'Transfer discrepancy recorded. The transfer remains unresolved.']);
}

if ($action === 'transfer_receive') {
    $transferId=(int)($in['transfer_id'] ?? 0);
    $storage=trim((string)($in['storage_place'] ?? ''));
    $remarks=trim((string)($in['remarks'] ?? $in['reason'] ?? ''));
    if($transferId<1||mb_strlen($storage)>120||mb_strlen($remarks)>255){
        json_response(['ok'=>false,'error'=>'Choose a valid transfer and enter a storage location.'],422);
    }
    try{
        $pdo->beginTransaction();
        $stmt=$pdo->prepare("SELECT st.*,i.status AS item_status,fr.status AS found_status
          FROM security_transfers st
          JOIN items i ON i.item_id=st.item_id
          JOIN found_reports fr ON fr.found_report_id=st.found_report_id
         WHERE st.transfer_id=? AND st.item_id=? FOR UPDATE");
        $stmt->execute([$transferId,$itemId]);$transfer=$stmt->fetch();
        if(!$transfer||$transfer['status']!=='PENDING'
            ||!in_array($transfer['found_status'],['OPEN','MATCHED'],true)
            ||in_array($transfer['item_status'],['RELEASED','RETURNED','ARCHIVED','UNCLAIMED'],true)){
            $pdo->rollBack();json_response(['ok'=>false,'error'=>'This transfer is not pending.'],409);
        }
        $existing=$pdo->prepare("SELECT 1 FROM custody_records WHERE item_id=? AND status='IN_CUSTODY'");
        $existing->execute([$itemId]);
        if($existing->fetchColumn()){
            $pdo->rollBack();json_response(['ok'=>false,'error'=>'The item is already in custody.'],409);
        }
        $pdo->prepare("INSERT INTO custody_records(item_id,holder_name,storage_place,remarks,received_by) VALUES(?,?,?,?,?)")
            ->execute([$itemId,'Lost & Found desk',$storage ?: 'Main storage',$remarks ?: null,(int)$U['user_id']]);
        $newCustodyId=(int)$pdo->lastInsertId();
        $pdo->prepare(
            "INSERT INTO custody_storage_history
             (custody_id,item_id,previous_storage_place,new_storage_place,changed_by,changed_at)
             VALUES (?,?,?,?,?,NOW())"
        )->execute([$newCustodyId,$itemId,null,$storage ?: 'Main storage',(int)$U['user_id']]);
        $pdo->prepare("UPDATE security_transfers SET status='RECEIVED_BY_STAFF',receiving_staff_user_id=?,received_at=NOW() WHERE transfer_id=?")
            ->execute([(int)$U['user_id'],$transferId]);
        $pdo->prepare("UPDATE found_reports SET received_by=?,storage_place=? WHERE found_report_id=?")
            ->execute([(int)$U['user_id'],$storage ?: 'Main storage',(int)$transfer['found_report_id']]);
        audit('SECURITY_TRANSFER_RECEIVED','found_report',(int)$transfer['found_report_id'],null,['transfer_id'=>$transferId,'received_by'=>$U['user_id'],'storage_place'=>$storage ?: 'Main storage']);
        notify((int)$transfer['transferring_user_id'],'SECURITY_TRANSFER_RECEIVED','Staff received the transferred item',
            'Staff confirmed physical receipt of your transferred found item.',
            APP_URL.'/staff/handover-history.php');
        run_matching_for_found((int)$transfer['found_report_id']);
        $pdo->commit();
    }catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        error_log('items/custody transfer_receive: '.$e->getMessage());
        json_response(['ok'=>false,'error'=>'The transfer receipt could not be recorded.'],500);
    }
    json_response(['ok'=>true,'message'=>'Transfer received and custody recorded.']);
}

if ($action === 'receive') {
    if ($item['kind'] !== 'FOUND' || !$item['found_report_id']) {
        json_response(['ok' => false, 'error' => 'Only found items can be received into custody.'], 409);
    }
    $holder  = trim((string)($in['holder_name'] ?? 'Lost & Found desk'));
    $storage = trim((string)($in['storage_place'] ?? 'Main storage'));
    $remarks = trim((string)($in['remarks'] ?? $in['reason'] ?? ''));
    if (mb_strlen($holder) > 120 || mb_strlen($storage) > 120 || mb_strlen($remarks) > 255) {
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
        $pendingTransfer = $pdo->prepare(
            "SELECT transfer_id FROM security_transfers
              WHERE found_report_id=? AND status='PENDING' FOR UPDATE"
        );
        $pendingTransfer->execute([(int)$item['found_report_id']]);
        if ($pendingTransfer->fetchColumn()) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'This item has a pending Security transfer. Confirm Office A receipt through that transfer.'], 409);
        }
        $stmt = $pdo->prepare("SELECT 1 FROM custody_records WHERE item_id=? AND status='IN_CUSTODY'");
        $stmt->execute([$itemId]);
        if ($stmt->fetchColumn()) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'This item is already in custody.'], 409);
        }
        $pdo->prepare("INSERT INTO custody_records (item_id, holder_name, storage_place, remarks, received_by)
                       VALUES (?,?,?,?,?)")->execute([$itemId, $holder ?: 'Lost & Found desk', $storage, $remarks ?: null, $U['user_id']]);
        $newCustodyId=(int)$pdo->lastInsertId();
        $pdo->prepare(
            "INSERT INTO custody_storage_history
             (custody_id,item_id,previous_storage_place,new_storage_place,changed_by,changed_at)
             VALUES (?,?,?,?,?,NOW())"
        )->execute([$newCustodyId,$itemId,null,$storage,(int)$U['user_id']]);
        $pdo->prepare("UPDATE found_reports SET received_by=?, storage_place=? WHERE found_report_id=?")
            ->execute([$U['user_id'], $storage, $item['found_report_id']]);
        notify((int)$item['finder_user_id'], 'FOUND_ITEM_RECEIVED', 'Staff received the found item',
            $item['name'] . ' (' . $item['reference_code'] . ') has been physically received by Staff and recorded in custody.',
            APP_URL . '/student/my-reports.php');
        notify_role('admin', 'FOUND_ITEM_RECEIVED', 'Found item received into custody',
            $item['reference_code'] . ' has been physically received by Staff and recorded in custody.',
            APP_URL . '/admin/reports.php?type=FOUND');
        audit('CUSTODY_RECEIVED', 'item', $itemId, 'AWAITING_PHYSICAL_SUBMISSION', [
            'custody_status' => 'IN_CUSTODY',
            'receiving_office' => 'Staff',
            'storage_place' => $storage,
        ]);
        run_matching_for_found((int)$item['found_report_id']);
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
            $historyTable = $pdo->query(
                "SELECT COUNT(*) FROM information_schema.tables
                  WHERE table_schema=DATABASE() AND table_name='custody_storage_history'"
            )->fetchColumn();
            if ((int)$historyTable === 1) {
                $pdo->prepare(
                    "INSERT INTO custody_storage_history
                     (custody_id,item_id,previous_storage_place,new_storage_place,changed_by,changed_at)
                     VALUES (?,?,?,?,?,NOW())"
                )->execute([
                    (int)$custody['custody_id'],
                    $itemId,
                    (string)$custody['storage_place'],
                    $storage,
                    (int)$U['user_id'],
                ]);
            }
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
            "SELECT fr.found_report_id, fr.status, fr.review_status, fr.publicly_available_at, fr.finder_user_id,
                    i.status AS item_status, i.name, i.reference_code,
                    EXISTS (SELECT 1 FROM custody_records cu
                             WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY') AS in_custody
               FROM found_reports fr JOIN items i ON i.item_id=fr.item_id
              WHERE i.item_id=? FOR UPDATE"
        );
        $stmt->execute([$itemId]);
        $report = $stmt->fetch();
        if (!$report || !in_array($report['status'], ['OPEN','MATCHED'], true)
            || $report['review_status'] !== 'VERIFIED'
            || !in_array($report['item_status'], ['REPORTED','VERIFIED','UNDER_REVIEW','POSSIBLE_MATCH'], true)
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
            $reason=trim((string)($in['reason']??$in['notes']??''));
            if(mb_strlen($reason)<5||mb_strlen($reason)>500){
                $pdo->rollBack();
                json_response(['ok'=>false,'error'=>'Enter a 5 to 500 character reason for under-review status.'],422);
            }
            $pdo->prepare("UPDATE found_reports SET review_status='UNDER_REVIEW',information_request=?,information_requested_at=NOW(),information_requested_by=?,reviewed_by=?,reviewed_at=NULL WHERE found_report_id=?")
                ->execute([$reason,(int)$U['user_id'],(int)$U['user_id'],(int)$lockedItem['found_report_id']]);
            audit('FOUND_REPORT_REVIEW_STARTED','found_report',(int)$lockedItem['found_report_id'],$lockedItem['status'],['item_status'=>'UNDER_REVIEW','reason'=>$reason]);
        }
        if (in_array($status, ['UNCLAIMED','ARCHIVED'], true)) {
            $reason=trim((string)($in['reason']??$in['notes']??''));
            if(mb_strlen($reason)<5||mb_strlen($reason)>500){
                $pdo->rollBack();
                json_response(['ok'=>false,'error'=>'Enter a 5 to 500 character reason before marking this item unclaimed.'],422);
            }
            $retentionDays=(int)setting('unclaimed_days','90');
            $fr=$pdo->prepare("SELECT fr.created_at,fr.status,fr.review_status,fr.publicly_available_at,
              EXISTS(SELECT 1 FROM custody_records cu WHERE cu.item_id=fr.item_id AND cu.status='IN_CUSTODY') AS in_custody,
              EXISTS(SELECT 1 FROM matches m WHERE m.found_report_id=fr.found_report_id AND m.status IN ('POSSIBLE','UNDER_REVIEW','CONFIRMED')) AS possible_match,
              EXISTS(SELECT 1 FROM release_transactions rt WHERE rt.item_id=fr.item_id) AS released
              FROM found_reports fr WHERE fr.found_report_id=?");
            $fr->execute([(int)$lockedItem['found_report_id']]);$eligibility=$fr->fetch();
            if(!$eligibility){$pdo->rollBack();json_response(['ok'=>false,'error'=>'The found report could not be loaded.'],404);}
            if(!(int)$eligibility['in_custody']){$pdo->rollBack();json_response(['ok'=>false,'error'=>'The item must be in Staff custody before it can be marked unclaimed.'],409);}
            if((int)$eligibility['released']){$pdo->rollBack();json_response(['ok'=>false,'error'=>'A released item cannot be marked unclaimed.'],409);}
            if($eligibility['review_status']==='INFORMATION_REQUIRED'||$eligibility['review_status']==='UNDER_REVIEW'){$pdo->rollBack();json_response(['ok'=>false,'error'=>'Resolve unresolved information or under-review investigation before marking unclaimed.'],409);}
            if((int)$eligibility['possible_match']){$pdo->rollBack();json_response(['ok'=>false,'error'=>'Pending or confirmed matches must be resolved before marking unclaimed.'],409);}
            $stmt = $pdo->prepare(
                "SELECT 1 FROM claims WHERE found_report_id=?
                  AND status IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE') LIMIT 1"
            );
            $stmt->execute([$lockedItem['found_report_id']]);
            if ($stmt->fetchColumn()) {
                $pdo->rollBack();
                json_response(['ok' => false, 'error' => 'Resolve active claims before archiving this item.'], 409);
            }
            $ageStmt=$pdo->prepare("SELECT DATEDIFF(NOW(),created_at) FROM found_reports WHERE found_report_id=?");
            $ageStmt->execute([(int)$lockedItem['found_report_id']]);$age=(int)$ageStmt->fetchColumn();
            if($age<$retentionDays){$pdo->rollBack();json_response(['ok'=>false,'error'=>"Institutional retention has not elapsed ({$age}/{$retentionDays} days)."],409);}
            $pdo->prepare("UPDATE found_reports SET status='UNCLAIMED',review_status='UNCLAIMED',reviewed_by=?,reviewed_at=NOW() WHERE found_report_id=?")
                ->execute([(int)$U['user_id'],(int)$lockedItem['found_report_id']]);
            audit('FOUND_ITEM_MARKED_UNCLAIMED','found_report',(int)$lockedItem['found_report_id'],$lockedItem['status'],['status'=>'UNCLAIMED','reason'=>$reason,'retention_days'=>$retentionDays]);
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
