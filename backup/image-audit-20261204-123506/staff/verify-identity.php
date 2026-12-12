<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['security'];
require_once __DIR__ . '/../middleware/role.php';
$PAGE_TITLE = 'Identity verification';

$q = trim($_GET['q'] ?? '');
$student = null;
if ($q !== '') {
    $stmt = $pdo->prepare(
      "SELECT s.student_id, s.student_number, s.first_name, s.last_name, s.program, s.year_level, s.status,
              ci.campus_id, ci.id_number, ci.issue_date, ci.expiry_date, ci.status AS id_status
         FROM students s
         LEFT JOIN campus_ids ci ON ci.student_id = s.student_id
        WHERE s.student_number = ? ORDER BY ci.campus_id DESC LIMIT 1");
    $stmt->execute([strtoupper($q)]);
    $student = $stmt->fetch();
    if ($student) {
        $stmt = $pdo->prepare(
          "SELECT iv.result, iv.reason, iv.verified_at, u.username
             FROM identity_verifications iv JOIN users u ON u.user_id = iv.verifier_user_id
            WHERE iv.student_id = ? ORDER BY iv.verified_at DESC LIMIT 5");
        $stmt->execute([$student['student_id']]);
        $history = $stmt->fetchAll();
    }
}
require __DIR__ . '/../includes/header.php';
?>
<div class="card" style="max-width:640px">
  <h2>Look up a student</h2>
  <p class="muted">Only the fields needed to confirm who is standing at the desk are shown.</p>
  <form class="filters" method="get">
    <div class="field"><label for="q">Student number</label>
      <input type="text" id="q" name="q" value="<?= e($q) ?>" placeholder="2023-00145" required></div>
    <button class="btn btn-primary" type="submit">Find student</button>
  </form>
</div>

<?php if ($q !== '' && !$student): ?>
  <div class="card empty"><h3>No student with that number</h3><p class="muted">Check the number on the ID card and search again.</p></div>
<?php elseif ($student):
  $idOk = $student['id_status'] === 'ACTIVE'
       && (!$student['expiry_date'] || strtotime($student['expiry_date']) >= strtotime(date('Y-m-d')));
?>
  <div class="card">
    <div class="card-head"><h2><?= e($student['first_name'] . ' ' . $student['last_name']) ?></h2>
      <?= status_badge($student['id_status'] ?: 'REJECTED') ?></div>
    <table>
      <tr><th>Student number</th><td><?= e($student['student_number']) ?></td></tr>
      <tr><th>Program</th><td><?= e($student['program']) ?></td></tr>
      <tr><th>Year level</th><td><?= e($student['year_level']) ?></td></tr>
      <tr><th>Enrolment status</th><td><?= status_badge($student['status']) ?></td></tr>
      <tr><th>Campus ID</th><td><?= e($student['id_number'] ?: 'none issued') ?></td></tr>
      <tr><th>Valid</th><td><?= e($student['issue_date'] ?: '—') ?> to <?= e($student['expiry_date'] ?: '—') ?></td></tr>
    </table>
    <?php if (!$idOk): ?>
      <div class="alert alert-bad mt">This campus ID cannot be accepted. Do not release any item against it.</div>
    <?php else: ?>
      <div class="alert alert-ok mt">Campus ID is active. Compare the photo on the card with the person in front of you.</div>
    <?php endif; ?>

    <form class="js-form mt" data-endpoint="<?= APP_URL ?>/api/students/verify.php" data-reload="yes" novalidate>
      <input type="hidden" name="student_number" value="<?= e($student['student_number']) ?>">
      <div class="form-grid">
        <div class="field"><label for="result">Outcome</label>
          <select id="result" name="result"><option value="VERIFIED">Identity verified</option><option value="FAILED">Check failed</option></select></div>
        <div class="field"><label for="claim_id">Attach to claim number (optional)</label>
          <input type="number" id="claim_id" name="claim_id" min="1" placeholder="e.g. 4"></div>
      </div>
      <div class="field"><label for="reason">Note</label>
        <input type="text" id="reason" name="reason" maxlength="255" placeholder="Photo ID matched in person"></div>
      <button class="btn btn-primary" type="submit">Record the check</button>
    </form>
  </div>

  <div class="card">
    <h2>Recent checks on this student</h2>
    <?php if (empty($history)): ?><p class="muted">No checks recorded yet.</p><?php else: ?>
      <div class="table-wrap"><table>
        <thead><tr><th>Result</th><th>Note</th><th>By</th><th>When</th></tr></thead>
        <tbody><?php foreach ($history as $h): ?>
          <tr><td><?= status_badge($h['result']) ?></td><td><?= e($h['reason'] ?: '—') ?></td>
              <td><?= e($h['username']) ?></td><td class="nowrap"><?= human_date($h['verified_at']) ?></td></tr>
        <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
