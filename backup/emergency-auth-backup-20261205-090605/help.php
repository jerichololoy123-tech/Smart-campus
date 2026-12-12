<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/middleware/auth.php';
$ALLOWED_ROLES = ['student', 'staff', 'security', 'office_a', 'admin'];
require_once __DIR__ . '/middleware/role.php';
$U = current_user();
$PAGE_TITLE = 'Help and guidelines';
$isStudent = $U['role_name'] === 'student';
$isSecurity = $U['role_name'] === 'security';
$requestedPortal = strtolower(trim((string)($_GET['portal'] ?? '')));
if ($requestedPortal !== '' && $requestedPortal !== 'security' && $isSecurity) {
    audit('ACCESS_DENIED', 'page', null, null, $_SERVER['REQUEST_URI'] ?? '');
    http_response_code(403);
    require APP_ROOT . '/includes/denied.php';
    exit;
}
if ($isSecurity && !user_has_permission('reports.view')) {
    audit('ACCESS_DENIED', 'page', null, null, $_SERVER['REQUEST_URI'] ?? '');
    http_response_code(403);
    require APP_ROOT . '/includes/denied.php';
    exit;
}
require __DIR__ . '/includes/header.php';
?>
<?php if ($isSecurity): ?>
<section class="card security-help-search" aria-labelledby="security-help-search-title">
  <h2 id="security-help-search-title">Search the Security help guide</h2>
  <label for="securityHelpSearch">Search topics</label>
  <input type="search" id="securityHelpSearch" placeholder="Try transfer, custody, student arrival, or disputed item" autocomplete="off">
  <p class="tiny muted mt" id="securityHelpSearchStatus" aria-live="polite">Searches this Security guide.</p>
</section>

