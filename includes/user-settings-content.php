<?php
if (!defined('SMART_CAMPUS')) { http_response_code(403); exit('Forbidden'); }
$settingsUserId = (int)$U['user_id'];
$settingsRole = (string)$U['role_name'];
$settingsCategories = notification_preference_categories($settingsRole);
$settingsProfileStmt = $pdo->prepare('SELECT created_at FROM users WHERE user_id = ?');
$settingsProfileStmt->execute([$settingsUserId]);
$settingsCreatedAt = $settingsProfileStmt->fetchColumn();
$pendingEmailRequest = null;
$recentSignIns = [];
if (in_array($settingsRole, ['admin','staff','security'], true)) {
  $pendingStmt = $pdo->prepare('SELECT request_id,pending_email FROM email_change_requests WHERE user_id=? AND used_at IS NULL AND expires_at>NOW() ORDER BY created_at DESC LIMIT 1');
  $pendingStmt->execute([$settingsUserId]); $pendingEmailRequest = $pendingStmt->fetch(PDO::FETCH_ASSOC) ?: null;
  $loginStmt=$pdo->prepare('SELECT attempted_at,success FROM login_attempts WHERE user_id=? ORDER BY attempted_at DESC LIMIT 10');
  $loginStmt->execute([$settingsUserId]); $recentSignIns=$loginStmt->fetchAll(PDO::FETCH_ASSOC);
}
$settingsProfileUrl = $settingsRole === 'student'
  ? APP_URL . '/student/profile.php'
  : APP_URL . '/account.php';
