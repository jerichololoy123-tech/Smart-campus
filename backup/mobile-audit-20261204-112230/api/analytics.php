<?php
/** Role-scoped analytics for the four existing portals. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$user = current_user();
$role = (string)$user['role_name'];
if (!in_array($role, ['student', 'staff', 'security', 'admin'], true)) {
    json_response(['ok' => false, 'error' => 'You do not have permission to view analytics.'], 403);
}
if ($role === 'staff' && !user_has_permission('claim.review')) {
    json_response(['ok' => false, 'error' => 'You do not have permission to view Lost & Found analytics.'], 403);
}

$range = (string)($_GET['range'] ?? '30d');
$today = new DateTimeImmutable('today');
if ($range === 'custom') {
    $fromText = (string)($_GET['from'] ?? '');
    $toText = (string)($_GET['to'] ?? '');
    $from = DateTimeImmutable::createFromFormat('!Y-m-d', $fromText);
    $to = DateTimeImmutable::createFromFormat('!Y-m-d', $toText);
    if (!$from || !$to || $from->format('Y-m-d') !== $fromText || $to->format('Y-m-d') !== $toText
        || $from > $to || $to->diff($from)->days > 366) {
        json_response(['ok' => false, 'error' => 'Choose a valid date range of up to one year.'], 422);
    }
} else {
    $from = match ($range) {
        '7d' => $today->modify('-6 days'),
        '90d' => $today->modify('-89 days'),
        'year' => $today->setDate((int)$today->format('Y'), 1, 1),
        default => $today->modify('-29 days'),
    };
    $to = $today;
    if (!in_array($range, ['7d','30d','90d','year'], true)) $range = '30d';
}
$start = $from->format('Y-m-d 00:00:00');
$end = $to->modify('+1 day')->format('Y-m-d 00:00:00');
$owner = $role === 'student' ? (int)$user['user_id'] : null;
$fetch = static function (string $sql, array $params = []) use ($pdo): array {
    $stmt = $pdo->prepare($sql); $stmt->execute($params); return $stmt->fetchAll();
};
$labels = static function (array $rows, string $column): array { return array_map(static fn($r) => (string)$r[$column], $rows); };
$values = static function (array $rows, string $column): array { return array_map('intval', array_column($rows, $column)); };
$trendSql = "SELECT DATE_FORMAT(event_at, '%Y-%m-%d') AS label, SUM(n) AS total FROM (
    SELECT DATE(lr.created_at) event_at, COUNT(*) n FROM lost_reports lr WHERE lr.created_at>=? AND lr.created_at<? " . ($owner ? 'AND lr.reporter_user_id=? ' : '') . "GROUP BY DATE(lr.created_at)
    UNION ALL SELECT DATE(fr.created_at), COUNT(*) FROM found_reports fr WHERE fr.created_at>=? AND fr.created_at<? " . ($owner ? 'AND fr.finder_user_id=? ' : '') . "GROUP BY DATE(fr.created_at)
) events GROUP BY DATE_FORMAT(event_at, '%Y-%m-%d') ORDER BY label";
$params = [$start,$end]; if ($owner) $params[] = $owner; $params[] = $start; $params[] = $end; if ($owner) $params[] = $owner;
$reportTrend = $fetch($trendSql, $params);
$reportTypes = $fetch("SELECT kind,COUNT(*) n FROM (SELECT 'LOST' kind,created_at,reporter_user_id owner_id FROM lost_reports UNION ALL SELECT 'FOUND',created_at,finder_user_id FROM found_reports) report_rows WHERE created_at>=? AND created_at<? " . ($owner ? 'AND owner_id=? ' : '') . "GROUP BY kind", $owner ? [$start,$end,$owner] : [$start,$end]);
$reportStatus = $owner
    ? $fetch("SELECT status, COUNT(*) n FROM (SELECT status FROM lost_reports WHERE reporter_user_id=? UNION ALL SELECT status FROM found_reports WHERE finder_user_id=?) s GROUP BY status", [$owner,$owner])
    : $fetch("SELECT status, COUNT(*) n FROM (SELECT status FROM lost_reports UNION ALL SELECT status FROM found_reports) s GROUP BY status");
$claimParams = $owner ? [$owner] : [];
$claimStatus = $fetch('SELECT status, COUNT(*) n FROM claims'.($owner?' WHERE claimant_user_id=?':'').' GROUP BY status', $claimParams);
$claimTrend = $owner
    ? $fetch("SELECT DATE_FORMAT(created_at,'%Y-%m-%d') label,COUNT(*) total FROM claims WHERE claimant_user_id=? AND created_at>=? AND created_at<? GROUP BY DATE_FORMAT(created_at,'%Y-%m-%d') ORDER BY label", [$owner,$start,$end])
    : $fetch("SELECT DATE_FORMAT(event_at,'%Y-%m-%d') label, SUM(submitted) submitted,SUM(approved) approved,SUM(rejected) rejected FROM (
        SELECT created_at event_at,1 submitted,0 approved,0 rejected FROM claims WHERE created_at>=? AND created_at<?
        UNION ALL SELECT h.created_at,0,1,0 FROM claim_history h WHERE h.event_type='OFFICE_A_APPROVED' AND h.created_at>=? AND h.created_at<?
        UNION ALL SELECT h.created_at,0,0,1 FROM claim_history h WHERE h.event_type='OFFICE_A_REJECTED' AND h.created_at>=? AND h.created_at<?
      ) x GROUP BY DATE_FORMAT(event_at,'%Y-%m-%d') ORDER BY label", [$start,$end,$start,$end,$start,$end]);
$notifications = $fetch('SELECT IF(read_at IS NULL,"Unread","Read") label,COUNT(*) total FROM notifications WHERE recipient_user_id=? AND recipient_role=? AND created_at>=? AND created_at<? GROUP BY IF(read_at IS NULL,"Unread","Read")', [(int)$user['user_id'],$role,$start,$end]);

$claimTrendLabels = $labels($claimTrend, 'label');
$claimTrendSeries = $owner
    ? ['values' => array_map('intval', array_column($claimTrend, 'total'))]
    : [
        'submitted' => array_map('intval', array_column($claimTrend, 'submitted')),
        'approved' => array_map('intval', array_column($claimTrend, 'approved')),
        'rejected' => array_map('intval', array_column($claimTrend, 'rejected')),
      ];

$data = [
    'reports' => ['labels'=>$labels($reportTypes,'kind'),'values'=>$values($reportTypes,'n')],
    'report_status' => ['labels'=>$labels($reportStatus,'status'),'values'=>$values($reportStatus,'n')],
    'report_activity' => ['labels'=>$labels($reportTrend,'label'),'values'=>$values($reportTrend,'total')],
    'claim_status' => ['labels'=>$labels($claimStatus,'status'),'values'=>$values($claimStatus,'n')],
    'claim_activity' => ['labels' => $claimTrendLabels] + $claimTrendSeries,
    'notifications' => ['labels'=>$labels($notifications,'label'),'values'=>$values($notifications,'total')],
];
if ($role !== 'student') {
    $inventory = $fetch("SELECT CASE WHEN cr.status='RELEASED' THEN 'Released' ELSE 'In custody' END label,COUNT(DISTINCT cr.item_id) total FROM custody_records cr JOIN (SELECT item_id,MAX(custody_id) latest FROM custody_records GROUP BY item_id) latest ON latest.latest=cr.custody_id GROUP BY label");
    $received = $fetch("SELECT DATE_FORMAT(received_at,'%Y-%m-%d') label,COUNT(*) total FROM custody_records WHERE received_at>=? AND received_at<? GROUP BY DATE_FORMAT(received_at,'%Y-%m-%d') ORDER BY label", [$start,$end]);
    $data['inventory'] = ['labels'=>$labels($inventory,'label'),'values'=>$values($inventory,'total')];
    $data['received_activity'] = ['labels'=>$labels($received,'label'),'values'=>$values($received,'total')];
    $data['category'] = ['labels'=>[],'values'=>[]];
    $categories = $fetch("SELECT c.name label,COUNT(DISTINCT cr.item_id) total FROM custody_records cr JOIN (SELECT item_id,MAX(custody_id) latest FROM custody_records GROUP BY item_id) l ON l.latest=cr.custody_id JOIN items i ON i.item_id=cr.item_id JOIN categories c ON c.category_id=i.category_id WHERE cr.status='IN_CUSTODY' GROUP BY c.category_id,c.name ORDER BY total DESC");
    $data['category']=['labels'=>$labels($categories,'label'),'values'=>$values($categories,'total')];
}
if (in_array($role, ['staff','security','admin'], true)) {
    $verifications=$fetch("SELECT result label,COUNT(*) total FROM identity_verifications WHERE verified_at>=? AND verified_at<? GROUP BY result",[$start,$end]);
    $handover=$fetch("SELECT DATE_FORMAT(released_at,'%Y-%m-%d') label,COUNT(*) total FROM release_transactions WHERE released_at>=? AND released_at<? GROUP BY DATE_FORMAT(released_at,'%Y-%m-%d') ORDER BY label",[$start,$end]);
    $data['verification']=['labels'=>$labels($verifications,'label'),'values'=>$values($verifications,'total')];
    $data['handover_activity']=['labels'=>$labels($handover,'label'),'values'=>$values($handover,'total')];
    $data['item_verification']=['labels'=>[],'values'=>[]];
    $itemChecks=$fetch("SELECT result label,COUNT(*) total FROM item_verifications WHERE verified_at>=? AND verified_at<? GROUP BY result",[$start,$end]);
    $data['item_verification']=['labels'=>$labels($itemChecks,'label'),'values'=>$values($itemChecks,'total')];
}
if (in_array($role, ['staff','admin'], true)) {
    $processing = $fetch("SELECT DATE_FORMAT(first_decision,'%Y-%m') label, ROUND(AVG(TIMESTAMPDIFF(SECOND,c.created_at,first_decision) / 3600.0),1) total FROM claims c JOIN (SELECT claim_id,MIN(created_at) first_decision FROM claim_history WHERE event_type IN ('OFFICE_A_APPROVED','OFFICE_A_REJECTED','OFFICE_A_MORE_INFO') GROUP BY claim_id) d ON d.claim_id=c.claim_id WHERE first_decision>=? AND first_decision<? AND first_decision>=c.created_at GROUP BY DATE_FORMAT(first_decision,'%Y-%m') ORDER BY label", [$start,$end]);
    $data['claim_processing_time']=['labels'=>$labels($processing,'label'),'values'=>array_map('floatval',array_column($processing,'total'))];
}
if ($role === 'admin') {
    $users=$fetch("SELECT r.role_name label,COUNT(*) total FROM users u JOIN roles r ON r.role_id=u.role_id GROUP BY r.role_name");
    $data['users']=['labels'=>$labels($users,'label'),'values'=>$values($users,'total')];
    $audit=$fetch("SELECT DATE_FORMAT(created_at,'%Y-%m-%d') label,COUNT(*) total FROM audit_logs WHERE created_at>=? AND created_at<? GROUP BY DATE_FORMAT(created_at,'%Y-%m-%d') ORDER BY label",[$start,$end]);
    $data['system_activity']=['labels'=>$labels($audit,'label'),'values'=>$values($audit,'total')];
}
json_response(['ok'=>true,'role'=>$role,'period'=>['from'=>$from->format('Y-m-d'),'to'=>$to->format('Y-m-d')],'charts'=>$data]);
