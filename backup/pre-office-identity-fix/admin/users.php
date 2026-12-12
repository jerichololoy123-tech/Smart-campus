<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'User management';
$U = current_user();

$role = $_GET['role'] ?? '';
$sql = "SELECT u.user_id, u.username, u.email, u.status, u.last_login_at, u.created_at, r.role_name,
               s.student_number, s.first_name, s.last_name, s.program, s.year_level, s.status AS student_status,
               ci.campus_id, ci.id_number, ci.status AS id_status, ci.expiry_date
          FROM users u
          JOIN roles r ON r.role_id = u.role_id
          LEFT JOIN students s ON s.user_id = u.user_id
          LEFT JOIN campus_ids ci ON ci.student_id = s.student_id AND ci.status <> 'REPLACED'
         WHERE 1=1";
$params = [];
if (in_array($role, ['student','staff','office_a','admin'], true)) { $sql .= " AND r.role_name = ?"; $params[] = $role; }
$sql .= " GROUP BY u.user_id ORDER BY r.role_name, u.created_at DESC LIMIT 300";
$stmt = $pdo->prepare($sql); $stmt->execute($params);
$rows = $stmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <div class="btn-row">
    <?php foreach (['' => 'Everyone', 'student' => 'Students', 'staff' => 'Office B', 'office_a' => 'Office A', 'admin' => 'Admins'] as $k => $label): ?>
      <a class="btn <?= $role === $k ? 'btn-primary' : 'btn-outline' ?> btn-sm" href="?role=<?= $k ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </div>
  <div class="field mt" style="max-width:340px"><label for="quick">Search</label>
    <input type="search" id="quick" data-filter-target="#usersBody tr" placeholder="Name, email, student number"></div>
  <p class="tiny muted">Role and account changes are written to the audit log with your name on them.</p>
</div>

<div class="card">
  <div class="table-wrap"><table>
    <thead><tr><th>Account</th><th>Student record</th><th>Campus ID</th><th>Role</th><th>Status</th><th>Last login</th><th>Actions</th></tr></thead>
    <tbody id="usersBody">
    <?php if (!$rows): ?>
      <tr><td colspan="7"><p class="muted table-empty">No accounts match this role filter.</p></td></tr>
    <?php else: foreach ($rows as $r): ?>
      <tr>
        <td><?= e($r['username']) ?><br><span class="tiny muted"><?= e($r['email']) ?></span></td>
        <td><?= $r['student_number'] ? e($r['first_name'] . ' ' . $r['last_name']) . '<br><span class="tiny muted">' . e($r['student_number']) . ' · ' . e($r['program']) . '</span>' : '—' ?></td>
        <td><?= $r['id_number'] ? e($r['id_number']) . ' ' . status_badge($r['id_status']) : '—' ?></td>
        <td><?= e($r['role_name']) ?></td>
        <td><?= status_badge($r['status']) ?></td>
        <td class="nowrap tiny"><?= $r['last_login_at'] ? human_date($r['last_login_at']) : 'never' ?></td>
        <td class="right nowrap">
          <?php if ((int)$r['user_id'] !== (int)$U['user_id']): ?>
            <button class="btn btn-outline btn-sm" data-modal="roleModal"
              data-fill='<?= e(json_encode(["user_id"=>(string)$r['user_id'],"who"=>$r['username'],"role_name"=>$r['role_name']])) ?>'>Role</button>
            <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/admin/manage.php"
              data-payload='<?= e(json_encode(["action"=>"user_status","user_id"=>(int)$r['user_id'],"status"=>$r['status'] === 'ACTIVE' ? 'DISABLED' : 'ACTIVE'])) ?>'
              data-confirm="<?= $r['status'] === 'ACTIVE' ? 'Disable this account?' : 'Re-enable this account?' ?>">
              <?= $r['status'] === 'ACTIVE' ? 'Disable' : 'Enable' ?></button>
          <?php endif; ?>
          <?php if ($r['campus_id']): ?>
            <button class="btn btn-outline btn-sm" data-post="<?= APP_URL ?>/api/admin/manage.php"
              data-payload='<?= e(json_encode(["action"=>"campus_id_status","campus_id"=>(int)$r['campus_id'],"status"=>$r['id_status'] === 'ACTIVE' ? 'BLOCKED' : 'ACTIVE'])) ?>'
              data-confirm="Change the campus ID status?"><?= $r['id_status'] === 'ACTIVE' ? 'Block ID' : 'Unblock ID' ?></button>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody></table></div>
</div>

<div class="modal" id="roleModal" hidden role="dialog" aria-modal="true" aria-labelledby="roTitle">
  <h2 id="roTitle">Change role</h2>
  <p class="muted">Account: <strong data-fill="who"></strong></p>
  <form class="js-form" data-endpoint="<?= APP_URL ?>/api/admin/manage.php" data-reload="yes" novalidate>
    <input type="hidden" name="action" value="user_role">
    <input type="hidden" name="user_id" data-value="user_id">
    <div class="field"><label for="role_name">New role</label>
      <select id="role_name" name="role_name" data-value="role_name">
        <option value="student">Student</option><option value="staff">Staff</option><option value="admin">Admin</option>
        <option value="office_a">Office A</option>
      </select>
      <span class="hint">Office A reviews claims, Office B handles identity and handover, and Admin retains system oversight.</span></div>
    <div class="modal-actions">
      <button class="btn btn-outline" type="button" data-close-modal>Cancel</button>
      <button class="btn btn-primary" type="submit">Save role</button>
    </div>
  </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
