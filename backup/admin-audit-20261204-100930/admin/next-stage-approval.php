<?php
require_once __DIR__.'/../includes/bootstrap.php';
require_once __DIR__.'/../middleware/auth.php';
$ALLOWED_ROLES=['admin'];
require_once __DIR__.'/../middleware/role.php';

$U = current_user();
$PAGE_TITLE='Administrative Oversight & Exception Management';
$intro='Monitor exceptional cases, operational concerns, staff requests, security reports, and unresolved issues across the Smart Campus Lost & Found system. Administrative oversight does not replace or interrupt normal operational responsibilities.';

$filterLabels=[
    'all'=>'All Cases',
    'pending'=>'Pending Reviews',
    'escalated'=>'Escalated Cases',
    'staff'=>'Staff Requests',
    'security'=>'Security Reports',
    'custody'=>'Custody & Transfer Issues',
    'overdue'=>'Overdue Follow-ups',
    'resolved'=>'Resolved Cases',
];
$filterInput=$_GET['filter']??'all';
$filter=is_string($filterInput)&&isset($filterLabels[$filterInput])?$filterInput:'all';
$pageInput=$_GET['page']??1;
$page=min(10000,max(1,is_scalar($pageInput)?(int)$pageInput:1));
$perPage=50;
$pendingStatuses="'OPEN','ASSIGNED','EXPLANATION_REQUESTED','RETURNED_FOR_CLARIFICATION'";
$resolvedStatuses="'APPROVED','REJECTED','CLOSED'";

$tableCheck=$pdo->prepare(
    "SELECT COUNT(*) FROM information_schema.tables
      WHERE table_schema=DATABASE() AND table_name IN ('administrative_cases','administrative_case_actions')"
);
$tableCheck->execute();
$caseTableAvailable=(int)$tableCheck->fetchColumn()===2;
$cases=[];
$actions=[];
$auditHistory=[];
$transferIssues=[];
$selectedCase=null;
$caseTotal=0;
$pages=1;
$stats=[
    'Pending Reviews'=>0,
    'Escalated Cases'=>0,
    'Staff Requests'=>0,
    'Security Requests'=>0,
    'Custody & Transfer Issues'=>0,
    'Overdue Follow-ups'=>0,
    'Resolved Cases'=>0,
];
$counterFilters=[
    'Pending Reviews'=>'pending',
    'Escalated Cases'=>'escalated',
    'Staff Requests'=>'staff',
    'Security Requests'=>'security',
    'Custody & Transfer Issues'=>'custody',
    'Overdue Follow-ups'=>'overdue',
    'Resolved Cases'=>'resolved',
];
$filterDescriptions=[
    'all'=>'Administrative cases across all statuses.',
    'pending'=>'New cases, cases waiting for an Admin decision, and cases requiring investigation.',
    'escalated'=>'Cases escalated for disputed ownership, conflicting records, suspicious activity, or unresolved operational problems.',
    'staff'=>'Staff requests for authorized administrative intervention, account assistance, or permission support.',
    'security'=>'Security-reported incidents, transfer discrepancies, and unresolved security concerns.',
    'custody'=>'Unresolved custody conflicts and item-transfer issues requiring administrative attention.',
    'overdue'=>'Open cases past their follow-up deadline, including cases waiting for an explanation.',
    'resolved'=>'Completed investigations and cases with recorded decisions or closure.',
];
$filterSql='';
$filterParams=[];
switch ($filter) {
    case 'pending':
        $filterSql="WHERE ac.status IN ($pendingStatuses)";
        break;
    case 'escalated':
        $filterSql="WHERE ac.status='ESCALATED'";
        break;
    case 'staff':
        $filterSql="WHERE (ac.reporting_role='staff' OR ac.case_type='STAFF_REQUEST')
                    AND ac.status NOT IN ($resolvedStatuses)";
        break;
    case 'security':
        $filterSql="WHERE (ac.reporting_role='security' OR ac.case_type='SECURITY_REQUEST')
                    AND ac.status NOT IN ($resolvedStatuses)";
        break;
    case 'custody':
        $filterSql="WHERE ac.case_type IN ('CUSTODY_CONFLICT','TRANSFER_DISCREPANCY')
                    AND ac.status NOT IN ($resolvedStatuses)";
        break;
    case 'overdue':
        $filterSql="WHERE ac.due_at IS NOT NULL AND ac.due_at<NOW()
                    AND ac.status NOT IN ($resolvedStatuses)";
        break;
    case 'resolved':
        $filterSql="WHERE ac.status IN ($resolvedStatuses)";
        break;
}

