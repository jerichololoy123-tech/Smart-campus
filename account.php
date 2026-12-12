<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/middleware/auth.php';
$U = current_user();
if ($U['role_name'] === 'student') {
    header('Location: ' . portal_context_url(APP_URL . '/student/profile.php', app_portal_context()), true, 302);
    exit;
}
$PAGE_TITLE = 'My profile';
$roleLabel = match ($U['role_name']) {
    'student' => 'Student',
    'office_a' => 'Office A',
    'staff' => 'Office B',
    'admin' => 'Administrator',
    default => ucfirst($U['role_name']),
};
$accountAvatarUrl = APP_URL . '/api/files/account-avatar.php';
require __DIR__ . '/includes/header.php';
?>
<section class="card account-profile-card">
  <div class="account-profile-summary">
    <span class="account-avatar account-avatar-profile" aria-hidden="true">
      <span><?= e(user_initials($U)) ?></span>
      <?php if (!empty($U['profile_picture'])): ?>
        <img data-account-avatar src="<?= e($accountAvatarUrl) ?>" alt="">
      <?php endif; ?>
    </span>
    <div>
      <h2><?= e(display_name($U)) ?><?php if ($U['role_name'] === 'student' && ($U['student_id_verification_status'] ?? '') === 'VERIFIED'): ?> <span class="student-verification-check" title="Verified Student" aria-label="Verified Student">✓</span><?php endif; ?></h2>
      <p class="muted"><?= e($roleLabel) ?><?= !empty($U['student_number']) ? ' · ' . e($U['student_number']) : '' ?></p>
    </div>
  </div>
  <table>
    <tr><th>Account role</th><td><?= e($roleLabel) ?></td></tr>
    <?php if (!empty($U['student_number'])): ?>
      <tr><th>Student ID</th><td><?= e($U['student_number']) ?></td></tr>
    <?php endif; ?>
    <tr><th>Email address</th><td><?= e($U['email']) ?></td></tr>
    <tr><th>Account status</th><td><?= status_badge($U['status']) ?></td></tr>
  </table>
  <?php if ($U['role_name'] === 'student'): ?>
    <p class="mt"><a href="<?= e(portal_context_url(APP_URL . '/student/profile.php', $portalContext)) ?>">Edit academic and contact details</a></p>
  <?php endif; ?>
</section>

<section class="card" id="profile-picture">
  <h2>Profile picture</h2>
  <p class="muted">Use a JPG, PNG, WEBP, or GIF image up to the configured upload limit.</p>
  <form class="js-form" data-endpoint="<?= e(APP_URL) ?>/api/account/profile-picture.php"
    data-reset="no" data-reload="yes" enctype="multipart/form-data" novalidate>
    <div class="field">
      <label for="accountProfilePicture">Choose a new picture</label>
      <input type="file" id="accountProfilePicture" name="profile_picture"
         capture="environment"
        accept="image/jpeg,image/png,image/webp,image/gif" required
        data-preview="accountProfilePicturePreview" data-allowed-types="image/jpeg,image/png,image/webp,image/gif"
        data-max-size-mb="<?= upload_size_limit_mb() ?>">
      <span class="tiny muted" data-file-name aria-live="polite"></span>
      <img class="profile-picture" id="accountProfilePicturePreview" alt="Preview of the selected profile picture" hidden>
      <button class="btn btn-outline btn-sm mt" type="button" data-clear-file hidden>Remove selected picture</button>
    </div>
    <button class="btn btn-primary" type="submit">Update profile picture</button>
  </form>
</section>

<section class="card" id="account-settings">
  <h2>Account settings</h2>
  <p class="muted">Confirm your current password before choosing a new one.</p>
  <form class="js-form" data-endpoint="<?= e(APP_URL) ?>/api/auth/password.php" novalidate>
    <div class="field"><label for="accountCurrentPassword">Current password</label>
      <div class="pw-wrap"><input type="password" id="accountCurrentPassword" name="current_password" required autocomplete="current-password">
        <button type="button" class="pw-toggle" data-target="accountCurrentPassword">Show</button></div></div>
    <div class="field"><label for="accountNewPassword">New password</label>
      <div class="pw-wrap"><input type="password" id="accountNewPassword" name="new_password" required data-minlength="12" autocomplete="new-password">
        <button type="button" class="pw-toggle" data-target="accountNewPassword">Show</button></div></div>
    <div class="field"><label for="accountConfirmPassword">Confirm new password</label>
      <div class="pw-wrap"><input type="password" id="accountConfirmPassword" name="confirm_password" required data-match="#accountNewPassword" autocomplete="new-password">
        <button type="button" class="pw-toggle" data-target="accountConfirmPassword">Show</button></div></div>
    <p class="hint">Use 12–72 characters with uppercase and lowercase letters, a number, and a special character.</p>
    <button class="btn btn-secondary" type="submit">Change password</button>
  </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
