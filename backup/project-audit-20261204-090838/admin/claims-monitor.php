<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['admin']; require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE='Claims monitoring';
$status=strtoupper(trim((string)($_GET['status']??'OPEN')));
$priority=strtoupper(trim((string)($_GET['priority']??'ALL')));
$processing=strtoupper(trim((string)($_GET['processing']??'ALL')));
$stage=strtoupper(trim((string)($_GET['stage']??'ALL')));
$validStatuses=['OPEN','PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE','REJECTED','COMPLETED','RELEASED','WITHDRAWN','ON_HOLD','ALL'];
if(!in_array($status,$validStatuses,true))$status='OPEN';
if(!in_array($priority,['ALL','EXPRESS','REGULAR'],true))$priority='ALL';
if(!in_array($processing,['ALL','CRITICAL','EXPRESS','HIGH','NORMAL'],true))$processing='ALL';
if(!in_array($stage,['ALL','READY_DECISION','AWAITING_ADMIN','AWAITING_HANDOVER','FORWARDED','READY_COLLECTION','VERIFYING','URGENT'],true))$stage='ALL';
$search=mb_substr(trim((string)($_GET['q']??'')),0,100);
$page=min(10000,max(1,(int)($_GET['page']??1))); $perPage=50;
$conditions=[];$params=[];
if($status==='OPEN')$conditions[]="c.status IN ('PENDING','UNDER_REVIEW','MORE_INFO')";
elseif($status==='ON_HOLD')$conditions[]="ht.status='ON_HOLD'";
elseif($status!=='ALL'){$conditions[]='c.status=?';$params[]=$status;}
if($priority!=='ALL'){$conditions[]='c.collection_priority=?';$params[]=$priority;}
if($processing!=='ALL'){$conditions[]='c.processing_priority=?';$params[]=$processing;}
if($stage==='READY_DECISION')$conditions[]="c.status IN ('PENDING','UNDER_REVIEW','MORE_INFO') AND c.ownership_assessment='SUFFICIENT'";
elseif($stage==='AWAITING_HANDOVER')$conditions[]="c.status IN ('READY_FOR_RELEASE','APPROVED') AND ht.task_id IS NULL";
elseif($stage==='FORWARDED')$conditions[]='ht.received_at IS NOT NULL';
elseif($stage==='AWAITING_ADMIN')$conditions[]="c.admin_approval_status='AWAITING_APPROVAL'";
elseif($stage==='READY_COLLECTION')$conditions[]="ht.status='READY_FOR_COLLECTION'";
elseif($stage==='VERIFYING')$conditions[]="ht.status='IN_COLLECTION' AND NOT EXISTS (SELECT 1 FROM release_transactions rz WHERE rz.claim_id=c.claim_id)";
elseif($stage==='URGENT')$conditions[]="c.processing_priority IN ('CRITICAL','EXPRESS')";
if($search!==''){$conditions[]="(i.name LIKE ? OR i.reference_code LIKE ? OR s.student_number LIKE ? OR s.first_name LIKE ? OR s.last_name LIKE ? OR CAST(c.claim_id AS CHAR) LIKE ? OR CAST(ht.task_id AS CHAR) LIKE ?)";$like='%'.$search.'%';array_push($params,$like,$like,$like,$like,$like,$like,$like);}
$where=$conditions?'WHERE '.implode(' AND ',$conditions):'';
$count=$pdo->prepare("SELECT COUNT(*) FROM claims c JOIN found_reports fr ON fr.found_report_id=c.found_report_id JOIN items i ON i.item_id=fr.item_id JOIN students s ON s.user_id=c.claimant_user_id LEFT JOIN handover_tasks ht ON ht.claim_id=c.claim_id $where");
$count->execute($params); $total=(int)$count->fetchColumn(); $pages=max(1,(int)ceil($total/$perPage)); $page=min($page,$pages); $offset=($page-1)*$perPage;
$q=$pdo->query("SELECT COUNT(*) AS total,
  SUM(c.status IN ('PENDING','UNDER_REVIEW','MORE_INFO')) AS open_count,
  SUM(c.status='PENDING') AS pending_count,SUM(c.status='UNDER_REVIEW') AS review_count,
  SUM(c.status='MORE_INFO') AS evidence_count,SUM(c.status IN ('READY_FOR_RELEASE','APPROVED')) AS approved_count,
  SUM(c.status='REJECTED') AS rejected_count,SUM(c.collection_priority='EXPRESS') AS student_express_count,
  SUM(c.processing_priority IN ('CRITICAL','EXPRESS')) AS urgent_count,
  SUM(c.ownership_assessment='SUFFICIENT' AND c.status IN ('PENDING','UNDER_REVIEW','MORE_INFO')) AS ready_decision_count,
  SUM(c.status IN ('READY_FOR_RELEASE','APPROVED') AND ht.task_id IS NULL) AS awaiting_handover_count,
  SUM(ht.received_at IS NOT NULL) AS forwarded_count,SUM(c.admin_approval_status='AWAITING_APPROVAL') AS awaiting_admin_count,
  SUM(ht.status='READY_FOR_COLLECTION') AS ready_collection_count,
  SUM(ht.status='IN_COLLECTION' AND NOT EXISTS(SELECT 1 FROM release_transactions rz WHERE rz.claim_id=c.claim_id)) AS verifying_count,
  SUM(c.status='COMPLETED' OR c.status='RELEASED') AS completed_count,
  SUM(ht.status='ON_HOLD') AS hold_count FROM claims c LEFT JOIN handover_tasks ht ON ht.claim_id=c.claim_id");
$stats=$q->fetch();
$stmt=$pdo->prepare("SELECT c.claim_id,c.status,c.created_at,c.reviewed_at,c.decision_reason,c.collection_priority,c.processing_priority,c.collection_preference,c.evidence_notes,c.ownership_assessment,
          i.name AS item_name,i.reference_code,s.first_name,s.last_name,s.student_number,
          reviewer.username AS reviewed_by,ht.task_id,ht.status AS handover_status,
          (SELECT ha.scheduled_at FROM handover_appointments ha WHERE ha.task_id=ht.task_id ORDER BY ha.appointment_id DESC LIMIT 1) AS appointment_at,
          (SELECT cr.status FROM collection_requests cr WHERE cr.task_id=ht.task_id ORDER BY cr.request_id DESC LIMIT 1) AS walkin_status,
          (SELECT cr.request_code FROM collection_requests cr WHERE cr.task_id=ht.task_id ORDER BY cr.request_id DESC LIMIT 1) AS walkin_reference,
          rt.release_id,rt.released_at
     FROM claims c JOIN found_reports fr ON fr.found_report_id=c.found_report_id JOIN items i ON i.item_id=fr.item_id JOIN students s ON s.user_id=c.claimant_user_id
     LEFT JOIN users reviewer ON reviewer.user_id=c.reviewed_by LEFT JOIN handover_tasks ht ON ht.claim_id=c.claim_id LEFT JOIN release_transactions rt ON rt.claim_id=c.claim_id
    $where ORDER BY CASE c.processing_priority WHEN 'CRITICAL' THEN 0 WHEN 'EXPRESS' THEN 1 WHEN 'HIGH' THEN 2 ELSE 3 END,
       CASE c.collection_priority WHEN 'EXPRESS' THEN 0 ELSE 1 END,c.created_at ASC LIMIT $perPage OFFSET $offset");
$stmt->execute($params);$claims=$stmt->fetchAll();
require __DIR__.'/../includes/header.php';
?>
<header class="page-header"><div><p class="eyebrow">Admin · Workflow oversight</p><h1>Claims monitoring</h1><p class="muted">One shared claim record connects Staff ownership decisions, Campus Security collection, student tracking, and return history.</p></div><div class="btn-row"><a class="btn btn-outline" href="<?= APP_URL ?>/admin/settings.php#system-configuration">Workflow control</a><a class="btn btn-outline" href="<?= APP_URL ?>/admin/return-schedule.php">Return schedule</a></div></header>
<section class="grid grid-3" aria-label="Claim statistics">
<?php foreach([['All claims','total','status','ALL'],['Awaiting Staff','open_count','status','OPEN'],['Pending','pending_count','status','PENDING'],['Under review','review_count','status','UNDER_REVIEW'],['Awaiting evidence','evidence_count','status','MORE_INFO'],['Ready for decision','ready_decision_count','stage','READY_DECISION'],['Staff approved','approved_count','status','READY_FOR_RELEASE'],['Rejected','rejected_count','status','REJECTED'],['Student Express requests','student_express_count','priority','EXPRESS'],['Critical or Express priority','urgent_count','stage','URGENT'],['Awaiting handover','awaiting_handover_count','stage','AWAITING_HANDOVER'],['Forwarded to Campus Security','forwarded_count','stage','FORWARDED'],['Legacy approval flags','awaiting_admin_count','stage','AWAITING_ADMIN'],['Ready for Collection','ready_collection_count','stage','READY_COLLECTION'],['Awaiting physical verification','verifying_count','stage','VERIFYING'],['Completed returns','completed_count','status','COMPLETED'],['Claims on hold','hold_count','status','ON_HOLD']] as [$label,$key,$filterKey,$filterValue]): $linkFilters=$filterKey==='status'?['status'=>$filterValue]:['status'=>'ALL',$filterKey=>$filterValue]; $url=APP_URL.'/admin/claims-monitor.php?'.http_build_query($linkFilters); ?>
 <a class="stat" href="<?= e($url) ?>"><strong class="l"><?= e($label) ?></strong><p class="n"><?= (int)($stats[$key]??0) ?></p></a>
<?php endforeach; ?></section>
<section class="card"><div class="card-head"><div><h2>Claim queue</h2><p class="muted">Staff A makes ownership decisions. Campus Security processes approved handovers; Administrative Oversight handles exceptional cases separately.</p></div><button class="btn btn-outline btn-sm" type="button" onclick="location.reload()">Refresh</button></div>
<form method="get" class="form-grid"><div class="field"><label for="claim-status">Claim status</label><select id="claim-status" name="status"><?php foreach(['OPEN'=>'Needs review','PENDING'=>'Pending','UNDER_REVIEW'=>'Under review','MORE_INFO'=>'More information','READY_FOR_RELEASE'=>'Approved / Campus Security','REJECTED'=>'Rejected','COMPLETED'=>'Completed','RELEASED'=>'Released','ON_HOLD'=>'On hold','WITHDRAWN'=>'Withdrawn','ALL'=>'All statuses'] as $v=>$label): ?><option value="<?= e($v) ?>"<?= $status===$v?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div><input type="hidden" name="stage" value="<?= e($stage) ?>">
<div class="field"><label for="claim-priority">Student request</label><select id="claim-priority" name="priority"><option value="ALL">All requests</option><option value="EXPRESS"<?= $priority==='EXPRESS'?' selected':'' ?>>Express collection</option><option value="REGULAR"<?= $priority==='REGULAR'?' selected':'' ?>>Regular collection</option></select></div>
<div class="field"><label for="processing-priority">Internal priority</label><select id="processing-priority" name="processing"><option value="ALL">All priorities</option><?php foreach(['CRITICAL','EXPRESS','HIGH','NORMAL'] as $v): ?><option value="<?= $v ?>"<?= $processing===$v?' selected':'' ?>><?= e(ucfirst(strtolower($v))) ?></option><?php endforeach; ?></select></div>
<div class="field"><label for="claim-q">Search claim, student, item, handover</label><input id="claim-q" name="q" maxlength="100" value="<?= e($search) ?>"></div><div class="field" style="align-self:end"><div class="btn-row"><button class="btn btn-primary" type="submit">Apply filters</button><a class="btn btn-outline" href="<?= APP_URL ?>/admin/claims-monitor.php">Reset</a></div></div></form>
<p class="tiny muted"><?= $total ?> claim<?= $total===1?'':'s' ?> match these filters.</p>
<?php if(!$claims): ?><div class="empty"><h3>No claims in this view</h3><p class="muted">New claims appear here when students submit them.</p></div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Claim / priority</th><th>Student</th><th>Item</th><th>Submitted</th><th>Review / decision</th><th>Handover</th><th>Appointment history / collection</th><th>Return</th><th>Actions</th></tr></thead><tbody>
<?php foreach($claims as $c): $active=in_array($c['status'],['PENDING','UNDER_REVIEW','MORE_INFO'],true); ?><tr>
<td><a href="<?= APP_URL ?>/admin/claim-details.php?claim_id=<?= (int)$c['claim_id'] ?>"><?= e(claim_reference((int)$c['claim_id'])) ?></a><br><span class="badge <?= $c['processing_priority']==='CRITICAL'?'badge-danger':($c['processing_priority']==='NORMAL'?'badge-muted':'badge-warn') ?>"><?= e($c['processing_priority']) ?></span><?php if($c['collection_priority']==='EXPRESS'): ?><br><span class="badge badge-info">STUDENT EXPRESS</span><?php endif; ?></td>
<td><?= e($c['first_name'].' '.$c['last_name']) ?><br><span class="tiny muted"><?= e($c['student_number']) ?></span></td><td><?= e($c['item_name']) ?><br><span class="tiny muted"><?= e($c['reference_code']) ?> · <?= e(ucwords(strtolower(str_replace('_',' ',$c['collection_preference']?:'not selected')))) ?></span></td>
<td class="nowrap"><?= human_date($c['created_at']) ?></td><td><?= status_badge($c['status']) ?><?php if($c['reviewed_at']): ?><br><span class="tiny muted"><?= human_date($c['reviewed_at']) ?> · <?= e($c['reviewed_by']?:'Officer') ?></span><?php endif; ?></td>
<td><?= $c['task_id']?'HO-'.str_pad((string)$c['task_id'],6,'0',STR_PAD_LEFT).' · '.e($c['handover_status']):'Not created' ?></td><td><?= $c['appointment_at']?human_date($c['appointment_at']):($c['walkin_status']?'Walk-in '.e($c['walkin_status']).' · '.e($c['walkin_reference']):'No appointment needed') ?></td><td><?= $c['release_id']?'REL-'.str_pad((string)$c['release_id'],6,'0',STR_PAD_LEFT).' · '.human_date($c['released_at']):'Not returned' ?></td>
<td><div class="btn-row"><a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/admin/claim-details.php?claim_id=<?= (int)$c['claim_id'] ?>">View details and actions</a>
<?php if($active): ?><form class="js-form" data-endpoint="<?= APP_URL ?>/api/admin/claim-workflow.php" data-reload="yes" novalidate><input type="hidden" name="claim_id" value="<?= (int)$c['claim_id'] ?>"><input type="hidden" name="action" value="SET_PRIORITY"><select name="priority" aria-label="Set internal priority"><option value="NORMAL">Normal</option><option value="HIGH">High</option><option value="EXPRESS">Express</option><option value="CRITICAL">Critical</option></select><input name="reason" required minlength="5" maxlength="255" placeholder="Reason"><button class="btn btn-outline btn-sm" type="submit">Set priority</button></form>
<form class="js-form" data-endpoint="<?= APP_URL ?>/api/admin/claim-workflow.php" data-reload="yes" novalidate><input type="hidden" name="claim_id" value="<?= (int)$c['claim_id'] ?>"><input type="hidden" name="action" value="REQUEST_EXPEDITED_REVIEW"><input name="reason" required minlength="5" maxlength="255" placeholder="Why expedite?"><button class="btn btn-primary btn-sm" type="submit">Request Staff review</button></form>
<?php endif; ?></div></td></tr><?php endforeach; ?></tbody></table></div><?php if($pages>1): $query=$_GET; ?><div class="btn-row mt"><?php if($page>1): $query['page']=$page-1; ?><a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/admin/claims-monitor.php?<?= e(http_build_query($query)) ?>">Previous</a><?php endif; ?><span class="tiny muted">Page <?= $page ?> of <?= $pages ?></span><?php if($page<$pages): $query['page']=$page+1; ?><a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/admin/claims-monitor.php?<?= e(http_build_query($query)) ?>">Next</a><?php endif; ?></div><?php endif; ?><?php endif; ?></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
