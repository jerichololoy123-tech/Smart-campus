<?php
/** GET/POST /api/chat/conversations.php — list authorized conversations or start one. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/messaging.php';
require_once __DIR__ . '/../../middleware/auth.php';
$U = current_user();
if ($U['role_name'] === 'student'
    && (!user_has_permission('messages.use')
        || ($U['student_status'] ?? null) !== 'ENROLLED'
        || (int)($U['student_id'] ?? 0) < 1)) {
    json_response(['ok' => false, 'error' => 'Only currently enrolled students can use messaging.'], 403);
}
if (in_array($U['role_name'], ['staff', 'security', 'admin'], true) && !messaging_is_staff($U)) {
    json_response(['ok' => false, 'error' => 'You do not have permission to use this inbox.'], 403);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $userId = (int)$U['user_id'];
    $archivedRaw = $_GET['archived'] ?? null;
    $archivedOnly = is_scalar($archivedRaw)
        && filter_var((string)$archivedRaw, FILTER_VALIDATE_BOOLEAN);
    $archiveScope = $archivedOnly
        ? "EXISTS (SELECT 1 FROM conversation_participants hidden
                    WHERE hidden.conversation_id=c.conversation_id
                      AND hidden.user_id=:archive_user_id AND hidden.archived_at IS NOT NULL)"
        : "NOT EXISTS (SELECT 1 FROM conversation_participants hidden
                        WHERE hidden.conversation_id=c.conversation_id
                          AND hidden.user_id=:archive_user_id AND hidden.archived_at IS NOT NULL)";
    $searchRaw = $_GET['q'] ?? '';
    $searchTerm = is_scalar($searchRaw) ? trim((string)$searchRaw) : '';
    if (mb_strlen($searchTerm) > 80) {
        json_response(['ok' => false, 'error' => 'Search is limited to 80 characters.'], 422);
    }
    if (mb_strlen($searchTerm) < 2) $searchTerm = '';
    $searchClause = $searchTerm === '' ? '' :
        "AND (c.subject LIKE :search_subject OR c.category LIKE :search_category OR c.status LIKE :search_status
              OR EXISTS (SELECT 1 FROM messages search_message
                          WHERE search_message.conversation_id=c.conversation_id
                            AND search_message.deleted_at IS NULL
                            AND search_message.message_body LIKE :search_message)
              OR EXISTS (SELECT 1
                           FROM conversation_participants search_peer
                           JOIN users search_user ON search_user.user_id=search_peer.user_id
                           LEFT JOIN students search_student ON search_student.user_id=search_user.user_id
                          WHERE search_peer.conversation_id=c.conversation_id
                            AND search_peer.user_id<>:search_peer_user_id
                            AND (search_user.username LIKE :search_username
                                 OR search_student.first_name LIKE :search_first_name
                                 OR search_student.last_name LIKE :search_last_name
                                 OR search_student.student_number LIKE :search_student_number
                                 OR CONCAT(search_student.first_name, ' ', search_student.last_name) LIKE :search_full_name)))";
    $searchLike = '%' . $searchTerm . '%';
    $internalScope = messaging_is_staff($U) && user_has_permission('messages.internal')
        ? "(c.conversation_type='OFFICE_COORDINATION' AND EXISTS (
               SELECT 1 FROM conversation_participants access_cp
                WHERE access_cp.conversation_id=c.conversation_id AND access_cp.user_id=:internal_user_id))"
        : '0=1';
    $scope = match ($U['role_name']) {
        'student' => "EXISTS (SELECT 1 FROM conversation_participants access_cp
                         WHERE access_cp.conversation_id=c.conversation_id AND access_cp.user_id=:scope_user_id
                           AND access_cp.role_snapshot='student')",
        'staff' => "(c.office_key='office_a' OR $internalScope)",
        'security' => "(c.office_key='office_b' OR $internalScope)",
        'admin' => "(c.office_key='admin'
                     OR (c.office_key IN ('office_a','office_b')
                         AND (c.assigned_to_user_id=:admin_assigned_user_id
                              OR c.created_by_user_id=:admin_created_user_id))
                     OR $internalScope)",
        default => '0=1',
    };
    $assignedNameSelect = $U['role_name'] === 'student'
        ? 'NULL AS assigned_to_name'
        : "(SELECT COALESCE(NULLIF(TRIM(CONCAT_WS(' ', assigned_student.first_name, assigned_student.last_name)), ''),
                            assigned_user.username)
             FROM users assigned_user
             LEFT JOIN students assigned_student ON assigned_student.user_id=assigned_user.user_id
            WHERE assigned_user.user_id=c.assigned_to_user_id LIMIT 1) AS assigned_to_name";
    try {
        $stmt = $pdo->prepare(
        "SELECT c.conversation_id, c.conversation_type, c.office_key, c.category, c.subject,
                c.status, c.priority, c.found_report_id, c.lost_report_id, c.claim_id,
                c.assigned_to_user_id, c.updated_at, c.last_message_at,
                (SELECT CASE WHEN message.deleted_at IS NOT NULL
                             THEN 'This message was removed.'
                             WHEN EXISTS (SELECT 1 FROM message_user_visibility visibility
                                          WHERE visibility.message_id=message.message_id
                                            AND visibility.user_id=:last_case_user_id)
                             THEN NULL
                             ELSE message.message_body END
                   FROM messages message
                  WHERE message.conversation_id=c.conversation_id
                    AND NOT EXISTS (SELECT 1 FROM message_user_visibility visibility
                                     WHERE visibility.message_id=message.message_id
                                       AND visibility.user_id=:last_filter_user_id)
                  ORDER BY message.message_id DESC LIMIT 1) AS last_message,
                (SELECT COALESCE(NULLIF(TRIM(CONCAT_WS(' ', s.first_name, s.last_name)), ''),
                                 u.username)
                   FROM conversation_participants peer
                   JOIN users u ON u.user_id=peer.user_id
                   LEFT JOIN students s ON s.user_id=u.user_id
                  WHERE peer.conversation_id=c.conversation_id AND peer.user_id<>:peer_name_user_id
                  ORDER BY peer.joined_at LIMIT 1) AS peer_name,
                (SELECT peer.user_id FROM conversation_participants peer
                  WHERE peer.conversation_id=c.conversation_id AND peer.user_id<>:peer_id_user_id
                  ORDER BY peer.joined_at LIMIT 1) AS peer_user_id,
                (SELECT peer_role.role_name FROM conversation_participants peer
                   JOIN users peer_user ON peer_user.user_id=peer.user_id
                   JOIN roles peer_role ON peer_role.role_id=peer_user.role_id
                  WHERE peer.conversation_id=c.conversation_id AND peer.user_id<>:peer_role_user_id
                  ORDER BY peer.joined_at LIMIT 1) AS peer_role,
                (SELECT s.student_id FROM conversation_participants peer
                   JOIN students s ON s.user_id=peer.user_id
                  WHERE peer.conversation_id=c.conversation_id AND peer.user_id<>:peer_student_user_id
                  ORDER BY peer.joined_at LIMIT 1) AS peer_student_id,
                $assignedNameSelect,
                (SELECT COUNT(*) FROM messages incoming
                  WHERE incoming.conversation_id=c.conversation_id
                    AND (incoming.sender_user_id IS NULL OR incoming.sender_user_id<>:unread_sender_user_id)
                    AND NOT EXISTS (SELECT 1 FROM message_user_visibility visibility
                                     WHERE visibility.message_id=incoming.message_id
                                       AND visibility.user_id=:unread_visibility_user_id)
                    AND NOT EXISTS (SELECT 1 FROM message_receipts receipt
                                     WHERE receipt.message_id=incoming.message_id
                                       AND receipt.user_id=:unread_receipt_user_id AND receipt.read_at IS NOT NULL)
                ) AS unread_count
           FROM conversations c
          WHERE $scope
            AND $archiveScope
            $searchClause
          ORDER BY COALESCE(c.last_message_at, c.updated_at) DESC, c.conversation_id DESC"
        );
        $binds = [
            ':archive_user_id' => $userId,
            ':last_case_user_id' => $userId,
            ':last_filter_user_id' => $userId,
            ':peer_name_user_id' => $userId,
            ':peer_id_user_id' => $userId,
            ':peer_role_user_id' => $userId,
            ':peer_student_user_id' => $userId,
            ':unread_sender_user_id' => $userId,
            ':unread_visibility_user_id' => $userId,
            ':unread_receipt_user_id' => $userId,
        ];
        if ($U['role_name'] === 'student') {
            $binds[':scope_user_id'] = $userId;
        }
        if ($U['role_name'] === 'admin') {
            $binds[':admin_assigned_user_id'] = $userId;
            $binds[':admin_created_user_id'] = $userId;
        }
        if ($internalScope !== '0=1') {
            $binds[':internal_user_id'] = $userId;
        }
        if ($searchTerm !== '') {
            $binds[':search_subject'] = $searchLike;
            $binds[':search_category'] = $searchLike;
            $binds[':search_status'] = $searchLike;
            $binds[':search_message'] = $searchLike;
            $binds[':search_peer_user_id'] = $userId;
            $binds[':search_username'] = $searchLike;
            $binds[':search_first_name'] = $searchLike;
            $binds[':search_last_name'] = $searchLike;
            $binds[':search_student_number'] = $searchLike;
            $binds[':search_full_name'] = $searchLike;
        }
        $stmt->execute($binds);
        $conversations = $stmt->fetchAll();
        foreach ($conversations as $conversationRow) {
            messaging_audit_admin_content_access($conversationRow, $U);
        }
    } catch (PDOException $exception) {
        error_log('chat/conversations list: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'Unable to load conversations. Please try again.'], 500);
    }
    json_response(['ok' => true, 'conversations' => $conversations]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}
$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$action = (string)($in['action'] ?? 'start');
if ($action !== 'start') {
    json_response(['ok' => false, 'error' => 'Choose a valid conversation action.'], 422);
}
$role = (string)$U['role_name'];
$userId = (int)$U['user_id'];
if ($role === 'student' && (($U['student_status'] ?? null) !== 'ENROLLED' || (int)($U['student_id'] ?? 0) < 1)) {
    json_response(['ok' => false, 'error' => 'Only currently enrolled students can use messaging.'], 403);
}

$requestedType = is_string($in['conversation_type'] ?? null)
    ? strtoupper(trim($in['conversation_type']))
    : '';
$initialMessage = is_string($in['initial_message'] ?? null)
    ? trim($in['initial_message'])
    : '';
$clientRequestId = is_string($in['client_request_id'] ?? null)
    ? strtolower(trim($in['client_request_id']))
    : '';
if ($clientRequestId !== '' && !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $clientRequestId)) {
    json_response(['ok'=>false,'error'=>'The message request identifier is invalid.'],422);
}
if (mb_strlen($initialMessage) > 2000) {
    json_response(['ok' => false, 'error' => 'Initial messages cannot exceed 2,000 characters.'], 422);
}
$foundReportId = 0;
$lostReportId = 0;
$claimId = 0;
$recipientRaw = $in['recipient_user_id'] ?? null;
$recipientId = $recipientRaw === null || $recipientRaw === ''
    ? null
    : (is_scalar($recipientRaw) ? filter_var((string)$recipientRaw, FILTER_VALIDATE_INT) : false);
$foundIdRaw = $in['found_report_id'] ?? 0;
$foundIdInput = is_scalar($foundIdRaw) ? filter_var((string)$foundIdRaw, FILTER_VALIDATE_INT) : false;
$matchIdRaw = $in['match_id'] ?? 0;
$matchIdInput = is_scalar($matchIdRaw) ? filter_var((string)$matchIdRaw, FILTER_VALIDATE_INT) : false;
$lostIdRaw = $in['lost_report_id'] ?? 0;
$lostIdInput = is_scalar($lostIdRaw) ? filter_var((string)$lostIdRaw, FILTER_VALIDATE_INT) : false;
if ($foundIdInput === false || $foundIdInput < 0
    || $matchIdInput === false || $matchIdInput < 0
    || $lostIdInput === false || $lostIdInput < 0
    || ($foundIdInput > 0 && $lostIdInput > 0)
    || ($matchIdInput > 0 && $foundIdInput < 1)
    || $recipientId === false || ($recipientId !== null && $recipientId < 1)) {
    json_response(['ok' => false, 'error' => 'Choose a valid recipient or case reference.'], 422);
}
$caseType = is_string($in['case_type'] ?? null) ? strtoupper(trim($in['case_type'])) : '';
$caseIdRaw = $in['case_id'] ?? 0;
$caseId = is_scalar($caseIdRaw) ? filter_var((string)$caseIdRaw, FILTER_VALIDATE_INT) : false;
if ($caseId === false || $caseId < 0) {
    json_response(['ok' => false, 'error' => 'Choose a valid case reference.'], 422);
}
if ($foundIdInput > 0) {
    if ($requestedType === '') $requestedType = 'STUDENT';
    $caseType = 'FOUND_REPORT';
    $caseId = $foundIdInput;
} elseif ($lostIdInput > 0) {
    if ($requestedType === '') $requestedType = 'STUDENT';
    $caseType = 'LOST_REPORT';
    $caseId = $lostIdInput;
}
if ($caseId === 0 && $caseType !== '') {
    json_response(['ok' => false, 'error' => 'Choose a valid case reference.'], 422);
}

$case = null;
$caseRecipientUserId = 0;
if ($caseId > 0) {
    if ($caseType === 'FOUND_REPORT') {
        $stmt = $pdo->prepare(
            "SELECT fr.found_report_id, fr.finder_user_id, fr.anonymous_reporter, fr.status,
                    fr.publicly_available_at, i.name, i.reference_code, i.kind, i.status AS item_status,
                    reporter.status AS reporter_status, reporter.email_verified_at,
                    reporter_role.role_name AS reporter_role, reporter_student.status AS student_status
               FROM found_reports fr JOIN items i ON i.item_id=fr.item_id
               JOIN users reporter ON reporter.user_id=fr.finder_user_id
               JOIN roles reporter_role ON reporter_role.role_id=reporter.role_id
               LEFT JOIN students reporter_student ON reporter_student.user_id=reporter.user_id
              WHERE fr.found_report_id=?"
        );
        $stmt->execute([(int)$caseId]);
        $case = $stmt->fetch();
        if (!$case) {
            json_response(['ok' => false, 'error' => 'That found-item case is not available to you.'], 404);
        }
        $foundReportId = (int)$case['found_report_id'];
        $reportIsStudentVisible = $case['kind'] === 'FOUND'
            && (int)$case['anonymous_reporter'] === 0
            && in_array($case['status'], ['OPEN', 'MATCHED'], true)
            && in_array($case['item_status'], ['REPORTED', 'UNDER_REVIEW', 'POSSIBLE_MATCH', 'CLAIM_PENDING', 'READY_FOR_RELEASE'], true)
            && $case['reporter_role'] === 'student'
            && $case['reporter_status'] === 'ACTIVE'
            && $case['email_verified_at'] !== null
            && $case['student_status'] === 'ENROLLED';
        $reportIsOfficeAvailable = $case['kind'] === 'FOUND'
            && (int)$case['anonymous_reporter'] === 0
            && in_array($case['status'], ['OPEN', 'MATCHED'], true)
            && in_array($case['item_status'], ['REPORTED', 'UNDER_REVIEW', 'POSSIBLE_MATCH', 'CLAIM_PENDING', 'READY_FOR_RELEASE'], true);
        $ownsReport = $case && (int)$case['finder_user_id'] === $userId;
        $ownsLinkedLostReport = false;
        if ($matchIdInput > 0) {
            $matchStmt = $pdo->prepare(
                "SELECT 1
                   FROM matches m
                   JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
                   JOIN items lost_item ON lost_item.item_id=lr.item_id
                  WHERE m.match_id=? AND m.found_report_id=? AND m.status<>'REJECTED'
                    AND lr.reporter_user_id=? AND lr.status IN ('OPEN','MATCHED')
                    AND lost_item.kind='LOST'
                    AND lost_item.status IN ('REPORTED','POSSIBLE_MATCH','UNDER_REVIEW','CLAIM_PENDING')
                  LIMIT 1"
            );
            $matchStmt->execute([(int)$matchIdInput, (int)$foundReportId, $userId]);
            $ownsLinkedLostReport = (bool)$matchStmt->fetchColumn();
            if (!$ownsLinkedLostReport) {
                json_response(['ok' => false, 'error' => 'That possible match is not linked to one of your active lost reports.'], 404);
            }
        }
        if ($role === 'student' && !$ownsReport && !$reportIsStudentVisible
            && !($ownsLinkedLostReport && $reportIsOfficeAvailable)) {
            json_response(['ok' => false, 'error' => 'That found-item case is not available to you.'], 404);
        }
        if ($requestedType === 'STUDENT') {
            if ((!$reportIsStudentVisible && !$ownsLinkedLostReport)
                || !$case['finder_user_id'] || (int)$case['finder_user_id'] === $userId) {
                json_response(['ok' => false, 'error' => 'This reporter is not available for student messaging.'], 404);
            }
            $recipientId = (int)$case['finder_user_id'];
        } elseif ($requestedType === 'OFFICE_A'
            && in_array($role, ['staff', 'admin'], true) && messaging_is_staff($U)) {
            if (!$reportIsOfficeAvailable || $case['reporter_role'] !== 'student'
                || $case['reporter_status'] !== 'ACTIVE' || $case['student_status'] !== 'ENROLLED') {
                json_response(['ok' => false, 'error' => 'That reporter is not available for office messaging.'], 404);
            }
            $caseRecipientUserId = (int)$case['finder_user_id'];
        }
    } elseif ($caseType === 'LOST_REPORT') {
        $stmt = $pdo->prepare(
            "SELECT lr.lost_report_id, lr.reporter_user_id, lr.status, i.name, i.reference_code,
                    i.kind, i.status AS item_status,
                    reporter.status AS reporter_status, reporter.email_verified_at,
                    reporter_role.role_name AS reporter_role, reporter_student.status AS student_status
               FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id
               JOIN users reporter ON reporter.user_id=lr.reporter_user_id
               JOIN roles reporter_role ON reporter_role.role_id=reporter.role_id
               LEFT JOIN students reporter_student ON reporter_student.user_id=reporter.user_id
              WHERE lr.lost_report_id=?"
        );
        $stmt->execute([(int)$caseId]);
        $case = $stmt->fetch();
        $reportIsPublic = $case
            && $case['kind'] === 'LOST'
            && in_array($case['status'], ['OPEN', 'MATCHED'], true)
            && in_array($case['item_status'], ['REPORTED', 'POSSIBLE_MATCH', 'UNDER_REVIEW', 'CLAIM_PENDING'], true);
        $reporterIsActiveStudent = $case
            && $case['reporter_role'] === 'student'
            && $case['reporter_status'] === 'ACTIVE'
            && $case['student_status'] === 'ENROLLED';
        if (!$case) {
            json_response(['ok' => false, 'error' => 'That lost-item case is not available to you.'], 404);
        }
        $lostReportId = (int)$case['lost_report_id'];
        if ($requestedType === 'STUDENT') {
            if ($role !== 'student' || !$reportIsPublic || !$reporterIsActiveStudent
                || (int)$case['reporter_user_id'] === $userId
                || $case['email_verified_at'] === null) {
                json_response(['ok' => false, 'error' => 'That lost-item reporter is not available for student messaging.'], 404);
            }
            $recipientId = (int)$case['reporter_user_id'];
        } elseif ($requestedType === 'OFFICE_A'
            && in_array($role, ['staff', 'admin'], true) && messaging_is_staff($U)) {
            if (!$reportIsPublic || !$reporterIsActiveStudent) {
                json_response(['ok' => false, 'error' => 'That reporter is not available for office messaging.'], 404);
            }
            $caseRecipientUserId = (int)$case['reporter_user_id'];
        } elseif ($role !== 'student' || (int)$case['reporter_user_id'] !== $userId
            || $requestedType !== 'OFFICE_A') {
            json_response(['ok' => false, 'error' => 'That lost-item case is not available to you.'], 404);
        }
    } elseif ($caseType === 'CLAIM') {
        $stmt = $pdo->prepare(
            "SELECT c.claim_id, c.claimant_user_id, c.status, c.admin_approval_status,
                    i.name, i.reference_code, claimant.status AS claimant_account_status,
                    claimant_role.role_name AS claimant_role, claimant_student.status AS claimant_student_status
               FROM claims c
               JOIN found_reports fr ON fr.found_report_id=c.found_report_id
               JOIN items i ON i.item_id=fr.item_id
               JOIN users claimant ON claimant.user_id=c.claimant_user_id
               JOIN roles claimant_role ON claimant_role.role_id=claimant.role_id
               JOIN students claimant_student ON claimant_student.user_id=claimant.user_id
              WHERE c.claim_id=?"
        );
        $stmt->execute([(int)$caseId]);
        $case = $stmt->fetch();
        $officeBAllowed = $case
            && in_array($case['status'], ['APPROVED', 'READY_FOR_RELEASE', 'COMPLETED', 'RELEASED'], true)
            && in_array($case['admin_approval_status'], ['APPROVED','NOT_REQUIRED'], true);
        $claimantIsActiveStudent = $case
            && $case['claimant_role'] === 'student'
            && $case['claimant_account_status'] === 'ACTIVE'
            && $case['claimant_student_status'] === 'ENROLLED';
        if (!$case || !$claimantIsActiveStudent) {
            json_response(['ok' => false, 'error' => 'That claim cannot be discussed through this office channel.'], 404);
        }
        $claimId = (int)$case['claim_id'];
        if ($role === 'student') {
            if ((int)$case['claimant_user_id'] !== $userId
                || !in_array($requestedType, ['OFFICE_A', 'OFFICE_B'], true)
                || ($requestedType === 'OFFICE_B' && !$officeBAllowed)) {
                json_response(['ok' => false, 'error' => 'That claim cannot be discussed through this office channel.'], 404);
            }
        } elseif ($requestedType === 'OFFICE_A'
            && in_array($role, ['staff', 'admin'], true) && messaging_is_staff($U)
            && in_array($case['status'], ['PENDING', 'UNDER_REVIEW', 'MORE_INFO', 'APPROVED', 'READY_FOR_RELEASE'], true)) {
            $caseRecipientUserId = (int)$case['claimant_user_id'];
        } elseif ($requestedType === 'OFFICE_B'
            && in_array($role, ['security', 'admin'], true) && messaging_is_staff($U)
            && $officeBAllowed) {
            $caseRecipientUserId = (int)$case['claimant_user_id'];
        } else {
            json_response(['ok' => false, 'error' => 'That claim cannot be discussed through this office channel.'], 404);
        }
    } else {
        json_response(['ok' => false, 'error' => 'Choose a supported case type.'], 422);
    }
}

$officeKey = null;
$dedupeKey = null;
$participants = [$userId];
if (in_array($requestedType, ['OFFICE_A', 'OFFICE_B'], true) && $caseRecipientUserId > 0) {
    $participants[] = $caseRecipientUserId;
}
if ($requestedType === 'STUDENT' || ($requestedType === '' && $recipientId)) {
    if ($role !== 'student' || !$recipientId || (int)$recipientId === $userId) {
        json_response(['ok' => false, 'error' => 'Choose an eligible student recipient.'], 422);
    }
    $recipientStmt = $pdo->prepare(
        "SELECT u.user_id
           FROM users u
           JOIN roles r ON r.role_id=u.role_id AND r.role_name='student'
           JOIN students s ON s.user_id=u.user_id AND s.status='ENROLLED'
            WHERE u.user_id=? AND u.status='ACTIVE' AND u.email_verified_at IS NOT NULL
            AND EXISTS (
                SELECT 1 FROM role_permissions rp
                JOIN permissions permission ON permission.permission_id=rp.permission_id
                WHERE rp.role_id=u.role_id AND permission.permission_key='messages.use'
            )
            AND NOT EXISTS (SELECT 1 FROM user_blocks b
                             WHERE (b.blocker_user_id=? AND b.blocked_user_id=u.user_id)
                                OR (b.blocker_user_id=u.user_id AND b.blocked_user_id=?))
          LIMIT 1"
    );
    $recipientStmt->execute([(int)$recipientId, $userId, $userId]);
    $recipientId = (int)$recipientStmt->fetchColumn();
    if (!$recipientId) {
        json_response(['ok' => false, 'error' => 'This student is not currently available for messaging.'], 404);
    }
    $requestedType = 'STUDENT';
    $participants[] = $recipientId;
    $low = min($userId, $recipientId);
    $high = max($userId, $recipientId);
    $dedupeKey = $caseType !== ''
        ? 'student:' . $low . ':' . $high . ':' . strtolower($caseType) . ':' . (int)$caseId
        : 'student:' . $low . ':' . $high;
} elseif (in_array($requestedType, ['OFFICE_A', 'OFFICE_B', 'ADMIN_SUPPORT'], true)) {
    $staffStartingCaseConversation = messaging_is_staff($U)
        && $caseRecipientUserId > 0
        && (($requestedType === 'OFFICE_A' && in_array($role, ['staff', 'admin'], true))
            || ($requestedType === 'OFFICE_B' && in_array($role, ['security', 'admin'], true)));
    if ($role !== 'student' && !$staffStartingCaseConversation) {
        json_response(['ok' => false, 'error' => 'Only students can start a campus support request.'], 403);
    }
    if ($requestedType === 'OFFICE_A' && $caseType === 'CLAIM' && $case['status'] === 'RELEASED') {
        json_response(['ok' => false, 'error' => 'That case is not eligible for this office channel.'], 403);
    }
    $officeKey = match ($requestedType) {
        'OFFICE_A' => 'office_a',
        'OFFICE_B' => 'office_b',
        default => 'admin',
    };
    $dedupeKey = $caseId > 0 && in_array($caseType, ['LOST_REPORT', 'FOUND_REPORT', 'CLAIM'], true)
        ? 'office:' . $officeKey . ':case:' . strtolower($caseType) . ':' . (int)$caseId
        : 'office:' . $officeKey . ':' . $userId;
    if ($caseId > 0 && !in_array($caseType, ['LOST_REPORT', 'FOUND_REPORT', 'CLAIM'], true)) {
        $dedupeKey .= ':' . strtolower($caseType) . ':' . (int)$caseId;
    }
} elseif ($requestedType === 'OFFICE_COORDINATION') {
    if (!messaging_is_staff($U) || !user_has_permission('messages.internal')
        || !$recipientId || (int)$recipientId === $userId) {
        json_response(['ok' => false, 'error' => 'Choose an authorized staff recipient.'], 403);
    }
    $recipientStmt = $pdo->prepare(
        "SELECT r.role_name FROM users u JOIN roles r ON r.role_id=u.role_id
          WHERE u.user_id=? AND u.status='ACTIVE'
            AND r.role_name IN ('staff','security','admin')
            AND EXISTS (
                SELECT 1 FROM role_permissions manage_rp
                JOIN permissions manage_permission
                  ON manage_permission.permission_id=manage_rp.permission_id
                WHERE manage_rp.role_id=r.role_id
                  AND manage_permission.permission_key='messages.manage'
            )
            AND EXISTS (
                SELECT 1 FROM role_permissions internal_rp
                JOIN permissions internal_permission
                  ON internal_permission.permission_id=internal_rp.permission_id
                WHERE internal_rp.role_id=r.role_id
                  AND internal_permission.permission_key='messages.internal'
            )"
    );
    $recipientStmt->execute([(int)$recipientId]);
    $recipientRole = $recipientStmt->fetchColumn();
    if (!$recipientRole) {
        json_response(['ok' => false, 'error' => 'Internal coordination must include an authorized staff colleague.'], 403);
    }
    $participants[] = (int)$recipientId;
    $officeKey = 'internal';
    $requestedType = 'OFFICE_COORDINATION';
    $low = min($userId, (int)$recipientId);
    $high = max($userId, (int)$recipientId);
    $dedupeKey = 'internal:' . $low . ':' . $high;
} else {
    json_response(['ok' => false, 'error' => 'Choose a valid conversation type.'], 422);
}

$category = is_string($in['category'] ?? null)
    ? strtoupper(trim($in['category']))
    : 'GENERAL';
$categories = messaging_categories();
if (!in_array($category, $categories, true)) $category = 'GENERAL';
$subject = is_string($in['subject'] ?? null) ? trim($in['subject']) : '';
if ($subject === '') {
    $subject = $case && !empty($case['reference_code'])
        ? 'Case ' . $case['reference_code']
        : match ($requestedType) {
            'OFFICE_A' => 'Lost & Found support',
            'OFFICE_B' => 'Campus Security support',
            'ADMIN_SUPPORT' => 'Admin support',
            'OFFICE_COORDINATION' => 'Office coordination',
            default => 'Student conversation',
        };
}
if (mb_strlen($subject) > 160) {
    json_response(['ok' => false, 'error' => 'Conversation subjects cannot exceed 160 characters.'], 422);
}
if ($role === 'student'
    && in_array($requestedType, ['OFFICE_A', 'OFFICE_B', 'ADMIN_SUPPORT'], true)
    && $initialMessage === '') {
    json_response(['ok' => false, 'error' => 'Describe the support you need before starting this conversation.'], 422);
}

if ($dedupeKey !== null) {
    if (in_array($requestedType, ['OFFICE_A', 'OFFICE_B'], true)
        && in_array($caseType, ['LOST_REPORT', 'FOUND_REPORT', 'CLAIM'], true)
        && $caseId > 0) {
        $caseStudentUserId = $role === 'student' ? $userId : $caseRecipientUserId;
        if ($caseStudentUserId > 0) {
            $caseLinkColumn = match ($caseType) {
                'LOST_REPORT' => 'c.lost_report_id',
                'FOUND_REPORT' => 'c.found_report_id',
                default => 'c.claim_id',
            };
            $caseOfficeKey = $requestedType === 'OFFICE_A' ? 'office_a' : 'office_b';
            $caseConversation = $pdo->prepare(
                "SELECT c.conversation_id
                   FROM conversations c
                   JOIN conversation_participants participant
                     ON participant.conversation_id=c.conversation_id
                    AND participant.user_id=?
                  WHERE c.conversation_type=?
                    AND c.office_key=?
                    AND $caseLinkColumn=?
                  LIMIT 1"
            );
            $caseConversation->execute([$caseStudentUserId, $requestedType, $caseOfficeKey, (int)$caseId]);
            $existingCaseConversationId = (int)$caseConversation->fetchColumn();
            if ($existingCaseConversationId) {
                if (!messaging_can_access($existingCaseConversationId, $U)) {
                    json_response(['ok' => false, 'error' => 'That conversation is not available.'], 404);
                }
                json_response([
                    'ok' => true,
                    'conversation_id' => $existingCaseConversationId,
                    'existing' => true,
                ]);
            }
        }
    }
    if ($requestedType === 'STUDENT' && $foundReportId > 0) {
        $legacyMatch = $pdo->prepare(
            "SELECT c.conversation_id
               FROM conversations c
               JOIN conversation_participants participant_one
                 ON participant_one.conversation_id=c.conversation_id AND participant_one.user_id=?
               JOIN conversation_participants participant_two
                 ON participant_two.conversation_id=c.conversation_id AND participant_two.user_id=?
              WHERE c.conversation_type='STUDENT' AND c.found_report_id=?
              LIMIT 1"
        );
        $legacyMatch->execute([$userId, (int)$recipientId, $foundReportId]);
        $legacyId = (int)$legacyMatch->fetchColumn();
        if ($legacyId) {
            json_response(['ok' => true, 'conversation_id' => $legacyId, 'existing' => true]);
        }
    }
    $find = $pdo->prepare("SELECT conversation_id FROM conversations WHERE dedupe_key=? LIMIT 1");
    $find->execute([$dedupeKey]);
    $existingId = (int)$find->fetchColumn();
    if ($existingId) {
        if (!messaging_can_access($existingId, $U)) {
            json_response(['ok' => false, 'error' => 'That conversation is not available.'], 404);
        }
        json_response(['ok' => true, 'conversation_id' => $existingId, 'existing' => true]);
    }
}

try {
    $pdo->beginTransaction();
    $conversationInsert = $pdo->prepare(
        "INSERT INTO conversations
            (conversation_type, office_key, category, subject, found_report_id, lost_report_id,
             claim_id, created_by_user_id, dedupe_key, last_message_at)
         VALUES (?,?,?,?,?,?,?,?,?,NULL)
         ON DUPLICATE KEY UPDATE conversation_id=LAST_INSERT_ID(conversation_id)"
    );
    $conversationInsert->execute([
        $requestedType, $officeKey, $category, $subject,
        $foundReportId ?: null, $lostReportId ?: null, $claimId ?: null,
        $userId, $dedupeKey,
    ]);
    $conversationId = (int)$pdo->lastInsertId();
    if ($conversationInsert->rowCount() === 0 && $dedupeKey !== null) {
        if ($conversationId < 1) {
            $find = $pdo->prepare("SELECT conversation_id FROM conversations WHERE dedupe_key=? LIMIT 1");
            $find->execute([$dedupeKey]);
            $conversationId = (int)$find->fetchColumn();
        }
        $existingIsAvailable = $conversationId > 0
            && messaging_can_access($conversationId, $U) !== null;
        $pdo->rollBack();
        if (!$existingIsAvailable) {
            json_response(['ok' => false, 'error' => 'That conversation is not available.'], 404);
        }
        json_response(['ok'=>true,'conversation_id'=>$conversationId,'existing'=>true]);
    }
    if ($conversationId < 1) {
        $find = $pdo->prepare("SELECT conversation_id FROM conversations WHERE dedupe_key=? LIMIT 1");
        $find->execute([$dedupeKey]);
        $conversationId = (int)$find->fetchColumn();
    }
    foreach (array_unique($participants) as $participantId) {
        messaging_add_participant($conversationId, (int)$participantId);
    }
    messaging_record_event($conversationId, 'CONVERSATION_OPENED', $requestedType);
    if ($initialMessage !== '') {
        $senderName = display_name($U);
        $pdo->prepare(
            "INSERT INTO messages (conversation_id, sender_user_id, client_request_id, sender_name_snapshot, message_body)
             VALUES (?,?,?,?,?)"
        )->execute([$conversationId, $userId, $clientRequestId !== '' ? $clientRequestId : null, mb_substr($senderName, 0, 120), $initialMessage]);
        $messageId = (int)$pdo->lastInsertId();
        $pdo->prepare(
            "UPDATE conversations
                SET updated_at=NOW(), last_message_at=NOW()
              WHERE conversation_id=?"
        )->execute([$conversationId]);
        messaging_record_event($conversationId, 'MESSAGE_SENT', 'Initial support message');
        messaging_notify_recipients(
            [
                'conversation_id' => $conversationId,
                'conversation_type' => $requestedType,
                'office_key' => $officeKey,
                'assigned_to_user_id' => null,
            ],
            $userId,
            $role,
            $messageId,
            $senderName,
            $initialMessage,
            false
        );
    } else {
        $pdo->prepare("UPDATE conversations SET updated_at=NOW() WHERE conversation_id=?")
            ->execute([$conversationId]);
    }
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('chat/conversations POST: ' . $exception->getMessage());
    json_response(['ok' => false, 'error' => 'The conversation could not be opened. Please try again.'], 500);
}

json_response([
    'ok' => true,
    'conversation_id' => $conversationId,
    'existing' => false,
    'initial_message_sent' => $initialMessage !== '',
]);
