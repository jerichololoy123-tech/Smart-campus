<?php
/** GET /api/files/profile-picture.php?student_id=... — serve an authorized student profile picture. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$U = current_user();

$studentId = filter_var($_GET['student_id'] ?? null, FILTER_VALIDATE_INT);
if ($studentId === false || $studentId < 1) {
    http_response_code(400);
    exit('Invalid student ID.');
}
$foundReportId = filter_var($_GET['found_report_id'] ?? 0, FILTER_VALIDATE_INT);
$matchId = filter_var($_GET['match_id'] ?? 0, FILTER_VALIDATE_INT);
$lostReportId = filter_var($_GET['lost_report_id'] ?? 0, FILTER_VALIDATE_INT);
if ($foundReportId === false || $foundReportId < 0
    || $matchId === false || $matchId < 0
    || $lostReportId === false || $lostReportId < 0
    || ($matchId > 0 && $foundReportId < 1)
    || ($foundReportId > 0 && $lostReportId > 0)) {
    http_response_code(400);
    exit('Invalid profile case link.');
}

$stmt = $pdo->prepare(
    "SELECT s.user_id, s.profile_picture, u.status AS account_status,
            s.status AS student_status, target_role.role_name
       FROM students s
       JOIN users u ON u.user_id=s.user_id
       JOIN roles target_role ON target_role.role_id=u.role_id
      WHERE s.student_id=?"
);
$stmt->execute([$studentId]);
$student = $stmt->fetch();
if (!$student || !$student['profile_picture']) {
    http_response_code(404);
    exit('Profile picture not found.');
}
$isOwner = (int)$student['user_id'] === (int)$U['user_id']
    && $U['role_name'] === 'student';
$isOffice = in_array($U['role_name'], ['staff', 'security', 'admin'], true);
$isStudentViewer = $U['role_name'] === 'student';
$publiclyIdentified = false;
$conversationParticipant = false;
$conversationRaw = $_GET['conversation_id'] ?? null;
$conversationId = $conversationRaw === null
    ? null
    : (is_scalar($conversationRaw) ? filter_var((string)$conversationRaw, FILTER_VALIDATE_INT) : false);
if ($conversationId === false || ($conversationId !== null && $conversationId < 1)) {
    http_response_code(400);
    exit('Invalid conversation ID.');
}
if ($isStudentViewer && !$isOwner) {
    $publicStmt = $pdo->prepare(
        "SELECT 1
           FROM found_reports fr
           JOIN items i ON i.item_id=fr.item_id
          WHERE fr.finder_user_id=? AND COALESCE(fr.anonymous_reporter,0)=0
            AND fr.publicly_available_at IS NOT NULL
            AND fr.status IN ('OPEN','MATCHED')
            AND i.kind='FOUND'
            AND i.status IN ('REPORTED','UNDER_REVIEW','POSSIBLE_MATCH','CLAIM_PENDING','READY_FOR_RELEASE')
          UNION ALL
         SELECT 1
           FROM lost_reports lr
           JOIN items lost_item ON lost_item.item_id=lr.item_id
          WHERE lr.reporter_user_id=?
            AND lr.status IN ('OPEN','MATCHED')
            AND lost_item.kind='LOST'
            AND lost_item.status IN ('REPORTED','POSSIBLE_MATCH','UNDER_REVIEW','CLAIM_PENDING')
          LIMIT 1"
    );
    $publicStmt->execute([$student['user_id'], $student['user_id']]);
    $publiclyIdentified = (bool)$publicStmt->fetchColumn();
    if (!$publiclyIdentified
        && ($U['student_status'] ?? null) === 'ENROLLED'
        && user_has_permission('messages.use')) {
        if ($foundReportId > 0) {
            $reportAccessStmt = $pdo->prepare(
                "SELECT 1
                   FROM found_reports fr JOIN items i ON i.item_id=fr.item_id
                  WHERE fr.found_report_id=? AND fr.finder_user_id=?
                    AND COALESCE(fr.anonymous_reporter,0)=0
                    AND fr.status IN ('OPEN','MATCHED')
                    AND i.kind='FOUND'
                    AND i.status IN ('REPORTED','UNDER_REVIEW','POSSIBLE_MATCH','CLAIM_PENDING','READY_FOR_RELEASE')
                  LIMIT 1"
            );
            $reportAccessStmt->execute([(int)$foundReportId, (int)$student['user_id']]);
            $publiclyIdentified = (bool)$reportAccessStmt->fetchColumn();
        } elseif ($lostReportId > 0) {
            $reportAccessStmt = $pdo->prepare(
                "SELECT 1
                   FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id
                  WHERE lr.lost_report_id=? AND lr.reporter_user_id=?
                    AND lr.status IN ('OPEN','MATCHED')
                    AND i.kind='LOST'
                    AND i.status IN ('REPORTED','POSSIBLE_MATCH','UNDER_REVIEW','CLAIM_PENDING')
                  LIMIT 1"
            );
            $reportAccessStmt->execute([(int)$lostReportId, (int)$student['user_id']]);
            $publiclyIdentified = (bool)$reportAccessStmt->fetchColumn();
        }
    }
    if (!$publiclyIdentified && $foundReportId > 0 && $matchId > 0
        && user_has_permission('messages.use')
        && ($U['student_status'] ?? null) === 'ENROLLED') {
        $matchedProfileStmt = $pdo->prepare(
            "SELECT 1
               FROM matches m
               JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
               JOIN items lost_item ON lost_item.item_id=lr.item_id
               JOIN found_reports fr ON fr.found_report_id=m.found_report_id
               JOIN items found_item ON found_item.item_id=fr.item_id
              WHERE m.match_id=? AND m.found_report_id=? AND m.status<>'REJECTED'
                AND lr.reporter_user_id=? AND lr.status IN ('OPEN','MATCHED')
                AND lost_item.kind='LOST'
                AND lost_item.status IN ('REPORTED','POSSIBLE_MATCH','UNDER_REVIEW','CLAIM_PENDING')
                AND fr.finder_user_id=? AND COALESCE(fr.anonymous_reporter,0)=0
                AND fr.status IN ('OPEN','MATCHED') AND found_item.kind='FOUND'
                AND found_item.status IN ('REPORTED','UNDER_REVIEW','POSSIBLE_MATCH','CLAIM_PENDING','READY_FOR_RELEASE')
              LIMIT 1"
        );
        $matchedProfileStmt->execute([
            (int)$matchId,
            (int)$foundReportId,
            (int)$U['user_id'],
            (int)$student['user_id'],
        ]);
        $publiclyIdentified = (bool)$matchedProfileStmt->fetchColumn();
    }
    if (!$publiclyIdentified && $conversationId !== null) {
        $participantStmt = $pdo->prepare(
            "SELECT 1
               FROM conversations c
               JOIN conversation_participants viewer
                 ON viewer.conversation_id=c.conversation_id AND viewer.user_id=?
                    AND viewer.role_snapshot='student'
               JOIN conversation_participants target
                 ON target.conversation_id=c.conversation_id AND target.user_id=?
                    AND target.role_snapshot='student'
              WHERE c.conversation_id=? AND c.conversation_type='STUDENT'
              LIMIT 1"
        );
        $participantStmt->execute([(int)$U['user_id'], (int)$student['user_id'], (int)$conversationId]);
        $conversationParticipant = (bool)$participantStmt->fetchColumn();
    }
}
if (!$isOwner && !$isOffice && !$publiclyIdentified && !$conversationParticipant) {
    audit('ACCESS_DENIED', 'student_profile', (int)$studentId, null, 'profile picture');
    http_response_code(403);
    exit('Forbidden.');
}
if ($student['account_status'] !== 'ACTIVE' || $student['student_status'] !== 'ENROLLED'
    || $student['role_name'] !== 'student') {
    http_response_code(404);
    exit('Profile picture not found.');
}

$reference = (string)$student['profile_picture'];
if (!preg_match('#^profiles/[a-f0-9]{32}\.(jpg|png|webp|gif)$#', $reference)) {
    error_log('profile-picture: invalid stored image reference for student ' . (int)$studentId);
    http_response_code(404);
    exit('Profile picture not found.');
}
$stmt = $pdo->prepare(
    "SELECT mime_type FROM file_metadata WHERE file_reference=? AND visibility='PRIVATE' LIMIT 1"
);
$stmt->execute([$reference]);
$mime = $stmt->fetchColumn();
$path = UPLOAD_PATH . '/' . $reference;
if (!$mime || !is_file($path)) {
    http_response_code(404);
    exit('Profile picture not found.');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($path);
