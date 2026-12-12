<?php
/** GET /api/matches/list.php — matches for the caller (students see only their own). */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$U = current_user();
if (!in_array($U['role_name'], ['student','staff','admin'], true)) {
    json_response(['ok'=>false,'error'=>'You cannot access match records from this portal.'],403);
}
$isStaff = in_array($U['role_name'], ['staff','admin'], true);

$sql = "SELECT m.match_id, m.score, m.status, m.created_at,
               li.name AS lost_name, li.reference_code AS lost_ref, lr.lost_at, lr.reporter_user_id,
               fi.name AS found_name, fi.reference_code AS found_ref, fr.found_at,
               ll.name AS lost_location, fl.name AS found_location,
               (SELECT lp.file_reference FROM item_photos lp
                 WHERE lp.item_id=li.item_id
                 ORDER BY lp.photo_id DESC LIMIT 1) AS lost_photo,
               (SELECT fp.file_reference FROM item_photos fp
                 WHERE fp.item_id=fi.item_id
                 ORDER BY fp.photo_id DESC LIMIT 1) AS found_photo
          FROM matches m
          JOIN lost_reports lr ON lr.lost_report_id = m.lost_report_id
          JOIN items li ON li.item_id = lr.item_id
          JOIN locations ll ON ll.location_id = lr.location_id
          JOIN found_reports fr ON fr.found_report_id = m.found_report_id
          JOIN items fi ON fi.item_id = fr.item_id
          JOIN locations fl ON fl.location_id = fr.location_id";
$params = [];
if (!$isStaff) { $sql .= " WHERE lr.reporter_user_id = ?"; $params[] = $U['user_id']; }
if (isset($_GET['status']) && in_array($_GET['status'], ['POSSIBLE','UNDER_REVIEW','CONFIRMED','REJECTED'], true)) {
    $sql .= ($params ? " AND" : " WHERE") . " m.status = ?";
    $params[] = $_GET['status'];
}
$sql .= " ORDER BY m.score DESC, m.created_at DESC LIMIT 100";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$matches = $stmt->fetchAll();
foreach ($matches as &$match) {
    $match['lost_photo_url'] = item_photo_url($match['lost_photo']);
    $match['found_photo_url'] = item_photo_url($match['found_photo']);
}
unset($match);
json_response(['ok' => true, 'matches' => $matches]);
