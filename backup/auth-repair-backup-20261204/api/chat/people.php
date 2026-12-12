<?php
/** GET /api/chat/people.php — search eligible messaging contacts. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/messaging.php';
require_once __DIR__ . '/../../middleware/auth.php';
$U = current_user();
require_method('GET');

$queryRaw = $_GET['q'] ?? '';
if (!is_scalar($queryRaw)) {
    json_response(['ok' => false, 'error' => 'Enter a valid search.'], 422);
}
$query = trim((string)$queryRaw);
if (mb_strlen($query) > 80) {
    json_response(['ok' => false, 'error' => 'Search is limited to 80 characters.'], 422);
}
$scopeRaw = $_GET['scope'] ?? '';
$scope = is_scalar($scopeRaw) ? (string)$scopeRaw : '';
$like = '%' . $query . '%';

if (($U['role_name'] ?? '') === 'student') {
    if (!user_has_permission('messages.use')) {
        json_response(['ok' => false, 'error' => 'You do not have permission to use messaging.'], 403);
    }
    if (($U['student_status'] ?? null) !== 'ENROLLED' || (int)($U['student_id'] ?? 0) < 1) {
        json_response(['ok' => false, 'error' => 'Only currently enrolled students can search for message recipients.'], 403);
    }

    if ($scope === 'offices') {
        $roleCounts = $pdo->query(
            "SELECT role.role_name, COUNT(*) AS active_count
               FROM users u JOIN roles role ON role.role_id=u.role_id
              WHERE u.status='ACTIVE' AND role.role_name IN ('staff','security','admin')
                AND EXISTS (
                    SELECT 1 FROM role_permissions rp
                    JOIN permissions permission ON permission.permission_id=rp.permission_id
                    WHERE rp.role_id=role.role_id AND permission.permission_key='messages.manage'
                )
              GROUP BY role.role_name"
        )->fetchAll(PDO::FETCH_KEY_PAIR);
        $adminAvailable = (int)($roleCounts['admin'] ?? 0) > 0;
        $offices = [
            [
                'conversation_type' => 'OFFICE_A',
                'display_name' => 'Staff · Lost & Found',
                'description' => 'Contact the Lost & Found support inbox.',
                'available' => (int)($roleCounts['staff'] ?? 0) > 0,
            ],
            [
                'conversation_type' => 'OFFICE_B',
                'display_name' => 'Campus Security · Campus Security',
                'description' => 'Contact the Campus Security support inbox.',
                'available' => (int)($roleCounts['security'] ?? 0) > 0,
            ],
            [
                'conversation_type' => 'ADMIN_SUPPORT',
                'display_name' => 'Admin Support',
                'description' => 'Contact the authorized administrative support inbox.',
                'available' => $adminAvailable,
            ],
        ];
        json_response(['ok' => true, 'offices' => $offices]);
    }

    $eligibility = "u.status='ACTIVE'
                    AND s.status='ENROLLED' AND u.user_id<>?
                    AND EXISTS (
                        SELECT 1 FROM role_permissions rp
                        JOIN permissions permission ON permission.permission_id=rp.permission_id
                        WHERE rp.role_id=u.role_id AND permission.permission_key='messages.use'
                    )
                    AND NOT EXISTS (
                        SELECT 1 FROM user_blocks b
                         WHERE (b.blocker_user_id=? AND b.blocked_user_id=u.user_id)
                            OR (b.blocker_user_id=u.user_id AND b.blocked_user_id=?)
                    )";
    if ($scope === 'directory') {
        $pageRaw = $_GET['page'] ?? '1';
        $limitRaw = $_GET['per_page'] ?? '20';
        $page = is_scalar($pageRaw) ? filter_var((string)$pageRaw, FILTER_VALIDATE_INT) : false;
        $perPage = is_scalar($limitRaw) ? filter_var((string)$limitRaw, FILTER_VALIDATE_INT) : false;
        if ($page === false || $page < 1 || $page > 100000
            || $perPage === false || $perPage < 1 || $perPage > 50) {
            json_response(['ok' => false, 'error' => 'Choose a valid directory page.'], 422);
        }
        if ($query !== '' && mb_strlen($query) < 2) {
            json_response(['ok' => false, 'error' => 'Enter at least two characters to search.'], 422);
        }

        $searchClause = $query === '' ? '' :
            "AND (s.first_name LIKE ? OR s.last_name LIKE ?
                  OR CONCAT(s.first_name, ' ', s.last_name) LIKE ?
                  OR s.program LIKE ? OR CAST(s.year_level AS CHAR) LIKE ?)";
        $base = "FROM users u
                 JOIN roles r ON r.role_id=u.role_id AND r.role_name='student'
                 JOIN students s ON s.user_id=u.user_id
                WHERE $eligibility $searchClause";
        $params = [(int)$U['user_id'], (int)$U['user_id'], (int)$U['user_id']];
        if ($query !== '') {
            $params = array_merge($params, array_fill(0, 5, $like));
        }

        $countStmt = $pdo->prepare("SELECT COUNT(DISTINCT u.user_id) $base");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();
        $offset = ($page - 1) * $perPage;
        $peopleStmt = $pdo->prepare(
            "SELECT u.user_id, s.program, s.year_level,
                    COALESCE(NULLIF(TRIM(CONCAT_WS(' ', s.first_name, s.last_name)), ''), u.username) AS display_name,
                    (COALESCE(s.profile_picture, '')<>'') AS has_picture,
                    r.role_name
               $base
              ORDER BY s.first_name, s.last_name, u.user_id
              LIMIT ? OFFSET ?"
        );
        $peopleStmt->execute(array_merge($params, [(int)$perPage, (int)$offset]));
        $totalPages = (int)ceil($total / $perPage);
        json_response([
            'ok' => true,
            'people' => $peopleStmt->fetchAll(),
            'page' => (int)$page,
            'per_page' => (int)$perPage,
            'total' => $total,
            'total_pages' => $totalPages,
            'has_previous' => $page > 1,
            'has_more' => $page < $totalPages,
        ]);
    }

    if (mb_strlen($query) < 2) {
        json_response(['ok' => true, 'people' => []]);
    }
    $stmt = $pdo->prepare(
        "SELECT u.user_id, s.program, s.year_level,
                COALESCE(NULLIF(TRIM(CONCAT_WS(' ', s.first_name, s.last_name)), ''), u.username) AS display_name,
                (COALESCE(s.profile_picture, '')<>'') AS has_picture,
                r.role_name
           FROM users u
           JOIN roles r ON r.role_id=u.role_id AND r.role_name='student'
           JOIN students s ON s.user_id=u.user_id
          WHERE $eligibility
            AND (s.first_name LIKE ? OR s.last_name LIKE ?
                 OR CONCAT(s.first_name, ' ', s.last_name) LIKE ?
                 OR s.program LIKE ? OR CAST(s.year_level AS CHAR) LIKE ?)
          ORDER BY s.first_name, s.last_name, u.user_id
          LIMIT 10"
    );
    $stmt->execute(array_merge(
        [(int)$U['user_id'], (int)$U['user_id'], (int)$U['user_id']],
        array_fill(0, 5, $like)
    ));
    json_response(['ok' => true, 'people' => $stmt->fetchAll()]);
}

if (!messaging_is_staff($U) || !user_has_permission('messages.internal')) {
    json_response(['ok' => false, 'error' => 'You cannot search these recipients.'], 403);
}

if ($scope === 'internal_directory') {
    $pageRaw = $_GET['page'] ?? '1';
    $limitRaw = $_GET['per_page'] ?? '20';
    $page = is_scalar($pageRaw) ? filter_var((string)$pageRaw, FILTER_VALIDATE_INT) : false;
    $perPage = is_scalar($limitRaw) ? filter_var((string)$limitRaw, FILTER_VALIDATE_INT) : false;
    if ($page === false || $page < 1 || $page > 100000
        || $perPage === false || $perPage < 1 || $perPage > 50) {
        json_response(['ok' => false, 'error' => 'Choose a valid directory page.'], 422);
    }
    if ($query !== '' && mb_strlen($query) < 2) {
        json_response(['ok' => false, 'error' => 'Enter at least two characters to search.'], 422);
    }
    $searchClause = $query === '' ? '' :
        "AND (u.username LIKE ? OR s.first_name LIKE ? OR s.last_name LIKE ?
              OR CONCAT(s.first_name, ' ', s.last_name) LIKE ? OR role.role_name LIKE ?)";
    $base = "FROM users u
             JOIN roles role ON role.role_id=u.role_id
             LEFT JOIN students s ON s.user_id=u.user_id
            WHERE u.status='ACTIVE' AND u.user_id<>?
              AND role.role_name IN ('staff','security','admin')
              AND EXISTS (
                  SELECT 1 FROM role_permissions manage_rp
                  JOIN permissions manage_permission
                    ON manage_permission.permission_id=manage_rp.permission_id
                  WHERE manage_rp.role_id=role.role_id
                    AND manage_permission.permission_key='messages.manage'
              )
              AND EXISTS (
                  SELECT 1 FROM role_permissions internal_rp
                  JOIN permissions internal_permission
                    ON internal_permission.permission_id=internal_rp.permission_id
                  WHERE internal_rp.role_id=role.role_id
                    AND internal_permission.permission_key='messages.internal'
              ) $searchClause";
    $params = [(int)$U['user_id']];
    if ($query !== '') {
        $params = array_merge($params, array_fill(0, 5, $like));
    }
    $countStmt = $pdo->prepare("SELECT COUNT(DISTINCT u.user_id) $base");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();
    $offset = ($page - 1) * $perPage;
    $peopleStmt = $pdo->prepare(
        "SELECT u.user_id, role.role_name,
                (COALESCE(u.profile_picture, '')<>'') AS has_picture,
                COALESCE(NULLIF(TRIM(CONCAT_WS(' ', s.first_name, s.last_name)), ''),
                         u.username) AS display_name
           $base
          ORDER BY role.role_name, display_name, u.user_id
          LIMIT ? OFFSET ?"
    );
    $peopleStmt->execute(array_merge($params, [(int)$perPage, (int)$offset]));
    $totalPages = (int)ceil($total / $perPage);
    json_response([
        'ok' => true,
        'people' => $peopleStmt->fetchAll(),
        'page' => (int)$page,
        'per_page' => (int)$perPage,
        'total' => $total,
        'total_pages' => $totalPages,
        'has_previous' => $page > 1,
        'has_more' => $page < $totalPages,
    ]);
}
if ($scope === 'student_directory') {
    $pageRaw = $_GET['page'] ?? '1';
    $limitRaw = $_GET['per_page'] ?? '20';
    $page = is_scalar($pageRaw) ? filter_var((string)$pageRaw, FILTER_VALIDATE_INT) : false;
    $perPage = is_scalar($limitRaw) ? filter_var((string)$limitRaw, FILTER_VALIDATE_INT) : false;
    if ($page === false || $page < 1 || $page > 100000
        || $perPage === false || $perPage < 1 || $perPage > 50) {
        json_response(['ok' => false, 'error' => 'Choose a valid directory page.'], 422);
    }
    if ($query !== '' && mb_strlen($query) < 2) {
        json_response(['ok' => false, 'error' => 'Enter at least two characters to search.'], 422);
    }
    $searchClause = $query === '' ? '' :
        "AND (u.username LIKE ? OR s.student_number LIKE ? OR s.first_name LIKE ?
              OR s.last_name LIKE ? OR CONCAT(s.first_name, ' ', s.last_name) LIKE ?
              OR s.program LIKE ?)";
    $base = "FROM users u
             JOIN roles role ON role.role_id=u.role_id
             JOIN students s ON s.user_id=u.user_id
            WHERE u.status='ACTIVE' AND role.role_name='student'
              AND s.status='ENROLLED'
              $searchClause";
    $params = [];
    if ($query !== '') {
        $params = array_fill(0, 6, $like);
    }
    $countStmt = $pdo->prepare("SELECT COUNT(*) $base");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();
    $offset = ($page - 1) * $perPage;
    $stmt = $pdo->prepare(
        "SELECT u.user_id, s.student_number, s.program, s.year_level, s.status AS student_status,
                COALESCE(NULLIF(TRIM(CONCAT_WS(' ', s.first_name, s.last_name)), ''), u.username) AS display_name,
                (COALESCE(s.profile_picture, '')<>'') AS has_picture,
                role.role_name
           $base
          ORDER BY s.first_name, s.last_name, u.user_id
          LIMIT ? OFFSET ?"
    );
    $stmt->execute(array_merge($params, [(int)$perPage, (int)$offset]));
    $totalPages = (int)ceil($total / $perPage);
    json_response([
        'ok' => true,
        'people' => $stmt->fetchAll(),
        'page' => (int)$page,
        'per_page' => (int)$perPage,
        'total' => $total,
        'total_pages' => $totalPages,
        'has_previous' => $page > 1,
        'has_more' => $page < $totalPages,
    ]);
}

if ($scope !== 'internal') {
    json_response(['ok' => false, 'error' => 'You cannot search these recipients.'], 403);
}
if (mb_strlen($query) < 2) {
    json_response(['ok' => true, 'people' => []]);
}

$stmt = $pdo->prepare(
    "SELECT u.user_id, r.role_name,
            (COALESCE(u.profile_picture, '')<>'') AS has_picture,
            COALESCE(NULLIF(TRIM(CONCAT_WS(' ', s.first_name, s.last_name)), ''),
                     u.username) AS display_name
       FROM users u
       JOIN roles r ON r.role_id=u.role_id
       LEFT JOIN students s ON s.user_id=u.user_id
      WHERE u.status='ACTIVE' AND u.user_id<>?
        AND r.role_name IN ('staff','security','admin')
        AND EXISTS (
            SELECT 1 FROM role_permissions manage_rp
            JOIN permissions manage_permission ON manage_permission.permission_id=manage_rp.permission_id
            WHERE manage_rp.role_id=r.role_id AND manage_permission.permission_key='messages.manage'
        )
        AND EXISTS (
            SELECT 1 FROM role_permissions internal_rp
            JOIN permissions internal_permission ON internal_permission.permission_id=internal_rp.permission_id
            WHERE internal_rp.role_id=r.role_id AND internal_permission.permission_key='messages.internal'
        )
        AND (u.username LIKE ? OR s.first_name LIKE ? OR s.last_name LIKE ?
             OR CONCAT(s.first_name, ' ', s.last_name) LIKE ?)
      ORDER BY r.role_name, display_name
      LIMIT 10"
);
$stmt->execute([(int)$U['user_id'], $like, $like, $like, $like]);
json_response(['ok' => true, 'people' => $stmt->fetchAll()]);
