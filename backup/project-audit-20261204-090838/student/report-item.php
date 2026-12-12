<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Report an item';
require __DIR__ . '/../includes/header.php';
?>
<section class="card">
  <h2>Report an item</h2>
  <p class="muted">Choose what happened. Lost and found reports follow different steps so the Lost &amp; Found Office can respond correctly.</p>
</section>
<div class="grid grid-2">
  <article class="card">
    <div class="card-head"><h2>I lost an item</h2><span class="item-type item-type-lost" aria-hidden="true">LOST</span></div>
    <p>Report something you owned and lost on campus. The report can help staff and other students recognize it.</p>
    <a class="btn btn-primary" href="<?= e(portal_context_url(APP_URL . '/student/report-lost.php', 'student')) ?>">Continue to Lost Report</a>
  </article>
  <article class="card">
    <div class="card-head"><h2>I found an item</h2><span class="item-type item-type-found" aria-hidden="true">FOUND</span></div>
    <p>Report something you found on campus. After submitting the report, bring the actual item to the Lost &amp; Found Office. It is not inventory until an officer confirms receipt.</p>
    <a class="btn btn-primary" href="<?= e(portal_context_url(APP_URL . '/student/report-found.php', 'student')) ?>">Continue to Found Report</a>
  </article>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
