<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['staff'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Duplicate found-report review';

$status = $_GET['status'] ?? 'POSSIBLE_DUPLICATE';
if (!in_array($status, ['POSSIBLE_DUPLICATE','CONFIRMED_SAME_ITEM','CONFIRMED_DIFFERENT_ITEM','UNDER_INVESTIGATION','FALSE_REPORT'], true)) {
    $status = 'POSSIBLE_DUPLICATE';
}
$stmt = $pdo->prepare(
    "SELECT d.*, fr1.finder_user_id AS finder1_user_id, i1.reference_code AS ref1,
            i1.name AS name1, i1.description AS description1, i1.brand AS brand1,
            i1.model AS model1, i1.color AS color1, i1.unique_marks AS marks1,
            fr1.found_at AS found_at1, fr1.storage_place AS storage1,
            fr2.finder_user_id AS finder2_user_id, i2.reference_code AS ref2,
            i2.name AS name2, i2.description AS description2, i2.brand AS brand2,
            i2.model AS model2, i2.color AS color2, i2.unique_marks AS marks2,
            fr2.found_at AS found_at2, fr2.storage_place AS storage2
       FROM found_report_duplicates d
       JOIN found_reports fr1 ON fr1.found_report_id=d.first_found_report_id
       JOIN items i1 ON i1.item_id=fr1.item_id
       JOIN found_reports fr2 ON fr2.found_report_id=d.second_found_report_id
       JOIN items i2 ON i2.item_id=fr2.item_id
      WHERE d.status=? ORDER BY d.score DESC,d.created_at DESC LIMIT 100"
);
$stmt->execute([$status]);
$rows = $stmt->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <div class="btn-row">
    <?php foreach ([
      'POSSIBLE_DUPLICATE'=>'Needs review',
      'CONFIRMED_SAME_ITEM'=>'Confirmed same item',
      'CONFIRMED_DIFFERENT_ITEM'=>'Different items',
      'UNDER_INVESTIGATION'=>'Under investigation',
      'FALSE_REPORT'=>'False report'
    ] as $key=>$label): ?>
      <a class="btn <?= $status === $key ? 'btn-primary' : 'btn-outline' ?> btn-sm" href="?status=<?= $key ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </div>
  <p class="tiny muted mt">Duplicate detection is a recommendation only. A match does not merge reports or decide ownership.</p>
</div>
<?php if (!$rows): ?>
  <div class="card empty"><h3>Nothing in this list</h3><p class="muted">Possible duplicate found reports appear here for staff review.</p></div>
<?php else: foreach ($rows as $r): ?>
  <article class="card">
    <div class="card-head">
      <h2 style="margin:0">Possible duplicate · <?= (int)$r['score'] ?>/100</h2>
      <?= status_badge(str_replace('_', ' ', $r['status'])) ?>
    </div>
    <p class="tiny muted"><?= e($r['match_reasons'] ?: 'No matching reasons recorded') ?></p>
    <div class="grid grid-2 mt">
      <div>
        <h3>Found report 1 · <?= e($r['ref1']) ?></h3>
        <p><strong><?= e($r['name1']) ?></strong></p>
        <p class="tiny muted">Brand: <?= e($r['brand1'] ?: '—') ?> · Model: <?= e($r['model1'] ?: '—') ?> · Color: <?= e($r['color1'] ?: '—') ?></p>
        <p><?= e($r['description1'] ?: '') ?></p>
        <p class="tiny muted">Found: <?= human_date($r['found_at1']) ?> · Storage: <?= e($r['storage1'] ?: 'Not received') ?></p>
        <p class="tiny muted">Identifying marks: <?= e($r['marks1'] ?: 'None recorded') ?></p>
      </div>
      <div>
        <h3>Found report 2 · <?= e($r['ref2']) ?></h3>
        <p><strong><?= e($r['name2']) ?></strong></p>
        <p class="tiny muted">Brand: <?= e($r['brand2'] ?: '—') ?> · Model: <?= e($r['model2'] ?: '—') ?> · Color: <?= e($r['color2'] ?: '—') ?></p>
        <p><?= e($r['description2'] ?: '') ?></p>
        <p class="tiny muted">Found: <?= human_date($r['found_at2']) ?> · Storage: <?= e($r['storage2'] ?: 'Not received') ?></p>
        <p class="tiny muted">Identifying marks: <?= e($r['marks2'] ?: 'None recorded') ?></p>
      </div>
    </div>
    <?php if (in_array($r['status'], ['POSSIBLE_DUPLICATE','UNDER_INVESTIGATION'], true)): ?>
      <div class="grid grid-2 mt">
        <?php foreach ([
          'SAME_ITEM'=>'Confirm same physical item',
          'DIFFERENT_ITEM'=>'Keep as different items',
          'INVESTIGATE'=>'Needs more investigation',
          'FALSE_REPORT'=>'Flag as false report'
        ] as $decision=>$label): ?>
          <form class="js-form" data-endpoint="<?= APP_URL ?>/api/found/duplicates.php" data-reload="yes" novalidate>
            <input type="hidden" name="duplicate_id" value="<?= (int)$r['duplicate_id'] ?>">
            <input type="hidden" name="decision" value="<?= $decision ?>">
            <div class="field"><label for="duplicate-note-<?= (int)$r['duplicate_id'] ?>-<?= $decision ?>">Review reason</label>
              <input id="duplicate-note-<?= (int)$r['duplicate_id'] ?>-<?= $decision ?>" name="note" minlength="5" maxlength="255" required>
            </div>
            <button class="btn <?= $decision === 'SAME_ITEM' ? 'btn-success' : 'btn-outline' ?> btn-sm" type="submit"><?= $label ?></button>
          </form>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p class="mt"><strong>Decision:</strong> <?= e($r['review_note'] ?: 'No review note') ?></p>
    <?php endif; ?>
  </article>
<?php endforeach; endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
