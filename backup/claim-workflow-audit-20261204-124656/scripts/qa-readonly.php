<?php
/** Read-only schema and referential-integrity smoke checks. Run from the project root with PHP CLI. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

ini_set('session.save_path', sys_get_temp_dir());
require_once __DIR__ . '/../includes/bootstrap.php';

$requiredTables = [
    'users', 'students', 'categories', 'locations', 'items', 'lost_reports', 'found_reports',
    'matches', 'claims', 'claim_history', 'custody_records', 'release_transactions',
    'identity_verifications', 'item_verifications', 'notifications', 'audit_logs', 'announcements',
];
$tableQuery = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?'
);
$missingTables = [];
foreach ($requiredTables as $table) {
    $tableQuery->execute([$table]);
    if (!(int)$tableQuery->fetchColumn()) $missingTables[] = $table;
}

$counts = [];
foreach (['users', 'students', 'lost_reports', 'found_reports', 'claims', 'custody_records', 'release_transactions', 'audit_logs'] as $table) {
    $counts[$table] = (int)$pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
}

$accountRoleCounts = [];
foreach ($pdo->query(
    'SELECT r.role_name, COUNT(*) AS total_accounts,
            SUM(u.status = \'ACTIVE\') AS active_accounts
       FROM users u JOIN roles r ON r.role_id=u.role_id
      GROUP BY r.role_name ORDER BY r.role_name'
) as $roleRow) {
    $accountRoleCounts[$roleRow['role_name']] = [
        'total' => (int)$roleRow['total_accounts'],
        'active' => (int)$roleRow['active_accounts'],
    ];
}
$rolePermissions = [];
foreach ($pdo->query(
    'SELECT r.role_name, GROUP_CONCAT(p.permission_key ORDER BY p.permission_key) AS permission_keys
       FROM roles r LEFT JOIN role_permissions rp ON rp.role_id=r.role_id
       LEFT JOIN permissions p ON p.permission_id=rp.permission_id
      GROUP BY r.role_id, r.role_name ORDER BY r.role_name'
) as $permissionRow) {
    $rolePermissions[$permissionRow['role_name']] = $permissionRow['permission_keys']
        ? explode(',', $permissionRow['permission_keys'])
        : [];
}

$orphanChecks = [
    'student_user' => 'SELECT COUNT(*) FROM students s LEFT JOIN users u ON u.user_id=s.user_id WHERE u.user_id IS NULL',
    'lost_report_item' => 'SELECT COUNT(*) FROM lost_reports r LEFT JOIN items i ON i.item_id=r.item_id WHERE i.item_id IS NULL',
    'found_report_item' => 'SELECT COUNT(*) FROM found_reports r LEFT JOIN items i ON i.item_id=r.item_id WHERE i.item_id IS NULL',
    'claim_found_report' => 'SELECT COUNT(*) FROM claims c LEFT JOIN found_reports r ON r.found_report_id=c.found_report_id WHERE r.found_report_id IS NULL',
    'custody_item' => 'SELECT COUNT(*) FROM custody_records c LEFT JOIN items i ON i.item_id=c.item_id WHERE i.item_id IS NULL',
    'release_claim' => 'SELECT COUNT(*) FROM release_transactions t LEFT JOIN claims c ON c.claim_id=t.claim_id WHERE c.claim_id IS NULL',
];
$orphans = [];
foreach ($orphanChecks as $name => $sql) $orphans[$name] = (int)$pdo->query($sql)->fetchColumn();

$claimStatus = $pdo->prepare(
    'SELECT column_type FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?'
);
$claimStatus->execute(['claims', 'status']);
$statusEnum = (string)$claimStatus->fetchColumn();

echo json_encode([
    'database' => (string)$pdo->query('SELECT DATABASE()')->fetchColumn(),
    'required_tables_missing' => $missingTables,
    'record_counts' => $counts,
    'account_role_counts' => $accountRoleCounts,
    'role_permissions' => $rolePermissions,
    'orphan_counts' => $orphans,
    'claim_withdrawal_migration_applied' => str_contains($statusEnum, 'WITHDRAWN'),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;

exit($missingTables || array_sum($orphans) ? 1 : 0);
