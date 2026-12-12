<?php
require_once __DIR__ . '/includes/bootstrap.php';
$U = current_user();
$landingPortal = app_portal_context();
$landingPreferences = $U ? user_preferences((int)$U['user_id']) : null;
$landingThemePreference = $landingPreferences['theme'] ?? 'system';
$landingTheme = $landingThemePreference === 'system' ? 'system' : $landingThemePreference;
$workspaceUrls = [
  'student' => $U && normalize_role_name((string)$U['role_name']) === 'student'
    ? dashboard_url('student') : portal_context_url(APP_URL . '/login.php', 'student'),
  'staff' => $U && normalize_role_name((string)$U['role_name']) === 'staff'
    ? dashboard_url('staff') : portal_context_url(APP_URL . '/login.php', 'staff'),
  'security' => $U && normalize_role_name((string)$U['role_name']) === 'security'
    ? dashboard_url('security') : portal_context_url(APP_URL . '/login.php', 'security'),
  'admin' => $U && normalize_role_name((string)$U['role_name']) === 'admin'
    ? dashboard_url('admin') : portal_context_url(APP_URL . '/login.php', 'admin'),
];

// Live counters so the landing page reflects real data, not decoration.
$stats = [
  'found_open' => (int)$pdo->query("SELECT COUNT(*) FROM found_reports WHERE status='OPEN'")->fetchColumn(),
  'returned'   => (int)$pdo->query("SELECT COUNT(*) FROM release_transactions")->fetchColumn(),
  'matches'    => (int)$pdo->query("SELECT COUNT(*) FROM matches WHERE status='POSSIBLE'")->fetchColumn(),
];
$recent = $pdo->query(
  "SELECT i.kind, i.reference_code, i.name, c.name AS category, l.name AS location, fr.found_at
     FROM found_reports fr
     JOIN items i ON i.item_id = fr.item_id
     JOIN categories c ON c.category_id = i.category_id
     JOIN locations l ON l.location_id = fr.location_id
    WHERE fr.status = 'OPEN'
    ORDER BY fr.found_at DESC LIMIT 6"
)->fetchAll();
$helpEmail = setting('campus_help_email', 'lostandfound@demo.local');
$helpEmailIsPlaceholder = str_ends_with(strtolower($helpEmail), '@demo.local');
?>
<!doctype html>
<html lang="en"<?= $U ? ' data-theme-account="1" data-theme-user-id="' . (int)$U['user_id'] . '"' : '' ?> data-theme-preference="<?= e($landingThemePreference) ?>" data-theme-default="<?= e(setting('default_theme', 'light')) ?>"<?= $landingTheme !== 'system' ? ' data-theme="' . e($landingTheme) . '"' : '' ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Smart Campus · Lost &amp; Found</title>
<meta name="description" content="Report lost items, browse recovered property and claim it securely with your campus identity.">
<script src="<?= APP_URL ?>/assets/js/theme-init.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme-init.js') ?>"></script>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= filemtime(APP_ROOT . '/assets/css/style.css') ?>">
<script>window.CSRF = <?= json_encode(csrf_token()) ?>; window.APP_URL = <?= json_encode(APP_URL) ?>; window.PORTAL_CONTEXT = <?= json_encode($landingPortal) ?>;</script>
</head>
<body class="public-landing">
<nav class="public-nav" aria-label="Main navigation">
  <a class="brand" href="<?= APP_URL ?>/index.php" aria-label="Home">
    <span class="brand-mark" aria-hidden="true"><img src="<?= APP_URL ?>/image/ChatGPT%20Image%20Sep%2019,%202026,%2006_36_21%20PM.png" alt=""></span>
    <span class="brand-text" aria-label="North Eastern Mindanao State University, Cantilan Campus">
      <span class="brand-long">North Eastern Mindanao State University</span>
      <span class="brand-short">NEMSU Cantilan</span>
      <small>Cantilan Campus · Smart Campus</small>
    </span>
  </a>
  <div class="public-nav-actions">
    <?php $themeToggleClass = ''; $themeEndpoint = $U ? portal_context_url(APP_URL . '/api/user-settings.php', $landingPortal) : ''; require __DIR__ . '/includes/theme-toggle.php'; unset($themeToggleClass, $themeEndpoint); ?>
    <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="public-nav-links" aria-label="Open navigation menu">
      <span></span><span></span><span></span>
    </button>
  </div>
  <div class="public-menu" id="public-nav-links">
    <nav class="links" aria-label="Public website">
      <a href="<?= APP_URL ?>/index.php" aria-current="page">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V10Z"/></svg>
        <span>Home</span>
      </a>
      <a href="#how">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
        <span>How it works</span>
      </a>
      <a href="#features">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 2.2 5.2L20 10l-5.8 1.8L12 17l-2.2-5.2L4 10l5.8-1.8L12 3Z"/><path d="m19 15 .9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9L19 15Z"/></svg>
        <span>Features</span>
      </a>
      <a href="#faq">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M9.6 9a2.5 2.5 0 1 1 4.6 1.4c-.9 1.1-2.2 1.3-2.2 3"/><path d="M12 17h.01"/></svg>
        <span>About</span>
      </a>
      <?php if ($U): ?>
        <a class="workspace-menu-link" href="<?= e(dashboard_url($U['role_name'])) ?>">
          <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M8 9h8M8 13h5"/></svg>
          <span><?= $U['role_name'] === 'admin' ? 'Open System Administration' : ($U['role_name'] === 'staff' ? 'Open Campus Security' : ($U['role_name'] === 'office_a' ? 'Open Lost &amp; Found Office' : 'Open Student Workspace')) ?></span>
        </a>
      <?php else: ?>
        <a class="workspace-menu-link" href="<?= APP_URL ?>/login.php">
          <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M8 9h8M8 13h5"/></svg>
          <span>Choose Workspace</span>
        </a>
        <a href="<?= e($workspaceUrls['student']) ?>"><span>Student Portal</span></a>
        <a href="<?= e($workspaceUrls['staff']) ?>"><span>Lost &amp; Found Management</span></a>
        <a href="<?= e($workspaceUrls['security']) ?>"><span>Campus Security</span></a>
        <a href="<?= e($workspaceUrls['admin']) ?>"><span>Administration</span></a>
      <?php endif; ?>
    </nav>
    <fieldset class="appearance-menu" aria-label="Appearance">
      <legend>Appearance</legend>
      <div class="appearance-options">
        <button type="button" data-theme-choice="light">Light</button>
        <button type="button" data-theme-choice="dark">Dark</button>
        <button type="button" data-theme-choice="system" aria-label="Use system appearance preference" title="Use your device appearance setting">System</button>
      </div>
    </fieldset>
  </div>
