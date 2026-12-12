<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$U = current_user();
$PAGE_TITLE = 'Item details';

$foundId = (int)($_GET['found'] ?? 0);
$matchId = (int)($_GET['match'] ?? 0);
$viewerId = (int)$U['user_id'];

$stmt = $pdo->prepare(
  "SELECT fr.found_report_id, fr.found_at, fr.created_at AS reported_at,
          fr.status AS report_status, fr.review_status, fr.received_by, fr.finder_user_id, fr.anonymous_reporter,
          fr.publicly_available_at,
          finder_student.student_id AS finder_student_id,
          finder_student.first_name AS finder_first_name,
          finder_student.last_name AS finder_last_name,
          finder_student.student_number AS finder_student_number,
          finder_student.program AS finder_program,
          finder_student.year_level AS finder_year_level,
          finder_student.profile_picture AS finder_profile_picture,
          finder_student.status AS finder_student_status,
          finder.status AS finder_account_status, finder.email_verified_at AS finder_email_verified,
          i.item_id, i.reference_code, i.name, i.description, i.brand, i.model, i.color, i.item_condition, i.status,
          c.name AS category, l.name AS location, l.building,
          finder_role.role_name AS finder_role,
          (SELECT cu.received_at FROM custody_records cu
            JOIN users receiver ON receiver.user_id=cu.received_by
            JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
            WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
              AND receiver_role.role_name='staff'
            ORDER BY cu.custody_id DESC LIMIT 1) AS received_at,
          (SELECT receiver_role.role_name FROM custody_records cu
            JOIN users receiver ON receiver.user_id=cu.received_by
            JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
            WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
              AND receiver_role.role_name='staff'
            ORDER BY cu.custody_id DESC LIMIT 1) AS receiving_role,
          (SELECT COUNT(*) FROM custody_records active_cu
            WHERE active_cu.item_id=i.item_id AND active_cu.status='IN_CUSTODY') AS active_custody_count,
          (SELECT st.transfer_id FROM security_transfers st
            WHERE st.item_id=i.item_id AND st.status='PENDING'
            ORDER BY st.transfer_id DESC LIMIT 1) AS pending_security_transfer_id,
          CASE WHEN fr.review_status='VERIFIED'
                    AND i.status IN ('REPORTED','UNDER_REVIEW','POSSIBLE_MATCH','CLAIM_PENDING')
                    AND EXISTS (SELECT 1 FROM custody_records cu
                                 JOIN users receiver ON receiver.user_id=cu.received_by
                                 JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
                                WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
                                  AND receiver_role.role_name='staff')
                    AND (SELECT COUNT(*) FROM custody_records active_cu
                          WHERE active_cu.item_id=i.item_id AND active_cu.status='IN_CUSTODY')=1
                    AND NOT EXISTS (SELECT 1 FROM claims approved
                                     WHERE approved.found_report_id=fr.found_report_id
                                       AND approved.status IN ('APPROVED','READY_FOR_RELEASE'))
                    AND NOT EXISTS (SELECT 1 FROM release_transactions rt
                                     WHERE rt.item_id=i.item_id)
               THEN 1 ELSE 0 END AS open_for_claims,
          (SELECT active_claim.status FROM claims active_claim
            WHERE active_claim.found_report_id=fr.found_report_id
              AND active_claim.status IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE')
            ORDER BY active_claim.claim_id DESC LIMIT 1) AS active_claim_status,
          (SELECT p.file_reference FROM item_photos p
            WHERE p.item_id=i.item_id AND p.visibility='PUBLIC'
              AND i.status<>'READY_FOR_RELEASE'
              AND (
                    fr.finder_user_id={$viewerId}
                    OR (
                        fr.publicly_available_at IS NOT NULL
                        AND fr.review_status='VERIFIED'
                        AND EXISTS (SELECT 1 FROM custody_records cu
                                     JOIN users receiver ON receiver.user_id=cu.received_by
                                     JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
                                    WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
                                      AND receiver_role.role_name='staff')
                    )
                    OR EXISTS (SELECT 1 FROM matches m
                                JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
                               WHERE m.found_report_id=fr.found_report_id
                                 AND m.status='CONFIRMED'
                                 AND lr.reporter_user_id={$viewerId}
                                 AND (SELECT COUNT(*) FROM custody_records active_cu
                                       WHERE active_cu.item_id=i.item_id
                                         AND active_cu.status='IN_CUSTODY')=1
                                 AND EXISTS (SELECT 1 FROM custody_records authorized_cu
                                              JOIN users receiver ON receiver.user_id=authorized_cu.received_by
                                              JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
                                             WHERE authorized_cu.item_id=i.item_id
                                               AND authorized_cu.status='IN_CUSTODY'
                                               AND receiver_role.role_name='staff'))
              )
            ORDER BY p.photo_id LIMIT 1) AS photo
     FROM found_reports fr
     JOIN items i ON i.item_id = fr.item_id
     JOIN categories c ON c.category_id = i.category_id
     JOIN locations l ON l.location_id = fr.location_id
     JOIN users finder ON finder.user_id=fr.finder_user_id
     JOIN roles finder_role ON finder_role.role_id=finder.role_id
     LEFT JOIN students finder_student ON finder_student.user_id=finder.user_id
    WHERE fr.found_report_id = ?
      AND fr.status IN ('OPEN','MATCHED')
      AND i.kind='FOUND'
      AND i.status IN ('REPORTED','UNDER_REVIEW','POSSIBLE_MATCH','CLAIM_PENDING','READY_FOR_RELEASE')");
$stmt->execute([$foundId]);
$item = $stmt->fetch();

$existing = null;
$reserved = false;
if ($item) {
    $stmt = $pdo->prepare(
        "SELECT claim_id, status FROM claims
          WHERE found_report_id=? AND claimant_user_id=?
          ORDER BY claim_id DESC LIMIT 1"
    );
    $stmt->execute([$foundId, $U['user_id']]);
    $existing = $stmt->fetch();
    $hasActiveClaim = $existing
        && in_array($existing['status'], ['PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE'], true);
    $stmt = $pdo->prepare(
        "SELECT 1 FROM claims
          WHERE found_report_id=? AND status IN ('APPROVED','READY_FOR_RELEASE')
          LIMIT 1"
    );
    $stmt->execute([$foundId]);
    $reserved = (bool)$stmt->fetchColumn();
}

/* A match link is only honoured if it is confirmed and belongs to this student. */
if ($matchId) {
    $stmt = $pdo->prepare(
        "SELECT m.score
           FROM matches m
           JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
           JOIN items lost_item ON lost_item.item_id=lr.item_id
          WHERE m.match_id=? AND m.found_report_id=? AND m.status='CONFIRMED'
            AND lr.reporter_user_id=? AND lr.status IN ('OPEN','MATCHED')
            AND lost_item.kind='LOST'
            AND lost_item.status IN ('REPORTED','POSSIBLE_MATCH','UNDER_REVIEW','CLAIM_PENDING')
          LIMIT 1"
    );
    $stmt->execute([$matchId, $foundId, $U['user_id']]);
    $matchScore = $stmt->fetchColumn();
    if ($matchScore === false) $matchId = 0;
}
$matchScore = isset($matchScore) ? $matchScore : false;
/* If no valid match URL was supplied, attach the student's confirmed match for this item. */
if ($item && !$matchId) {
    $stmt=$pdo->prepare(
        "SELECT m.match_id,m.score
           FROM matches m JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
          WHERE m.found_report_id=? AND m.status='CONFIRMED'
            AND lr.reporter_user_id=? LIMIT 1"
    );
    $stmt->execute([$foundId,(int)$U['user_id']]);
    $confirmedMatch=$stmt->fetch();
    if($confirmedMatch){
        $matchId=(int)$confirmedMatch['match_id'];
        $matchScore=(int)$confirmedMatch['score'];
    }
}
$isFinder = $item && (int)$item['finder_user_id'] === (int)$U['user_id'];
$claimEligibility = $item && $U['role_name'] === 'student' && $matchId > 0
    ? claim_eligibility($foundId, (int)$U['user_id'], $matchId)
    : ['ok' => false, 'reason' => 'A confirmed match belonging to your Lost Report is required.'];
$canClaim = $item
    && $claimEligibility['ok']
    && $U['role_name'] === 'student'
    && !$isFinder
    && !$hasActiveClaim
    && !$reserved;
$receivingOffice = $item && (int)$item['active_custody_count'] === 1 && $item['receiving_role'] === 'admin'
    ? 'Administration'
    : ($item && (int)$item['active_custody_count'] === 1 && $item['receiving_role'] === 'staff' ? 'Lost & Found Office' : null);
$securityTemporaryCustody = $item && !empty($item['pending_security_transfer_id']);
$publicDetails = $item && $item['review_status'] === 'VERIFIED' && $receivingOffice !== null;
$finderVisible = $item
    && $item['finder_role'] === 'student'
    && !(int)$item['anonymous_reporter']
    && (int)($item['finder_student_id'] ?? 0) > 0
    && $item['finder_account_status'] === 'ACTIVE'
    && $item['finder_student_status'] === 'ENROLLED';
$finderName = $finderVisible && $item['finder_role'] === 'student'
    ? trim($item['finder_first_name'] . ' ' . $item['finder_last_name'])
    : null;
$finderStudentNumber = $finderVisible && $item['finder_student_number']
    ? (string)$item['finder_student_number']
    : 'Not provided';
$canMessageFinder = $U['role_name'] === 'student'
    && ($U['student_status'] ?? null) === 'ENROLLED'
    && user_has_permission('messages.use')
    && $item && $item['finder_role'] === 'student'
    && !(int)$item['anonymous_reporter']
    && $item['finder_account_status'] === 'ACTIVE'
    && $item['finder_email_verified'] !== null
    && $item['finder_student_status'] === 'ENROLLED'
    && (int)$item['finder_user_id'] !== (int)$U['user_id'];
$finderPictureUrl = APP_URL . '/api/files/profile-picture.php?student_id=' . (int)($item['finder_student_id'] ?? 0);
$finderPictureUrl .= '&found_report_id=' . $foundId
    . ($matchId > 0 ? '&match_id=' . $matchId : '');

require __DIR__ . '/../includes/header.php';
?>
<?php if (!$item): ?>
  <div class="card empty"><h3>That item is not listed</h3>
    <p class="muted">It may have been released already.</p>
    <a class="btn btn-outline" href="<?= APP_URL ?>/student/browse.php">Back to found items</a></div>
<?php else: ?>
<div class="grid grid-2">
  <section class="card browse-found">
    <div class="card-head"><div><h2><?= item_type_indicator('FOUND') ?> <?= e($item['name']) ?></h2>
      <p class="tiny muted"><?= e($item['reference_code']) ?></p></div><span class="badge badge-info">Found report</span></div>
    <?php if ($item['photo'] && item_photo_available($item['photo'])): ?>
      <img src="<?= e(item_photo_url($item['photo'])) ?>" alt="Photo of <?= e($item['name']) ?>"
           style="width:100%;border-radius:var(--radius);border:1px solid var(--line);margin:.6rem 0">
    <?php elseif ($item['photo']): ?>
      <div class="thumb"><span class="ph">Photograph unavailable</span></div>
    <?php endif; ?>
    <h3>Item overview</h3>
    <table>
      <tr><th>Category</th><td><?= e($item['category']) ?></td></tr>
      <?php if ($publicDetails): ?>
        <?php if ($item['brand']): ?><tr><th>Brand</th><td><?= e($item['brand']) ?></td></tr><?php endif; ?>
        <?php if ($item['model']): ?><tr><th>Model</th><td><?= e($item['model']) ?></td></tr><?php endif; ?>
        <?php if ($item['color']): ?><tr><th>Color</th><td><?= e($item['color']) ?></td></tr><?php endif; ?>
        <tr><th>Condition</th><td><?= e($item['item_condition'] ?: '—') ?></td></tr>
        <tr><th>Description</th><td><?= e($item['description'] ?: '—') ?></td></tr>
      <?php else: ?>
        <tr><td colspan="2" class="muted">Additional item details are withheld until office custody and review are confirmed.</td></tr>
      <?php endif; ?>
      <tr><th>Claim eligibility</th><td><?= $claimEligibility['ok'] ? 'Open for ownership claims; the item is in Office A custody and Staff verification is required before release.' : e($claimEligibility['reason']) ?></td></tr>
    </table>
    <h3 class="mt">Found information</h3>
    <table>
      <tr><th>Date found</th><td><?= human_date($item['found_at']) ?></td></tr>
      <tr><th>Found location</th><td><?= e($item['location']) ?><?= $item['building'] ? ' — ' . e($item['building']) : '' ?></td></tr>
      <tr><th>Date reported</th><td><?= human_date($item['reported_at']) ?></td></tr>
      <tr><th>Current report status</th><td><?= e(strtolower(str_replace('_', ' ', $item['report_status']))) ?></td></tr>
      <tr><th>Staff review status</th><td><?= e(match ($item['review_status']) {
          'UNDER_REVIEW' => 'Under Review',
          'INFORMATION_REQUIRED' => 'Awaiting Clarification',
          'VERIFIED' => 'Verified',
          'REJECTED' => 'Rejected',
          'UNCLAIMED' => 'Closed',
          default => 'Awaiting Staff Review',
      }) ?></td></tr>
      <tr><th>Receiving office</th><td><?= e($receivingOffice ?: 'Not received by an authorized office') ?></td></tr>
      <tr><th>Security transfer</th><td><?= $securityTemporaryCustody ? 'Temporary Security custody — awaiting Office A physical receipt' : 'No pending Security transfer' ?></td></tr>
      <tr><th>Physical receipt status</th><td><?= $receivingOffice ? 'In Custody' : ((int)$item['active_custody_count'] > 0 ? 'Custody records require reconciliation' : ($item['status'] === 'REPORTED' ? 'Awaiting Physical Submission' : 'Not received by an authorized office')) ?></td></tr>
      <tr><th>Date and time received</th><td><?= $receivingOffice && $item['received_at'] ? human_date($item['received_at']) : 'Not confirmed' ?></td></tr>
      <tr><th>Reporting source</th><td><?= $item['finder_role'] === 'student' ? 'Student reporter' : ($item['finder_role'] === 'staff' ? 'Staff A — Lost & Found Office' : ($item['finder_role'] === 'security' ? 'Staff B — Campus Security' : 'Administration')) ?></td></tr>
    </table>
    <h3 class="mt">Student reporter</h3>
    <?php if ($item['finder_role'] !== 'student'): ?>
      <p class="badge badge-info">Reported by <?= $item['finder_role'] === 'staff' ? 'Staff A — Lost & Found Office' : ($item['finder_role'] === 'security' ? 'Staff B — Campus Security' : 'Administration') ?></p>
    <?php elseif ((int)($item['anonymous_reporter'] ?? 0) === 1
        && !in_array($U['role_name'], ['staff','security'], true)): ?>
      <p class="badge badge-muted">Anonymous Student Reporter</p>
    <?php elseif (!$finderVisible): ?>
      <p class="badge badge-muted">Student reporter profile is not available.</p>
    <?php else: ?>
      <div class="reporter-card">
        <div class="reporter-line">
          <?php if ($item['finder_profile_picture']): ?>
            <img class="student-avatar" src="<?= e(portal_context_url($finderPictureUrl)) ?>"
                 alt="Profile picture of <?= e($finderName) ?>" referrerpolicy="same-origin"
                 data-student-avatar data-avatar-initials="<?= e(mb_strtoupper(mb_substr($item['finder_first_name'], 0, 1) . mb_substr($item['finder_last_name'], 0, 1))) ?>">
          <?php else: ?>
            <span class="student-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($item['finder_first_name'], 0, 1) . mb_substr($item['finder_last_name'], 0, 1))) ?></span>
          <?php endif; ?>
          <div class="reporter-identity">
            <strong><?= e($finderName) ?></strong>
            <span class="tiny muted"><?= e($item['finder_program'] ?: 'Program not provided') ?>
              <?= $item['finder_year_level'] ? ' · Year ' . (int)$item['finder_year_level'] : '' ?></span>
            <span class="tiny muted">Student Number <?= e($finderStudentNumber) ?></span>
          </div>
        </div>
        <div class="btn-row mt">
          <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/student/profile-view.php?student_id=<?= (int)$item['finder_student_id'] ?>&amp;found_report_id=<?= (int)$item['found_report_id'] ?><?= $matchId > 0 ? '&amp;match_id=' . $matchId : '' ?>">View Student Profile</a>
          <?php if ($canMessageFinder): ?><a class="btn btn-primary btn-sm" href="<?= APP_URL ?>/student/chat.php?found=<?= (int)$item['found_report_id'] ?><?= $matchId > 0 ? '&amp;match=' . $matchId : '' ?>">Message Student</a><?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
    <h3 class="mt">Ownership claim status</h3>
    <?php if ($reserved): ?>
      <p class="badge badge-muted">Reserved for Approved Claimant · Awaiting Identity Verification</p>
    <?php elseif ($existing && $existing['status'] === 'MORE_INFO'): ?>
      <p class="badge badge-warn">Additional Evidence Required</p>
    <?php elseif ($existing && $existing['status'] === 'UNDER_REVIEW'): ?>
      <p class="badge badge-warn">Claim Under Review</p>
    <?php elseif ($existing && $existing['status'] === 'PENDING'): ?>
      <p class="badge badge-warn">Claim Submitted</p>
    <?php elseif ($existing && $existing['status'] === 'REJECTED'): ?>
      <p class="badge badge-bad">Your Previous Claim Was Rejected</p>
    <?php elseif ($item['active_claim_status'] === 'MORE_INFO'): ?>
      <p class="badge badge-warn">Additional Evidence Required</p>
    <?php elseif ($item['active_claim_status'] === 'UNDER_REVIEW'): ?>
      <p class="badge badge-warn">Claim Under Review</p>
    <?php elseif ($item['active_claim_status'] === 'PENDING'): ?>
      <p class="badge badge-warn">Claim Submitted</p>
    <?php elseif ((int)$item['open_for_claims'] === 1): ?>
      <p class="badge badge-ok">OPEN FOR OWNERSHIP CLAIMS</p>
      <p class="tiny muted">This item is recorded in office custody and is eligible for ownership claims. Office verification is required before release.</p>
    <?php elseif ($item['review_status'] === 'INFORMATION_REQUIRED'): ?>
      <p class="badge badge-warn">Awaiting Clarification</p>
    <?php elseif ($item['review_status'] === 'UNDER_REVIEW'): ?>
      <p class="badge badge-warn">Under Office Review</p>
    <?php elseif ($item['review_status'] === 'NOT_REVIEWED'): ?>
      <p class="badge badge-info">Awaiting Staff Review</p>
    <?php elseif ($item['status'] === 'REPORTED'): ?>
      <p class="badge badge-warn">Awaiting Physical Submission</p>
    <?php elseif ($item['status'] === 'READY_FOR_RELEASE'): ?>
      <p class="badge badge-warn">Awaiting Release Verification</p>
    <?php else: ?>
      <p class="badge badge-muted">Ownership Claims Are Not Open</p>
    <?php endif; ?>
    <p class="tiny muted mt">Email addresses, phone numbers, serial numbers, item contents, and private identifying marks are not shown here.</p>
  </section>

  <section class="card" id="claim-form">
    <h2>Submit ownership claim</h2>
    <p class="muted">Do you believe this item belongs to you? Submit an ownership claim and provide identifying details. Staff will review your claim before any item can be released.</p>
    <?php if ($hasActiveClaim): ?>
      <div class="alert alert-info">You already have a claim on this item (<?= e(strtolower(str_replace('_',' ',$existing['status']))) ?>).</div>
      <a class="btn btn-outline" href="<?= APP_URL ?>/student/my-claims.php">Open my claims</a>
    <?php elseif ($reserved): ?>
      <div class="alert alert-warn">This item is reserved for an approved claim and cannot accept a new claim.</div>
    <?php elseif ($isFinder): ?>
      <div class="alert alert-info">You reported this item and cannot claim it.</div>
    <?php elseif ($U['role_name'] !== 'student'): ?>
      <div class="alert alert-info">Claims are submitted by student accounts.</div>
    <?php elseif (!$canClaim): ?>
      <div class="alert alert-warn">
        <?= e($claimEligibility['reason']) ?>
      </div>
    <?php else: ?>
      <?php if ($matchId): ?>
        <form class="js-form mb" data-endpoint="<?= APP_URL ?>/api/matches/respond.php"
              data-confirm="Dismiss this possible match? The found item and your original report will remain unchanged."
              data-reset="no" novalidate>
          <input type="hidden" name="match_id" value="<?= $matchId ?>">
          <input type="hidden" name="response" value="DISMISSED">
          <div class="field">
            <label for="match_dismiss_reason">Reason (optional)</label>
            <input type="text" id="match_dismiss_reason" name="reason" maxlength="255" placeholder="This item is not mine">
          </div>
          <button class="btn btn-outline" type="submit">Not My Item</button>
        </form>
      <?php endif; ?>
      <form class="js-form" data-endpoint="<?= APP_URL ?>/api/claims/create.php"
            data-redirect="<?= APP_URL ?>/student/my-claims.php" enctype="multipart/form-data" novalidate>
        <input type="hidden" name="found_report_id" value="<?= (int)$item['found_report_id'] ?>">
        <?php if ($matchId): ?><input type="hidden" name="match_id" value="<?= $matchId ?>"><?php endif; ?>
        <table class="mb">
          <tr><th>Item</th><td><?= e($item['name']) ?> · <?= e($item['reference_code']) ?></td></tr>
          <tr><th>Claimant</th><td><?= e(display_name($U)) ?> (Student ID <?= e($U['student_number']) ?>)</td></tr>
        </table>
        <div class="form-grid">
          <input type="hidden" name="collection_preference" value="WALK_IN">
          <label class="check"><input type="checkbox" name="collection_priority" value="EXPRESS">Request express collection. Staff verifies ownership and prepares physical collection directly.</label>
        </div>
        <div class="field">
          <label for="evidence_notes">Why do you believe this item belongs to you? Include distinctive identifying characteristics and approximate date/place lost.</label>
          <textarea id="evidence_notes" name="evidence_notes" required data-minlength="20"
                    placeholder="Describe details not shown in the public listing, such as a distinctive mark, contents, accessory, or other identifying feature."></textarea>
        </div>
        <div class="field">
          <label for="evidence">Supporting photo or PDF (optional)</label>
          <input type="file" id="evidence" name="evidence" accept="image/jpeg,image/png,image/webp,image/gif,application/pdf"
            capture="environment"
            data-preview="evPreview" data-allowed-types="image/jpeg,image/png,image/webp,image/gif,application/pdf"
            data-max-size-mb="<?= upload_size_limit_mb() ?>">
          <span class="tiny muted" data-file-name aria-live="polite"></span>
          <img class="preview" id="evPreview" alt="Selected evidence" hidden>
          <button class="btn btn-outline btn-sm mt" type="button" data-clear-file hidden>Remove selected file</button>
          <span class="hint">Upload a receipt, product document, original photo, or photo of you with the item. Only you and Staff can open it.</span>
        </div>
        <label class="check"><input type="checkbox" name="claim_declaration" value="1" required>I am claiming this item as my property, and the information I submitted is accurate. I understand Staff must verify ownership.</label>
        <button class="btn btn-primary" type="submit">Submit claim</button>
      </form>
    <?php endif; ?>
    <p class="tiny muted mt">A possible-match score or finder conversation is not official ownership approval. Staff reviews every claim.</p>
    <?php if ($matchId): ?><p class="alert alert-info">This item matched your lost report with a score of <?= (int)$matchScore ?>/100. A match is only a recommendation.</p><?php endif; ?>
    <a class="btn btn-outline btn-sm mt" href="<?= APP_URL ?>/student/browse.php">Back to browse items</a>
  </section>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
