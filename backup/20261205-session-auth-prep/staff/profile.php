<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['security'];
require_once __DIR__ . '/../middleware/role.php';
$U = current_user();
$PAGE_TITLE = 'Account security';
require __DIR__ . '/../includes/header.php';
?>
<section class="card">
  <h2>Staff account</h2>
  <table>
    <tr><th>Name</th><td><?= e(display_name($U)) ?></td></tr>
    <tr><th>Email address</th><td><?= e($U['email']) ?></td></tr>
    <tr><th>Role</th><td>Campus Security Staff · Campus Security Office</td></tr>
    <tr><th>Account status</th><td><?= status_badge($U['status']) ?></td></tr>
  </table>
</section>

<section class="card">
  <h2>Account security and password</h2>
  <p class="muted">Change only your own staff account password. Your role and other accounts will not be affected.</p>
  <form class="js-form" data-endpoint="<?= APP_URL ?>/api/auth/password.php" novalidate>
    <div class="field"><label for="current_password">Current password</label>
      <div class="pw-wrap"><input type="password" id="current_password" name="current_password" required autocomplete="current-password">
        <button type="button" class="pw-toggle" data-target="current_password">Show</button></div></div>
    <div class="field"><label for="new_password">New password</label>
      <div class="pw-wrap"><input type="password" id="new_password" name="new_password" required data-minlength="12" autocomplete="new-password">
        <button type="button" class="pw-toggle" data-target="new_password">Show</button></div></div>
    <div class="field"><label for="confirm_password">Confirm new password</label>
      <div class="pw-wrap"><input type="password" id="confirm_password" name="confirm_password" required data-match="#new_password" autocomplete="new-password">
        <button type="button" class="pw-toggle" data-target="confirm_password">Show</button></div></div>
    <p class="hint">Use 12–72 characters with uppercase and lowercase letters, a number, and a special character.</p>
    <button class="btn btn-secondary" type="submit">Change Password</button>
  </form>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