</nav>
<script src="<?= APP_URL ?>/assets/js/theme.js?v=<?= filemtime(APP_ROOT . '/assets/js/theme.js') ?>"></script>
<script src="<?= APP_URL ?>/assets/js/public-navigation.js?v=<?= filemtime(APP_ROOT . '/assets/js/public-navigation.js') ?>"></script>

<header class="hero">
  <div class="hero-inner">
    <div>
      <p class="institution-kicker">North Eastern Mindanao State University · Cantilan Campus</p>
      <h1>Lost something on campus? We can help you find it.</h1>
      <p>Report lost items, find recovered property, and securely verify claims through one connected campus system.</p>
      <div class="btn-row">
        <a class="btn btn-primary" href="<?= APP_URL ?>/login.php">Access Your Workspace</a>
        <a class="btn btn-primary" href="<?= APP_URL ?>/student/report-lost.php">Report a lost item</a>
        <a class="btn btn-outline" href="<?= APP_URL ?>/student/browse.php">Browse found items</a>
      </div>
      <p class="mt hero-meta">
        <?= $stats['found_open'] ?> items waiting at the desk ·
        <?= $stats['returned'] ?> returned to their owners ·
        <?= $stats['matches'] ?> possible matches under review
      </p>
    </div>
    <aside class="hero-panel" id="how">
      <h2>How it works</h2>
      <ol class="hero-steps">
        <li><span class="num">1</span><span><b>Report it</b>Describe what you lost, where and when.</span></li>
        <li><span class="num">2</span><span><b>We match it</b>Your report is scored against every item handed in.</span></li>
        <li><span class="num">3</span><span><b>Prove it is yours</b>Answer what only the owner would know.</span></li>
        <li><span class="num">4</span><span><b>Collect it</b>Staff check your campus ID and release the item.</span></li>
      </ol>
    </aside>
  </div>
</header>

