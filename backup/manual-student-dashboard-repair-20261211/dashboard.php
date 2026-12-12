<?php
/** GET /api/reports/dashboard.php — live counters for the signed-in user's role. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$U = current_user();
$stats = [];

if ($U['role_name'] === 'student') {
    $q = function (string $sql) use ($pdo, $U) {
        $st = $pdo->prepare($sql); $st->execute([$U['user_id']]); return (int)$st->fetchColumn();
    };
    $stats['open_reports'] = $q("SELECT COUNT(*) FROM lost_reports lr JOIN items i ON i.item_id=lr.item_id
                                 WHERE lr.reporter_user_id=? AND lr.status IN ('OPEN','MATCHED')
                                   AND i.status IN ('REPORTED','POSSIBLE_MATCH','UNDER_REVIEW','CLAIM_PENDING')");
    $stats['matches']      = $q("SELECT COUNT(DISTINCT m.match_id)
                                 FROM matches m
                                 JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
                                 JOIN found_reports fr ON fr.found_report_id=m.found_report_id
                                 WHERE lr.reporter_user_id=? AND m.status IN ('POSSIBLE','CONFIRMED')
                                   AND fr.status NOT IN ('REJECTED','CLOSED','RELEASED','ARCHIVED','RESOLVED')");
    $stats['claims']       = $q("SELECT COUNT(*) FROM claims WHERE claimant_user_id=? AND status IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE')");
    $stats['unread']       = $q("SELECT COUNT(*) FROM notifications WHERE recipient_user_id=? AND read_at IS NULL");
    $stats['ready_collection'] = $q("SELECT COUNT(DISTINCT ht.claim_id)
                                     FROM handover_tasks ht JOIN claims c ON c.claim_id=ht.claim_id
                                     WHERE c.claimant_user_id=? 
                                       AND c.admin_approval_status IN ('APPROVED','NOT_REQUIRED')
                                       AND ht.status='READY_FOR_COLLECTION'");
    $stats['completed_returns'] = $q("SELECT COUNT(DISTINCT rt.claim_id)
                                      FROM release_transactions rt JOIN claims c ON c.claim_id=rt.claim_id
                                      WHERE c.claimant_user_id=? AND rt.released_at IS NOT NULL");
} else {
    $one = fn(string $sql) => (int)$pdo->query($sql)->fetchColumn();
    $stats['open_lost']     = $one("SELECT COUNT(*) FROM lost_reports WHERE status='OPEN'");
    $stats['items_held']    = $one("SELECT COUNT(*) FROM custody_records WHERE status='IN_CUSTODY'");
    $stats['pending_claims']= $one("SELECT COUNT(*) FROM claims WHERE status IN ('APPROVED','READY_FOR_RELEASE')");
    $stats['ready']         = $one("SELECT COUNT(*) FROM claims WHERE status='READY_FOR_RELEASE'");
    $stats['open_matches']  = $one("SELECT COUNT(*) FROM matches WHERE status='POSSIBLE'");
    $stats['released_30d']  = $one("SELECT COUNT(*) FROM release_transactions WHERE released_at > DATE_SUB(NOW(), INTERVAL 30 DAY)");
}
json_response(['ok' => true, 'role' => $U['role_name'], 'stats' => $stats]);
