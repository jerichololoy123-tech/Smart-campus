<?php
/** POST /api/claims/create.php — a student claims a published found item. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();

if ($U['role_name'] !== 'student' || empty($U['student_id'])) {
    json_response(['ok' => false, 'error' => 'Only student accounts can submit claims.'], 403);
}

$foundReportId = (int)($in['found_report_id'] ?? 0);
$matchId = (int)($in['match_id'] ?? 0) ?: null;
$notes = trim((string)($in['evidence_notes'] ?? ''));
$collectionPreference = strtoupper(trim((string)($in['collection_preference'] ?? 'WALK_IN')));
$collectionPriority = strtoupper(trim((string)($in['collection_priority'] ?? 'REGULAR'))) === 'EXPRESS' ? 'EXPRESS' : 'REGULAR';
if ($foundReportId < 1 || mb_strlen($notes) < 20 || mb_strlen($notes) > 2000) {
    json_response(['ok' => false,
        'error' => 'Choose an item open for ownership claims and describe it in 20 to 2,000 characters.'], 422);
}
if ($collectionPreference!=='WALK_IN') json_response(['ok'=>false,'error'=>'Collection now uses direct walk-in collection. Appointment choices are no longer available.'],422);
if (($in['claim_declaration'] ?? '') !== '1') json_response(['ok'=>false,'error'=>'Confirm that you are claiming this item as your property.'],422);

if ($matchId) {
    $stmt = $pdo->prepare(
        "SELECT m.match_id,m.found_report_id,m.status,lr.reporter_user_id
           FROM matches m JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
          WHERE m.match_id=?"
    );
    $stmt->execute([$matchId]);
    $match = $stmt->fetch();
    if (!$match) json_response(['ok' => false, 'error' => 'That match no longer exists.'], 404);
    if ((int)$match['reporter_user_id'] !== (int)$U['user_id']) {
        audit('ACCESS_DENIED', 'match', $matchId, null, 'claim on another student match');
        json_response(['ok' => false, 'error' => 'That match belongs to another student.'], 403);
    }
    if ((int)$match['found_report_id'] !== $foundReportId) {
        json_response(['ok' => false, 'error' => 'That match does not point to this item.'], 422);
    }
    if ($match['status'] !== 'CONFIRMED') {
        json_response(['ok' => false, 'error' => 'A Staff-confirmed match is required before submitting a claim.'], 409);
    }
} else {
    $stmt=$pdo->prepare(
        "SELECT m.match_id
           FROM matches m JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
          WHERE m.found_report_id=? AND m.status='CONFIRMED'
            AND lr.reporter_user_id=? LIMIT 1"
    );
    $stmt->execute([$foundReportId,(int)$U['user_id']]);
    $matchId=(int)$stmt->fetchColumn();
    if(!$matchId){
        json_response(['ok'=>false,'error'=>'No confirmed match is linked to your Lost Report.'],409);
    }
}

$evidence = null;
try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT fr.found_report_id, fr.status AS found_status, fr.finder_user_id,
                fr.publicly_available_at, i.item_id, i.kind, i.name, i.reference_code,
                i.status AS item_status
           FROM found_reports fr JOIN items i ON i.item_id=fr.item_id
          WHERE fr.found_report_id=? FOR UPDATE"
    );
    $stmt->execute([$foundReportId]);
    $found = $stmt->fetch();
    if (!$found) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'That found-item report no longer exists.'], 404);
    }
    if ($found['kind'] !== 'FOUND' || !in_array($found['found_status'], ['OPEN', 'MATCHED'], true)) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This found-item report is closed and cannot accept a claim.'], 409);
    }
    $eligibility=claim_eligibility($foundReportId,(int)$U['user_id'],$matchId);
    if(!$eligibility['ok']){
        $pdo->rollBack();
        json_response(['ok'=>false,'error'=>$eligibility['reason']],409);
    }
    if ((int)$found['finder_user_id'] === (int)$U['user_id']) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'You cannot claim an item you reported finding.'], 403);
    }

    $stmt = $pdo->prepare(
        "SELECT 1 FROM claims
          WHERE found_report_id=? AND status IN ('APPROVED','READY_FOR_RELEASE')
          LIMIT 1 FOR UPDATE"
    );
    $stmt->execute([$foundReportId]);
    if ($stmt->fetchColumn()) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This item is reserved for an approved claimant and cannot accept new claims.'], 409);
    }
    $stmt = $pdo->prepare("SELECT 1 FROM release_transactions WHERE item_id=? LIMIT 1");
    $stmt->execute([$found['item_id']]);
    if ($stmt->fetchColumn()) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'This item has already been released and cannot accept a claim.'], 409);
    }

    $stmt = $pdo->prepare(
        "SELECT 1 FROM claims
          WHERE found_report_id=? AND claimant_user_id=?
            AND status IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE')"
    );
    $stmt->execute([$foundReportId, $U['user_id']]);
    if ($stmt->fetchColumn()) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'You already have an open claim on this item.'], 409);
    }

    try {
        $evidence = store_upload('evidence', 'evidence', 'PRIVATE');
    } catch (RuntimeException $ex) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => $ex->getMessage()], 422);
    }

    $pdo->prepare(
        "INSERT INTO claims (match_id, found_report_id, claimant_user_id, evidence_notes,collection_priority,collection_preference)
         VALUES (?,?,?,?,?,?)"
    )->execute([$matchId, $foundReportId, $U['user_id'], $notes,$collectionPriority,$collectionPreference]);
    $claimId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO claim_evidence (claim_id, type, notes) VALUES (?, 'NOTE', ?)")
        ->execute([$claimId, $notes]);
    if ($evidence) {
        $pdo->prepare(
            "INSERT INTO claim_evidence (claim_id, type, file_reference, notes)
             VALUES (?, 'PHOTO', ?, 'Uploaded with the claim')"
        )->execute([$claimId, $evidence]);
    }
    $pdo->prepare("UPDATE items SET status='CLAIM_PENDING' WHERE item_id=?")
        ->execute([$found['item_id']]);
    record_claim_history($claimId, 'STUDENT_CLAIM_SUBMITTED', null, 'PENDING', 'Priority: '.$collectionPriority.'; collection preference: '.$collectionPreference);
    audit('CLAIM_CREATED', 'claim', $claimId, null, $found['reference_code']);
    $claimEvent=$collectionPriority==='EXPRESS'?'NEW_EXPRESS_CLAIM':'NEW_CLAIM';
    $claimTitle=$collectionPriority==='EXPRESS'?'Express claim needs Staff review':'New claim for Staff review';
    notify_role('admin', $claimEvent, $claimTitle,
        display_name($U) . ' (' . $U['student_number'] . ') claims ' . $found['reference_code'] .
        ' — ' . $found['name'] . '.', APP_URL . '/admin/claims-monitor.php?status=OPEN');
    notify_role('staff', $claimEvent, $claimTitle,
        display_name($U) . ' (' . $U['student_number'] . ') claims ' . $found['reference_code'] .
        ' — ' . $found['name'] . '.', APP_URL . '/office-a/claims.php?status=PENDING');
    notify((int)$U['user_id'], 'CLAIM_SUBMITTED', 'Ownership claim submitted',
        'Your claim for ' . $found['name'] . ' (' . $found['reference_code'] . ') was submitted to Staff for review.',
        APP_URL . '/student/my-claims.php#claim-' . $claimId);
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    discard_uncommitted_upload($evidence);
    error_log('claims/create: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => 'The claim could not be submitted. Try again.'], 500);
}

json_response([
    'ok' => true,
    'message' => 'Claim submitted for Staff ownership review.',
    'claim_id' => $claimId,
    'redirect' => APP_URL . '/student/my-claims.php',
]);
