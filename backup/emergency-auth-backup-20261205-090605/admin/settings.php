<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../middleware/role.php';
$U = current_user();
$PAGE_TITLE = 'System Configuration';
$rows = $pdo->query("SELECT setting_key, setting_value, description FROM system_settings WHERE setting_key<>'claim_approval_authority' ORDER BY setting_key")->fetchAll();
$roles = $pdo->query("SELECT r.role_name, GROUP_CONCAT(p.permission_key ORDER BY p.permission_key SEPARATOR ', ') AS perms FROM roles r LEFT JOIN role_permissions rp ON rp.role_id=r.role_id LEFT JOIN permissions p ON p.permission_id=rp.permission_id GROUP BY r.role_id ORDER BY r.role_id")->fetchAll();
$roleCounts = $pdo->query("SELECT r.role_name, COUNT(u.user_id) AS account_count FROM roles r LEFT JOIN users u ON u.role_id=r.role_id GROUP BY r.role_id ORDER BY r.role_id")->fetchAll();
$storageReady = is_dir(UPLOAD_PATH) && is_readable(UPLOAD_PATH) && is_writable(UPLOAD_PATH);
require_once APP_ROOT . '/config/mail.php';
$mailConfigured = smtp_ready();
$enabled = count(array_filter($rows, static fn($r) => !in_array(strtolower((string)$r['setting_value']), ['0','false','off','disabled'], true)));
$latest = $pdo->query("SELECT a.created_at, u.username FROM audit_logs a LEFT JOIN users u ON u.user_id=a.actor_user_id WHERE a.entity_type='setting' ORDER BY a.created_at DESC LIMIT 1")->fetch();
require __DIR__ . '/../includes/header.php';
?>
<header class="page-header"><div><p class="eyebrow">Administration · Settings</p><h1>System Configuration</h1><p class="muted">Manage supported application settings, review operational health, and administer accounts and roles.</p></div><button class="btn btn-outline" id="refreshSettings" type="button">Refresh settings</button></header>
<section class="grid grid-3" aria-label="Configuration summary">
 <article class="stat"><strong class="l">Total settings</strong><p class="n"><?= count($rows) ?></p></article>
 <article class="stat"><strong class="l">Active settings</strong><p class="n"><?= $enabled ?></p></article>
 <article class="stat"><strong class="l">Disabled settings</strong><p class="n"><?= count($rows)-$enabled ?></p></article>
 <article class="stat"><strong class="l">Last updated</strong><p class="n" style="font-size:1rem"><?= $latest ? e(human_date($latest['created_at'])) : 'No changes recorded' ?></p></article>
 <article class="stat"><strong class="l">Last updated by</strong><p class="n" style="font-size:1rem"><?= $latest ? e($latest['username'] ?? 'System') : '—' ?></p></article>
