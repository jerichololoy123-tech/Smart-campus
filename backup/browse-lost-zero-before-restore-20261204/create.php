<?php
/** POST /api/lost/create.php — a signed-in student reports a lost item. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$submissionKey = strtolower(trim((string)($in['submission_key'] ?? '')));
if (!preg_match('/^[a-f0-9]{32}$/', $submissionKey)) {
    json_response(['ok' => false, 'error' => 'Refresh the report form and try again.'], 422);
}
if (($in['confirm_duplicate'] ?? '') !== '1') {
    json_response(['ok' => false, 'error' => 'Confirm that this is a genuine, separate lost-item incident.'], 422);
}
if (($in['photo_expected'] ?? '') === '1'
    && (!isset($_FILES['photo']) || ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE)) {
    json_response(['ok' => false, 'error' => 'The selected photo did not reach the server. Choose it again and retry.'], 422);
}
$U = current_user();

$categoryId  = (int)($in['category_id'] ?? 0);
$name        = trim((string)($in['name'] ?? ''));
$description = trim((string)($in['description'] ?? ''));
$lostAt      = trim((string)($in['lost_at'] ?? ''));
$locationId  = (int)($in['location_id'] ?? 0);
$brand       = trim((string)($in['brand'] ?? ''));
$model       = trim((string)($in['model'] ?? ''));
$color       = trim((string)($in['color'] ?? ''));
$marks       = trim((string)($in['unique_marks'] ?? ''));
$placeDetail = trim((string)($in['place_detail'] ?? ''));
$matchingFailed = false;
$photo = null;

$errors = [];
if ($categoryId <= 0)            $errors[] = 'Choose a category.';
if (mb_strlen($name) < 3 || mb_strlen($name)>120) $errors[] = 'Give the item a name between 3 and 120 characters.';
if (mb_strlen($description) < 10 || mb_strlen($description)>2000)$errors[] = 'Describe the item in 10 to 2,000 characters.';
if (mb_strlen($brand)>60 || mb_strlen($model)>60 || mb_strlen($color)>40 || mb_strlen($marks)>255 || mb_strlen($placeDetail)>160) $errors[] = 'One or more optional details are too long.';
if ($locationId <= 0)            $errors[] = 'Choose where you lost it.';
$ts = strtotime($lostAt);
if (!$ts)                        $errors[] = 'Enter when you lost it.';
elseif ($ts > time() + 300)      $errors[] = 'The date and time cannot be in the future.';
elseif ($ts < strtotime('-2 years')) $errors[] = 'That date is too far in the past.';
if ($errors) json_response(['ok' => false, 'error' => implode(' ', $errors)], 422);

$stmt = $pdo->prepare("SELECT 1 FROM categories WHERE category_id=? AND is_active=1");
$stmt->execute([$categoryId]);
if (!$stmt->fetchColumn()) json_response(['ok' => false, 'error' => 'That category is not available.'], 422);
$stmt = $pdo->prepare("SELECT 1 FROM locations WHERE location_id=? AND is_active=1");
$stmt->execute([$locationId]);
if (!$stmt->fetchColumn()) json_response(['ok' => false, 'error' => 'That location is not available.'], 422);

/* A successful prior request with this key is returned instead of inserted again. */
$existingSubmission = $pdo->prepare(
    "SELECT lr.lost_report_id, i.reference_code,
            (SELECT p.file_reference FROM item_photos p WHERE p.item_id=i.item_id ORDER BY p.photo_id DESC LIMIT 1) AS photo
       FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id
      WHERE lr.reporter_user_id=? AND lr.client_request_id=? LIMIT 1"
);
$existingSubmission->execute([(int)$U['user_id'], $submissionKey]);
if ($saved = $existingSubmission->fetch()) {
    $matchCount = $pdo->prepare("SELECT COUNT(*) FROM matches WHERE lost_report_id=? AND status<>'REJECTED'");
    $matchCount->execute([(int)$saved['lost_report_id']]);
    json_response([
        'ok' => true,
        'message' => 'This report was already saved.',
        'reference' => (string)$saved['reference_code'],
        'matches' => (int)$matchCount->fetchColumn(),
        'photo_reference' => $saved['photo'],
        'photo_url' => $saved['photo'] ? item_photo_url((string)$saved['photo']) : null,
        'redirect' => APP_URL . '/student/my-reports.php',
        'already_submitted' => true,
    ]);
}

