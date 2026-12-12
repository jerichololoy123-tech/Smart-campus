<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['office_a', 'admin'];
require_once __DIR__ . '/../middleware/role.php';
if (!user_has_permission('claim.review')) {
    http_response_code(403);
    require __DIR__ . '/../includes/denied.php';
    exit;
}
$U = current_user();
$PAGE_TITLE = 'Office A — Lost & Found';
$openClaims = (int)$pdo->query(
    "SELECT COUNT(*) FROM claims WHERE status IN ('PENDING','UNDER_REVIEW','MORE_INFO')"
)->fetchColumn();
$openConversations = (int)$pdo->query(
    "SELECT COUNT(*) FROM conversations WHERE office_key='office_a' AND status IN ('OPEN','PENDING','ESCALATED')"
)->fetchColumn();
require __DIR__ . '/../includes/header.php';
?>
<?php require __DIR__ . '/../includes/analytics-panel.php'; ?>
<div class="grid grid-2 mb">
  <div class="stat warn"><div class="n"><?= $openClaims ?></div><div class="l">Claims needing review</div></div>
  <div class="stat accent"><div class="n"><?= $openConversations ?></div><div class="l">Open Office A conversations</div></div>
</div>
<section class="card">
  <h1>Office A workspace</h1>
  <p class="muted">Review ownership claims and respond to Lost &amp; Found support conversations. Official claim decisions remain in the claim workflow.</p>
  <div class="btn-row">
    <a class="btn btn-primary" href="<?= e(portal_context_url(APP_URL . '/office-a/messages.php', 'office_a')) ?>">Open inbox</a>
    <a class="btn btn-outline" href="<?= e(portal_context_url(APP_URL . '/admin/claims.php', 'office_a')) ?>">Review claims</a>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
