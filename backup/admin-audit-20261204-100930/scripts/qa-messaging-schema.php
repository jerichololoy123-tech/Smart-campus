<?php
/** Read-only messaging schema readiness check. Run from the project root with PHP CLI. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
ini_set('session.save_path', sys_get_temp_dir());
require_once __DIR__ . '/../includes/bootstrap.php';
$column = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.columns
      WHERE table_schema=DATABASE() AND table_name=? AND column_name=?'
);
$column->execute(['messages', 'client_request_id']);
$idempotencyColumn = (int)$column->fetchColumn() > 0;
$index = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.statistics
      WHERE table_schema=DATABASE() AND table_name=? AND index_name=? AND non_unique=0'
);
$index->execute(['messages', 'uq_messages_sender_request']);
$idempotencyIndex = (int)$index->fetchColumn() > 0;
$required = ['conversations','conversation_participants','messages','message_receipts',
    'message_attachments','conversation_events','conversation_notes','user_blocks'];
$missing = [];
$table = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?'
);
foreach ($required as $name) {
    $table->execute([$name]);
    if (!(int)$table->fetchColumn()) $missing[] = $name;
}
echo json_encode([
    'database' => (string)$pdo->query('SELECT DATABASE()')->fetchColumn(),
    'required_messaging_tables_missing' => $missing,
    'idempotency_column' => $idempotencyColumn,
    'idempotency_unique_index' => $idempotencyIndex,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($missing || !$idempotencyColumn || !$idempotencyIndex ? 1 : 0);