<section class="section landing-workspaces" id="workspaces" aria-labelledby="workspace-heading">
  <p class="workspace-kicker">Campus workspace access</p>
  <h2 id="workspace-heading">Choose your workspace</h2>
  <p class="muted landing-workspace-intro">Use one Smart Campus account across your authorized portal.</p>
  <div class="workspace-grid mt">
    <article class="workspace-card">
      <div class="workspace-card-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24"><path d="m3 8 9-5 9 5-9 5-9-5Zm3 2.5v5.2c0 1.8 2.7 3.3 6 3.3s6-1.5 6-3.3v-5.2M21 8v6"/></svg>
      </div>
      <p class="workspace-card-eyebrow">Student access</p>
      <h2>Student Portal</h2>
      <p>Report lost belongings, submit found-item information, file ownership claims, and track report and return progress.</p>
      <ul><li>Submit reports and ownership claims</li><li>View matches and evidence status</li><li>Receive notifications</li></ul>
      <a class="workspace-card-button" href="<?= e($workspaceUrls['student']) ?>">Continue as Student</a>
    </article>
    <article class="workspace-card">
      <div class="workspace-card-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24"><path d="m21 8-9-5-9 5 9 5 9-5ZM3 8v8l9 5 9-5V8M12 13v8"/></svg>
      </div>
      <p class="workspace-card-eyebrow">Staff portal</p>
      <h2>Lost &amp; Found Management</h2>
      <p>Manage reports, matching, inventory, custody, ownership claims, and authorized handovers.</p>
      <ul><li>Review reports and claims</li><li>Manage inventory and custody</li><li>Evaluate supporting evidence</li></ul>
      <a class="workspace-card-button" href="<?= e($workspaceUrls['staff']) ?>">Continue as Staff</a>
    </article>
    <article class="workspace-card">
      <div class="workspace-card-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>
      </div>
      <p class="workspace-card-eyebrow">Security portal</p>
      <h2>Campus Security</h2>
      <p>Verify identities, record found items and custody, and complete authorized handover tasks.</p>
      <ul><li>Verify identities and items</li><li>Manage handover appointments</li><li>Record transfer history</li></ul>
      <a class="workspace-card-button" href="<?= e($workspaceUrls['security']) ?>">Continue as Security</a>
    </article>
    <article class="workspace-card">
      <div class="workspace-card-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1-1.8 1.8-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.6v.2h-2.6V20a1.7 1.7 0 0 0-1-1.6 1.7 1.7 0 0 0-1.9.3l-.1.1L7.6 17l.1-.1a1.7 1.7 0 0 0 .3-1.9A1.7 1.7 0 0 0 6.4 14H6v-2.6h.4A1.7 1.7 0 0 0 8 10.4a1.7 1.7 0 0 0-.3-1.9L7.6 8l1.8-1.8.1.1a1.7 1.7 0 0 0 1.9.3A1.7 1.7 0 0 0 12.4 5v-.2H15V5a1.7 1.7 0 0 0 1 1.6 1.7 1.7 0 0 0 1.9-.3l.1-.1 1.8 1.8-.1.1a1.7 1.7 0 0 0-.3 1.9 1.7 1.7 0 0 0 1.6 1h.2v2.6H21a1.7 1.7 0 0 0-1.6.4Z"/></svg>
      </div>
      <p class="workspace-card-eyebrow">System access</p>
      <h2>Administration</h2>
      <p>Manage accounts, roles, permissions, announcements, reports, settings, and system audit history.</p>
      <ul><li>Manage users and permissions</li><li>Monitor reports and activity logs</li><li>Configure system settings</li></ul>
      <a class="workspace-card-button" href="<?= e($workspaceUrls['admin']) ?>">Administrator Login</a>
    </article>
  </div>
</section>

<section class="section" id="features">
  <h2>Built around verified identity</h2>
  <p class="muted">Five things keep the desk honest and the queue short.</p>
  <div class="grid grid-2 mt">
    <article class="feature">
      <h3>Smart matching</h3>
      <p class="muted">Every new report is scored against open records on category, place, timing, brand, and identifying details.</p>
    </article>
    <article class="feature">
      <h3>Student verification</h3>
      <p class="muted">Reports and claims are connected to the signed-in account, helping maintain accountability and clear ownership records.</p>
    </article>
    <article class="feature">
      <h3>Secure claims</h3>
      <p class="muted">Ownership is checked separately from identity, protecting recovered property from false claims and rushed handoffs.</p>
    </article>
    <article class="feature">
      <h3>Organized recovery</h3>
      <p class="muted">Track reports, claims, and return progress through a connected campus recovery process that keeps each case moving.</p>
    </article>
    <article class="feature">
      <h3>Notifications</h3>
      <p class="muted">Stay informed about possible matches, requests for more information, claim decisions, and pickup readiness.</p>
    </article>
  </div>
</section>

