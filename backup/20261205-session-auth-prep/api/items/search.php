<?php
/**
 * GET /api/items/search.php — search visible found reports; private details require confirmed publication and custody.
 * Private ownership details and finder contact information are never returned.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';

$U = current_user();
require_method('GET');
$q = trim((string)($_GET['q'] ?? ''));
$categoryFilter = (string)($_GET['category_id'] ?? '');
$locationFilter = (string)($_GET['location_id'] ?? '');
$categoryId = $categoryFilter === '' ? 0 : filter_var($categoryFilter, FILTER_VALIDATE_INT);
$locationId = $locationFilter === '' ? 0 : filter_var($locationFilter, FILTER_VALIDATE_INT);
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$sort = (string)($_GET['sort'] ?? 'newest');
$dateFrom = trim((string)($_GET['date_from'] ?? ''));
$dateTo = trim((string)($_GET['date_to'] ?? ''));
$source = (string)($_GET['source'] ?? '');
$finderFilter = filter_var($_GET['finder_id'] ?? 0, FILTER_VALIDATE_INT);
$claimAvailability = (string)($_GET['claim_availability'] ?? '');
$withPhoto = ($_GET['with_photo'] ?? '') === '1';
$received = ($_GET['received'] ?? '') === '1';
$perPage = 12;
$currentUserId = (int)$U['user_id'];
$isStudentViewer = $U['role_name'] === 'student';
$foundPhotoAccessSql = $isStudentViewer
    ? "(fr.finder_user_id={$currentUserId}
        OR EXISTS (SELECT 1 FROM matches photo_match
                    JOIN lost_reports photo_lost
                      ON photo_lost.lost_report_id=photo_match.lost_report_id
                   WHERE photo_match.found_report_id=fr.found_report_id
                     AND photo_match.status='CONFIRMED'
                     AND photo_lost.reporter_user_id={$currentUserId}
                     AND (SELECT COUNT(*) FROM custody_records photo_custody
                           WHERE photo_custody.item_id=i.item_id
                             AND photo_custody.status='IN_CUSTODY')=1
                     AND EXISTS (SELECT 1 FROM custody_records authorized_custody
                                  JOIN users photo_receiver ON photo_receiver.user_id=authorized_custody.received_by
                                  JOIN roles photo_receiver_role ON photo_receiver_role.role_id=photo_receiver.role_id
                                 WHERE authorized_custody.item_id=i.item_id
                                   AND authorized_custody.status='IN_CUSTODY'
                                   AND photo_receiver_role.role_name='staff')))"
    : '1=1';
$publicDetailsSql = "(fr.publicly_available_at IS NOT NULL
    AND fr.review_status='VERIFIED'
    AND (SELECT COUNT(*) FROM custody_records detail_cu
          WHERE detail_cu.item_id=i.item_id AND detail_cu.status='IN_CUSTODY')=1
    AND EXISTS (SELECT 1 FROM custody_records detail_cu
                 JOIN users detail_receiver ON detail_receiver.user_id=detail_cu.received_by
                 JOIN roles detail_role ON detail_role.role_id=detail_receiver.role_id
                WHERE detail_cu.item_id=i.item_id AND detail_cu.status='IN_CUSTODY'
                  AND detail_role.role_name='staff'))";
$photoVisibilitySql = $isStudentViewer
    ? "p.visibility='PUBLIC' AND ($publicDetailsSql OR $foundPhotoAccessSql)"
    : "($publicDetailsSql OR $foundPhotoAccessSql)";

$validDate = static function (string $date): bool {
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    return $parsed !== false && $parsed->format('Y-m-d') === $date;
};
if (mb_strlen($q) > 120 || $categoryId === false || $locationId === false
    || $page === false || $finderFilter === false || $finderFilter < 0
    || $dateFrom !== '' && !$validDate($dateFrom)
    || $dateTo !== '' && !$validDate($dateTo)
    || !in_array($sort, ['newest', 'oldest', 'name', 'relevant'], true)
    || !in_array($source, ['', 'student', 'anonymous', 'office'], true)
    || !in_array($claimAvailability, ['', 'open', 'not_open'], true)
    || $dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    json_response(['ok' => false, 'error' => 'One or more search filters are invalid.'], 422);
}
$categoryId = max(0, (int)$categoryId);
$locationId = max(0, (int)$locationId);
$finderFilter = max(0, (int)$finderFilter);
$page = max(1, min(10000, (int)$page));

$where = " WHERE fr.status IN ('OPEN','MATCHED')
             AND i.kind='FOUND'
             AND i.status IN ('REPORTED','UNDER_REVIEW','POSSIBLE_MATCH','CLAIM_PENDING','READY_FOR_RELEASE')
             AND fr.review_status NOT IN ('REJECTED','UNCLAIMED')
             AND fr.status NOT IN ('REJECTED','UNCLAIMED','CLOSED','RELEASED','ARCHIVED')";
$params = [];
if ($q !== '') {
    $terms = array_slice(array_values(array_filter(preg_split('/\s+/u', $q) ?: [])), 0, 8);
    foreach ($terms as $term) {
        $where .= " AND (i.name LIKE ? OR i.reference_code LIKE ? OR c.name LIKE ? OR l.name LIKE ?
                          OR (fr.publicly_available_at IS NOT NULL AND
                              (i.description LIKE ? OR i.brand LIKE ? OR i.model LIKE ? OR i.color LIKE ?)))";
        $like = '%' . $term . '%';
        array_push($params, $like, $like, $like, $like, $like, $like, $like, $like);
    }
}
if ($categoryId > 0) {
    $where .= " AND i.category_id=?";
    $params[] = $categoryId;
}
if ($locationId > 0) {
    $where .= " AND fr.location_id=?";
    $params[] = $locationId;
}
if ($dateFrom !== '') {
    $where .= " AND fr.found_at >= ?";
    $params[] = $dateFrom . ' 00:00:00';
}
if ($dateTo !== '') {
    $where .= " AND fr.found_at < DATE_ADD(?, INTERVAL 1 DAY)";
    $params[] = $dateTo;
}
if ($withPhoto) {
    $where .= " AND EXISTS (SELECT 1 FROM item_photos p
                             WHERE p.item_id=i.item_id AND $photoVisibilitySql
                               AND i.status<>'READY_FOR_RELEASE'
                            )";
}
if ($source !== '') {
    $where .= match ($source) {
        'student' => " AND finder_role.role_name='student' AND COALESCE(fr.anonymous_reporter,0)=0",
        'anonymous' => " AND finder_role.role_name='student' AND COALESCE(fr.anonymous_reporter,0)=1",
        default => " AND finder_role.role_name IN ('staff','security','admin')",
    };
}
if ($finderFilter > 0) {
    $where .= " AND fr.finder_user_id=? AND finder_role.role_name='student'
                AND COALESCE(fr.anonymous_reporter,0)=0";
    $params[] = $finderFilter;
}
if ($claimAvailability === 'open') {
    $where .= " AND fr.review_status='VERIFIED'
                AND i.status IN ('REPORTED','UNDER_REVIEW','POSSIBLE_MATCH','CLAIM_PENDING')
                AND EXISTS (SELECT 1 FROM custody_records cu
                             JOIN users receiver ON receiver.user_id=cu.received_by
                             JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
                            WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
                              AND receiver_role.role_name='staff')
                AND (SELECT COUNT(*) FROM custody_records active_cu
                      WHERE active_cu.item_id=i.item_id AND active_cu.status='IN_CUSTODY')=1
                AND NOT EXISTS (SELECT 1 FROM claims approved
                                 WHERE approved.found_report_id=fr.found_report_id
                                   AND approved.status IN ('APPROVED','READY_FOR_RELEASE'))
                AND NOT EXISTS (SELECT 1 FROM release_transactions rt
                                 WHERE rt.item_id=i.item_id)";
} elseif ($claimAvailability === 'not_open') {
    $where .= " AND NOT (
                   fr.review_status='VERIFIED'
                   AND i.status IN ('REPORTED','UNDER_REVIEW','POSSIBLE_MATCH','CLAIM_PENDING')
                   AND EXISTS (SELECT 1 FROM custody_records cu
                                JOIN users receiver ON receiver.user_id=cu.received_by
                                JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
                               WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
                                 AND receiver_role.role_name='staff')
                   AND (SELECT COUNT(*) FROM custody_records active_cu
                         WHERE active_cu.item_id=i.item_id AND active_cu.status='IN_CUSTODY')=1
                   AND NOT EXISTS (SELECT 1 FROM claims approved
                                    WHERE approved.found_report_id=fr.found_report_id
                                      AND approved.status IN ('APPROVED','READY_FOR_RELEASE'))
                   AND NOT EXISTS (SELECT 1 FROM release_transactions rt
                                    WHERE rt.item_id=i.item_id)
                 )";
}
if ($received) {
    $where .= " AND EXISTS (SELECT 1 FROM custody_records received_cu
                             JOIN users received_by ON received_by.user_id=received_cu.received_by
                             JOIN roles received_role ON received_role.role_id=received_by.role_id
                            WHERE received_cu.item_id=i.item_id
                              AND received_cu.status='IN_CUSTODY'
                              AND received_role.role_name='staff')
                AND (SELECT COUNT(*) FROM custody_records received_active
                      WHERE received_active.item_id=i.item_id
                        AND received_active.status='IN_CUSTODY')=1";
}

$from = " FROM found_reports fr
          JOIN items i ON i.item_id=fr.item_id
          JOIN categories c ON c.category_id=i.category_id
          JOIN locations l ON l.location_id=fr.location_id
          JOIN users finder ON finder.user_id=fr.finder_user_id
          JOIN roles finder_role ON finder_role.role_id=finder.role_id
          LEFT JOIN students finder_student ON finder_student.user_id=finder.user_id";

try {
    $countStmt = $pdo->prepare("SELECT COUNT(*)" . $from . $where);
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

$matchScoreSql = $U['role_name'] === 'student'
    ? "(SELECT MAX(m.score)
          FROM matches m
          JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
         WHERE m.found_report_id=fr.found_report_id
           AND m.status='CONFIRMED' AND lr.reporter_user_id=?)"
    : 'NULL';
$claimEligibilitySql = "(
    fr.review_status='VERIFIED'
    AND fr.status IN ('OPEN','MATCHED')
    AND i.kind='FOUND'
    AND i.status IN ('REPORTED','UNDER_REVIEW','POSSIBLE_MATCH','CLAIM_PENDING')
    AND EXISTS (SELECT 1 FROM custody_records cu
                 JOIN users receiver ON receiver.user_id=cu.received_by
                 JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
                WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
                  AND receiver_role.role_name='staff')
    AND (SELECT COUNT(*) FROM custody_records active_cu
          WHERE active_cu.item_id=i.item_id AND active_cu.status='IN_CUSTODY')=1
    AND NOT EXISTS (SELECT 1 FROM claims approved
                     WHERE approved.found_report_id=fr.found_report_id
                       AND approved.status IN ('APPROVED','READY_FOR_RELEASE'))
    AND NOT EXISTS (SELECT 1 FROM release_transactions rt
                     WHERE rt.item_id=i.item_id)
)";
$queryParams = [
    $U['role_name'] === 'student' ? 1 : 0,
    (int)$U['user_id'],
    (int)$U['user_id'],
];
if ($U['role_name'] === 'student') {
    $queryParams[] = (int)$U['user_id'];
}
$queryParams = array_merge($queryParams, $params);
$studentViewer = $U['role_name'] === 'student' ? 1 : 0;
$canStudentMessage = $studentViewer === 1
    && ($U['student_status'] ?? null) === 'ENROLLED'
    && user_has_permission('messages.use') ? 1 : 0;
$order = $sort === 'oldest'
    ? 'fr.found_at ASC, fr.found_report_id ASC'
    : ($sort === 'name'
        ? 'i.name ASC, fr.found_report_id ASC'
        : ($sort === 'relevant'
        ? 'match_score DESC, fr.found_at DESC, fr.found_report_id DESC'
        : 'fr.found_at DESC, fr.found_report_id DESC'));

$sql = "SELECT fr.found_report_id, fr.found_at, fr.created_at AS reported_at,
               i.reference_code, i.name,
               CASE WHEN $publicDetailsSql THEN i.description ELSE NULL END AS description,
               CASE WHEN $publicDetailsSql THEN i.brand ELSE NULL END AS brand,
               CASE WHEN $publicDetailsSql THEN i.model ELSE NULL END AS model,
               CASE WHEN $publicDetailsSql THEN i.color ELSE NULL END AS color,
               i.status,
               fr.review_status,
               c.name AS category, l.name AS location,
               CASE WHEN finder_role.role_name='student' AND COALESCE(fr.anonymous_reporter,0)=1 AND $studentViewer=1
                    THEN 'Anonymous Student Reporter'
                    WHEN finder_role.role_name='student' THEN 'Student Reporter'
                    WHEN finder_role.role_name IN ('security','admin') THEN 'Reported by Staff'
                    ELSE 'Reported by Campus Security' END AS finder_source,
               CASE WHEN finder_role.role_name='student'
                          AND (COALESCE(fr.anonymous_reporter,0)=0 OR $studentViewer=0)
                          AND ($studentViewer=0 OR fr.publicly_available_at IS NOT NULL)
                          AND ($studentViewer=0 OR (finder.status='ACTIVE' AND finder_student.status='ENROLLED'))
                    THEN finder_student.student_id ELSE NULL END AS reporter_student_id,
               CASE WHEN finder_role.role_name='student'
                          AND (COALESCE(fr.anonymous_reporter,0)=0 OR $studentViewer=0)
                          AND ($studentViewer=0 OR fr.publicly_available_at IS NOT NULL)
                          AND ($studentViewer=0 OR (finder.status='ACTIVE' AND finder_student.status='ENROLLED'))
                    THEN CONCAT(finder_student.first_name, ' ', finder_student.last_name)
                    ELSE NULL END AS reporter_name,
               CASE WHEN finder_role.role_name='student'
                          AND (COALESCE(fr.anonymous_reporter,0)=0 OR $studentViewer=0)
                          AND ($studentViewer=0 OR fr.publicly_available_at IS NOT NULL)
                          AND ($studentViewer=0 OR (finder.status='ACTIVE' AND finder_student.status='ENROLLED'))
                    THEN finder_student.program ELSE NULL END AS reporter_program,
               CASE WHEN finder_role.role_name='student'
                          AND (COALESCE(fr.anonymous_reporter,0)=0 OR $studentViewer=0)
                          AND ($studentViewer=0 OR fr.publicly_available_at IS NOT NULL)
                          AND ($studentViewer=0 OR (finder.status='ACTIVE' AND finder_student.status='ENROLLED'))
                    THEN finder_student.year_level ELSE NULL END AS reporter_year_level,
               CASE WHEN finder_role.role_name='student'
                          AND (COALESCE(fr.anonymous_reporter,0)=0 OR $studentViewer=0)
                          AND ($studentViewer=0 OR fr.publicly_available_at IS NOT NULL)
                          AND ($studentViewer=0 OR (finder.status='ACTIVE' AND finder_student.status='ENROLLED'))
                    THEN finder_student.profile_picture ELSE NULL END AS reporter_picture,
               CASE WHEN finder_role.role_name='student' AND COALESCE(fr.anonymous_reporter,0)=0
                          AND fr.publicly_available_at IS NOT NULL
                          AND $canStudentMessage=1 AND fr.finder_user_id<>$currentUserId
                          AND finder.status='ACTIVE' AND finder.email_verified_at IS NOT NULL
                          AND finder_student.status='ENROLLED'
                          AND EXISTS (SELECT 1 FROM role_permissions rp
                                       JOIN permissions permission ON permission.permission_id=rp.permission_id
                                      WHERE rp.role_id=finder.role_id
                                        AND permission.permission_key='messages.use')
                          AND NOT EXISTS (SELECT 1 FROM user_blocks b
                                           WHERE (b.blocker_user_id=$currentUserId AND b.blocked_user_id=finder.user_id)
                                              OR (b.blocker_user_id=finder.user_id AND b.blocked_user_id=$currentUserId))
                    THEN 1 ELSE 0 END AS can_message_reporter,
               CASE WHEN finder_role.role_name='student' AND COALESCE(fr.anonymous_reporter,0)=1 THEN 1 ELSE 0 END AS anonymous_report,
               CASE WHEN finder_role.role_name='student' THEN 'student' ELSE 'office' END AS reporting_source,
               EXISTS (SELECT 1 FROM item_photos p
                        WHERE p.item_id=i.item_id AND $photoVisibilitySql
                          AND i.status<>'READY_FOR_RELEASE') AS has_photo,
               (SELECT p.file_reference FROM item_photos p
                 WHERE p.item_id=i.item_id AND $photoVisibilitySql
                   AND i.status<>'READY_FOR_RELEASE'
                 ORDER BY p.photo_id LIMIT 1) AS photo,
               (SELECT MAX(cu.received_at) FROM custody_records cu
                 JOIN users receiver ON receiver.user_id=cu.received_by
                 JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
                 WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
                   AND receiver_role.role_name='staff') AS received_at,
               (SELECT receiver_role.role_name FROM custody_records cu
                 JOIN users receiver ON receiver.user_id=cu.received_by
                 JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
                 WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
                   AND receiver_role.role_name='staff'
                 ORDER BY cu.custody_id DESC LIMIT 1) AS receiving_role,
               (SELECT COUNT(*) FROM custody_records active_cu
                 WHERE active_cu.item_id=i.item_id AND active_cu.status='IN_CUSTODY') AS active_custody_count,
               (SELECT active_claim.status FROM claims active_claim
                 WHERE active_claim.found_report_id=fr.found_report_id
                   AND active_claim.status IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE')
                 ORDER BY active_claim.claim_id DESC LIMIT 1) AS active_claim_status,
               EXISTS (SELECT 1 FROM claims approved_claim
                        WHERE approved_claim.found_report_id=fr.found_report_id
                          AND approved_claim.status IN ('APPROVED','READY_FOR_RELEASE')) AS has_approved_claim,
               CASE WHEN $claimEligibilitySql THEN 1 ELSE 0 END AS open_for_claims,
               CASE WHEN ?=1 AND fr.finder_user_id<>?
                          AND $claimEligibilitySql
                          AND EXISTS (SELECT 1 FROM matches claimant_match
                                       JOIN lost_reports claimant_lost
                                         ON claimant_lost.lost_report_id=claimant_match.lost_report_id
                                      WHERE claimant_match.found_report_id=fr.found_report_id
                                        AND claimant_match.status='CONFIRMED'
                                        AND claimant_lost.reporter_user_id=$currentUserId)
                          AND NOT EXISTS (SELECT 1 FROM claims my_claim
                                           WHERE my_claim.found_report_id=fr.found_report_id
                                             AND my_claim.claimant_user_id=?
                                             AND my_claim.status IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE'))
                    THEN 1 ELSE 0 END AS can_claim,
               $matchScoreSql AS match_score
          $from
          $where
         ORDER BY $order
         LIMIT " . (int)$perPage . " OFFSET " . (int)(($page - 1) * $perPage);
$stmt = $pdo->prepare($sql);
$stmt->execute($queryParams);
$rows = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Found-item search query failed: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Unable to load found items. Please try again.'], 500);
}

foreach ($rows as &$row) {
    $row['photo_url'] = item_photo_url($row['photo']);
    $row['photo_available'] = item_photo_available($row['photo']);
    $row['found_at_h'] = human_date($row['found_at']);
    $row['reported_at_h'] = human_date($row['reported_at']);
    $row['received_at_h'] = $row['received_at'] ? human_date($row['received_at']) : null;
    $row['description_excerpt'] = trim(mb_substr(strip_tags((string)$row['description']), 0, 180));
    $row['receiving_office'] = (int)$row['active_custody_count'] !== 1
        ? null
        : ($row['receiving_role'] === 'staff'
        ? 'Lost & Found Office'
        : null);
    $row['has_reporter_picture'] = !empty($row['reporter_picture']);
    if ((int)$row['has_approved_claim'] === 1) {
        $row['claim_status_label'] = 'Awaiting Identity Verification';
        $row['report_status_label'] = 'Found';
    } elseif ($row['active_claim_status'] === 'MORE_INFO') {
        $row['claim_status_label'] = 'Additional Evidence Required';
        $row['report_status_label'] = 'Found';
    } elseif ($row['active_claim_status'] === 'UNDER_REVIEW') {
        $row['claim_status_label'] = 'Claim Under Review';
        $row['report_status_label'] = 'Found';
    } elseif ($row['active_claim_status'] === 'PENDING') {
        $row['claim_status_label'] = 'Claim Submitted';
        $row['report_status_label'] = 'Found';
    } elseif ($row['status'] === 'READY_FOR_RELEASE') {
        $row['claim_status_label'] = 'Awaiting Release Verification';
        $row['report_status_label'] = 'Found';
    } else {
        $row['claim_status_label'] = null;
        $row['report_status_label'] = 'Found';
    }
    if ($row['receiving_office']) {
        $row['custody_status_label'] = 'In Custody · Received by ' . $row['receiving_office'];
    } elseif ((int)$row['active_custody_count'] > 0) {
        $row['custody_status_label'] = 'Under Office Review · custody records require reconciliation';
    } elseif ($row['status'] === 'REPORTED') {
        $row['custody_status_label'] = 'Awaiting Physical Submission';
    } else {
        $row['custody_status_label'] = 'Not received by an authorized office';
    }
    $reviewStatus = (string)($row['review_status'] ?? 'NOT_REVIEWED');
    $row['review_status_label'] = match ($reviewStatus) {
        'UNDER_REVIEW' => 'Under Review',
        'INFORMATION_REQUIRED' => 'Awaiting Clarification',
        'VERIFIED' => 'Verified',
        'REJECTED' => 'Rejected',
        'UNCLAIMED' => 'Closed',
        default => 'Submitted',
    };
    $row['next_action'] = match ($reviewStatus) {
        'INFORMATION_REQUIRED' => 'Finder must provide the additional information requested by Staff.',
        'VERIFIED' => $row['receiving_office']
            ? 'Report verified. Staff may proceed with matching and claim eligibility checks.'
            : 'Report verified. Physical turnover must still be confirmed.',
        'REJECTED' => 'Report rejected. This item is not eligible for a new ownership claim.',
        'UNDER_REVIEW' => 'Staff A is reviewing the report and remaining requirements.',
        default => $row['receiving_office']
            ? 'Physical item received. Staff A still needs to complete report review.'
            : 'Waiting for Staff A review and physical turnover.',
    };
    unset($row['photo'], $row['description'], $row['reporter_picture']);
}
unset($row);

json_response([
    'success' => true,
    'message' => 'Found items loaded successfully.',
    'error_code' => null,
    'data' => [
        'items' => $rows,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => (int)ceil($total / $perPage),
    ],
    'ok' => true,
    'items' => $rows,
    'page' => $page,
    'total' => $total,
    'has_more' => $page * $perPage < $total,
]);