<div class="grid grid-2" data-security-help-grid>
  <section class="card" data-help-section="security portal overview dashboard responsibilities discovered found belongings temporary custody transfer staff a student arrivals notifications activity">
    <h2>A. Security Portal Overview</h2>
    <p>Campus Security supports the physical handling of found items and the collection process. Security can discover or receive an item, register a Found Report, record temporary physical custody, submit a transfer to Staff A, record approved student arrivals, verify student IDs and physical items, complete approved handovers, and review notifications and history.</p>
  </section>

  <section class="card" data-help-section="register found item new found item report discovery category location date time photo brand model color custody">
    <h2>B. Register a Found Item</h2>
    <ol>
      <li>Open <a href="<?= e(portal_context_url(APP_URL . '/staff/found-items.php', 'security')) ?>">Found Item Reports</a>.</li>
      <li>Select <strong>New Found Item</strong>.</li>
      <li>Enter the item name and select its category.</li>
      <li>Enter the actual discovery location and date/time found.</li>
      <li>Add a clear public description and the brand, model, or color when known.</li>
      <li>Keep serial numbers and private identifying details in the private field.</li>
      <li>Upload a JPG, PNG, or WEBP photograph when available.</li>
      <li>Submit the report, then record the physical item in temporary Security custody if Security has it.</li>
    </ol>
    <p class="tiny muted">Submitting a report does not mean Staff A has physically received the item.</p>
  </section>

  <section class="card" data-help-section="temporary physical custody security custody storage condition reference number protect item preserve history">
    <h2>C. Temporary Physical Custody</h2>
    <ul>
      <li>Record custody only when Security physically holds or securely controls the item.</li>
      <li>Use the Found Report reference number and confirm the item name before custody is recorded.</li>
      <li>Use an authorized storage location and document the item's observed condition and relevant remarks.</li>
      <li>Keep the item protected from loss, damage, inspection, substitution, or unauthorized release.</li>
      <li>Do not change another employee's existing custody confirmation.</li>
      <li>Preserve custody and transfer timestamps; they remain available in Transfer History.</li>
    </ul>
  </section>

  <section class="card" data-help-section="transfer staff a lost found office pending transfer transit received rejected disputed cancelled remarks transfer history">
    <h2>D. Transfer an Item to Staff A</h2>
    <ol>
      <li>Open Found Item Reports and locate the item by reference number.</li>
      <li>Confirm Security physically holds it and enter the temporary location.</li>
      <li>Select the custody and transfer action.</li>
      <li>Add transfer remarks that are accurate and concise.</li>
      <li>Submit the transfer and wait for Staff A to inspect and receive it.</li>
      <li>Check <a href="<?= e(portal_context_url(APP_URL . '/staff/handover-history.php', 'security')) ?>">Transfer History</a> for confirmation or discrepancies.</li>
    </ol>
    <p><strong>Security must never mark an item as received by Staff A.</strong> Transfer statuses indicate <strong>Pending Transfer</strong>, <strong>Received by Staff A</strong>, <strong>Transfer Cancelled</strong>, or an unresolved discrepancy.</p>
  </section>

  <section class="card" data-help-section="student walk in arrival queue approved handover campus id identity physical item verification staff a record arrival">
    <h2>E. Student Walk-in Arrival</h2>
    <ol>
      <li>A student arrives for an approved handover.</li>
      <li>Open <a href="<?= e(portal_context_url(APP_URL . '/staff/walk-ins.php', 'security')) ?>">Walk-in Arrival Queue</a>.</li>
      <li>Search for the approved handover and confirm the name, student number, item reference, and claim reference.</li>
      <li>Accept or decline the walk-in with a reason when necessary.</li>
      <li>Record the student's physical arrival and the relevant remarks.</li>
      <li>Campus Security verifies the student ID and physical item, then completes the handover after physically releasing the item.</li>
    </ol>
    <p class="tiny muted">Staff A approves ownership. Campus Security verifies the student and item, performs the physical handover, and records completion.</p>
  </section>

  <section class="card" data-help-section="notifications transfer pending staff receipt discrepancy student arrival handover announcement mark read unread">
    <h2>F. Notifications</h2>
    <p>Open <a href="<?= e(portal_context_url(APP_URL . '/staff/notifications.php', 'security')) ?>">Notifications</a> for transfer requests, Lost & Found Office custody confirmations, discrepancies, student arrivals, handover progress, and announcements.</p>
    <ul>
      <li>Open a notification to view the linked operational page.</li>
      <li>Use the notification controls to mark items as read.</li>
      <li>Resolve or refresh the linked task before assuming it is complete.</li>
    </ul>
  </section>

  <section class="card" data-help-section="transfer history search item reference office receiving staff confirmation timestamp discrepancy unresolved historical records">
    <h2>G. Transfer History</h2>
    <p><a href="<?= e(portal_context_url(APP_URL . '/staff/handover-history.php', 'security')) ?>">Transfer History</a> provides saved handover and transfer records. Search by item, claim, student, transaction, or officer. Review the receiving office, Staff A confirmation, timestamps, remarks, and discrepancies.</p>
  </section>

  <section class="card" data-help-section="security responsibilities restrictions can cannot approve claims confirm staff receipt custody release handover accounts private records">
    <h2>H. Security Responsibilities and Restrictions</h2>
    <div class="grid grid-2">
      <div>
        <h3>Security CAN</h3>
        <ul>
          <li>Register discovered items.</li>
          <li>Record temporary physical custody.</li>
          <li>Submit transfers to Staff A.</li>
          <li>View transfer history.</li>
          <li>Record actual approved student arrival.</li>
          <li>Verify student IDs and physical items for approved claims.</li>
          <li>Complete the physical handover after both checks pass.</li>
          <li>Receive notifications and view authorized statistics.</li>
        </ul>
      </div>
      <div>
        <h3>Security CANNOT</h3>
        <ul>
          <li>Approve ownership claims.</li>
          <li>Confirm Staff A physical receipt.</li>
          <li>Change another employee's custody confirmation.</li>
          <li>Release an unapproved or rejected claim.</li>
          <li>Manage Admin accounts or access unauthorized private records.</li>
        </ul>
      </div>
    </div>
  </section>

  <section class="card security-workflow-card" data-help-section="workflow discover register temporary custody transfer staff a received handover ownership student arrival verification handover completed">
    <h2>I. Complete Operational Workflow</h2>
    <div class="security-workflow" aria-label="Campus Security operational workflow">
      <span><strong>1. Discover item</strong><small>Security</small></span><b aria-hidden="true">↓</b>
      <span><strong>2. Register Found Report</strong><small>Security</small></span><b aria-hidden="true">↓</b>
      <span><strong>3. Secure temporary custody</strong><small>Security</small></span><b aria-hidden="true">↓</b>
      <span><strong>4. Create transfer to Staff A</strong><small>Security</small></span><b aria-hidden="true">↓</b>
      <span><strong>5. Staff A physically receives item</strong><small>Staff A</small></span><b aria-hidden="true">↓</b>
      <span><strong>6. Staff A confirms custody</strong><small>Staff A</small></span><b aria-hidden="true">↓</b>
      <span><strong>7. Match and ownership review</strong><small>Staff A</small></span><b aria-hidden="true">↓</b>
      <span><strong>8. Student arrives</strong><small>Student</small></span><b aria-hidden="true">↓</b>
      <span><strong>9. Record actual arrival</strong><small>Security</small></span><b aria-hidden="true">↓</b>
      <span><strong>10. Verify student ID and item</strong><small>Campus Security</small></span><b aria-hidden="true">↓</b>
      <span><strong>11. Complete handover</strong><small>Campus Security</small></span>
    </div>
  </section>

  <section class="card" data-help-section="quick links dashboard found reports office inbox notifications transfer history reports statistics activity log account security">
    <h2>J. Quick Links</h2>
    <div class="btn-row">
      <a class="btn btn-primary btn-sm" href="<?= e(portal_context_url(APP_URL . '/staff/dashboard.php', 'security')) ?>">Security Dashboard</a>
      <a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(APP_URL . '/staff/found-items.php', 'security')) ?>">Found Item Reports</a>
      <a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(APP_URL . '/staff/messages.php', 'security')) ?>">Office Inbox</a>
      <a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(APP_URL . '/staff/notifications.php', 'security')) ?>">Notifications</a>
      <a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(APP_URL . '/staff/handover-history.php', 'security')) ?>">Transfer History</a>
      <a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(APP_URL . '/staff/reports.php', 'security')) ?>">Reports &amp; Statistics</a>
      <a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(APP_URL . '/staff/activity.php', 'security')) ?>">Activity Log</a>
      <a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(APP_URL . '/staff/settings.php', 'security')) ?>">Account Security</a>
    </div>
  </section>
