<?php
/** POST /api/matches/regenerate.php — safely refresh match suggestions for all eligible reports. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');
$in = request_input();
require_csrf($in['csrf_token'] ?? null);

$lostIds = $pdo->query(
    "SELECT lr.lost_report_id FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id
      WHERE lr.status IN ('OPEN','MATCHED') AND i.kind='LOST'
        AND i.status NOT IN ('RETURNED','RELEASED','ARCHIVED','UNCLAIMED','REJECTED')"
)->fetchAll(PDO::FETCH_COLUMN);
$foundIds = $pdo->query(
    "SELECT fr.found_report_id FROM found_reports fr JOIN items i ON i.item_id=fr.item_id
      WHERE fr.status IN ('OPEN','MATCHED') AND i.kind='FOUND'
        AND i.status NOT IN ('RETURNED','RELEASED','ARCHIVED','UNCLAIMED','REJECTED')"
)->fetchAll(PDO::FETCH_COLUMN);

$created = 0;
try {
    $pdo->beginTransaction();
    foreach ($lostIds as $lostId) {
        $created += run_matching_for_lost((int)$lostId);
    }
    foreach ($foundIds as $foundId) {
        $created += run_matching_for_found((int)$foundId);
    }
    audit('MATCH_REPROCESS_RUN', 'match', null, null,
        ['eligible_lost' => count($lostIds), 'eligible_found' => count($foundIds), 'created' => $created]);
    $pdo->commit();
    json_response([
        'ok' => true,
        'message' => $created === 1 ? '1 new match suggestion was created.' : $created . ' new match suggestions were created.',
        'created' => $created,
        'eligible_lost' => count($lostIds),
        'eligible_found' => count($foundIds),
    ]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('matches/regenerate: ' . $exception->getMessage());
    json_response(['ok' => false, 'error' => 'Match suggestions could not be refreshed. Try again.'], 500);
}
