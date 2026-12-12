<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'User management';
$U = current_user();
$capacity = staff_capacity_counts($pdo);
$designatedAdmin = $pdo->query("SELECT u.display_name,u.username,u.email,u.status FROM users u JOIN roles r ON r.role_id=u.role_id WHERE r.role_name='admin' ORDER BY u.user_id LIMIT 1")->fetch(PDO::FETCH_ASSOC);

$role = $_GET['role'] ?? '';
$sql = "SELECT u.user_id, u.username, u.display_name, u.email, u.email_verified_at, u.status, u.last_login_at, u.created_at, creator.username AS created_by, r.role_name,
               s.student_number, s.first_name, s.last_name, s.program, s.year_level, s.status AS student_status,
               ci.campus_id, ci.id_number, ci.status AS id_status, ci.expiry_date,
               siv.verification_status AS student_id_verification_status
          FROM users u
          JOIN roles r ON r.role_id = u.role_id
          LEFT JOIN users creator ON creator.user_id=u.created_by_user_id
          LEFT JOIN students s ON s.user_id = u.user_id
          LEFT JOIN campus_ids ci ON ci.student_id = s.student_id AND ci.status <> 'REPLACED'
          LEFT JOIN student_id_verifications siv ON siv.student_id = s.student_id
         WHERE 1=1";
$params = [];
if (in_array($role, ['student','staff','security','admin'], true)) { $sql .= " AND r.role_name = ?"; $params[] = $role; }
$sql .= " GROUP BY u.user_id ORDER BY r.role_name, u.created_at DESC LIMIT 300";
$stmt = $pdo->prepare($sql); $stmt->execute($params);
$rows = $stmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="admin-user-page">
<header class="user-page-heading">
  <div><p class="user-page-kicker">Administration <span aria-hidden="true">/</span> Accounts</p><p class="muted">Create staff accounts, review portal access, and manage account status.</p></div>
  <a class="btn btn-outline" href="<?= e(portal_context_url(APP_URL.'/admin/audit-logs.php',$portalContext)) ?>">View audit logs</a>
</header>

<section class="card user-create-card" aria-labelledby="createStaffTitle">
  <div class="user-card-heading"><div><span class="user-section-icon" aria-hidden="true">＋</span><div><h2 id="createStaffTitle">Create staff account</h2><p class="muted">Add a staff member to the Lost &amp; Found Office or Campus Security Office.</p></div></div><span class="user-security-note">Admin access is provisioned separately</span></div>
  <p class="user-capacity-count">Staff accounts: <strong><?= (int)$capacity['total'] ?> / 5</strong> <span class="muted">(Staff <?= (int)$capacity['staff'] ?> · Campus Security <?= (int)$capacity['security'] ?>; disabled accounts do not count)</span></p>
  <p class="tiny muted">Designated administrator: <?= $designatedAdmin ? e($designatedAdmin['display_name'] ?: $designatedAdmin['username']) . ' · ' . e($designatedAdmin['email']) . ' · ' . e(ucfirst(strtolower($designatedAdmin['status']))) : 'No administrator account found' ?></p>
  <form class="js-form user-create-form" data-endpoint="<?= e(APP_URL) ?>/api/admin/manage.php" data-reload="yes" novalidate>
    <input type="hidden" name="action" value="staff_create">
    <div class="field"><label for="staff_full_name">Complete name</label><input id="staff_full_name" name="full_name" maxlength="120" required autocomplete="name"></div>
    <div class="field"><label for="staff_username">Username</label><input id="staff_username" type="text" name="username" minlength="3" maxlength="60" pattern="[A-Za-z0-9_.-]{3,60}" placeholder="e.g. j.santos" required autocomplete="off"><span class="hint">3–60 letters, numbers, dots, dashes, or underscores.</span></div>
    <div class="field"><label for="staff_email">Email</label><input id="staff_email" type="email" name="email" maxlength="120" required autocomplete="off"></div>
    <div class="field"><label for="staff_contact">Contact number <span class="muted">(optional)</span></label><input id="staff_contact" type="tel" name="contact_number" maxlength="30" autocomplete="tel"></div>
    <div class="field"><label for="staff_role">Office role</label><select id="staff_role" name="role_name" required><option value="staff">Lost &amp; Found Office (Staff)</option><option value="security">Campus Security Office (Campus Security)</option></select></div>
    <div class="field"><label for="staff_password">Initial password</label><input id="staff_password" type="password" name="password" minlength="12" maxlength="72" required autocomplete="new-password"><span class="hint">12–72 characters, with uppercase and lowercase letters, a number, and a special character.</span></div>
    <div class="field"><label for="staff_password_confirm">Confirm password</label><input id="staff_password_confirm" type="password" name="password_confirm" minlength="12" maxlength="72" required autocomplete="new-password"></div>
    <div class="user-create-actions"><button class="btn btn-primary" type="submit">Create staff account</button><span class="tiny muted">Students use the registration process.</span></div>
  </form>
