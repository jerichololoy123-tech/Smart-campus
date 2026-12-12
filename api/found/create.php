<?php
/** POST /api/found/create.php — register an item that was handed in. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['student','staff','security'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
if (($in['photo_expected'] ?? '') === '1'
    && (!isset($_FILES['photo']) || ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE)) {
    json_response(['ok' => false, 'error' => 'The selected photo did not reach the server. Choose it again and retry.'], 422);
}
$U = current_user();
$isOfficeA = in_array($U['role_name'], ['staff','security'], true);
if (!in_array($U['role_name'], ['student', 'staff','security'], true)) {
    json_response(['ok' => false, 'error' => 'This account cannot register found items.'], 403);
}

$categoryId  = (int)($in['category_id'] ?? 0);
$name        = trim((string)($in['name'] ?? ''));
$description = trim((string)($in['description'] ?? ''));
$foundAt     = trim((string)($in['found_at'] ?? ''));
$locationId  = (int)($in['location_id'] ?? 0);
$brand       = trim((string)($in['brand'] ?? ''));
$model       = trim((string)($in['model'] ?? ''));
$color       = trim((string)($in['color'] ?? ''));
$condition   = trim((string)($in['item_condition'] ?? ''));
$marks       = trim((string)($in['unique_marks'] ?? ''));   // private: used to test ownership
$storage     = trim((string)($in['storage_place'] ?? ''));
$holder      = trim((string)($in['holder_name'] ?? ''));
$anonymousValue = $in['anonymous_reporter'] ?? null;
$anonymousReporter = $U['role_name'] === 'student'
    && ($anonymousValue === '1' || $anonymousValue === 1);
$physicalPossession = $U['role_name'] === 'student'
    ? (string)($in['physical_possession'] ?? '')
    : null;
$proposedLostReportId = null;
$matchingFailed = false;
if (isset($in['proposed_lost_report_id']) && (string)$in['proposed_lost_report_id'] !== '') {
    if ($U['role_name'] !== 'student') {
        json_response(['ok' => false, 'error' => 'Only students can suggest a Lost Report when reporting a found item.'], 403);
    }
    $parsedLostReportId = filter_var($in['proposed_lost_report_id'], FILTER_VALIDATE_INT);
    if (!$parsedLostReportId || $parsedLostReportId < 1) {
        json_response(['ok' => false, 'error' => 'Choose a valid Lost Report to suggest.'], 422);
    }
    $proposedLostReportId = (int)$parsedLostReportId;
}

$errors = [];
if ($categoryId <= 0)             $errors[] = 'Choose a category.';
if (mb_strlen($name) < 3 || mb_strlen($name)>120) $errors[] = 'Give the item a name between 3 and 120 characters.';
if (mb_strlen($description) < 10 || mb_strlen($description)>2000) $errors[] = 'Describe the item in 10 to 2,000 characters.';
if (mb_strlen($brand)>60 || mb_strlen($model)>60 || mb_strlen($color)>40 || mb_strlen($marks)>255 || mb_strlen($condition)>60) $errors[] = 'One or more item details are too long.';
if ($condition!=='' && !in_array($condition,['Good','Damaged','Wet','Incomplete'],true)) $errors[] = 'Choose a valid item condition.';
if ($locationId <= 0)             $errors[] = 'Choose where it was found.';
if (!$isOfficeA && !in_array($physicalPossession, ['HAS_ITEM', 'DOES_NOT_HAVE', 'ALREADY_TURNED_IN'], true)) {
    $errors[] = 'Tell us where the physical item is now.';
}
$ts = strtotime($foundAt);
if (!$ts)                         $errors[] = 'Enter when it was found.';
elseif ($ts > time() + 300)       $errors[] = 'The date and time cannot be in the future.';
if ($errors) json_response(['ok' => false, 'error' => implode(' ', $errors)], 422);

$stmt=$pdo->prepare('SELECT 1 FROM categories WHERE category_id=? AND is_active=1');
$stmt->execute([$categoryId]); if(!$stmt->fetchColumn()) json_response(['ok'=>false,'error'=>'That category is not available.'],422);
$stmt=$pdo->prepare('SELECT 1 FROM locations WHERE location_id=? AND is_active=1');
$stmt->execute([$locationId]); if(!$stmt->fetchColumn()) json_response(['ok'=>false,'error'=>'That location is not available.'],422);

try {
    $photo = store_upload('photo', 'found-items', 'PUBLIC', (int)$U['user_id']);
} catch (RuntimeException $ex) {
    json_response(['ok' => false, 'error' => $ex->getMessage()], 422);
}

try {
    $pdo->beginTransaction();
    if($U['role_name']==='student'){
        $userLock = $pdo->prepare('SELECT user_id FROM users WHERE user_id=? AND status=\'ACTIVE\' FOR UPDATE');
        $userLock->execute([(int)$U['user_id']]);
        if (!$userLock->fetchColumn()) {
            $pdo->rollBack();
            discard_uncommitted_upload($photo);
            json_response(['ok' => false, 'error' => 'Your account is not active.'], 403);
        }
    }
    $proposedLostReport = null;
    if ($proposedLostReportId !== null) {
        $stmt = $pdo->prepare(
            "SELECT lr.lost_report_id, lr.reporter_user_id, lr.lost_at, lr.location_id,
                    i.category_id, i.name, i.description, i.brand, i.model, i.color, i.unique_marks
               FROM lost_reports lr
               JOIN items i ON i.item_id=lr.item_id
               JOIN users reporter ON reporter.user_id=lr.reporter_user_id
               JOIN roles reporter_role ON reporter_role.role_id=reporter.role_id
               LEFT JOIN students reporter_student ON reporter_student.user_id=reporter.user_id
              WHERE lr.lost_report_id=?
                AND lr.reporter_user_id<>?
                AND lr.status IN ('OPEN','MATCHED')
                AND lr.student_visible=1
                AND i.kind='LOST'
                AND i.status IN ('REPORTED','POSSIBLE_MATCH','UNDER_REVIEW','CLAIM_PENDING')
                AND reporter_role.role_name='student'
                AND reporter.status='ACTIVE'
                AND reporter.email_verified_at IS NOT NULL
              FOR UPDATE"
        );
        $stmt->execute([$proposedLostReportId, (int)$U['user_id']]);
        $proposedLostReport = $stmt->fetch() ?: null;
        if (!$proposedLostReport) {
            $pdo->rollBack();
            discard_uncommitted_upload($photo);
            json_response(['ok' => false, 'error' => 'That Lost Report is no longer eligible for a finder suggestion, or it belongs to your account.'], 409);
        }
        $duplicateResponse = $pdo->prepare(
            "SELECT 1 FROM matches m
               JOIN found_reports prior ON prior.found_report_id=m.found_report_id
              WHERE m.lost_report_id=? AND prior.finder_user_id=? AND m.status<>'REJECTED'
                AND prior.status NOT IN ('REJECTED','CLOSED','RESOLVED','ARCHIVED')
              LIMIT 1 FOR UPDATE"
        );
        $duplicateResponse->execute([$proposedLostReportId, (int)$U['user_id']]);
        if ($duplicateResponse->fetchColumn()) {
            $pdo->rollBack();
            discard_uncommitted_upload($photo);
            json_response(['ok' => false, 'error' => 'You have already submitted a response for this Lost Report.'], 409);
        }
    }
    $reference = generate_reference_code('FND');

    $pdo->prepare(
        "INSERT INTO items (reference_code, category_id, name, description, brand, model, color,
                            unique_marks, item_condition, kind, status, created_by)
         VALUES (?,?,?,?,?,?,?,?,?, 'FOUND', 'REPORTED', ?)"
    )->execute([$reference, $categoryId, $name, $description, $brand ?: null, $model ?: null,
                $color ?: null, $marks ?: null, $condition ?: null, $U['user_id']]);
    $itemId = (int)$pdo->lastInsertId();

    if ($photo) {
        $pdo->prepare("INSERT INTO item_photos (item_id, file_reference, visibility, uploaded_by)
                       VALUES (?,?, 'PUBLIC', ?)")->execute([$itemId, $photo, $U['user_id']]);
    }

    $pdo->prepare(
        "INSERT INTO found_reports
            (item_id, finder_user_id, found_at, location_id, physical_possession,
             received_by, storage_place, anonymous_reporter)
         VALUES (?,?,?,?,?,?,?,?)"
    )->execute([$itemId, $U['user_id'], date('Y-m-d H:i:s', $ts), $locationId,
                $physicalPossession, null, null, $anonymousReporter ? 1 : 0]);
    $foundReportId = (int)$pdo->lastInsertId();

    if ($proposedLostReport) {
        $foundForMatch = [
            'found_report_id' => $foundReportId,
            'found_at' => date('Y-m-d H:i:s', $ts),
            'location_id' => $locationId,
            'category_id' => $categoryId,
            'name' => $name,
            'description' => $description,
            'brand' => $brand,
            'model' => $model,
            'color' => $color,
            'unique_marks' => $marks,
        ];
        if (!record_match($proposedLostReport, $foundForMatch, score_pair($proposedLostReport, $foundForMatch))) {
            $pdo->rollBack();
            discard_uncommitted_upload($photo);
            json_response(['ok' => false, 'error' => 'The Lost Report suggestion could not be linked. Please try again.'], 409);
        }
    }

    $matchingFailed = true;
    $matches = run_matching_for_found((int)$foundReportId);
    $matchingFailed = false;
    if ($proposedLostReportId !== null) {
        $pdo->prepare(
            "UPDATE matches
                SET match_reasons=CONCAT_WS('; ', NULLIF(match_reasons,''), 'Suggested by finder; Staff A review required')
              WHERE found_report_id=? AND lost_report_id=? AND status IN ('POSSIBLE','UNDER_REVIEW')
                AND LOCATE('Suggested by finder', COALESCE(match_reasons,''))=0"
        )->execute([$foundReportId, $proposedLostReportId]);
    }

    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    discard_uncommitted_upload($photo);
    error_log('found/create: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => $matchingFailed
        ? 'Possible matches could not be generated, so the found report was not saved. Please try again.'
        : 'The item could not be saved. Try again.'], 500);
}

audit('REPORT_CREATED', 'found_report', $foundReportId, null, [
    'reference' => $reference,
    'physical_possession' => $physicalPossession ?? 'OFFICE_ENTRY',
    'anonymous_reporter' => $anonymousReporter ? 1 : 0,
]);
notify_role('staff', 'FOUND_REPORTED', 'A found item needs intake review',
    display_name($U) . ' reported "' . $name . '" (' . $reference . '). Physical possession answer: '
        . ($physicalPossession ?? 'staff entry') . '. Confirm actual receipt before recording custody.',
    APP_URL . '/office-a/found-items.php');
notify_role('security', 'FOUND_REPORTED', 'A found item was reported',
    display_name($U) . ' reported "' . $name . '" (' . $reference . ').',
    APP_URL . '/staff/found-items.php');
notify_role('admin', 'FOUND_REPORTED', 'New found-item report',
    display_name($U) . ' reported "' . $name . '" (' . $reference . '). The physical item has not yet been received.',
    APP_URL . '/admin/reports.php?type=FOUND');
detect_duplicate_found_reports((int)$foundReportId);
if (!$isOfficeA) {
    $studentMessage = match ($physicalPossession) {
        'HAS_ITEM' => 'Bring the item to the Lost & Found Office. It is not in inventory until staff confirm physical receipt.',
        'ALREADY_TURNED_IN' => 'Your report says the item was handed to staff. Staff must confirm the physical receipt in the system.',
        default => 'You reported the item but do not currently have it. Staff will review the details; no inventory is created until the item is physically received.',
    };
    notify((int)$U['user_id'], 'FOUND_REPORT_SUBMITTED', 'Your found-item report was submitted',
        'Your report ' . $reference . ' was saved. ' . $studentMessage,
        APP_URL . '/student/my-reports.php#found-report-' . $foundReportId, 'student');
}

json_response([
    'ok' => true,
    'message' => $isOfficeA
        ? "Registered as $reference. Confirm physical receipt before adding it to inventory."
        : "Found-item report submitted as $reference. " . $studentMessage
            . ($proposedLostReportId !== null ? ' Your suggested Lost Report was linked for Staff A review; it is not an ownership decision.' : ''),
    'reference' => $reference,
    'matches' => $matches,
    'status' => $isOfficeA ? 'REPORTED' : match ($physicalPossession) {
        'DOES_NOT_HAVE' => 'PHYSICAL_ITEM_NOT_WITH_REPORTER',
        'ALREADY_TURNED_IN' => 'AWAITING_OFFICE_CONFIRMATION',
        default => 'AWAITING_PHYSICAL_TURNOVER',
    },
    'photo_reference' => $photo,
    'photo_url' => $photo ? item_photo_url($photo) : null,
    'redirect' => $isOfficeA ? APP_URL . '/office-a/found-items.php' : APP_URL . '/student/my-reports.php#found-report-' . $foundReportId,
]);