/* Warn about a possible duplicate lost report, but preserve a genuinely separate report. */
$stmt = $pdo->prepare(
    "SELECT lr.lost_report_id, lr.status, lr.created_at, lr.lost_at, lr.location_id,
            i.reference_code, i.name, i.description, i.category_id, i.brand, i.model, i.color, i.unique_marks
       FROM lost_reports lr JOIN items i ON i.item_id = lr.item_id
      WHERE lr.reporter_user_id = ? AND lr.status IN ('OPEN','MATCHED')
      ORDER BY lr.created_at DESC"
);
$stmt->execute([$U['user_id']]);
$duplicateReports = [];
foreach ($stmt->fetchAll() as $existing) {
    $score = 0;
    $sameName = mb_strtolower(trim((string)$existing['name'])) === mb_strtolower($name);
    if ($sameName) $score += 25;
    if ((int)$existing['category_id'] === $categoryId) $score += 20;
    if ((int)$existing['location_id'] === $locationId) $score += 15;
    if (mb_strtolower(trim((string)$existing['color'])) !== '' && mb_strtolower(trim((string)$existing['color'])) === mb_strtolower($color)) $score += 10;
    $sameMarks = mb_strtolower(trim((string)$existing['unique_marks'])) !== '' && mb_strtolower(trim((string)$existing['unique_marks'])) === mb_strtolower($marks);
    if ($sameMarks) $score += 15;
    $sameBrand = mb_strtolower(trim((string)$existing['brand'])) !== '' && mb_strtolower(trim((string)$existing['brand'])) === mb_strtolower($brand);
    if ($sameBrand) $score += 10;
    $sameModel = mb_strtolower(trim((string)$existing['model'])) !== '' && mb_strtolower(trim((string)$existing['model'])) === mb_strtolower($model);
    if ($sameModel) $score += 10;
    $dateDiff = abs(strtotime((string)$existing['lost_at']) - $ts) / 86400;
    if ($dateDiff <= 1) $score += 15;
    $newTokens = keyword_tokens($name . ' ' . $description);
    $oldTokens = keyword_tokens((string)$existing['name'] . ' ' . (string)$existing['description']);
    $overlap = 0;
    if ($newTokens && $oldTokens) {
        $overlap = count(array_intersect($newTokens, $oldTokens));
        if ($overlap) $score += (int)round(15 * min(1, $overlap / max(2, min(count($newTokens), count($oldTokens)))));
    }
    if (!$sameName && !$sameMarks && !$sameBrand && !$sameModel && $overlap < 2) continue;
    $score = min(100, $score);
    if ($score >= 40) {
        $duplicateReports[] = [
            'lost_report_id' => (int)$existing['lost_report_id'],
            'reference_code' => (string)$existing['reference_code'],
            'name' => (string)$existing['name'],
            'status' => (string)$existing['status'],
            'score' => $score,
        ];
    }
}
$confirmSimilar = ($in['confirm_similar'] ?? '') === '1';
if ($duplicateReports && !$confirmSimilar) {
    json_response([
        'ok' => false,
        'error' => 'Possible duplicate report detected',
        'duplicate_warning' => true,
        'existing_reports' => $duplicateReports,
    ], 409);
}