</section>

<section class="card user-directory-card" aria-label="Account directory">
  <div class="user-directory-heading"><div><h2>Accounts</h2><p class="muted">Browse accounts by portal role or search by name and identifier.</p></div><span class="user-result-count"><?= count($rows) ?> shown <span aria-hidden="true">·</span> up to 300</span></div>
  <nav class="user-role-filters" aria-label="Filter accounts by role">
    <?php foreach (['' => 'Everyone', 'student' => 'Students', 'security' => 'Campus Security Office', 'staff' => 'Lost & Found Office', 'admin' => 'System Administrator'] as $k => $label): ?>
      <a class="user-role-filter <?= $role === $k ? 'is-active' : '' ?>" href="?role=<?= e($k) ?>"<?= $role === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="user-search-row"><div class="field"><label for="quick">Search accounts</label><input type="search" id="quick" data-filter-target="#usersBody tr" placeholder="Name, email, or student number"></div><p class="tiny muted">Role and status changes are recorded in the audit log.</p></div>

  <div class="table-wrap user-table-wrap"><table class="admin-users-table mobile-card-table" aria-label="Accounts and roles">
    <colgroup><col class="account-column"><col class="student-column"><col class="campus-column"><col class="role-column"><col class="status-column"><col class="login-column"><col class="actions-column"></colgroup>
    <thead><tr><th>Account</th><th>Student record</th><th>Campus ID</th><th>Role</th><th>Status</th><th>Last login</th><th>Actions</th></tr></thead>
    <tbody id="usersBody">
    <?php if (!$rows): ?>
      <tr><td colspan="7"><p class="muted table-empty">No accounts match this role filter.</p></td></tr>
    <?php else: foreach ($rows as $r): ?>
      <?php
        [$accountStatusLabel, $accountStatusTone] = match ($r['status']) {
          'ACTIVE' => ['Active', 'ok'],
          'PENDING' => ['Pending verification', 'warn'],
          'SUSPENDED' => ['Suspended', 'bad'],
          'DISABLED' => ['Disabled', 'muted'],
          default => [ucfirst(strtolower((string)$r['status'])), 'muted'],
        };
      ?>
      <tr>
        <td class="account-cell" data-label="Account"><strong class="account-name"><?= e($r['display_name'] ?: $r['username']) ?></strong><span class="account-meta account-email"><?= e($r['email']) ?></span><span class="account-meta">Username: <?= e($r['username']) ?> · Email <?= $r['email_verified_at'] ? 'verified' : 'not verified' ?></span><span class="account-meta">Added <?= human_date($r['created_at']) ?></span></td>
        <td class="student-cell" data-label="Student record"><?php if ($r['student_number']): ?><strong class="student-name"><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?><?php if (($r['student_id_verification_status'] ?? '') === 'VERIFIED'): ?> <span class="student-verification-check" title="Verified Student" aria-label="Verified Student">✓</span><?php endif; ?></strong><span class="student-meta">Student no. <?= e($r['student_number']) ?></span><span class="student-meta"><?= e($r['program'] ?: 'Program not recorded') ?><?= $r['year_level'] ? ' · Year ' . (int)$r['year_level'] : '' ?></span><?php elseif ($r['role_name'] === 'admin'): ?>Administrator account<?php else: ?>Staff account<?php endif; ?></td>
        <td class="campus-cell" data-label="Campus ID"><?php if ($r['id_number']): ?><span><?= e($r['id_number']) ?></span><?= status_badge($r['id_status']) ?><?php elseif ($r['role_name'] === 'student'): ?>No campus ID on file<?php else: ?>Not applicable<?php endif; ?></td>
        <td data-label="Role"><span class="role-label"><?= e(role_display_label((string)$r['role_name'])) ?></span></td>
        <td data-label="Status"><span class="badge badge-<?= e($accountStatusTone) ?>"><?= e($accountStatusLabel) ?></span></td>
        <td class="login-cell" data-label="Last login"><?= $r['last_login_at'] ? human_date($r['last_login_at']) : 'Never logged in' ?></td>
        <td class="admin-actions-cell" data-label="Actions"><div class="admin-user-actions">
          <?php if ((int)$r['user_id'] !== (int)$U['user_id'] && $r['role_name'] !== 'admin'): ?>
            <button class="btn btn-outline btn-sm" data-modal="roleModal"
              data-fill='<?= e(json_encode(["user_id"=>(string)$r['user_id'],"who"=>$r['username'],"role_name"=>$r['role_name']])) ?>'>Role</button>
            <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/admin/manage.php"
              data-payload='<?= e(json_encode(["action"=>"user_status","user_id"=>(int)$r['user_id'],"status"=>$r['status'] === 'ACTIVE' ? 'DISABLED' : 'ACTIVE'])) ?>'
              data-confirm="<?= $r['status'] === 'ACTIVE' ? 'Disable this account?' : 'Re-enable this account?' ?>">
              <?= $r['status'] === 'ACTIVE' ? 'Disable' : 'Enable' ?></button>
            <?php if (in_array($r['status'], ['ACTIVE','SUSPENDED'], true)): ?>
            <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/admin/manage.php"
              data-payload='<?= e(json_encode(["action"=>"user_status","user_id"=>(int)$r['user_id'],"status"=>$r['status'] === 'ACTIVE' ? 'SUSPENDED' : 'ACTIVE'])) ?>'
              data-confirm="<?= $r['status'] === 'ACTIVE' ? 'Suspend this account?' : 'Restore this account to active status?' ?>">
              <?= $r['status'] === 'ACTIVE' ? 'Suspend' : 'Restore' ?></button>
            <?php endif; ?>
          <?php endif; ?>
          <?php if ($r['campus_id']): ?>
            <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/admin/manage.php"
              data-payload='<?= e(json_encode(["action"=>"campus_id_status","campus_id"=>(int)$r['campus_id'],"status"=>$r['id_status'] === 'ACTIVE' ? 'BLOCKED' : 'ACTIVE'])) ?>'
              data-confirm="Change the campus ID status?"><?= $r['id_status'] === 'ACTIVE' ? 'Block ID' : 'Unblock ID' ?></button>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody></table></div>
</section>

<div class="modal" id="roleModal" hidden role="dialog" aria-modal="true" aria-labelledby="roTitle">
  <h2 id="roTitle">Change role</h2>
  <p class="muted">Account: <strong data-fill="who"></strong></p>
  <form class="js-form" data-endpoint="<?= APP_URL ?>/api/admin/manage.php" data-reload="yes" novalidate>
    <input type="hidden" name="action" value="user_role">
    <input type="hidden" name="user_id" data-value="user_id">
    <div class="field"><label for="role_name">New role</label>
      <select id="role_name" name="role_name" data-value="role_name">
        <option value="student">Student</option><option value="security">Campus Security Staff</option>
        <option value="staff">Lost &amp; Found Staff</option>
      </select>
      <span class="hint">Administrator access is reserved for the designated account and cannot be assigned here.</span></div>
    <div class="modal-actions">
      <button class="btn btn-outline" type="button" data-close-modal>Cancel</button>
      <button class="btn btn-primary" type="submit">Save role</button>
    </div>
  </form>
</div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
