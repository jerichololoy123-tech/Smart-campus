<?php
$analyticsRole = (string)current_user()['role_name'];
$analyticsCards = match ($analyticsRole) {
  'student' => [
    ['reports','My reports overview','doughnut'], ['report_status','My report status','doughnut'],
    ['claim_status','My claim status','doughnut'], ['report_activity','My report activity','line'],
    ['claim_activity','My claim activity','bar'], ['notifications','My notifications','doughnut'],
  ],
  'staff' => [
    ['reports','Lost and found reports','bar'], ['report_status','Report status distribution','doughnut'],
    ['report_activity','Report submissions','line'], ['inventory','Registered item custody','doughnut'],
    ['received_activity','Items physically received','line'], ['claim_status','Claim status overview','doughnut'],
    ['claim_activity','Claims submitted, approved and rejected','bar'], ['category','Custodied items by category','doughnut'],
    ['claim_processing_time','Claim decision time by month','bar'],
  ],
  'security' => [
    ['handover_activity','Completed handovers','bar'], ['verification','Identity verification results','doughnut'],
    ['item_verification','Physical item verification results','doughnut'], ['inventory','Items currently in custody','doughnut'],
    ['received_activity','Items physically received','line'], ['claim_status','Approved claims and release queue','doughnut'],
  ],
  default => [
    ['users','User distribution','doughnut'], ['reports','Lost and found reports','bar'],
    ['report_status','Report status distribution','doughnut'], ['report_activity','Report submissions','line'],
    ['claim_status','Claim status overview','doughnut'], ['claim_activity','Claim events','bar'],
    ['inventory','Registered item custody','doughnut'], ['handover_activity','Completed handovers','bar'],
    ['claim_processing_time','Claim decision time by month','bar'], ['system_activity','Recorded system activity','line'],
  ],
};
?>
<section class="analytics-panel" data-analytics-panel data-endpoint="<?= e(APP_URL) ?>/api/analytics.php" data-role="<?= e($analyticsRole) ?>">
  <div class="card analytics-toolbar">
    <div><h2>Activity and statistics</h2><p class="muted">Based on records available for your account. Updated when this page loads or when refreshed.</p></div>
    <div class="analytics-controls">
      <label class="sr-only" for="analyticsRange">Date range</label>
      <select id="analyticsRange" data-analytics-range>
        <option value="7d">Last 7 days</option><option value="30d" selected>Last 30 days</option>
        <option value="90d">Last 90 days</option><option value="year">This year</option><option value="custom">Custom range</option>
      </select>
      <span data-custom-dates hidden><label>From <input type="date" data-date-from></label><label>To <input type="date" data-date-to></label></span>
      <button class="btn btn-outline btn-sm" type="button" data-analytics-refresh>Refresh</button>
    </div>
    <p class="tiny muted" data-analytics-period aria-live="polite"></p>
  </div>
  <div class="analytics-grid">
  <?php foreach ($analyticsCards as [$key,$title,$type]): ?>
    <section class="card analytics-card" data-chart-card="<?= e($key) ?>">
      <div class="card-head"><h3><?= e($title) ?></h3><button class="btn btn-outline btn-sm" type="button" data-chart-export="<?= e($key) ?>">Export CSV</button></div><div class="analytics-state" data-chart-state>Loading…</div>
      <div class="analytics-canvas-wrap"><canvas aria-label="<?= e($title) ?>" role="img"></canvas></div>
    </section>
  <?php endforeach; ?>
  </div>
</section>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/analytics.css?v=<?= filemtime(APP_ROOT . '/assets/css/analytics.css') ?>">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" defer></script>
<script src="<?= APP_URL ?>/assets/js/analytics.js?v=<?= filemtime(APP_ROOT . '/assets/js/analytics.js') ?>" defer></script>
