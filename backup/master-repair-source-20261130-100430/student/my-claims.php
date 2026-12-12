<?php
require_once __DIR__.'/../includes/bootstrap.php';require_once __DIR__.'/../middleware/auth.php';$U=current_user();
$ALLOWED_ROLES=['student'];require_once __DIR__.'/../middleware/role.php';
$requestedView = (string)($_GET['view'] ?? 'claims');
$view = in_array($requestedView, ['claims', 'tracking'], true) ? $requestedView : 'claims';
if ($view === 'claims') {
  $PAGE_TITLE='My Claims';
  $q=$pdo->prepare("SELECT c.claim_id,c.status,c.evidence_notes,c.decision_reason,c.collection_priority,c.admin_approval_status,c.admin_decision_reason,c.review_started_at,c.reviewed_at,c.created_at,
    i.name AS item_name,i.reference_code,cat.name AS category,
    (SELECT p.file_reference FROM item_photos p WHERE p.item_id=i.item_id AND p.visibility='PUBLIC' ORDER BY p.photo_id DESC LIMIT 1) AS photo,
    (SELECT COUNT(*) FROM claim_evidence ce WHERE ce.claim_id=c.claim_id) AS evidence_count
    FROM claims c
    JOIN found_reports fr ON fr.found_report_id=c.found_report_id
    JOIN items i ON i.item_id=fr.item_id
    JOIN categories cat ON cat.category_id=i.category_id
    WHERE c.claimant_user_id=? ORDER BY c.created_at DESC");
  $q->execute([(int)$U['user_id']]);
  $claims=$q->fetchAll();
  require __DIR__.'/../includes/header.php';
?>
<section class="card" id="my-claims">
  <div class="card-head"><div><h1>My Claims</h1><p class="muted">Review the ownership claims you submitted and their current status.</p></div><a class="btn btn-outline" href="<?= APP_URL ?>/student/browse.php">Find an item</a></div>
  <?php if (!$claims): ?>
    <div class="empty"><h2>No ownership claims yet</h2><p class="muted">Browse found items and submit a claim when you believe an item belongs to you.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>Claim</th><th>Item</th><th>Category</th><th>Submitted</th><th>Evidence</th><th>Status</th><th>Next step</th></tr></thead>
      <tbody>
      <?php foreach ($claims as $c): ?>
        <tr>
          <td><strong><?= e(claim_reference((int)$c['claim_id'])) ?></strong></td>
          <td><?= e($c['item_name']) ?><br><span class="tiny muted"><?= e($c['reference_code']) ?></span></td>
          <td><?= e($c['category']) ?></td>
          <td><?= e(human_date($c['created_at'])) ?></td>
          <td><?= (int)$c['evidence_count'] ?> file<?= (int)$c['evidence_count'] === 1 ? '' : 's' ?></td>
          <td><?= status_badge($c['status']) ?></td>
          <td><a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(APP_URL.'/student/my-claims.php?view=tracking', 'student')) ?>#claim-<?= (int)$c['claim_id'] ?>">View progress</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>
<?php require __DIR__.'/../includes/footer.php'; exit; }
$PAGE_TITLE='Return tracking';
// Private records are always scoped to the signed-in student's account.
$q=$pdo->prepare("SELECT c.claim_id,c.status,c.status AS claim_status,c.evidence_notes,c.decision_reason,c.collection_priority,c.collection_preference,c.admin_approval_status,c.admin_decision_reason,c.admin_approved_at,c.created_at,c.created_at AS claim_created_at,c.review_started_at,c.reviewed_at,c.match_id,
 i.name AS item_name,i.description,i.reference_code,cat.name AS category,
 fr.found_report_id,fr.created_at AS found_reported_at,m.status AS match_status,m.created_at AS match_suggested_at,m.reviewed_at AS match_confirmed_at,
 lr.lost_report_id,lost_item.reference_code AS lost_reference,
 (SELECT p.file_reference FROM item_photos p WHERE p.item_id=i.item_id AND p.visibility='PUBLIC' ORDER BY p.photo_id DESC LIMIT 1) AS photo,
 ht.task_id,ht.status AS handover_status,ht.created_at AS handover_created_at,ht.received_at,ht.updated_at AS handover_updated_at,
 cr.request_code,cr.status AS collection_status,cr.location AS collection_location,cr.arrived_at,cr.requested_at,
 arrival_role.role_name AS arrival_role,
 (SELECT iv.result FROM identity_verifications iv JOIN users vu ON vu.user_id=iv.verifier_user_id JOIN roles vr ON vr.role_id=vu.role_id WHERE iv.claim_id=c.claim_id AND vr.role_name='staff' ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS identity_result,
 (SELECT iv.verified_at FROM identity_verifications iv JOIN users vu ON vu.user_id=iv.verifier_user_id JOIN roles vr ON vr.role_id=vu.role_id WHERE iv.claim_id=c.claim_id AND vr.role_name='staff' ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS identity_at,
 (SELECT iv.result FROM item_verifications iv JOIN users vu ON vu.user_id=iv.verifier_user_id JOIN roles vr ON vr.role_id=vu.role_id WHERE iv.claim_id=c.claim_id AND vr.role_name='staff' ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS item_result,
 (SELECT iv.verified_at FROM item_verifications iv JOIN users vu ON vu.user_id=iv.verifier_user_id JOIN roles vr ON vr.role_id=vu.role_id WHERE iv.claim_id=c.claim_id AND vr.role_name='staff' ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS item_at,
 rt.release_id,rt.released_at,releasing.username AS releasing_officer,(SELECT MAX(ch.created_at) FROM claim_history ch WHERE ch.claim_id=c.claim_id) AS latest_update
 FROM claims c JOIN found_reports fr ON fr.found_report_id=c.found_report_id JOIN items i ON i.item_id=fr.item_id JOIN categories cat ON cat.category_id=i.category_id
 LEFT JOIN matches m ON m.match_id=c.match_id
 LEFT JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
 LEFT JOIN items lost_item ON lost_item.item_id=lr.item_id
 LEFT JOIN handover_tasks ht ON ht.claim_id=c.claim_id LEFT JOIN collection_requests cr ON cr.request_id=(SELECT MAX(cx.request_id) FROM collection_requests cx WHERE cx.task_id=ht.task_id)
 LEFT JOIN users arrival_user ON arrival_user.user_id=cr.arrived_by LEFT JOIN roles arrival_role ON arrival_role.role_id=arrival_user.role_id
 LEFT JOIN release_transactions rt ON rt.claim_id=c.claim_id LEFT JOIN users releasing ON releasing.user_id=rt.staff_user_id
 WHERE c.claimant_user_id=? ORDER BY c.created_at DESC");$q->execute([(int)$U['user_id']]);$claims=$q->fetchAll();$events=[];
if($claims){$q=$pdo->prepare('SELECT h.claim_id,h.event_type,h.note,h.created_at FROM claim_history h JOIN claims c ON c.claim_id=h.claim_id WHERE c.claimant_user_id=? ORDER BY h.created_at,h.history_id');$q->execute([(int)$U['user_id']]);foreach($q->fetchAll() as $ev)$events[$ev['claim_id']][]=$ev;}
$eventLabel=static fn(string $e):string=>ucwords(strtolower(str_replace('_',' ',$e)));
$active=[];$completed=[];foreach($claims as $c){if($c['release_id']||in_array($c['status'],['COMPLETED','RELEASED'],true))$completed[]=$c;else $active[]=$c;}
$claimCounts=[
 'total'=>count($claims),
 'pending'=>count(array_filter($claims,fn($c)=>$c['status']==='PENDING')),
 'review'=>count(array_filter($claims,fn($c)=>$c['status']==='UNDER_REVIEW')),
 'waiting'=>count(array_filter($claims,fn($c)=>$c['status']==='MORE_INFO')),
 'approved'=>count(array_filter($claims,fn($c)=>in_array($c['status'],['APPROVED','READY_FOR_RELEASE'],true))),
 'rejected'=>count(array_filter($claims,fn($c)=>$c['status']==='REJECTED')),
 'completed'=>count($completed),
];
require __DIR__.'/../includes/header.php';
?>
<div class="grid grid-4 mb">
  <div class="stat accent"><div class="n"><?= (int)$claimCounts['pending'] ?></div><div class="l">Pending claims</div></div>
  <div class="stat warn"><div class="n"><?= (int)$claimCounts['review'] ?></div><div class="l">In review</div></div>
  <div class="stat warn"><div class="n"><?= (int)$claimCounts['waiting'] ?></div><div class="l">Waiting on you</div></div>
  <div class="stat ok"><div class="n"><?= (int)$claimCounts['approved'] ?></div><div class="l">Approved</div></div>
</div>
<section class="card" id="return-tracking"><div class="card-head"><div><h1>My Return Tracking</h1><p class="muted">Follow Staff ownership review, preparation, walk-in checks, and physical return.</p></div><a class="btn btn-outline" href="<?= APP_URL ?>/student/browse.php">Browse found items</a></div>
<?php if(!$active): ?><div class="empty"><h2>No active claims</h2><p>When you submit an ownership claim, its progress will appear here.</p></div><?php else: foreach($active as $c):
 $approved=in_array($c['claim_status'],['APPROVED','READY_FOR_RELEASE','COMPLETED','RELEASED'],true);$arrived=!empty($c['arrived_at']);$returned=!empty($c['release_id']);
 $c['status']=$c['claim_status'];
 if($c['status']==='REJECTED')$next='Staff did not approve this claim. Review its reason below or contact Staff.';
 elseif($c['status']==='WITHDRAWN')$next='This claim was withdrawn and will not proceed.';
 elseif($c['status']==='MORE_INFO')$next='Send the requested ownership information below so Staff can continue its review.';
 elseif($c['admin_approval_status']==='RETURNED_FOR_CLARIFICATION')$next='Your claim needs clarification from Staff. Staff A will continue preparing the item after completing the review.';
 elseif($c['admin_approval_status']==='ON_HOLD'||$c['handover_status']==='ON_HOLD')$next='This process is on hold. Wait for instructions from the office before visiting.';
 elseif($c['admin_approval_status']==='AWAITING_APPROVAL')$next='This historical claim has a legacy approval flag awaiting manual reconciliation. Staff is preparing the current collection process.';
 elseif($c['handover_status']==='AWAITING_COLLECTION')$next='Staff is preparing your item; wait for the Ready for Collection notice.';
 elseif($c['handover_status']==='READY_FOR_COLLECTION'||$c['collection_status']==='READY_FOR_ARRIVAL')$next='Your item is ready for collection. Please visit the Lost & Found Office and present your active campus ID. No appointment is required.';
 elseif($arrived)$next='Your arrival was recorded. Staff A at the Lost & Found Office will verify your identity and the physical item before release.';
 elseif($approved)$next='Your claim has been approved. Staff A will prepare the item and notify you when it is ready for walk-in collection.';
 else $next='Wait for Staff to review your ownership claim. Express requests receive priority processing but do not guarantee approval.';
 $last=$c['latest_update']?:$c['created_at'];
?>
<article class="card return-card" id="claim-<?= (int)$c['claim_id'] ?>"><div class="card-head"><div class="return-item-heading"><?php if($c['photo']): ?><img class="report-photo-thumb" src="<?= e(item_photo_url($c['photo'])) ?>" alt="Photo of <?= e($c['item_name']) ?>" loading="lazy"><?php endif; ?><div><h2><?= e($c['item_name']) ?></h2><span class="tiny muted"><?= e($c['category']) ?> · <?= e($c['reference_code']) ?> · <?= e(claim_reference((int)$c['claim_id'])) ?></span></div></div><?= status_badge($c['status']) ?></div><p class="tiny muted">Lost Report #<?= (int)$c['lost_report_id'] ?><?= $c['lost_reference']?' ('.e($c['lost_reference']).')':'' ?> · Found Report #<?= (int)$c['found_report_id'] ?></p>
<?php if($c['description']): ?><p><?= nl2br(e($c['description'])) ?></p><?php endif; ?><?php if($c['status']==='REJECTED'): ?><div class="alert alert-bad"><strong>Claim not approved.</strong> <?= e($c['decision_reason']?:'No reason was recorded.') ?></div><?php elseif($c['status']==='MORE_INFO'): ?><div class="alert alert-warn"><strong>Staff needs more information.</strong> <?= e($c['decision_reason']?:'Review the request below.') ?></div><?php endif; ?>
<div class="alert alert-info"><strong>Next step:</strong> <?= e($next) ?></div><h3>Progress</h3><?php render_return_process_timeline($c); ?>
<details><summary>Claim details and updates</summary><p><strong>Ownership explanation:</strong><br><?= nl2br(e($c['evidence_notes']?:'No written details recorded.')) ?></p><?php if($c['decision_reason']): ?><p><strong>Staff note:</strong> <?= e($c['decision_reason']) ?></p><?php endif; ?><h4>History</h4><?php if(empty($events[$c['claim_id']])): ?><p class="muted">No detailed updates are recorded.</p><?php else: ?><ol class="return-event-history"><?php foreach($events[$c['claim_id']] as $ev): ?><li><strong><?= e($eventLabel($ev['event_type'])) ?></strong> · <?= e($ev['note']?:'') ?> <span class="tiny muted">· <?= human_date($ev['created_at']) ?></span></li><?php endforeach; ?></ol><?php endif; ?></details>
<div class="btn-row mt"><?php if(in_array($c['status'],['PENDING','UNDER_REVIEW','MORE_INFO'],true)): ?><button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/claims/withdraw.php" data-payload='<?= e(json_encode(['claim_id'=>(int)$c['claim_id']])) ?>' data-confirm="Withdraw this ownership claim? Its history will be kept, but you cannot resume it.">Withdraw claim</button><?php endif; ?><?php if($c['status']==='MORE_INFO'): ?><form class="js-form return-response" data-endpoint="<?= APP_URL ?>/api/claims/respond.php" data-reload="yes" enctype="multipart/form-data" novalidate><input type="hidden" name="claim_id" value="<?= (int)$c['claim_id'] ?>"><div class="field"><label for="claim-response-<?= (int)$c['claim_id'] ?>">Additional ownership information</label><textarea id="claim-response-<?= (int)$c['claim_id'] ?>" name="evidence_notes" required data-minlength="20" maxlength="2000"></textarea></div><div class="field"><label for="claim-evidence-<?= (int)$c['claim_id'] ?>">Supporting file (optional)</label><input type="file" id="claim-evidence-<?= (int)$c['claim_id'] ?>" name="evidence" accept="image/jpeg,image/png,image/webp,image/gif,application/pdf"></div><button class="btn btn-primary" type="submit">Send to Staff</button></form><?php endif; ?><a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(APP_URL.'/student/chat.php?channel=staff&case_type=CLAIM&case_id='.(int)$c['claim_id'],'student')) ?>">Contact Staff</a><?php if($c['task_id']): ?><a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(APP_URL.'/student/chat.php?channel=security&case_type=CLAIM&case_id='.(int)$c['claim_id'],'student')) ?>">Contact Campus Security</a><?php endif; ?></div></article>
<?php endforeach; endif; ?></section>
<section class="card" id="completed-returns"><h2>Completed returns</h2><?php if(!$completed): ?><p class="muted">Items appear here after Staff A records the physical handover.</p><?php else: foreach($completed as $c): ?><article class="card return-card"><div class="card-head"><div><h3><?= e($c['item_name']) ?></h3><span class="tiny muted"><?= e($c['reference_code']) ?> · <?= e(claim_reference((int)$c['claim_id'])) ?></span></div><?= status_badge('COMPLETED') ?></div><?php if($c['release_id']): ?><p><strong>Return receipt:</strong> REL-<?= str_pad((string)$c['release_id'],6,'0',STR_PAD_LEFT) ?> · <?= human_date($c['released_at']) ?><?= $c['releasing_officer']?' · recorded by '.e($c['releasing_officer']):'' ?></p><?php else: ?><p class="muted">Legacy closed claim; no physical return receipt is linked.</p><?php endif; ?><details><summary>Connected return progress</summary><?php render_return_process_timeline($c); ?></details><details><summary>History</summary><?php foreach($events[$c['claim_id']]??[] as $ev): ?><p><?= e($eventLabel($ev['event_type'])) ?> · <?= human_date($ev['created_at']) ?></p><?php endforeach; ?></details></article><?php endforeach; endif; ?></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
<div class="return-facts"><p><strong>Submitted:</strong> <?= human_date($c['created_at']) ?></p><p><strong>Collection request:</strong> <?= $c['collection_priority']==='EXPRESS'?'Express walk-in requested':'Regular walk-in' ?></p><p><strong>Staff decision:</strong> <?= $approved?'Ownership approved':($c['status']==='REJECTED'?'Rejected':($c['status']==='MORE_INFO'?'More information requested':'Awaiting review')) ?><?= $c['reviewed_at']?' '.human_date($c['reviewed_at']):'' ?></p><p><strong>Process:</strong> Staff and Security</p><p><strong>Handover:</strong> <?= $c['task_id']?'HO-'.str_pad((string)$c['task_id'],6,'0',STR_PAD_LEFT).' '.e($c['handover_status']):'Not created' ?></p><p><strong>Latest update:</strong> <?= human_date($last) ?></p></div>
