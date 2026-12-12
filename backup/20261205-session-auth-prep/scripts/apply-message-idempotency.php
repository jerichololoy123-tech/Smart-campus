<?php
/** CLI-only one-time application of the messaging send-idempotency migration. */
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
$hasColumn = (int)$column->fetchColumn() > 0;
$index = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.statistics
      WHERE table_schema=DATABASE() AND table_name=? AND index_name=? AND non_unique=0'
);
$index->execute(['messages', 'uq_messages_sender_request']);
$hasIndex = (int)$index->fetchColumn() > 0;
if ($hasColumn && $hasIndex) {
    echo "Messaging idempotency migration is already applied.", PHP_EOL;
    exit(0);
}
if ($hasColumn || $hasIndex) {
    fwrite(STDERR, "Partial migration state detected; inspect the schema before proceeding.", PHP_EOL);
    exit(1);
}
$pdo->exec('ALTER TABLE messages ADD COLUMN client_request_id CHAR(36) NULL AFTER sender_user_id, ADD UNIQUE KEY uq_messages_sender_request (sender_user_id, client_request_id)');
echo "Messaging idempotency migration applied to ", $pdo->query('SELECT DATABASE()')->fetchColumn(), ".", PHP_EOL;