</div>
<p class="empty card" id="securityHelpEmpty" hidden>No help topic matches that search.</p>
<script>
(function () {
  var input = document.getElementById('securityHelpSearch');
  var sections = Array.prototype.slice.call(document.querySelectorAll('[data-help-section]'));
  var empty = document.getElementById('securityHelpEmpty');
  var status = document.getElementById('securityHelpSearchStatus');
  if (!input) return;
  input.addEventListener('input', function () {
    var query = input.value.trim().toLowerCase();
    var terms = query ? query.split(/\s+/).filter(Boolean) : [];
    var visible = 0;
    sections.forEach(function (section) {
      var text = (section.dataset.helpSection + ' ' + section.textContent).toLowerCase();
      var matches = !terms.length || terms.every(function (term) { return text.indexOf(term) !== -1; });
      section.hidden = !matches;
      if (matches) visible++;
    });
    empty.hidden = visible !== 0;
    status.textContent = query
      ? visible + (visible === 1 ? ' topic matches.' : ' topics match.')
      : 'Searches this Security guide.';
  });
})();
</script>
<?php else: ?>
<div class="grid grid-2">
  <section class="card">
    <h2>A. Finding or reporting an item</h2>
    <ol>
      <li>Report a missing item at <a href="<?= APP_URL ?>/student/report-lost.php">Report a Lost Item</a>. Include an accurate name, category, last-known location and approximate date, but keep secret identifying details private.</li>
      <li>Report an item you find at <a href="<?= APP_URL ?>/student/report-found.php">Report a Found Item</a>, then follow the instructions to turn it over to an authorized office.</li>
      <li>Browse <a href="<?= APP_URL ?>/student/browse-lost.php">lost-item reports</a> and <a href="<?= APP_URL ?>/student/browse.php">found items</a>. Open an item’s details to review the information that is safe to share.</li>
      <li>The system can generate possible matches and send an in-app notification. On item details, signed-in students can view the basic profile of an active, non-anonymous reporter and message them without waiting for a match or office publication.</li>
    </ol>
    <div class="btn-row">
      <a class="btn btn-primary btn-sm" href="<?= APP_URL ?>/student/report-lost.php">Report a Lost Item</a>
      <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/student/report-found.php">Report a Found Item</a>
    </div>
  </section>

  <section class="card">
    <h2>B. Understanding possible matches</h2>
    <p>A possible match is a suggestion, not proof that an item belongs to you. The matching score is a percentage generated from available report details, including item name, category, location, color, identifying marks, brand, model, date and description text. The system does not compare item photographs automatically.</p>
    <p>Review the safe-to-share details on the item page. You can dismiss a match with <strong>Not My Item</strong> when that action is available, or contact the Lost &amp; Found Office through Messages if something needs review. Do not submit a claim based on the score or photo alone.</p>
  </section>

  <section class="card">
    <h2>C. Understanding claim statuses</h2>
    <dl class="help-status-list">
      <dt>Pending</dt><dd>Your claim was submitted and is waiting for Office A review. Check <a href="<?= APP_URL ?>/student/my-claims.php">My Claims</a> for updates.</dd>
      <dt>Under Review</dt><dd>Office A is reviewing the ownership details. Respond if the office requests more information.</dd>
      <dt>Additional Information Required</dt><dd>Open My Claims and submit the requested information or optional supporting file.</dd>
      <dt>Ready for Handover</dt><dd>Staff A approved ownership. Staff A prepares the item and Campus Security processes the walk-in arrival and handover checks.</dd>
      <dt>Approved</dt><dd>Ownership is approved; follow Staff A and Campus Security progress shown in My Claims. Approval alone does not mean the item has been returned.</dd>
      <dt>Rejected</dt><dd>Read the decision reason in My Claims. The item will not be released for this claim.</dd>
      <dt>Withdrawn</dt><dd>You withdrew the claim; it is closed and cannot be resumed.</dd>
      <dt>Returned to owner</dt><dd>Office B recorded the physical handover. The return receipt and history appear in My Claims.</dd>
    </dl>
    <p class="tiny muted">Older claims may show a legacy approval flag, Returned for clarification, On hold, or Cancelled. Check My Claims for the current next step.</p>
    <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/student/my-claims.php">Open My Claims</a>
  </section>

  <section class="card">
    <h2>D. Communication and messaging</h2>
    <ul>
      <li>Use <strong>Message Student</strong> on an item-details reporter card to open a conversation linked to that exact report. A possible match is not required; anonymous reports and inactive accounts are not available for student-to-student contact.</li>
      <li>Use <a href="<?= APP_URL ?>/student/chat.php?channel=office_a">Messages → Office A</a> for Lost &amp; Found questions. Office B contact becomes available for an approved handover; Admin support is also available in Messages.</li>
      <li>Opening the same report again reuses its conversation. Select an existing conversation from Messages to continue it, type your message, and press Send. New messages and replies generate in-app notifications.</li>
      <li>Conversations are limited to their participants and authorized office roles. Existing conversations are reused for the same participants and report, and unrelated or anonymous reports cannot be used to identify a reporter.</li>
    </ul>
    <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/student/chat.php">Open Messages</a>
  </section>

  <section class="card">
    <h2>E. Item verification and ownership</h2>
    <ul>
      <li>Keep serial numbers, contents, private marks and other distinguishing details out of public reports. Share them only in your ownership claim or with authorized staff.</li>
      <li>Office A reviews the claim and evidence. A photograph or match score alone is not sufficient proof; staff may need to compare private details with the item.</li>
      <li>After Staff A approves ownership, Campus Security processes the handover, verifies the claimant’s campus identity, and inspects the physical item before recording its return. Administrative Oversight handles exceptional cases only and does not add an approval step.</li>
      <li>Bring your active campus ID when the item is marked Ready for Collection. Coordinate your visit with the Lost &amp; Found Office; no appointment is required.</li>
    </ul>
  </section>

  <section class="card">
    <h2>F. Privacy and security</h2>
    <ul>
      <li>Never share your password, sign-in codes, or authentication links in a report or message.</li>
      <li>Found-item anonymity is optional and off by default. Identified finder names and student numbers may be visible to signed-in campus users on reporter profiles. An explicitly anonymous finder is hidden from ordinary students, while authorized Office A and Campus Security staff can still see the identity when needed for handling the report. Do not include private contact details, serial numbers, or ownership evidence in public item descriptions.</li>
      <li>Use private identifying marks to establish ownership with staff; do not reveal them in public descriptions or to an unverified claimant.</li>
      <li>Sign out when you finish using a shared device. Reporter profiles do not show email addresses, phone numbers, section details, passwords, or authentication tokens.</li>
    </ul>
  </section>

  <section class="card">
    <h2><?= $isStudent ? 'Quick links and assistance' : 'Staff review reminders' ?></h2>
    <?php if ($isStudent): ?>
      <p>If you need help with a report or collection, contact the appropriate office through Messages or visit the Lost &amp; Found desk. Keep your claim reference available.</p>
      <div class="btn-row">
        <a class="btn btn-primary btn-sm" href="<?= APP_URL ?>/student/my-reports.php">My Reports</a>
        <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/student/my-claims.php">My Claims</a>
        <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/student/chat.php">Messages</a>
        <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/student/browse-lost.php">Find Lost Reports</a>
        <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/student/browse.php">Find Found Items</a>
      </div>
    <?php else: ?>
      <p>Keep identity results, ownership assessments, decisions, and physical handovers separate. Record evidence notes in the relevant workflow and keep internal notes out of student-facing reasons.</p>
      <div class="btn-row">
        <?php if ($U['role_name'] === 'office_a'): ?>
          <a class="btn btn-primary btn-sm" href="<?= APP_URL ?>/office-a/claims.php">Claims</a>
          <a class="btn btn-outline btn-sm" href="<?= e(portal_context_url(APP_URL . '/office-a/messages.php', 'office_a')) ?>">Office inbox</a>
        <?php else: ?>
          <a class="btn btn-primary btn-sm" href="<?= APP_URL ?>/<?= $U['role_name'] === 'admin' ? 'admin' : 'staff' ?>/claims.php"><?= $U['role_name'] === 'admin' ? 'Claims oversight' : 'Claims queue' ?></a>
          <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/<?= $U['role_name'] === 'admin' ? 'admin' : 'staff' ?>/messages.php"><?= $U['role_name'] === 'admin' ? 'Admin support inbox' : 'Office inbox' ?></a>
          <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/staff/release.php">Release desk</a>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </section>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
