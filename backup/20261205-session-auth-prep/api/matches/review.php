<?php
/** POST /api/matches/review.php — staff confirm or reject a possible match. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();

$matchId  = (int)($in['match_id'] ?? 0);
$decision = strtoupper(trim((string)($in['decision'] ?? '')));
$reason = trim((string)($in['reason'] ?? ''));
if (!in_array($decision, ['START_REVIEW','REQUEST_INFORMATION','CONFIRMED','REJECTED'], true)) {
    json_response(['ok' => false, 'error' => 'Choose start review, request information, confirm, or reject.'], 422);
}
if ($decision === 'REJECTED' && (mb_strlen($reason) < 5 || mb_strlen($reason) > 255)) {
    json_response(['ok' => false, 'error' => 'Enter a 5 to 255 character reason for rejecting this match.'], 422);
}
if ($decision === 'REQUEST_INFORMATION' && (mb_strlen($reason) < 5 || mb_strlen($reason) > 500)) {
    json_response(['ok' => false, 'error' => 'Enter 5 to 500 characters describing the information needed.'], 422);
}

$pdo->beginTransaction();
try {
  $stmt = $pdo->prepare(
    "SELECT m.*, lr.reporter_user_id, li.name AS lost_name, li.reference_code AS lost_ref,
            fr.finder_user_id, fi.reference_code AS found_ref
       FROM matches m
       JOIN lost_reports lr ON lr.lost_report_id = m.lost_report_id
       JOIN items li ON li.item_id = lr.item_id
       JOIN found_reports fr ON fr.found_report_id = m.found_report_id
       JOIN items fi ON fi.item_id = fr.item_id
      WHERE m.match_id = ? FOR UPDATE"
  );
  $stmt->execute([$matchId]);
  $match = $stmt->fetch();
  if (!$match) { $pdo->rollBack(); json_response(['ok' => false, 'error' => 'That match no longer exists.'], 404); }
  if (!in_array($match['status'], ['POSSIBLE','UNDER_REVIEW'], true)) { $pdo->rollBack(); json_response(['ok' => false, 'error' => 'This match was already reviewed.'], 409); }

  if ($decision === 'START_REVIEW') {
      $startReview = $pdo->prepare(
          "UPDATE matches SET status='UNDER_REVIEW', review_started_at=COALESCE(review_started_at,NOW()), reviewed_by=?
          WHERE match_id=? AND status IN ('POSSIBLE','UNDER_REVIEW')"
      );
      $startReview->execute([$U['user_id'],$matchId]);
      audit('MATCH_REVIEW_STARTED','match',$matchId,$match['status'],'UNDER_REVIEW');
      $pdo->commit();
      json_response(['ok'=>true,'message'=>'Match review started.']);
  }

  if ($decision === 'REQUEST_INFORMATION') {
      $requestInformation = $pdo->prepare(
          "UPDATE matches SET status='UNDER_REVIEW', reviewed_by=?,
                  review_started_at=COALESCE(review_started_at,NOW()),
                  review_notes=?, reviewed_at=NULL, rejection_reason=NULL
            WHERE match_id=? AND status IN ('POSSIBLE','UNDER_REVIEW')"
      );
      $requestInformation->execute([$U['user_id'],$reason,$matchId]);
      audit('MATCH_INFORMATION_REQUESTED','match',$matchId,$match['status'],$reason);
      notify((int)$match['reporter_user_id'],'MATCH_INFORMATION_REQUESTED','More information is needed about a possible match',
          'Office A needs additional details for your lost report '.$match['lost_ref'].' and found report '.$match['found_ref'].': '.$reason,
          APP_URL.'/student/my-reports.php');
      $pdo->commit();
      json_response(['ok'=>true,'message'=>'Information request sent to the Lost Report owner.']);
  }

  $decisionUpdate = $pdo->prepare(
      "UPDATE matches SET status=?, reviewed_by=?, reviewed_at=NOW(),
              review_notes=?, rejection_reason=?
        WHERE match_id=? AND status IN ('POSSIBLE','UNDER_REVIEW')"
  );
  $decisionUpdate->execute([
      $decision,$U['user_id'],$reason ?: null,
      $decision === 'REJECTED' ? ($reason ?: null) : null,
      $matchId
  ]);
  if ($decisionUpdate->rowCount() !== 1) {
      $pdo->rollBack();
      json_response(['ok' => false, 'error' => 'This match was changed by another staff member. Refresh the list and try again.'], 409);
  }
  if ($decision === 'CONFIRMED') {
      $pdo->prepare(
          "UPDATE lost_reports SET status='MATCHED'
            WHERE lost_report_id=? AND status IN ('OPEN','MATCHED')"
      )->execute([$match['lost_report_id']]);
      $pdo->prepare(
          "UPDATE lost_reports SET recovery_status='ITEM_LOCATED',
                    matching_status='MATCH_CONFIRMED'
            WHERE lost_report_id=?"
      )->execute([$match['lost_report_id']]);
      $pdo->prepare(
          "UPDATE found_reports SET status='MATCHED'
            WHERE found_report_id=? AND status='OPEN'"
      )->execute([$match['found_report_id']]);
      notify((int)$match['reporter_user_id'], 'MATCH_CONFIRMED', 'Your lost item may have been found',
          'Staff confirmed a strong match for "' . $match['lost_name'] . '" (' . $match['found_ref'] .
          '). Submit a claim and describe what only the owner would know.',
          APP_URL . '/student/my-reports.php');
  } else {
      notify((int)$match['reporter_user_id'], 'MATCH_REJECTED', 'Possible match not confirmed',
          'Staff reviewed the possible match and determined it is not the same item. '
              . ($reason !== '' ? $reason : 'No additional reason was provided.'),
          APP_URL . '/student/my-reports.php');
      $otherLostMatches = $pdo->prepare(
          "SELECT 1 FROM matches
            WHERE lost_report_id=? AND status IN ('POSSIBLE','UNDER_REVIEW','CONFIRMED') LIMIT 1"
      );
      $otherLostMatches->execute([(int)$match['lost_report_id']]);
      if (!$otherLostMatches->fetchColumn()) {
          $pdo->prepare(
              "UPDATE lost_reports SET status='OPEN', matching_status='SEARCHING',
                      recovery_status='NOT_RECOVERED'
                WHERE lost_report_id=?"
          )->execute([(int)$match['lost_report_id']]);
          $pdo->prepare(
              "UPDATE items i JOIN lost_reports lr ON lr.item_id=i.item_id
                  SET i.status='REPORTED'
                WHERE lr.lost_report_id=? AND i.status='POSSIBLE_MATCH'"
          )->execute([(int)$match['lost_report_id']]);
      }
      $otherFoundMatches = $pdo->prepare(
          "SELECT 1 FROM matches
            WHERE found_report_id=? AND status IN ('POSSIBLE','UNDER_REVIEW','CONFIRMED') LIMIT 1"
      );
      $otherFoundMatches->execute([(int)$match['found_report_id']]);
      if (!$otherFoundMatches->fetchColumn()) {
          $pdo->prepare(
              "UPDATE found_reports SET status='OPEN'
                WHERE found_report_id=?"
          )->execute([(int)$match['found_report_id']]);
      }
  }
  audit('MATCH_REVIEWED', 'match', $matchId, $match['status'],
      $decision === 'REJECTED'
          ? ['decision' => $decision, 'reason' => $reason]
          : $decision);
  $pdo->commit();
} catch (Throwable $ex) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  error_log('matches/review: ' . $ex->getMessage());
  json_response(['ok' => false, 'error' => 'The match decision could not be saved. Try again.'], 500);
}

json_response(['ok' => true, 'message' => $decision === 'CONFIRMED'
    ? 'Match confirmed and the student was notified.' : 'Match rejected.']);
