<?php
$themeToggleClass = isset($themeToggleClass) ? (string)$themeToggleClass : '';
$themeEndpoint = isset($themeEndpoint) ? (string)$themeEndpoint : '';
?>
<button class="theme-toggle<?= $themeToggleClass !== '' ? ' ' . e($themeToggleClass) : '' ?>" type="button" data-theme-toggle
  <?= $themeEndpoint !== '' ? 'data-theme-endpoint="' . e($themeEndpoint) . '"' : '' ?>
  aria-label="Switch theme" aria-pressed="false" title="Switch theme">
  <svg data-theme-icon="sun" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4"></circle><path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"></path></svg>
  <svg data-theme-icon="moon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" hidden><path d="M20.9 13A8.5 8.5 0 0 1 11 3.1 8.5 8.5 0 1 0 20.9 13Z"></path></svg>
  <span data-theme-label>Light mode</span>
</button>
<span class="sr-only" data-theme-status role="status" aria-live="polite"></span>
