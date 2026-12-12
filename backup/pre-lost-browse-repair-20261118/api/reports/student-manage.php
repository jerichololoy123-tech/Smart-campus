<?php
/** Student-owned lost/found report updates and cancellations. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$user = current_user();
$action = (string)($in['action'] ?? '');
$type = strtolower((string)($in['report_type'] ?? ''));
$id = filter_var($in['report_id'] ?? null, FILTER_VALIDATE_INT);
$replacementPhoto = null;
$oldPhotoReferences = [];
if (!in_array($type, ['lost', 'found'], true) || !$id || $id < 1
    || !in_array($action, ['update_own', 'cancel_own'], true)) {
    json_response(['ok' => false, 'error' => 'Choose a valid report action.'], 422);
}

try {
    $pdo->beginTransaction();
    if ($type === 'lost') {
        $stmt = $pdo->prepare(
            "SELECT lr.lost_report_id AS report_id, lr.reporter_user_id AS owner_id, lr.status AS report_status,
                    lr.lost_at AS event_at, lr.location_id, lr.place_detail, i.item_id, i.category_id,
                    i.name, i.reference_code, i.description, i.brand, i.model, i.color, i.unique_marks, i.status AS item_status,
                    EXISTS (SELECT 1 FROM matches m WHERE m.lost_report_id=lr.lost_report_id
                              AND m.status<>'REJECTED') AS has_match
               FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id
              WHERE lr.lost_report_id=? FOR UPDATE"
        );
    } else {
        $stmt = $pdo->prepare(
            "SELECT fr.found_report_id AS report_id, fr.finder_user_id AS owner_id, fr.status AS report_status,
                    fr.found_at AS event_at, fr.location_id, fr.place_detail, fr.received_by,
                    fr.publicly_available_at, i.item_id, i.category_id, i.name, i.description, i.brand,
                    i.model, i.color, i.item_condition, i.unique_marks, i.reference_code, i.status AS item_status,
                    EXISTS (SELECT 1 FROM custody_records cu WHERE cu.item_id=i.item_id) AS has_custody,
                    EXISTS (SELECT 1 FROM claims c WHERE c.found_report_id=fr.found_report_id) AS has_claim,
                    EXISTS (SELECT 1 FROM release_transactions rt WHERE rt.item_id=i.item_id) AS has_handover
               FROM found_reports fr JOIN items i ON i.item_id=fr.item_id
              WHERE fr.found_report_id=? FOR UPDATE"
        );
    }
    $stmt->execute([$id]);
    $report = $stmt->fetch();
    if (!$report || (int)$report['owner_id'] !== (int)$user['user_id']) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'That report could not be found.'], 404);
    }
    $editable = $report['report_status'] === 'OPEN' && $report['item_status'] === 'REPORTED';
    if ($type === 'lost') $editable = $editable && !(int)$report['has_match'];
    else $editable = $editable && !$report['received_by'] && !$report['publicly_available_at']
        && !(int)$report['has_custody'] && !(int)$report['has_claim'] && !(int)$report['has_handover'];
    if (!$editable) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This report can no longer be changed because staff review or a related workflow has started. Contact the office for help.'], 409);
    }

    if ($action === 'cancel_own') {
        $table = $type === 'lost' ? 'lost_reports' : 'found_reports';
        $key = $type === 'lost' ? 'lost_report_id' : 'found_report_id';
        $pdo->prepare("UPDATE {$table} SET status=? WHERE {$key}=? AND status='OPEN'")
            ->execute([$type === 'lost' ? 'CANCELLED' : 'ARCHIVED', $id]);
        $pdo->prepare("UPDATE items SET status='ARCHIVED' WHERE item_id=? AND status='REPORTED'")
            ->execute([(int)$report['item_id']]);
        audit('STUDENT_REPORT_CANCELLED', $type . '_report', $id, 'OPEN', $type === 'lost' ? 'CANCELLED' : 'ARCHIVED');
        $recipientPath = $type === 'lost' ? APP_URL . '/office-a/lost-reports.php' : APP_URL . '/office-a/found-items.php';
        notify_role('office_a', 'STUDENT_REPORT_CANCELLED', 'Student cancelled a report',
            display_name($user) . ' cancelled ' . $report['reference_code'] . ' (' . $report['name'] . ').',
            $recipientPath);
        notify_role('admin', 'STUDENT_REPORT_CANCELLED', 'Student cancelled a report',
            display_name($user) . ' cancelled ' . $report['reference_code'] . ' (' . $report['name'] . ').',
            APP_URL . '/admin/reports.php');
        $pdo->commit();
        json_response(['ok' => true, 'message' => 'Report cancelled.']);
    }

    $categoryId = filter_var($in['category_id'] ?? null, FILTER_VALIDATE_INT);
    $locationId = filter_var($in['location_id'] ?? null, FILTER_VALIDATE_INT);
    $name = trim((string)($in['name'] ?? ''));
    $description = trim((string)($in['description'] ?? ''));
    $brand = trim((string)($in['brand'] ?? ''));
    $color = trim((string)($in['color'] ?? ''));
    $place = trim((string)($in['place_detail'] ?? ''));
    $dateInput = trim((string)($in[$type === 'lost' ? 'lost_at' : 'found_at'] ?? ''));
    $timestamp = strtotime($dateInput);
    if (!$categoryId || $categoryId < 1 || !$locationId || $locationId < 1
        || mb_strlen($name) < 3 || mb_strlen($name) > 120
        || mb_strlen($description) < 10 || mb_strlen($description) > 5000
        || mb_strlen($brand) > 60 || mb_strlen($color) > 40 || mb_strlen($place) > 160
        || !$timestamp || $timestamp > time() + 300
        || ($type === 'lost' && $timestamp < strtotime('-2 years'))) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Check the item details, category, location, and past date.'], 422);
    }
    foreach ([['categories', 'category_id', $categoryId, (int)$report['category_id']],
              ['locations', 'location_id', $locationId, (int)$report['location_id']]] as [$table, $key, $value, $current]) {
        $valid = $pdo->prepare("SELECT 1 FROM {$table} WHERE {$key}=? AND (is_active=1 OR {$key}=?)");
        $valid->execute([$value, $current]);
        if (!$valid->fetchColumn()) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Choose an available category and campus location.'], 422);
        }
    }
    $model = trim((string)($in['model'] ?? ''));
    $marks = trim((string)($in['unique_marks'] ?? ''));
    $condition = trim((string)($in['item_condition'] ?? ''));
    if (mb_strlen($model) > 60 || mb_strlen($marks) > 255 || mb_strlen($condition) > 60) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'One or more item details are too long.'], 422);
    }
    if ($type === 'found' && !in_array($condition, ['', 'Good', 'Damaged', 'Wet', 'Incomplete'], true)) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Choose a valid item condition.'], 422);
    }
    $hasReplacementPhoto = isset($_FILES['photo']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if ($hasReplacementPhoto) {
        try {
            $replacementPhoto = store_upload('photo', 'items', $type === 'lost' ? 'PRIVATE' : 'PUBLIC');
        } catch (RuntimeException $uploadError) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => $uploadError->getMessage()], 422);
        }
        if (!$replacementPhoto) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Choose a valid replacement photo.'], 422);
        }
        $photoStmt = $pdo->prepare('SELECT file_reference FROM item_photos WHERE item_id=? FOR UPDATE');
        $photoStmt->execute([(int)$report['item_id']]);
        $oldPhotoReferences = $photoStmt->fetchAll(PDO::FETCH_COLUMN);
        $pdo->prepare('DELETE FROM item_photos WHERE item_id=?')->execute([(int)$report['item_id']]);
        $pdo->prepare('INSERT INTO item_photos (item_id,file_reference,visibility,uploaded_by) VALUES (?,?,?,?)')
            ->execute([(int)$report['item_id'], $replacementPhoto, $type === 'lost' ? 'PRIVATE' : 'PUBLIC', $user['user_id']]);
        foreach ($oldPhotoReferences as $oldReference) {
            $pdo->prepare('DELETE FROM file_metadata WHERE file_reference=?')->execute([$oldReference]);
        }
    }
    $pdo->prepare(
        'UPDATE items SET category_id=?, name=?, description=?, brand=?, model=?, color=?, unique_marks=?, item_condition=? WHERE item_id=?'
    )->execute([$categoryId, $name, $description, $brand ?: null, $model ?: null, $color ?: null,
                $type === 'lost' ? ($marks ?: null) : ($report['unique_marks'] ?: null),
                $type === 'found' ? ($condition ?: null) : null,
                (int)$report['item_id']]);
    $table = $type === 'lost' ? 'lost_reports' : 'found_reports';
    $key = $type === 'lost' ? 'lost_report_id' : 'found_report_id';
    $dateField = $type === 'lost' ? 'lost_at' : 'found_at';
    $pdo->prepare("UPDATE {$table} SET {$dateField}=?, location_id=?, place_detail=? WHERE {$key}=?")
        ->execute([date('Y-m-d H:i:s', $timestamp), $locationId, $place ?: null, $id]);
    audit('STUDENT_REPORT_UPDATED', $type . '_report', $id,
        ['name' => $report['name'], 'description' => $report['description']],
        ['name' => $name, 'description' => $description]);
    if ($replacementPhoto) {
        audit('ITEM_PHOTO_REPLACED', 'item', (int)$report['item_id'], $oldPhotoReferences, $replacementPhoto);
    }
    $matches = $type === 'lost' ? run_matching_for_lost((int)$id) : 0;
    $pdo->commit();
    foreach ($oldPhotoReferences as $oldReference) {
        $oldPath = UPLOAD_PATH . '/' . $oldReference;
        if (is_file($oldPath) && !unlink($oldPath)) error_log('reports/student-manage: could not remove replaced report photo');
    }
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    discard_uncommitted_upload($replacementPhoto);
    error_log('reports/student-manage: ' . $exception->getMessage());
    json_response(['ok' => false, 'error' => 'The report could not be updated. Please try again.'], 500);
}

$message = 'Report updated.';
if (!empty($matches)) {
    $message .= ' ' . $matches . ' possible ' . ($matches === 1 ? 'match was' : 'matches were') . ' found.';
}
json_response(['ok' => true, 'message' => $message, 'redirect' => APP_URL . '/student/my-reports.php']);
