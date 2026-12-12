<?php
/** GET /api/lost/search.php — search active lost reports without exposing private item details. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('GET');
$U = current_user();
$currentUserId = (int)$U['user_id'];
$canUseMessaging = ($U['student_status'] ?? null) === 'ENROLLED'
    && (int)($U['student_id'] ?? 0) > 0
    && user_has_permission('messages.use');

$queryRaw = $_GET['q'] ?? '';
$categoryRaw = $_GET['category_id'] ?? '';
$locationRaw = $_GET['location_id'] ?? '';
$pageRaw = $_GET['page'] ?? '1';
$sortRaw = $_GET['sort'] ?? 'newest';
$fromRaw = $_GET['date_from'] ?? '';
$toRaw = $_GET['date_to'] ?? '';
$photoRaw = $_GET['with_photo'] ?? '';
$errors = [];
foreach ([
    'q' => $queryRaw, 'category_id' => $categoryRaw, 'location_id' => $locationRaw,
    'page' => $pageRaw, 'sort' => $sortRaw, 'date_from' => $fromRaw,
    'date_to' => $toRaw, 'with_photo' => $photoRaw,
] as $field => $value) {
    if (!is_string($value)) $errors[$field] = 'This filter must have one value.';
}
$query = is_string($queryRaw) ? trim($queryRaw) : '';
$category = is_string($categoryRaw) && trim($categoryRaw) === ''
    ? 0 : filter_var($categoryRaw, FILTER_VALIDATE_INT);
$location = is_string($locationRaw) && trim($locationRaw) === ''
    ? 0 : filter_var($locationRaw, FILTER_VALIDATE_INT);
$page = filter_var($pageRaw, FILTER_VALIDATE_INT);
$sort = is_string($sortRaw) ? $sortRaw : '';
$from = is_string($fromRaw) ? trim($fromRaw) : '';
$to = is_string($toRaw) ? trim($toRaw) : '';
$withPhoto = $photoRaw === '1';
$validDate = static function (string $date): bool {
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    return $parsed !== false && $parsed->format('Y-m-d') === $date;
};
if (mb_strlen($query) > 120) $errors['q'] = 'Search text must be 120 characters or fewer.';
if ($category === false || $category < 0) $errors['category_id'] = 'Choose a valid category.';
if ($location === false || $location < 0) $errors['location_id'] = 'Choose a valid campus location.';
if ($page === false || $page < 1) $errors['page'] = 'The requested results page is invalid.';
if (!in_array($sort, ['newest', 'oldest', 'name'], true)) $errors['sort'] = 'Choose Most recent, Oldest, or Item name A–Z.';
if ($from !== '' && !$validDate($from)) $errors['date_from'] = 'Enter a valid Lost from date.';
if ($to !== '' && !$validDate($to)) $errors['date_to'] = 'Enter a valid Lost through date.';
if ($from !== '' && $to !== '' && $validDate($from) && $validDate($to) && $from > $to) {
    $errors['date_to'] = 'Lost through must be on or after Lost from.';
}
if (!is_string($photoRaw) || !in_array($photoRaw, ['', '0', '1'], true)) {
    $errors['with_photo'] = 'Choose a valid shared-photo filter.';
}
if ($errors) {
    json_response(['ok' => false, 'error' => reset($errors), 'errors' => $errors], 422);
}
$category = (int)$category;
$location = (int)$location;
$page = max(1, min(10000, (int)$page));
$perPage = 12;

if ($category > 0) {
    $categoryCheck = $pdo->prepare('SELECT 1 FROM categories WHERE category_id=? AND is_active=1');
    $categoryCheck->execute([$category]);
    if (!$categoryCheck->fetchColumn()) {
        json_response(['ok' => false, 'error' => 'That category is not available.', 'errors' => ['category_id' => 'That category is not available.']], 422);
    }
}
if ($location > 0) {
    $locationCheck = $pdo->prepare('SELECT 1 FROM locations WHERE location_id=? AND is_active=1');
    $locationCheck->execute([$location]);
    if (!$locationCheck->fetchColumn()) {
        json_response(['ok' => false, 'error' => 'That campus location is not available.', 'errors' => ['location_id' => 'That campus location is not available.']], 422);
    }
}

$where = " WHERE lr.status IN ('OPEN','MATCHED')
             AND lr.student_visible=1
             AND i.kind='LOST'
             AND i.status IN ('REPORTED','POSSIBLE_MATCH','UNDER_REVIEW','CLAIM_PENDING')
             AND reporter_role.role_name='student'
             AND reporter.status='ACTIVE'
             AND reporter.email_verified_at IS NOT NULL";
$params = [];
if ($query !== '') {
    $like = '%' . $query . '%';
    $where .= ' AND (i.name LIKE ? OR i.reference_code LIKE ? OR c.name LIKE ? OR l.name LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
if ($category > 0) { $where .= ' AND i.category_id=?'; $params[] = $category; }
if ($location > 0) { $where .= ' AND lr.location_id=?'; $params[] = $location; }
if ($from !== '') { $where .= ' AND lr.lost_at>=?'; $params[] = $from . ' 00:00:00'; }
if ($to !== '') { $where .= ' AND lr.lost_at<DATE_ADD(?, INTERVAL 1 DAY)'; $params[] = $to; }
$publicPhoto = "lr.student_visible=1
                AND EXISTS (SELECT 1 FROM item_photos pp JOIN file_metadata fm ON fm.file_reference=pp.file_reference
                         WHERE pp.item_id=i.item_id AND pp.visibility='PUBLIC' AND fm.visibility='PUBLIC')";
if ($withPhoto) $where .= ' AND ' . $publicPhoto;
$fromSql = ' FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id
             JOIN categories c ON c.category_id=i.category_id
             JOIN locations l ON l.location_id=lr.location_id
             JOIN users reporter ON reporter.user_id=lr.reporter_user_id
             JOIN roles reporter_role ON reporter_role.role_id=reporter.role_id
             LEFT JOIN students reporter_student ON reporter_student.user_id=reporter.user_id';
$count = $pdo->prepare('SELECT COUNT(*)' . $fromSql . $where);
$count->execute($params);
$total = (int)$count->fetchColumn();
$order = match ($sort) {
    'oldest' => 'lr.lost_at ASC, lr.lost_report_id ASC',
    'name' => 'i.name ASC, lr.lost_report_id ASC',
    default => 'lr.lost_at DESC, lr.lost_report_id DESC',
};
$sql = "SELECT lr.lost_report_id, lr.status AS report_status, lr.lost_at,
               i.reference_code, i.name, i.status AS item_status,
               c.name AS category, l.name AS location,
               CASE WHEN reporter_role.role_name='student' AND reporter.status='ACTIVE'
                          AND reporter_student.status='ENROLLED'
                    THEN reporter_student.student_id ELSE NULL END AS reporter_student_id,
               CASE WHEN reporter_role.role_name='student' AND reporter.status='ACTIVE'
                          AND reporter_student.status='ENROLLED'
                    THEN CONCAT(reporter_student.first_name, ' ', reporter_student.last_name)
                    ELSE NULL END AS reporter_name,
               CASE WHEN reporter_role.role_name='student' AND reporter.status='ACTIVE'
                          AND reporter_student.status='ENROLLED'
                    THEN reporter_student.student_number ELSE NULL END AS reporter_student_number,
               CASE WHEN reporter_role.role_name='student' AND reporter.status='ACTIVE'
                          AND reporter_student.status='ENROLLED'
                    THEN reporter_student.program ELSE NULL END AS reporter_program,
               CASE WHEN reporter_role.role_name='student' AND reporter.status='ACTIVE'
                          AND reporter_student.status='ENROLLED'
                    THEN reporter_student.year_level ELSE NULL END AS reporter_year_level,
               CASE WHEN reporter_role.role_name='student' AND reporter.status='ACTIVE'
                          AND reporter_student.status='ENROLLED'
                    THEN reporter_student.profile_picture ELSE NULL END AS reporter_picture,
               CASE WHEN reporter_role.role_name='student' AND reporter.status='ACTIVE'
                          AND reporter.email_verified_at IS NOT NULL
                          AND reporter_student.status='ENROLLED'
                    THEN 1 ELSE 0 END AS reporter_verified,
               CASE WHEN {$currentUserId}<>lr.reporter_user_id
                          AND NOT EXISTS (SELECT 1 FROM matches response_match
                            JOIN found_reports response_report ON response_report.found_report_id=response_match.found_report_id
                           WHERE response_match.lost_report_id=lr.lost_report_id
                             AND response_report.finder_user_id={$currentUserId}
                             AND response_match.status<>'REJECTED'
                             AND response_report.status NOT IN ('REJECTED','CLOSED','RESOLVED','ARCHIVED'))
                    THEN 1 ELSE 0 END AS can_report_found,
               CASE WHEN {$currentUserId}<>lr.reporter_user_id
                          AND EXISTS (SELECT 1 FROM matches response_match
                            JOIN found_reports response_report ON response_report.found_report_id=response_match.found_report_id
                           WHERE response_match.lost_report_id=lr.lost_report_id
                             AND response_report.finder_user_id={$currentUserId}
                             AND response_match.status<>'REJECTED'
                             AND response_report.status NOT IN ('REJECTED','CLOSED','RESOLVED','ARCHIVED'))
                    THEN 1 ELSE 0 END AS has_found_response,
               CASE WHEN {$currentUserId}<>lr.reporter_user_id
                          AND reporter_role.role_name='student' AND reporter.status='ACTIVE'
                          AND reporter.email_verified_at IS NOT NULL
                          AND reporter_student.status='ENROLLED'
                          AND " . ($canUseMessaging ? '1=1' : '0=1') . "
                          AND EXISTS (SELECT 1 FROM role_permissions rp
                                       JOIN permissions permission ON permission.permission_id=rp.permission_id
                                      WHERE rp.role_id=reporter.role_id
                                        AND permission.permission_key='messages.use')
                          AND NOT EXISTS (SELECT 1 FROM user_blocks b
                                           WHERE (b.blocker_user_id={$currentUserId} AND b.blocked_user_id=reporter.user_id)
                                              OR (b.blocker_user_id=reporter.user_id AND b.blocked_user_id={$currentUserId}))
                    THEN 1 ELSE 0 END AS can_message_reporter,
               CASE WHEN $publicPhoto THEN
                 (SELECT pp.file_reference FROM item_photos pp JOIN file_metadata fm ON fm.file_reference=pp.file_reference
                   WHERE pp.item_id=i.item_id AND pp.visibility='PUBLIC' AND fm.visibility='PUBLIC'
                   ORDER BY pp.photo_id DESC LIMIT 1)
               ELSE NULL END AS photo,
               EXISTS (SELECT 1 FROM item_photos any_photo WHERE any_photo.item_id=i.item_id) AS has_any_photo
          $fromSql $where ORDER BY $order LIMIT $perPage OFFSET " . (($page - 1) * $perPage);
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll();
foreach ($items as &$item) {
    $item['lost_at_label'] = human_date($item['lost_at']);
    $item['status_label'] = $item['report_status'] === 'MATCHED' ? 'Possible match' : 'Active lost report';
    $item['public_summary'] = 'Reported lost near ' . $item['location'] . ' on ' . $item['lost_at_label']
        . '. Private item details are kept for ownership verification.';
    $photoAvailable = $item['photo'] ? item_photo_available((string)$item['photo']) : false;
    $item['photo_state'] = $item['photo']
        ? ($photoAvailable ? 'shared' : 'missing')
        : ((int)$item['has_any_photo'] === 1 ? 'not_shared' : 'no_photo');
    $item['reporter_student_number_masked'] = !empty($item['reporter_student_number'])
        ? '••••' . substr((string)$item['reporter_student_number'], -3)
        : null;
    $item['has_reporter_picture'] = !empty($item['reporter_picture']);
    $item['photo_url'] = $photoAvailable ? item_photo_url($item['photo']) : null;
    unset($item['photo'], $item['has_any_photo'], $item['reporter_student_number'], $item['reporter_picture']);
}
unset($item);
json_response(['ok' => true, 'items' => $items, 'page' => $page, 'total' => $total,
    'has_more' => $page * $perPage < $total]);