?>
<div class="settings-page" data-settings-root data-api="<?= e(APP_URL . '/api/user-settings.php') ?>"
  <?= $settingsRole === 'student' ? 'data-settings-single-section' : '' ?>>
  <nav class="settings-nav card" aria-label="Settings sections">
    <strong>On this page</strong>
    <a href="#settings-profile">Profile</a>
    <a href="#settings-appearance">Appearance</a>
    <a href="#settings-accessibility">Accessibility</a>
    <a href="#settings-notifications">Notifications</a>
    <a href="#settings-security">Security</a>
    <a href="#settings-privacy">Privacy</a>
    <a href="#settings-language">Language &amp; region</a>
    <?php if ($settingsRole === 'admin'): ?>
      <a href="#system-configuration">System configuration</a>
      <a href="#system-status">System status</a>
      <a href="#system-accounts">Accounts and roles</a>
    <?php endif; ?>
  </nav>

  <div class="settings-sections">
    <section class="card settings-section" id="settings-profile">
      <h2>Profile and account</h2>
      <?php if ($settingsRole === 'student'): ?>
        <p class="muted">This is a read-only account summary. Manage your student information and picture on My Profile.</p>
      <?php else: ?>
        <p class="muted">Your identity and verified account details are protected. Update supported profile information through the existing profile page.</p>
      <?php endif; ?>
      <div class="settings-profile">
        <div class="settings-profile-avatar account-avatar account-avatar-profile" aria-hidden="true">
          <span><?= e(user_initials($U)) ?></span>
          <?php if (!empty($U['profile_picture'])): ?>
            <img data-account-avatar src="<?= e(APP_URL . '/api/files/account-avatar.php') ?>" alt="">
          <?php endif; ?>
        </div>
        <dl class="settings-detail-list">
          <dt>Name</dt><dd><?= e(display_name($U)) ?></dd>
          <?php if ($settingsRole !== 'student'): ?>
            <dt>Email</dt><dd><?= e($U['email']) ?></dd>
            <dt>Email verification</dt><dd><?= !empty($U['email_verified_at']) ? 'Verified' : 'Not verified' ?></dd>
            <dt>Password last changed</dt><dd><?= !empty($U['password_changed_at']) ? e(human_date($U['password_changed_at'])) : 'Not recorded' ?></dd>
          <?php endif; ?>
          <dt>Role</dt><dd><?= e(role_display_label($settingsRole)) ?></dd>
          <?php if (!empty($U['student_number'])): ?>
            <dt>Student ID</dt><dd><?= e($U['student_number']) ?></dd>
          <?php endif; ?>
          <dt>Account status</dt><dd><?= e(ucfirst(strtolower((string)$U['status']))) ?></dd>
          <?php if ($settingsRole !== 'student' && $settingsCreatedAt): ?>
            <dt>Member since</dt><dd><?= e(human_date((string)$settingsCreatedAt)) ?></dd>
          <?php endif; ?>
        </dl>
      </div>
      <a class="btn btn-outline btn-sm" href="<?= e(portal_context_url($settingsProfileUrl, $portalContext)) ?>">
        <?= $settingsRole === 'student' ? 'Edit My Profile' : 'View account details' ?>
      </a>

      <?php if ($settingsRole === 'student'): ?>
        <p class="settings-policy-note">Your picture is read-only here; upload or remove it from My Profile.</p>
      <?php else: ?>
        <form class="js-form" data-endpoint="<?= e(APP_URL) ?>/api/account/profile.php" data-reload="yes" novalidate>
          <div class="settings-control-grid">
            <div class="field"><label for="settingsDisplayName">Complete name</label><input id="settingsDisplayName" name="display_name" maxlength="120" value="<?= e($U['account_display_name'] ?? '') ?>" required></div>
            <div class="field"><label for="settingsContactNumber">Contact number</label><input id="settingsContactNumber" name="contact_number" maxlength="30" value="<?= e($U['contact_number'] ?? '') ?>" autocomplete="tel"></div>
          </div>
          <button class="btn btn-outline btn-sm" type="submit">Save profile information</button>
        </form>
        <div class="settings-divider">
          <h3>Profile picture</h3>
          <p class="muted">Use a JPG, PNG, WEBP, or GIF image up to <?= upload_size_limit_mb() ?> MB.</p>
          <form class="js-form" data-endpoint="<?= e(APP_URL) ?>/api/account/profile-picture.php"
            data-reset="no" data-reload="yes" enctype="multipart/form-data" novalidate>
            <div class="field">
              <label for="settingsProfilePicture">Choose a new picture</label>
              <input type="file" id="settingsProfilePicture" name="profile_picture"
                accept="image/jpeg,image/png,image/webp,image/gif" required
                data-preview="settingsPicturePreview" data-allowed-types="image/jpeg,image/png,image/webp,image/gif"
                data-max-size-mb="<?= upload_size_limit_mb() ?>">
              <span class="tiny muted" data-file-name aria-live="polite"></span>
              <img class="profile-picture settings-picture-preview" id="settingsPicturePreview" alt="Preview of the selected profile picture" hidden>
              <button class="btn btn-outline btn-sm mt" type="button" data-clear-file hidden>Remove selected picture</button>
            </div>
            <button class="btn btn-primary" type="submit">Update profile picture</button>
          </form>
        </div>
      <?php endif; ?>
    </section>

    <section class="card settings-section" id="settings-appearance">
      <h2>Appearance</h2>
      <p class="muted">These preferences are saved to your account and apply in each portal you use.</p>
      <form class="settings-preferences-form" id="settingsPreferencesForm" data-settings-form>
        <div class="settings-control-grid">
          <div class="field">
            <label for="settingsTheme">Theme</label>
            <select id="settingsTheme" name="theme" data-user-preference="theme" disabled>
              <option value="system">System default</option>
              <option value="light">Light</option>
              <option value="dark">Dark</option>
            </select>
          </div>
          <div class="field">
            <label for="settingsDensity">Layout density</label>
            <select id="settingsDensity" name="layout_density" data-user-preference="layout_density" disabled>
              <option value="comfortable">Comfortable</option>
              <option value="compact">Compact</option>
            </select>
          </div>
        </div>
        <p class="settings-load-status muted" data-settings-status role="status" aria-live="polite">Loading your saved preferences…</p>
        <button class="btn btn-outline btn-sm" type="button" data-settings-retry hidden>Retry loading settings</button>
        <button class="btn btn-primary" type="submit" data-settings-save disabled>Save preferences</button>
      </form>
    </section>

    <section class="card settings-section" id="settings-accessibility">
      <h2>Accessibility</h2>
      <p class="muted">Adjust text size and motion to make the portal more comfortable to use.</p>
      <div class="settings-control-grid">
        <div class="field">
          <label for="settingsFontSize">Text size</label>
          <select id="settingsFontSize" name="font_size" form="settingsPreferencesForm"
            data-user-preference="font_size" disabled>
            <option value="normal">Default</option>
            <option value="large">Larger text</option>
          </select>
        </div>
        <label class="settings-check">
          <input type="checkbox" name="reduced_motion" form="settingsPreferencesForm"
            data-user-preference="reduced_motion" disabled>
          <span><strong>Reduce motion</strong><small>Limit animations and transitions throughout the portal.</small></span>
        </label>
      </div>
      <button class="btn btn-primary mt" type="submit" form="settingsPreferencesForm"
        data-settings-save disabled>Save accessibility preferences</button>
    </section>

    <section class="card settings-section" id="settings-notifications">
      <h2>In-app notifications</h2>
      <p class="muted">Choose which noncritical in-app updates to receive. Security and account-access alerts always remain enabled. This affects new notices; existing unread notices remain unchanged.</p>
      <fieldset class="settings-notification-options" data-notification-options disabled>
        <legend>Notification categories</legend>
        <?php foreach ($settingsCategories as $category => $label): ?>
          <label class="settings-check">
            <input type="checkbox" form="settingsPreferencesForm" data-notification-category="<?= e($category) ?>" checked disabled>
            <span><strong><?= e($label) ?></strong><small>Show new <?= e(strtolower($label)) ?> in your notification list and unread count.</small></span>
          </label>
        <?php endforeach; ?>
      </fieldset>
      <button class="btn btn-primary settings-notification-save" type="submit" form="settingsPreferencesForm" data-settings-save disabled>
        Save notification preferences
      </button>
    </section>

    <section class="card settings-section" id="settings-security">
      <h2>Security</h2>
      <p class="muted">Current email: <strong><?= e($U['email']) ?></strong> · <?= !empty($U['email_verified_at']) ? 'Verified' : 'Not verified' ?>. A new address becomes active only after verification.</p>
      <?php if (in_array($settingsRole, ['admin','staff','security'], true)): ?>
      <form class="js-form" data-endpoint="<?= e(APP_URL) ?>/api/account/email-change.php" data-reload="yes" novalidate>
        <input type="hidden" name="action" value="request_code">
        <div class="settings-control-grid">
          <div class="field"><label for="settingsNewEmail">New email address</label><input id="settingsNewEmail" type="email" name="new_email" maxlength="120" required autocomplete="email"></div>
          <div class="field"><label for="settingsConfirmEmail">Confirm new email</label><input id="settingsConfirmEmail" type="email" name="confirm_email" maxlength="120" required></div>
        </div>
        <div class="field"><label for="settingsEmailPassword">Current password</label><input id="settingsEmailPassword" type="password" name="current_password" required autocomplete="current-password"></div>
        <button class="btn btn-outline" type="submit">Send verification code</button>
      </form>
      <?php if ($pendingEmailRequest): ?>
      <p class="hint">A code is pending for <?= e($pendingEmailRequest['pending_email']) ?>.</p>
      <form class="js-form" data-endpoint="<?= e(APP_URL) ?>/api/account/email-change.php" data-reload="yes" novalidate>
        <input type="hidden" name="action" value="verify_code"><input type="hidden" name="request_id" value="<?= (int)$pendingEmailRequest['request_id'] ?>">
        <div class="field"><label for="settingsEmailCode">Six-digit verification code</label><input id="settingsEmailCode" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code"></div>
        <button class="btn btn-primary" type="submit">Verify and update email</button>
      </form>
      <?php endif; ?>
      <?php endif; ?>
      <h3>Change password</h3><p class="muted">Change only this account's password. The current password is required.</p>
      <form class="js-form settings-password-form" data-endpoint="<?= e(APP_URL) ?>/api/auth/password.php" novalidate>
        <div class="field"><label for="settingsCurrentPassword">Current password</label>
          <div class="pw-wrap"><input type="password" id="settingsCurrentPassword" name="current_password" required autocomplete="current-password">
            <button type="button" class="pw-toggle" data-target="settingsCurrentPassword">Show</button></div></div>
        <div class="settings-control-grid">
          <div class="field"><label for="settingsNewPassword">New password</label>
            <div class="pw-wrap"><input type="password" id="settingsNewPassword" name="new_password" required data-minlength="12" autocomplete="new-password">
              <button type="button" class="pw-toggle" data-target="settingsNewPassword">Show</button></div></div>
          <div class="field"><label for="settingsConfirmPassword">Confirm new password</label>
            <div class="pw-wrap"><input type="password" id="settingsConfirmPassword" name="confirm_password" required data-match="#settingsNewPassword" autocomplete="new-password">
              <button type="button" class="pw-toggle" data-target="settingsConfirmPassword">Show</button></div></div>
        </div>
        <p class="hint">Use 12–72 characters with uppercase and lowercase letters, a number, and a special character.</p>
        <button class="btn btn-secondary" type="submit">Change password</button>
      </form>
      <p class="settings-policy-note">The system signs out an inactive session after <?= (int)setting('session_timeout_minutes', '30') ?> minutes. This institutional timeout is set by an administrator.</p>
      <h3>Recent sign-in activity</h3>
      <?php if ($recentSignIns): ?><ul class="settings-activity-list"><?php foreach ($recentSignIns as $signIn): ?><li><?= e(human_date($signIn['attempted_at'])) ?> · <?= $signIn['success'] ? 'Sign-in succeeded' : 'Sign-in failed' ?></li><?php endforeach; ?></ul><?php else: ?><p class="muted">No sign-in activity is recorded for this account yet.</p><?php endif; ?>
    </section>

    <section class="card settings-section" id="settings-privacy">
      <h2>Privacy</h2>
      <?php if ($settingsRole === 'student'): ?>
        <p>Email, contact number, and section details are not shown on public student profiles. Other students can view public profile details only under the existing non-anonymous found-report rules; profile pictures can also be shown to eligible conversation participants. Authorized staff retain their existing access, and anonymous reports remain protected.</p>
        <p class="settings-policy-note">Per-account profile visibility, message-receiving, blocking, and reporting controls are not implemented, so this page does not show switches that would not work.</p>
      <?php else: ?>
        <p>Conversation access, message visibility, and protected Lost &amp; Found records follow the existing role and retention rules. This page does not offer a control that changes those permissions.</p>
      <?php endif; ?>
      <a href="<?= e(portal_context_url(APP_URL . '/' . ($area === 'staff' ? 'office-a' : $area) . '/' . ($area === 'student' ? 'chat.php' : 'messages.php'), $portalContext)) ?>">Open Messages</a>
    </section>

    <section class="card settings-section" id="settings-language">
      <h2>Language and region</h2>
      <dl class="settings-detail-list">
        <dt>Language</dt><dd>English</dd>
        <dt>Time zone</dt><dd>Asia/Manila</dd>
      </dl>
      <p class="settings-policy-note">Additional languages and per-account time-zone selection are not configured in this application.</p>
    </section>

    <?php if ($settingsRole === 'admin'): ?>
      <section class="card settings-section" id="settings-administration">
        <h2>Administration</h2>
        <p class="muted">Manage institution-wide configuration and oversight. Changes are audited; personal preferences above apply only to your own account.</p>
        <div class="settings-admin-links">
          <a class="btn btn-outline" href="<?= e(portal_context_url(APP_URL . '/admin/users.php', $portalContext)) ?>">Users and roles</a>
          <a class="btn btn-outline" href="<?= e(portal_context_url(APP_URL . '/admin/announcements.php', $portalContext)) ?>">Announcements</a>
          <a class="btn btn-outline" href="<?= e(portal_context_url(APP_URL . '/admin/audit-logs.php', $portalContext)) ?>">Audit logs</a>
        </div>
        <p class="settings-policy-note">Backup status is not recorded by this application. Use the server's approved backup process and keep backups outside the public web directory.</p>
      </section>
    <?php endif; ?>
  </div>
</div>
<script src="<?= APP_URL ?>/assets/js/settings.js?v=<?= filemtime(APP_ROOT . '/assets/js/settings.js') ?>"></script>
