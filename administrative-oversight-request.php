<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/middleware/auth.php';
$ALLOWED_ROLES = ['admin','staff','security'];
require_once __DIR__ . '/middleware/role.php';

$U = current_user();
$PAGE_TITLE = 'Submit an Administrative Oversight Request';
$caseTypes = $U['role_name'] === 'admin'
    ? [
        'ADMIN_REQUEST' => 'Administrator request',
        'CUSTODY_CONFLICT' => 'Conflicting custody records',
        'TRANSFER_DISCREPANCY' => 'Transfer discrepancy',
        'UNAUTHORIZED_ACTION' => 'Suspected unauthorized action',
        'REPEATED_FAILURE' => 'Repeated operational failure',
        'COMPLAINT' => 'Unresolved complaint',
        'OTHER' => 'Other exceptional matter',
    ]
    : ($U['role_name'] === 'staff'
    ? [
        'STAFF_REQUEST' => 'Staff request',
        'CUSTODY_CONFLICT' => 'Conflicting custody records',
        'TRANSFER_DISCREPANCY' => 'Transfer discrepancy',
        'UNAUTHORIZED_ACTION' => 'Suspected unauthorized action',
        'REPEATED_FAILURE' => 'Repeated operational failure',
        'COMPLAINT' => 'Unresolved complaint',
        'OTHER' => 'Other exceptional matter',
    ]
    : [
        'SECURITY_REQUEST' => 'Security report',
        'TRANSFER_DISCREPANCY' => 'Transfer discrepancy',
        'CUSTODY_CONFLICT' => 'Conflicting custody records',
        'UNAUTHORIZED_ACTION' => 'Suspected unauthorized action',
        'REPEATED_FAILURE' => 'Repeated operational failure',
        'COMPLAINT' => 'Unresolved complaint',
        'OTHER' => 'Other exceptional matter',
    ]);

$caseTableAvailable = false;
$myCases = [];
try {
    $caseTables = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.tables
          WHERE table_schema=DATABASE()
            AND table_name IN ('administrative_cases','administrative_case_actions')"
    );
    $caseTables->execute();
    $caseTableAvailable = (int)$caseTables->fetchColumn() === 2;
    if ($caseTableAvailable) {
        $myCasesQuery = $pdo->prepare(
            "SELECT case_reference,title,case_type,status,final_decision,resolution_remarks,created_at,updated_at
               FROM administrative_cases
              WHERE reporting_user_id=?
              ORDER BY created_at DESC,case_id DESC LIMIT 50"
        );
        $myCasesQuery->execute([(int)$U['user_id']]);
        $myCases = $myCasesQuery->fetchAll();
    }
} catch (Throwable $exception) {
    error_log('Administrative Oversight page could not load cases: ' . $exception->getMessage());
    $caseTableAvailable = false;
}

require __DIR__ . '/includes/header.php';
?>
<header class="page-header">
  <div>
    <p class="eyebrow"><?= e(ucfirst($U['role_name'])) ?> · Administrative Oversight</p>
    <h1>Submit an Administrative Oversight Request</h1>
    <p class="muted">Use this form for exceptional concerns that need Admin attention. Submitting a request does not interrupt normal Lost &amp; Found operations or transfer your role's responsibilities.</p>
  </div>
</header>
<section class="card">
  <form class="js-form" data-endpoint="<?= APP_URL ?>/api/admin/administrative-cases.php" data-reload="yes" novalidate>
    <input type="hidden" name="action" value="create">
    <div class="form-grid">
      <div class="field"><label for="request-title">Request title</label><input id="request-title" name="title" required minlength="5" maxlength="160"></div>
      <div class="field"><label for="request-type">Request type</label>
        <select id="request-type" name="case_type" required>
          <?php foreach ($caseTypes as $value => $label): ?>
            <option value="<?= e($value) ?>"><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label for="related-lost-report">Related Lost Report ID (optional)</label><input id="related-lost-report" name="lost_report_id" type="number" min="1"></div>
      <div class="field"><label for="related-found-report">Related Found Report ID (optional)</label><input id="related-found-report" name="found_report_id" type="number" min="1"></div>
      <div class="field"><label for="related-transfer">Related transfer ID (optional)</label><input id="related-transfer" name="transfer_id" type="number" min="1"></div>
      <div class="field"><label for="related-claim">Related claim ID (optional)</label><input id="related-claim" name="claim_id" type="number" min="1"></div>
    </div>
    <div class="field"><label for="request-reason">Describe the issue and the assistance requested</label>
      <textarea id="request-reason" name="reason" required minlength="5" maxlength="500"></textarea></div>
    <div class="btn-row">
      <button class="btn btn-primary" type="submit">Submit Request</button>
      <a class="btn btn-outline" href="<?= e(dashboard_url($U['role_name'])) ?>">Return to Dashboard</a>
    </div>
  </form>
</section>
<section class="card" id="my-requests">
  <h2>My Administrative Oversight Requests</h2>
  <p class="muted">Only requests submitted by your account are shown here. Reviewing a request does not change your normal portal permissions or operational responsibilities.</p>
  <?php if (!$caseTableAvailable): ?>
    <p class="alert alert-warn">Administrative Oversight records are not available until the database migration is applied.</p>
  <?php elseif (!$myCases): ?>
    <p class="muted">You have not submitted any requests.</p>
  <?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>Case</th><th>Type</th><th>Status</th><th>Submitted</th><th>Last updated</th><th>Decision</th></tr></thead>
      <tbody><?php foreach ($myCases as $case): ?>
        <tr>
          <td><strong><?= e($case['case_reference']) ?></strong><br><?= e($case['title']) ?></td>
          <td><?= e(str_replace('_',' ',ucwords(strtolower($case['case_type'])))) ?></td>
          <td><?= status_badge($case['status']) ?></td>
          <td class="nowrap"><?= human_date($case['created_at']) ?></td>
          <td class="nowrap"><?= human_date($case['updated_at']) ?></td>
          <td><?php if (in_array($case['status'], ['APPROVED','REJECTED','CLOSED'], true)): ?>
            <?= e($case['final_decision'] ?: $case['status']) ?><?= $case['resolution_remarks'] ? ': '.e($case['resolution_remarks']) : '' ?>
          <?php else: ?>Under review<?php endif; ?></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