<section class="section">
  <div class="card-head"><h2>Recently handed in</h2><a href="<?= APP_URL ?>/student/browse.php">See all found items</a></div>
  <?php if (!$recent): ?>
    <div class="card empty"><h3>Nothing handed in yet</h3><p class="muted">Found items appear here as soon as the desk registers them.</p></div>
  <?php else: ?>
    <div class="items">
      <?php foreach ($recent as $r): ?>
        <article class="item-card">
          <div class="body">
            <span class="ref"><?= e($r['reference_code']) ?></span>
            <span class="badge badge-ok public-item-status" aria-label="Item status: found">FOUND</span>
            <h3><?= item_type_indicator($r['kind']) ?> <?= e($r['name']) ?></h3>
            <p class="muted tiny"><?= e($r['category']) ?> · <?= e($r['location']) ?></p>
            <p class="muted tiny">Handed in <?= human_date($r['found_at']) ?></p>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
    <p class="muted tiny mt">Identifying details are held back on purpose. Sign in and claim an item to describe what only the owner would know.</p>
  <?php endif; ?>
</section>

<section class="section faq" id="faq">
  <h2>Questions students ask</h2>
  <details><summary>Someone handed in my phone. Can I collect it today?</summary>
    <p>Submit a claim first. Staff check your campus ID and your description of the item, then mark it ready for release. You collect it at the desk.</p></details>
  <details><summary>Why can I not see the full description of a found item?</summary>
    <p>Serial numbers, lock screens and personal marks stay hidden so that only the real owner can describe them.</p></details>
  <details><summary>The match says 92/100. Does that mean it is mine?</summary>
    <p>No. A score is a lead for staff to investigate. Ownership is decided by a person, not by the score.</p></details>
  <details><summary>I found something. What do I do with it?</summary>
    <p>Report it here and bring it to the Lost &amp; Found desk. Your name stays on the record as the finder.</p></details>
  <details><summary>How long are items kept?</summary>
    <p>Unclaimed items are held for <?= e(setting('unclaimed_days', '90')) ?> days, then disposed of under campus policy.</p></details>
</section>

<footer class="site-foot">
  <div class="site-foot-grid">
    <section class="site-foot-identity" aria-labelledby="footer-identity-title">
      <a class="site-foot-brand" href="https://nemsu.edu.ph/campuses/cantilan" target="_blank" rel="noopener noreferrer">
        <img src="<?= APP_URL ?>/image/ChatGPT%20Image%20Sep%2019,%202026,%2006_36_21%20PM.png" alt="NEMSU logo">
        <span id="footer-identity-title">North Eastern Mindanao State University</span>
      </a>
      <p class="site-foot-campus">Cantilan Campus</p>
      <p>Smart Campus Lost &amp; Found and Student Identification System</p>
    </section>

    <nav class="site-foot-links" aria-labelledby="footer-quick-links-title">
      <h2 id="footer-quick-links-title">Quick Links</h2>
      <a href="<?= APP_URL ?>/index.php">Home</a>
      <a href="<?= APP_URL ?>/index.php#how">How it works</a>
      <a href="<?= APP_URL ?>/index.php#features">Features</a>
      <a href="<?= APP_URL ?>/index.php#faq">About</a>
    </nav>

    <nav class="site-foot-links" aria-labelledby="footer-student-services-title">
      <h2 id="footer-student-services-title">Student Services</h2>
      <a href="<?= APP_URL ?>/student/report-lost.php">Report a lost item</a>
      <a href="<?= APP_URL ?>/student/browse.php">Browse found items</a>
      <?php if ($U): ?><a href="<?= dashboard_url($U['role_name']) ?>">My Dashboard</a><?php endif; ?>
    </nav>

    <section class="site-foot-contact" aria-labelledby="footer-contact-title">
      <h2 id="footer-contact-title">Contact Information</h2>
      <div class="site-foot-contact-details">
        <p><strong>Lost &amp; Found Desk</strong><br>Student Center, Ground Floor<br>Weekdays, 8:00 AM&ndash;5:00 PM</p>
        <?php if ($helpEmailIsPlaceholder): ?>
          <p class="site-foot-note">Email contact is not available. Please visit the Lost &amp; Found Desk during office hours.</p>
        <?php else: ?>
          <p>
            <strong>Email</strong><br>
            <a href="mailto:<?= e($helpEmail) ?>"><?= e($helpEmail) ?></a>
          </p>
        <?php endif; ?>
      </div>
    </section>
  </div>

  <div class="site-foot-bottom">
    <p>© <?= date('Y') ?> Smart Campus Lost &amp; Found and Student Identification System &middot; NEMSU Cantilan Campus</p>
    <a href="https://nemsu.edu.ph/campuses/cantilan" target="_blank" rel="noopener noreferrer">NEMSU Cantilan</a>
  </div>
</footer>
</body>
</html>
