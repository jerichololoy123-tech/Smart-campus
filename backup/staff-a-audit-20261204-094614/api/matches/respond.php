<?php
/** POST /api/matches/respond.php — student dismisses or confirms a possible match. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();
$matchId = filter_var($in['match_id'] ?? null, FILTER_VALIDATE_INT);
$response = strtoupper(trim((string)($in['response'] ?? '')));
$reason = trim((string)($in['reason'] ?? ''));
if (!$matchId || $matchId < 1 || !in_array($response, ['DISMISSED', 'CLAIM_INTENT'], true)) {
    json_response(['ok' => false, 'error' => 'Choose a valid match response.'], 422);
}
if (mb_strlen($reason) > 255) {
    json_response(['ok' => false, 'error' => 'The response reason must be 255 characters or fewer.'], 422);
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT m.match_id, m.status, lr.reporter_user_id
           FROM matches m
           JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
          WHERE m.match_id=? FOR UPDATE"
    );
    $stmt->execute([$matchId]);
    $match = $stmt->fetch();
    if (!$match) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'That match no longer exists.'], 404);
    }
    if ((int)$match['reporter_user_id'] !== (int)$U['user_id']) {
        $pdo->rollBack();
        audit('ACCESS_DENIED', 'match', (int)$matchId, null, 'student attempted to respond to another student match');
        json_response(['ok' => false, 'error' => 'That match belongs to another student.'], 403);
    }
    if ($match['status'] !== 'POSSIBLE') {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This match has already been responded to.'], 409);
    }

    if ($response === 'DISMISSED') {
        $pdo->prepare(
            "UPDATE matches SET status='REJECTED', reviewed_by=?, reviewed_at=NOW()
              WHERE match_id=? AND status='POSSIBLE'"
        )->execute([$U['user_id'], $matchId]);
        audit('MATCH_DISMISSED_BY_STUDENT', 'match', (int)$matchId, 'POSSIBLE', 'REJECTED');
        notify_role('staff', 'MATCH_DISMISSED_BY_STUDENT', 'Student dismissed a possible match',
            display_name($U) . ' dismissed match #' . (int)$matchId . ($reason ? ': ' . $reason : '.'),
            APP_URL . '/office-a/matches.php');
        $message = 'The possible match was dismissed. The found item and all original reports remain available.';
    } else {
        audit('MATCH_CLAIM_INTENT', 'match', (int)$matchId, 'POSSIBLE', 'CLAIM_INTENT');
        $message = 'Claim intent recorded. Complete the ownership claim form to submit your claim.';
    }
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('matches/respond: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => 'The match response could not be saved. Try again.'], 500);
}

json_response(['ok' => true, 'message' => $message]);