if ($caseTableAvailable) {
    $countCases=static function(string $where) use ($pdo): int {
        return (int)$pdo->query("SELECT COUNT(*) FROM administrative_cases ac $where")->fetchColumn();
    };
    $stats['Pending Reviews']=$countCases("WHERE status IN ($pendingStatuses)");
    $stats['Escalated Cases']=$countCases("WHERE status='ESCALATED'");
    $stats['Staff Requests']=$countCases("WHERE (reporting_role='staff' OR case_type='STAFF_REQUEST')
        AND status NOT IN ($resolvedStatuses)");
    $stats['Security Requests']=$countCases("WHERE (reporting_role='security' OR case_type='SECURITY_REQUEST')
        AND status NOT IN ($resolvedStatuses)");
    $stats['Overdue Follow-ups']=$countCases("WHERE due_at IS NOT NULL AND due_at<NOW()
        AND status NOT IN ($resolvedStatuses)");
    $stats['Resolved Cases']=$countCases("WHERE status IN ($resolvedStatuses)");
    $openCustodyCases=$countCases("WHERE case_type IN ('CUSTODY_CONFLICT','TRANSFER_DISCREPANCY')
        AND status NOT IN ($resolvedStatuses)");
    $untrackedTransferIssues=(int)$pdo->query(
        "SELECT COUNT(*) FROM security_transfers st
          WHERE NULLIF(TRIM(st.discrepancy_note),'') IS NOT NULL AND st.status<>'CANCELLED'
            AND NOT EXISTS (
              SELECT 1 FROM administrative_cases ac WHERE ac.transfer_id=st.transfer_id
            )"
    )->fetchColumn();
    $stats['Custody & Transfer Issues']=$openCustodyCases+$untrackedTransferIssues;

    $caseCountStmt=$pdo->prepare("SELECT COUNT(*) FROM administrative_cases ac $filterSql");
    $caseCountStmt->execute($filterParams);
    $caseTotal=(int)$caseCountStmt->fetchColumn();
    $pages=max(1,(int)ceil($caseTotal/$perPage));
    $page=min($page,$pages);
    $offset=($page-1)*$perPage;
    $caseQuery=$pdo->prepare(
        "SELECT ac.*,
                reporter.username AS reporting_username,
                assigned.username AS assigned_username,
                lr_ref.reference_code AS lost_reference,
                fi.reference_code AS found_reference
           FROM administrative_cases ac
           LEFT JOIN users reporter ON reporter.user_id=ac.reporting_user_id
           LEFT JOIN users assigned ON assigned.user_id=ac.assigned_admin_user_id
           LEFT JOIN lost_reports lr ON lr.lost_report_id=ac.lost_report_id
           LEFT JOIN items lr_ref ON lr_ref.item_id=lr.item_id
           LEFT JOIN found_reports fr ON fr.found_report_id=ac.found_report_id
           LEFT JOIN items fi ON fi.item_id=fr.item_id
          $filterSql
          ORDER BY FIELD(ac.priority,'CRITICAL','HIGH','NORMAL','LOW'),
                   ac.status='ESCALATED' DESC,
                   ac.created_at DESC LIMIT $perPage OFFSET $offset"
    );
    $caseQuery->execute($filterParams);
    $cases=$caseQuery->fetchAll();

    if ($filter==='custody') {
        $transferIssues=$pdo->query(
            "SELECT st.transfer_id,st.status,st.discrepancy_note,st.submitted_at,st.received_at,
                    st.temporary_location,i.name AS item_name,i.reference_code,
                    fr.found_report_id,reporter.username AS transferring_username
               FROM security_transfers st
               JOIN found_reports fr ON fr.found_report_id=st.found_report_id
               JOIN items i ON i.item_id=st.item_id
               LEFT JOIN users reporter ON reporter.user_id=st.transferring_user_id
              WHERE NULLIF(TRIM(st.discrepancy_note),'') IS NOT NULL AND st.status<>'CANCELLED'
                AND NOT EXISTS (
                  SELECT 1 FROM administrative_cases ac WHERE ac.transfer_id=st.transfer_id
                )
              ORDER BY st.updated_at DESC,st.transfer_id DESC LIMIT 100"
        )->fetchAll();
    }

    $auditHistory=$pdo->query(
        "SELECT aca.action_id,aca.case_id,aca.actor_role,aca.action,aca.previous_status,aca.new_status,
                aca.old_value,aca.new_value,aca.reason,aca.created_at,
                ac.case_reference,ac.title,ac.lost_report_id,ac.found_report_id,ac.transfer_id,ac.claim_id,
                lost_item.reference_code AS lost_reference,found_item.reference_code AS found_reference,
                actor.username AS actor_username
           FROM administrative_case_actions aca
           JOIN administrative_cases ac ON ac.case_id=aca.case_id
           LEFT JOIN lost_reports lost_report ON lost_report.lost_report_id=ac.lost_report_id
           LEFT JOIN items lost_item ON lost_item.item_id=lost_report.item_id
           LEFT JOIN found_reports found_report ON found_report.found_report_id=ac.found_report_id
           LEFT JOIN items found_item ON found_item.item_id=found_report.item_id
           LEFT JOIN users actor ON actor.user_id=aca.actor_user_id
          ORDER BY aca.created_at DESC,aca.action_id DESC LIMIT 100"
    )->fetchAll();
}

$admins=$pdo->query(
    "SELECT u.user_id,u.username,u.display_name
       FROM users u JOIN roles r ON r.role_id=u.role_id
      WHERE r.role_name='admin' AND u.status='ACTIVE'
      ORDER BY u.display_name,u.username"
)->fetchAll();
$employees=$pdo->query(
    "SELECT u.user_id,u.username,u.display_name,r.role_name
       FROM users u JOIN roles r ON r.role_id=u.role_id
      WHERE r.role_name IN ('staff','security','student') AND u.status='ACTIVE'
      ORDER BY r.role_name,u.display_name,u.username"
)->fetchAll();

$selectedIdInput=$_GET['case']??null;
$preselectedClaimInput=$_GET['claim']??null;
$preselectedTransferInput=$_GET['transfer']??null;
$selectedId=filter_var(is_scalar($selectedIdInput)?$selectedIdInput:null,FILTER_VALIDATE_INT);
$preselectedClaim=filter_var(is_scalar($preselectedClaimInput)?$preselectedClaimInput:null,FILTER_VALIDATE_INT);
$preselectedTransfer=filter_var(is_scalar($preselectedTransferInput)?$preselectedTransferInput:null,FILTER_VALIDATE_INT);
if ($caseTableAvailable && $selectedId && $selectedId>0) {
    $selectedStmt=$pdo->prepare(
        "SELECT ac.*,reporter.username AS reporting_username,assigned.username AS assigned_username,
                lost_item.reference_code AS lost_reference,found_item.reference_code AS found_reference
           FROM administrative_cases ac
           LEFT JOIN users reporter ON reporter.user_id=ac.reporting_user_id
           LEFT JOIN users assigned ON assigned.user_id=ac.assigned_admin_user_id
           LEFT JOIN lost_reports lost_report ON lost_report.lost_report_id=ac.lost_report_id
           LEFT JOIN items lost_item ON lost_item.item_id=lost_report.item_id
           LEFT JOIN found_reports found_report ON found_report.found_report_id=ac.found_report_id
           LEFT JOIN items found_item ON found_item.item_id=found_report.item_id
          WHERE ac.case_id=?"
    );
    $selectedStmt->execute([(int)$selectedId]);
    $selectedCase=$selectedStmt->fetch() ?: null;
    if ($selectedCase) {
        $actionStmt=$pdo->prepare(
            "SELECT aca.*,u.username AS actor_username
               FROM administrative_case_actions aca
               LEFT JOIN users u ON u.user_id=aca.actor_user_id
              WHERE aca.case_id=? ORDER BY aca.created_at DESC,aca.action_id DESC"
        );
        $actionStmt->execute([(int)$selectedId]);
        $actions=$actionStmt->fetchAll();
    }
}

require __DIR__.'/../includes/header.php';
?>
<header class="page-header">
  <div>
    <p class="eyebrow">Admin · Administrative Oversight</p>
    <h1>Administrative Oversight &amp; Exception Management</h1>
    <p class="muted"><?= e($intro) ?></p>
  </div>
  <a class="btn btn-outline" href="#audit-history">View History</a>
</header>
<div class="grid grid-4 mb">
  <?php foreach ($stats as $label=>$count): $counterFilter=$counterFilters[$label]; ?>
    <a class="stat <?= str_contains(strtolower($label),'escalated')||str_contains(strtolower($label),'overdue') ? 'warn' : '' ?>"
       href="<?= APP_URL ?>/admin/next-stage-approval.php?filter=<?= e($counterFilter) ?>">
      <div class="n"><?= (int)$count ?></div>
      <div class="l"><?= e($label) ?></div>
    </a>
  <?php endforeach; ?>
</div>

<?php if (!$caseTableAvailable): ?>
  <section class="card">
    <h2>Oversight data migration required</h2>
    <p class="muted">Apply <code>database/migrations/20261129_administrative_exception_cases.sql</code>, then reload this page.</p>
  </section>
<?php else: ?>
<section class="card" id="case-form">
  <div class="card-head">
    <div><h2>Create Oversight Case</h2><p class="muted">Record only genuine disputes, conflicting custody, unauthorized actions, unresolved complaints, or other exceptional matters. Creating a case does not change operational records or add an approval step.</p></div>
  </div>
  <form class="js-form" data-endpoint="<?= APP_URL ?>/api/admin/administrative-cases.php" data-reload="yes" novalidate>
    <input type="hidden" name="action" value="create">
    <div class="form-grid">
      <div class="field"><label for="caseTitle">Case title</label><input id="caseTitle" name="title" required minlength="5" maxlength="160"></div>
      <div class="field"><label for="caseType">Case type</label>
        <select id="caseType" name="case_type" required>
          <option value="OTHER">Other exceptional matter</option>
          <option value="CUSTODY_CONFLICT">Conflicting custody records</option>
          <option value="TRANSFER_DISCREPANCY">Transfer discrepancy</option>
          <option value="UNAUTHORIZED_ACTION">Suspected unauthorized action</option>
          <option value="REPEATED_FAILURE">Repeated failed attempts</option>
          <option value="COMPLAINT">Unresolved complaint</option>
          <option value="STAFF_REQUEST">Staff request</option>
          <option value="SECURITY_REQUEST">Security request</option>
          <option value="ADMIN_REQUEST">Administrative intervention request</option>
        </select>
      </div>
      <div class="field"><label for="casePriority">Priority</label>
        <select id="casePriority" name="priority"><option>NORMAL</option><option>LOW</option><option>HIGH</option><option>CRITICAL</option></select>
      </div>
      <div class="field"><label for="caseReportingUser">Reporting employee or student</label>
        <select id="caseReportingUser" name="reporting_user_id"><option value="">Not specified</option><?php foreach($employees as $employee): ?><option value="<?= (int)$employee['user_id'] ?>"><?= e($employee['role_name'].' - '.($employee['display_name']?:$employee['username'])) ?></option><?php endforeach; ?></select>
      </div>
      <div class="field"><label for="caseAssignedAdmin">Assigned administrator</label>
        <select id="caseAssignedAdmin" name="assigned_admin_user_id"><option value="">Unassigned</option><?php foreach($admins as $admin): ?><option value="<?= (int)$admin['user_id'] ?>" <?= (int)$admin['user_id']===(int)$U['user_id']?'selected':'' ?>><?= e($admin['display_name']?:$admin['username']) ?></option><?php endforeach; ?></select>
      </div>
      <div class="field"><label for="caseLostId">Related Lost Report ID</label><input id="caseLostId" name="lost_report_id" type="number" min="1"></div>
      <div class="field"><label for="caseFoundId">Related Found Report ID</label><input id="caseFoundId" name="found_report_id" type="number" min="1"></div>
      <div class="field"><label for="caseTransferId">Related transfer ID</label><input id="caseTransferId" name="transfer_id" type="number" min="1" value="<?= $preselectedTransfer&&$preselectedTransfer>0?(int)$preselectedTransfer:'' ?>"></div>
      <div class="field"><label for="caseClaimId">Related claim ID</label><input id="caseClaimId" name="claim_id" type="number" min="1" value="<?= $preselectedClaim&&$preselectedClaim>0?(int)$preselectedClaim:'' ?>"></div>
      <div class="field"><label for="caseDueDate">Follow-up deadline (optional)</label><input id="caseDueDate" name="due_date" type="date"></div>
    </div>
    <div class="field"><label for="caseReason">Reason for administrative review</label><textarea id="caseReason" name="reason" required minlength="5" maxlength="500"></textarea></div>
    <button class="btn btn-primary" type="submit">Create Oversight Case</button>
  </form>
</section>

<section class="card">
  <div class="card-head">
    <div><h2><?= e($filterLabels[$filter]) ?></h2><p class="muted"><?= e($filterDescriptions[$filter]) ?></p></div>
    <span class="tiny muted"><?= (int)$caseTotal ?> case<?= $caseTotal===1?'':'s' ?></span>
  </div>
  <nav class="btn-row mb" aria-label="Administrative case sections">
    <?php foreach($filterLabels as $key=>$label): ?>
      <a class="btn <?= $filter===$key?'btn-primary':'btn-outline' ?> btn-sm"
         href="<?= APP_URL ?>/admin/next-stage-approval.php?filter=<?= e($key) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php if (!$cases): ?>
    <p class="muted">No cases currently match this section.</p>
  <?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>Case</th><th>Priority</th><th>Type</th><th>Related records</th><th>Reporter</th><th>Assigned</th><th>Status</th><th>Created</th><th>Action</th></tr></thead>
      <tbody>
      <?php foreach($cases as $case): ?>
        <tr>
          <td><strong><?= e($case['case_reference']) ?></strong><br><span class="tiny muted"><?= e($case['title']) ?></span></td>
          <td><?= status_badge($case['priority']) ?></td>
          <td><?= e(str_replace('_',' ',ucwords(strtolower($case['case_type'])))) ?></td>
          <td class="tiny muted">
            <?= $case['lost_reference']?'Lost: '.e($case['lost_reference']).'<br>':'' ?>
            <?= $case['found_reference']?'Found: '.e($case['found_reference']).'<br>':'' ?>
            <?= $case['transfer_id']?'Transfer #'.(int)$case['transfer_id'].'<br>':'' ?>
            <?= $case['claim_id']?'Claim '.e(claim_reference((int)$case['claim_id'])):($case['related_entity_type']?e($case['related_entity_type'].' #'.$case['related_entity_id']):'—') ?>
          </td>
          <td><?= e($case['reporting_username']?:($case['reporting_role']?:'Not specified')) ?></td>
          <td><?= e($case['assigned_username']?:'Unassigned') ?></td>
          <td><?= status_badge($case['status']) ?></td>
          <td class="nowrap"><?= human_date($case['created_at']) ?></td>
          <td><a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/admin/next-stage-approval.php?filter=<?= e($filter) ?>&amp;case=<?= (int)$case['case_id'] ?>#administrative-case-<?= (int)$case['case_id'] ?>">View Details</a></td>
        </tr>
      <?php endforeach;?>
      </tbody>
    </table></div>
  <?php endif;?>
</section>

<?php if ($filter==='custody' && $transferIssues): ?>
<section class="card">
  <h2>Transfer discrepancies not yet linked to an Oversight Case</h2>
  <p class="muted">These are explicitly recorded discrepancy notes, not ordinary pending transfers.</p>
  <div class="table-wrap"><table>
    <thead><tr><th>Transfer</th><th>Found item</th><th>Reported by</th><th>Submitted / received</th><th>Discrepancy</th><th>Action</th></tr></thead>
    <tbody><?php foreach($transferIssues as $issue): ?>
      <tr>
        <td>TR-<?= str_pad((string)$issue['transfer_id'],6,'0',STR_PAD_LEFT) ?><br><?= status_badge($issue['status']) ?></td>
        <td><?= e($issue['item_name']) ?><br><span class="tiny muted"><?= e($issue['reference_code']) ?></span></td>
        <td><?= e($issue['transferring_username']?:'Unknown') ?></td>
        <td><?= human_date($issue['submitted_at']) ?><br><span class="tiny muted"><?= $issue['received_at']?human_date($issue['received_at']):'Receipt not recorded' ?></span></td>
        <td><?= e($issue['discrepancy_note']) ?></td>
        <td><a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/admin/next-stage-approval.php?filter=custody&amp;transfer=<?= (int)$issue['transfer_id'] ?>#case-form">Create Case</a></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
</section>
<?php endif; ?>

<?php if ($pages>1): ?>
<div class="btn-row mt">
  <?php if ($page>1): ?><a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/admin/next-stage-approval.php?filter=<?= e($filter) ?>&amp;page=<?= $page-1 ?>">Previous</a><?php endif; ?>
  <span class="tiny muted">Page <?= $page ?> of <?= $pages ?></span>
  <?php if ($page<$pages): ?><a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/admin/next-stage-approval.php?filter=<?= e($filter) ?>&amp;page=<?= $page+1 ?>">Next</a><?php endif; ?>
</div>
<?php endif; ?>

<?php if ($selectedCase): ?>
<section class="card" id="administrative-case-<?= (int)$selectedCase['case_id'] ?>">
  <div class="card-head">
    <div><h2><?= e($selectedCase['case_reference']) ?> · <?= e($selectedCase['title']) ?></h2><p class="muted">Created <?= human_date($selectedCase['created_at']) ?> · Updated <?= human_date($selectedCase['updated_at']) ?></p></div>
    <?= status_badge($selectedCase['status']) ?>
  </div>
  <div class="grid grid-2">
    <div>
      <p><strong>Case type:</strong> <?= e(str_replace('_',' ', $selectedCase['case_type'])) ?></p>
      <p><strong>Priority:</strong> <?= status_badge($selectedCase['priority']) ?></p>
      <p><strong>Reported by:</strong> <?= e($selectedCase['reporting_username']?:($selectedCase['reporting_role']?:'Not specified')) ?></p>
      <p><strong>Assigned administrator:</strong> <?= e($selectedCase['assigned_username']?:'Unassigned') ?></p>
      <p><strong>Reason:</strong><br><?= nl2br(e($selectedCase['reason'])) ?></p>
    </div>
    <div>
      <p><strong>Related Lost Report:</strong> <?= $selectedCase['lost_reference']?e($selectedCase['lost_reference']):($selectedCase['lost_report_id']?'#'.(int)$selectedCase['lost_report_id']:'—') ?></p>
      <p><strong>Related Found Report:</strong> <?= $selectedCase['found_reference']?e($selectedCase['found_reference']):($selectedCase['found_report_id']?'#'.(int)$selectedCase['found_report_id']:'—') ?></p>
      <p><strong>Related transfer:</strong> <?= $selectedCase['transfer_id']?'TR-'.str_pad((string)$selectedCase['transfer_id'],6,'0',STR_PAD_LEFT):'—' ?></p>
      <p><strong>Related claim:</strong> <?= $selectedCase['claim_id']?e(claim_reference((int)$selectedCase['claim_id'])):'—' ?></p>
      <p><strong>Follow-up deadline:</strong> <?= $selectedCase['due_at']?human_date($selectedCase['due_at']):'Not set' ?></p>
      <p><strong>Resolution remarks:</strong><br><?= nl2br(e($selectedCase['resolution_remarks']?:'Not recorded')) ?></p>
      <p><strong>Final decision:</strong> <?= e($selectedCase['final_decision']?:'Not finalized') ?></p>
      <p><strong>Decision / resolution time:</strong> <?= $selectedCase['resolved_at']?human_date($selectedCase['resolved_at']):'—' ?></p>
    </div>
  </div>
  <a class="btn btn-outline btn-sm" href="#case-history">View History</a>

  <?php if (!in_array($selectedCase['status'],['APPROVED','REJECTED','CLOSED'],true)): ?>
  <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/admin/administrative-cases.php" data-reload="yes" novalidate>
    <input type="hidden" name="action" value="assign">
    <input type="hidden" name="case_id" value="<?= (int)$selectedCase['case_id'] ?>">
    <div class="form-grid">
      <div class="field"><label for="assignAdmin">Assign Case</label><select id="assignAdmin" name="assigned_admin_user_id" required><option value="">Select administrator</option><?php foreach($admins as $admin): ?><option value="<?= (int)$admin['user_id'] ?>" <?= (int)$admin['user_id']===(int)$selectedCase['assigned_admin_user_id']?'selected':'' ?>><?= e($admin['display_name']?:$admin['username']) ?></option><?php endforeach;?></select></div>
      <div class="field"><label for="assignmentDueDate">Follow-up deadline</label><input id="assignmentDueDate" name="due_date" type="date" value="<?= e($selectedCase['due_at']?substr((string)$selectedCase['due_at'],0,10):'') ?>"></div>
    </div>
    <div class="field"><label for="assignmentReason">Reason for assignment</label><textarea id="assignmentReason" name="reason" required minlength="5" maxlength="500"></textarea></div>
    <button class="btn btn-outline" type="submit">Assign Case</button>
  </form>
  <details class="mt">
    <summary>Record an Administrative Action</summary>
    <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/admin/administrative-cases.php" data-reload="yes" novalidate>
      <input type="hidden" name="case_id" value="<?= (int)$selectedCase['case_id'] ?>">
      <div class="field"><label for="caseAction">Action</label>
        <select id="caseAction" name="action" required>
          <option value="request_explanation">Request Explanation</option>
          <option value="escalate">Escalate Case</option>
          <option value="record_remarks">Add Administrative Note</option>
          <option value="approve_exception">Approve Administrative Exception</option>
          <option value="reject_exception">Reject Administrative Exception</option>
          <option value="return_clarification">Return for Clarification</option>
          <option value="close">Resolve Case</option>
        </select>
      </div>
      <div class="field"><label for="caseActionReason">Reason / administrative note</label>
        <textarea id="caseActionReason" name="reason" minlength="5" maxlength="500" required></textarea></div>
      <button class="btn btn-primary" type="submit">Record Action</button>
    </form>
  </details>
  <?php endif;?>

  <h3 class="mt" id="case-history">Case History</h3>
  <?php if (!$actions): ?><p class="muted">No administrative actions recorded.</p>
  <?php else: ?>
    <div class="table-wrap"><table><thead><tr><th>Time</th><th>Actor / role</th><th>Action</th><th>Changed</th><th>Reason / note</th></tr></thead><tbody>
    <?php foreach($actions as $action): ?><tr><td class="nowrap"><?= human_date($action['created_at']) ?></td><td><?= e($action['actor_username']?:'System') ?><br><span class="tiny muted"><?= e($action['actor_role']) ?></span></td><td><?= e(str_replace('_',' ',ucwords(strtolower($action['action'])))) ?></td><td><?= e($action['old_value']?:$action['previous_status']?:'—') ?> → <?= e($action['new_value']?:$action['new_status']?:'—') ?></td><td><?= e($action['reason']?:'—') ?></td></tr><?php endforeach;?>
    </tbody></table></div>
  <?php endif;?>
</section>
<?php endif;?>

<section class="card" id="audit-history">
  <div class="card-head"><div><h2>Audit History</h2><p class="muted">Administrative actions, actors, affected cases, changes, reasons, and timestamps.</p></div></div>
  <?php if (!$auditHistory): ?><p class="muted">No administrative audit actions have been recorded.</p><?php else: ?>
    <div class="table-wrap"><table><thead><tr><th>When</th><th>Actor / role</th><th>Action</th><th>Case / affected record</th><th>Change</th><th>Reason</th></tr></thead><tbody>
      <?php foreach($auditHistory as $entry): ?>
        <tr>
          <td class="nowrap"><?= human_date($entry['created_at']) ?></td>
          <td><?= e($entry['actor_username']?:'System') ?><br><span class="tiny muted"><?= e($entry['actor_role']) ?></span></td>
          <td><?= e(str_replace('_',' ',ucwords(strtolower($entry['action'])))) ?></td>
          <td><a href="<?= APP_URL ?>/admin/next-stage-approval.php?filter=all&amp;case=<?= (int)$entry['case_id'] ?>#administrative-case-<?= (int)$entry['case_id'] ?>"><?= e($entry['case_reference']) ?></a><br>
            <span class="tiny muted"><?= e($entry['title']) ?><?php if($entry['claim_id']): ?> · Claim <?= e(claim_reference((int)$entry['claim_id'])) ?><?php elseif($entry['transfer_id']): ?> · Transfer TR-<?= str_pad((string)$entry['transfer_id'],6,'0',STR_PAD_LEFT) ?><?php elseif($entry['found_report_id']): ?> · Found <?= e($entry['found_reference']?:'#'.(int)$entry['found_report_id']) ?><?php elseif($entry['lost_report_id']): ?> · Lost <?= e($entry['lost_reference']?:'#'.(int)$entry['lost_report_id']) ?><?php endif; ?></span></td>
          <td><?= e($entry['old_value']?:$entry['previous_status']?:'—') ?> → <?= e($entry['new_value']?:$entry['new_status']?:'—') ?></td>
          <td><?= e($entry['reason']?:'—') ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</section>
<?php endif;?>
<?php require __DIR__.'/../includes/footer.php'; ?>