</section>
<section class="card settings-section" id="system-configuration">
 <h2>General and security settings</h2><p class="muted">Only supported values are editable. Changes take effect through the application settings service and are recorded in the audit log.</p>
 <div class="field" style="max-width:360px"><label for="settingSearch">Search settings</label><input type="search" id="settingSearch" placeholder="Search by name or purpose"></div>
 <div class="table-wrap"><table class="settings-table"><thead><tr><th>Setting</th><th>Purpose</th><th>Current value</th><th>History</th></tr></thead><tbody id="settingsBody">
 <?php foreach ($rows as $row): $key=(string)$row['setting_key']; $ranges=['session_timeout_minutes'=>[5,240],'match_threshold'=>[0,100],'max_upload_mb'=>[1,4],'login_max_attempts'=>[3,10],'login_lockout_minutes'=>[5,60],'unclaimed_days'=>[1,3650],'match_weight_name_description'=>[0,100],'match_weight_category'=>[0,100],'match_weight_brand_model'=>[0,100],'match_weight_color'=>[0,100],'match_weight_location'=>[0,100],'match_weight_date'=>[0,100],'match_weight_unique_marks'=>[0,100]]; ?>
 <tr data-setting-row data-search="<?= e(strtolower($key.' '.$row['description'])) ?>"><td class="nowrap"><?= e(ucwords(str_replace('_',' ',$key))) ?></td><td class="tiny muted"><?= e($row['description']) ?></td><td><form class="js-form settings-value-cell" data-endpoint="<?= e(APP_URL) ?>/api/admin/manage.php" data-reset="no" novalidate><input type="hidden" name="action" value="setting_save"><input type="hidden" name="setting_key" value="<?= e($key) ?>">
 <?php if ($key==='claim_approval_authority'): ?><select name="setting_value" aria-label="Claim Approval Authority"><option value="OFFICE_A_ONLY"<?= $row['setting_value']==='OFFICE_A_ONLY'?' selected':'' ?>>Staff Only (default)</option><option value="ADMIN_EMERGENCY_OVERRIDE"<?= $row['setting_value']==='ADMIN_EMERGENCY_OVERRIDE'?' selected':'' ?>>Staff Primary, Admin Emergency Override</option><option value="AUTHORIZED_ADMIN_AND_OFFICE_A"<?= $row['setting_value']==='AUTHORIZED_ADMIN_AND_OFFICE_A'?' selected':'' ?>>Authorized Admin and Staff</option></select><input name="reason" maxlength="255" minlength="5" placeholder="Reason required to change authority" aria-label="Reason for changing approval authority">
 <?php elseif ($key==='default_theme'): ?><select name="setting_value" aria-label="Default theme"><option value="light"<?= $row['setting_value']==='light'?' selected':'' ?>>Light</option><option value="dark"<?= $row['setting_value']==='dark'?' selected':'' ?>>Dark</option></select>
 <?php elseif(isset($ranges[$key])): ?><input type="number" name="setting_value" value="<?= e($key === 'max_upload_mb' ? (string)upload_size_limit_mb() : $row['setting_value']) ?>" min="<?= $ranges[$key][0] ?>" max="<?= $ranges[$key][1] ?>" step="1" required aria-label="<?= e(str_replace('_',' ',$key)) ?>">
 <?php elseif($key==='campus_help_email'): ?><input type="email" name="setting_value" value="<?= e($row['setting_value']) ?>" maxlength="120" required aria-label="Campus help email">
 <?php else: ?><input type="text" name="setting_value" value="<?= e($row['setting_value']) ?>" required aria-label="<?= e(str_replace('_',' ',$key)) ?>"><?php endif; ?>
 <button class="btn btn-outline btn-sm" type="submit">Save</button><button class="btn btn-link btn-sm" type="reset">Cancel</button></form></td><td><button class="btn btn-outline btn-sm" type="button" data-setting-history="<?= e($key) ?>">View history</button></td></tr>
 <?php endforeach; ?></tbody></table></div>
</section>
<section class="card settings-section" id="system-status"><div class="btn-row" style="justify-content:space-between"><div><h2>System status</h2><p class="muted">Live diagnostics run read-only checks and record the result.</p></div><div class="btn-row"><button class="btn btn-primary" type="button" id="runHealth">Run health check</button><button class="btn btn-outline" type="button" id="runSmtpTest">Send SMTP test email</button><button class="btn btn-outline" type="button" id="exportHealth">Export report</button></div></div><div id="healthResults" class="grid grid-3" aria-live="polite"><p class="muted">Run a health check to view current application, database, PHP, and storage results.</p></div><p id="healthChecked" class="tiny muted"></p></section>
<section class="card settings-section" id="system-accounts"><h2>Accounts and roles</h2><p class="muted">Manage users, account status, and supported role assignments.</p><div class="settings-admin-links"><a class="btn btn-outline" href="<?= e(portal_context_url(APP_URL.'/admin/users.php',$portalContext)) ?>">Manage accounts</a><a class="btn btn-outline" href="<?= e(portal_context_url(APP_URL.'/admin/audit-logs.php',$portalContext)) ?>">Review audit logs</a></div><div class="grid grid-2"><div class="table-wrap"><table><thead><tr><th>Role</th><th>Accounts</th></tr></thead><tbody><?php foreach($roleCounts as $r): ?><tr><td><?= e(role_display_label((string)$r['role_name'])) ?></td><td><?= (int)$r['account_count'] ?></td></tr><?php endforeach; ?></tbody></table></div><div class="table-wrap"><table><thead><tr><th>Role</th><th>Permissions</th></tr></thead><tbody><?php foreach($roles as $r): ?><tr><td><?= e(role_display_label((string)$r['role_name'])) ?></td><td class="tiny"><?= e($r['perms'] ?: 'No permissions assigned') ?></td></tr><?php endforeach; ?></tbody></table></div></div></section>
<dialog id="settingsHistory"><form method="dialog"><div class="btn-row" style="justify-content:space-between"><h2>Configuration history</h2><button class="btn btn-outline btn-sm">Close</button></div></form><div id="settingsHistoryBody"></div></dialog>
<script>window.ADMIN_DIAGNOSTICS={url:<?= json_encode(APP_URL.'/api/admin/diagnostics.php?portal=admin') ?>,manageUrl:<?= json_encode(APP_URL.'/api/admin/manage.php?portal=admin') ?>,csrf:<?= json_encode(csrf_token()) ?>};</script><script src="<?= APP_URL ?>/assets/js/admin-settings.js?v=<?= filemtime(APP_ROOT.'/assets/js/admin-settings.js') ?>"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
