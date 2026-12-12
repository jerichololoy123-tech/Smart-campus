<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$U = current_user();
$PAGE_TITLE = 'My claims';

$stmt = $pdo->prepare(
  "SELECT c.claim_id, c.status, c.evidence_notes, c.decision_reason, c.identity_verified,
          c.ownership_assessment, c.ownership_review_note, c.created_at, c.reviewed_at,
          i.name AS item_name, i.reference_code, fr.found_report_id,
          (SELECT rt.released_at FROM release_transactions rt
            WHERE rt.claim_id=c.claim_id ORDER BY rt.released_at DESC LIMIT 1) AS released_at
     FROM claims c
     JOIN found_reports fr ON fr.found_report_id = c.found_report_id
     JOIN items i ON i.item_id = fr.item_id
    WHERE c.claimant_user_id = ? ORDER BY c.created_at DESC");
$stmt->execute([$U['user_id']]);
$claims = $stmt->fetchAll();
$historyByClaim = [];
if ($claims) {
    $claimIds = array_column($claims, 'claim_id');
    $in = implode(',', array_fill(0, count($claimIds), '?'));
    $historyStmt = $pdo->prepare(
        "SELECT h.claim_id, h.event_type, h.old_status, h.new_status, h.note, h.created_at
           FROM claim_history h
           JOIN claims c ON c.claim_id=h.claim_id
          WHERE c.claimant_user_id=? AND h.claim_id IN ($in)
          ORDER BY h.created_at DESC, h.history_id DESC"
    );
    $historyStmt->execute(array_merge([(int)$U['user_id']], $claimIds));
    foreach ($historyStmt->fetchAll() as $event) $historyByClaim[$event['claim_id']][] = $event;
}

require __DIR__ . '/../includes/header.php';
?>
<?php if (!$claims): ?>
  <div class="card empty"><h3>No claims yet</h3>
    <p class="muted">Find your item in the list of found items, then provide ownership evidence that only the owner would know.</p>
    <a class="btn btn-primary" href="<?= APP_URL ?>/student/browse.php">Browse found items</a></div>
<?php else: foreach ($claims as $c): ?>
  <article class="card" id="claim-<?= (int)$c['claim_id'] ?>">
    <div class="card-head">
      <div><h2 style="margin:0"><?= item_type_indicator('FOUND') ?> <?= e($c['item_name']) ?></h2>
        <span class="tiny muted"><?= e($c['reference_code']) ?> · claimed <?= human_date($c['created_at']) ?></span></div>
      <?= status_badge($c['status']) ?>
    </div>

    <?php if (in_array($c['status'], ['APPROVED','READY_FOR_RELEASE'], true)): ?>
      <div class="alert alert-ok">Office A approved the ownership evidence. Bring your campus ID to Office B for identity and physical-item checks.</div>
    <?php elseif ($c['status'] === 'MORE_INFO'): ?>
      <div class="alert alert-warn">Office A needs more ownership information: <?= e($c['decision_reason']) ?></div>
    <?php elseif ($c['status'] === 'REJECTED'): ?>
      <div class="alert alert-bad">Not approved: <?= e($c['decision_reason'] ?: 'No reason recorded.') ?></div>
    <?php elseif (in_array($c['status'], ['COMPLETED','RELEASED'], true)): ?>
      <div class="alert alert-ok">Returned to you on <?= human_date($c['released_at'] ?: $c['reviewed_at']) ?> after Office B completed the handover. Case closed.</div>
    <?php else: ?>
      <div class="alert alert-info">Office A is reviewing your private ownership evidence. Identity and item checks happen later at Office B.</div>
    <?php endif; ?>

    <div class="btn-row">
      <?php if (!in_array($c['status'], ['COMPLETED','RELEASED'], true)): ?>
        <a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(
            APP_URL . '/student/chat.php?channel=office_a&case_type=CLAIM&case_id=' . (int)$c['claim_id'],
            'student'
        )) ?>">Contact Office A</a>
      <?php endif; ?>
      <?php if (in_array($c['status'], ['APPROVED','READY_FOR_RELEASE','COMPLETED','RELEASED'], true)): ?>
        <a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(
            APP_URL . '/student/chat.php?channel=office_b&case_type=CLAIM&case_id=' . (int)$c['claim_id'],
            'student'
        )) ?>">Contact Office B</a>
      <?php endif; ?>
    </div>

    <?php if ($c['status'] === 'MORE_INFO'): ?>
      <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/claims/respond.php"
            data-reload="yes" enctype="multipart/form-data" novalidate>
        <input type="hidden" name="claim_id" value="<?= (int)$c['claim_id'] ?>">
        <div class="field">
          <label for="claim-response-<?= (int)$c['claim_id'] ?>">Your additional ownership information</label>
          <textarea id="claim-response-<?= (int)$c['claim_id'] ?>" name="evidence_notes" required
                    data-minlength="20" maxlength="2000"></textarea>
        </div>
        <div class="field">
          <label for="claim-evidence-<?= (int)$c['claim_id'] ?>">Supporting photo (optional)</label>
          <input type="file" id="claim-evidence-<?= (int)$c['claim_id'] ?>" name="evidence" accept="image/*">
        </div>
        <button class="btn btn-primary" type="submit">Send additional information</button>
      </form>
    <?php endif; ?>

    <p class="tiny muted mt" style="margin-bottom:0">What you told Office A</p>
    <p><?= nl2br(e($c['evidence_notes'])) ?></p>
    <p class="tiny muted">Office B identity verification: <?= $c['identity_verified'] ? 'Verified' : 'Not completed' ?></p>
    <details class="mt">
      <summary>Claim history</summary>
      <?php if (empty($historyByClaim[$c['claim_id']])): ?>
        <p class="tiny muted">No workflow events recorded yet.</p>
      <?php else: ?>
        <ol>
          <?php foreach ($historyByClaim[$c['claim_id']] as $event): ?>
            <li>
              <strong><?= e(ucwords(strtolower(str_replace('_', ' ', $event['event_type'])))) ?></strong>
              <span class="tiny muted">· <?= human_date($event['created_at']) ?></span>
              <?php if ($event['note']): ?><p><?= nl2br(e($event['note'])) ?></p><?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>
    </details>
  </article>
<?php endforeach; endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
