<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Browse lost items';
$categories = $pdo->query('SELECT category_id,name FROM categories WHERE is_active=1 ORDER BY name')->fetchAll();
$locations = $pdo->query('SELECT location_id,name FROM locations WHERE is_active=1 ORDER BY name')->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<nav class="browse-tabs" aria-label="Find items">
  <a href="<?= e(portal_context_url(APP_URL . '/student/browse-lost.php', 'student')) ?>" aria-current="page">Lost Items</a>
  <a href="<?= e(portal_context_url(APP_URL . '/student/browse.php', 'student')) ?>">Found Items</a>
</nav>
<section class="card">
  <p class="muted">Browse active lost-item reports to help reunite belongings with their owners. Browse cards show limited reporter information; item details show the active reporter's basic student profile to signed-in users while keeping ownership evidence private.</p>
  <form id="browseLostFilters" class="filters">
    <div class="field"><label for="lostQuery">Search</label><input id="lostQuery" name="q" type="search" maxlength="120" placeholder="Item, reference, category or location"></div>
    <div class="field"><label for="lostCategory">Category</label><select id="lostCategory" name="category_id"><option value="">All categories</option><?php foreach ($categories as $category): ?><option value="<?= (int)$category['category_id'] ?>"><?= e($category['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="lostLocation">Location</label><select id="lostLocation" name="location_id"><option value="">All campus locations</option><?php foreach ($locations as $location): ?><option value="<?= (int)$location['location_id'] ?>"><?= e($location['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="lostFrom">Lost from</label><input id="lostFrom" type="date" name="date_from"></div>
    <div class="field"><label for="lostTo">Lost through</label><input id="lostTo" type="date" name="date_to"></div>
    <div class="field"><label for="lostSort">Sort</label><select id="lostSort" name="sort"><option value="newest">Most recent</option><option value="oldest">Oldest</option><option value="name">Item name A–Z</option></select></div>
    <label class="check"><input type="checkbox" name="with_photo" value="1"> Shared photos only</label>
    <div class="filters-actions btn-row"><button class="btn btn-primary" type="submit">Search</button><button class="btn btn-outline" id="clearLostFilters" type="button">Clear filters</button></div>
  </form>
</section>
<section class="card"><strong id="lostResultCount" aria-live="polite">Loading lost reports…</strong></section>
<div id="lostResults" class="items" aria-live="polite"></div>
<div id="lostEmpty" class="card empty" hidden></div>
<div class="btn-row mt"><button id="moreLostBtn" class="btn btn-outline" type="button" hidden>Show more</button></div>
<script src="<?= APP_URL ?>/assets/js/browse-lost.js?v=<?= filemtime(APP_ROOT . '/assets/js/browse-lost.js') ?>"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
