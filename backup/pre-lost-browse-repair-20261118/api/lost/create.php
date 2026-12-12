<?php
/** POST /api/lost/create.php — a signed-in student reports a lost item. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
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

/* Block an accidental duplicate of the same item within 10 minutes. */
$stmt = $pdo->prepare(
    "SELECT 1 FROM lost_reports lr JOIN items i ON i.item_id = lr.item_id
      WHERE lr.reporter_user_id = ? AND i.name = ? AND lr.created_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)"
);
$stmt->execute([$U['user_id'], $name]);
if ($stmt->fetchColumn()) json_response(['ok' => false, 'error' => 'You just filed this report. Check "My reports".'], 409);

try {
        $photo = store_upload('photo', 'items', 'PRIVATE');
} catch (RuntimeException $ex) {
    json_response(['ok' => false, 'error' => $ex->getMessage()], 422);
}

try {
    $pdo->beginTransaction();
    $pdo->prepare('SELECT user_id FROM users WHERE user_id=? FOR UPDATE')->execute([(int)$U['user_id']]);
    $duplicate=$pdo->prepare("SELECT 1 FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id WHERE lr.reporter_user_id=? AND i.name=? AND lr.created_at>DATE_SUB(NOW(),INTERVAL 10 MINUTE) LIMIT 1");
    $duplicate->execute([(int)$U['user_id'],$name]);
    if($duplicate->fetchColumn()){$pdo->rollBack();discard_uncommitted_upload($photo);json_response(['ok'=>false,'error'=>'You just filed this report. Check My Reports.'],409);}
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
                       VALUES (?,?, 'PRIVATE', ?)")->execute([$itemId, $photo, $U['user_id']]);
    }

    $pdo->prepare(
        "INSERT INTO lost_reports (item_id, reporter_user_id, lost_at, location_id, place_detail)
         VALUES (?,?,?,?,?)"
    )->execute([$itemId, $U['user_id'], date('Y-m-d H:i:s', $ts), $locationId, $placeDetail ?: null]);
    $lostReportId = (int)$pdo->lastInsertId();

    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    discard_uncommitted_upload($photo);
    error_log('lost/create: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => 'The report could not be saved. Try again.'], 500);
}

audit('REPORT_CREATED', 'lost_report', $lostReportId, null, $reference);
notify_role('office_a', 'LOST_REPORT_SUBMITTED', 'New lost-item report',
    display_name($U) . ' reported "' . $name . '" (' . $reference . '). Review the new report.',
    APP_URL . '/office-a/lost-reports.php');
notify_role('admin', 'LOST_REPORT_SUBMITTED', 'New lost-item report',
    display_name($U) . ' reported "' . $name . '" (' . $reference . '). Review the new report.',
    APP_URL . '/admin/reports.php?type=LOST');
$matches = run_matching_for_lost($lostReportId);

json_response([
    'ok' => true,
    'message' => $matches
        ? "Report filed as $reference. $matches possible match" . ($matches > 1 ? 'es' : '') . ' found already.'
        : "Report filed as $reference. You will be notified if something matching is handed in.",
    'reference' => $reference,
    'matches' => $matches,
    'redirect' => APP_URL . '/student/my-reports.php',
]);