try {
    $pdo->beginTransaction();
    $pdo->prepare('SELECT user_id FROM users WHERE user_id=? FOR UPDATE')->execute([(int)$U['user_id']]);
    /* Recheck after the per-user lock so concurrent retries cannot create two reports. */
    $existingSubmission->execute([(int)$U['user_id'], $submissionKey]);
    if ($saved = $existingSubmission->fetch()) {
        $pdo->commit();
        $matchCount = $pdo->prepare("SELECT COUNT(*) FROM matches WHERE lost_report_id=? AND status<>'REJECTED'");
        $matchCount->execute([(int)$saved['lost_report_id']]);
        json_response([
            'ok' => true,
            'message' => 'This report was already saved.',
            'reference' => (string)$saved['reference_code'],
            'matches' => (int)$matchCount->fetchColumn(),
            'photo_reference' => $saved['photo'],
            'photo_url' => $saved['photo'] ? item_photo_url((string)$saved['photo']) : null,
            'redirect' => APP_URL . '/student/my-reports.php',
            'already_submitted' => true,
        ]);
    }

    $photoVisibility = ($in['share_photo'] ?? '') === '1' ? 'PUBLIC' : 'PRIVATE';
    try {
        $photo = store_upload('photo', 'lost-items', $photoVisibility, (int)$U['user_id']);
    } catch (RuntimeException $uploadError) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => $uploadError->getMessage()], 422);
    }
    $reference = generate_reference_code('LST');

    $pdo->prepare(
        "INSERT INTO items (reference_code, category_id, name, description, brand, model, color,
                            unique_marks, kind, status, created_by)
         VALUES (?,?,?,?,?,?,?,?, 'LOST', 'REPORTED', ?)"
    )->execute([$reference, $categoryId, $name, $description, $brand ?: null, $model ?: null,
                $color ?: null, $marks ?: null, $U['user_id']]);
    $itemId = (int)$pdo->lastInsertId();

    if ($photo) {
        $pdo->prepare("INSERT INTO item_photos (item_id, file_reference, visibility, uploaded_by)
                       VALUES (?,?,?,?)")->execute([$itemId, $photo, $photoVisibility, $U['user_id']]);
    }

    $pdo->prepare(
        "INSERT INTO lost_reports
            (item_id, reporter_user_id, client_request_id, student_visible, lost_at, location_id, place_detail)
         VALUES (?,?,?,?,?,?,?)"
    )->execute([$itemId, $U['user_id'], $submissionKey, $photoVisibility === 'PUBLIC' ? 1 : 0,
        date('Y-m-d H:i:s', $ts), $locationId, $placeDetail ?: null]);
    $lostReportId = (int)$pdo->lastInsertId();

    $matchingFailed = true;
    $matches = run_matching_for_lost($lostReportId);
    $matchingFailed = false;
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    discard_uncommitted_upload($photo);
    error_log('lost/create: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => $matchingFailed
        ? 'Possible matches could not be generated, so the lost report was not saved. Please try again.'
        : 'The report could not be saved. Try again.'], 500);
}

audit('REPORT_CREATED', 'lost_report', $lostReportId, null, $reference);
if ($confirmSimilar && $duplicateReports) {
    audit('DUPLICATE_OVERRIDE', 'lost_report', $lostReportId, null,
        'Student reviewed similar reports and confirmed this was a separate incident; possible duplicates: ' .
        implode(', ', array_column($duplicateReports, 'reference_code')));
    notify_role('staff', 'DUPLICATE_LOST_REPORT', 'Possible duplicate lost report',
        'Student confirmed ' . $reference . ' as separate after a duplicate warning.',
        APP_URL . '/office-a/lost-reports.php');
}
notify_role('staff', 'LOST_REPORT_SUBMITTED', 'New lost-item report',
    display_name($U) . ' reported "' . $name . '" (' . $reference . '). Review the new report.',
    APP_URL . '/office-a/lost-reports.php');
notify_role('admin', 'LOST_REPORT_SUBMITTED', 'New lost-item report',
    display_name($U) . ' reported "' . $name . '" (' . $reference . '). Review the new report.',
    APP_URL . '/admin/reports.php?type=LOST');
notify((int)$U['user_id'], 'LOST_REPORT_SUBMITTED', 'Your lost-item report was submitted',
    'Your report ' . $reference . ' was saved. Track its status in My Reports.',
    APP_URL . '/student/my-reports.php#lost-report-' . $lostReportId, 'student');

json_response([
    'ok' => true,
    'message' => $matches
        ? "Report filed as $reference. $matches possible match" . ($matches > 1 ? 'es' : '') . ' found already.'
        : "Report filed as $reference. You will be notified if something matching is handed in.",
    'reference' => $reference,
    'matches' => $matches,
    'photo_reference' => $photo,
    'photo_url' => $photo ? item_photo_url($photo) : null,
    'redirect' => APP_URL . '/student/my-reports.php',
]);
