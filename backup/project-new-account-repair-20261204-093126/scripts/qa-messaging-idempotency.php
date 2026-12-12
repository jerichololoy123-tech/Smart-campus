<?php
/** CLI-only transaction test for the unique per-sender messaging request key. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
ini_set('session.save_path', sys_get_temp_dir());
require_once __DIR__ . '/../includes/bootstrap.php';
$sample = $pdo->query(
    "SELECT cp.conversation_id, u.user_id, u.username
       FROM conversation_participants cp
       JOIN users u ON u.user_id=cp.user_id AND u.status='ACTIVE'
      ORDER BY cp.conversation_id, u.user_id LIMIT 1"
)->fetch();
if (!$sample) {
    echo json_encode(['result'=>'BLOCKED','reason'=>'No existing conversation participant is available for a rolled-back DB test.']), PHP_EOL;
    exit(3);
}
$requestId = sprintf('%08x-%04x-4%03x-%04x-%012x', random_int(0,0xffffffff), random_int(0,0xffff), random_int(0,0xfff), random_int(0x8000,0xbfff), random_int(0,0xffffffffffff));
$passed = false;
$pdo->beginTransaction();
try {
    $insert = $pdo->prepare(
        'INSERT INTO messages (conversation_id,sender_user_id,client_request_id,sender_name_snapshot,message_body) VALUES (?,?,?,?,?)'
    );
    $insert->execute([(int)$sample['conversation_id'],(int)$sample['user_id'],$requestId,'QA transaction','idempotency check']);
    try {
        $insert->execute([(int)$sample['conversation_id'],(int)$sample['user_id'],$requestId,'QA transaction','idempotency check']);
    } catch (PDOException $exception) {
        $passed = $exception->getCode() === '23000';
    }
    $count = $pdo->prepare('SELECT COUNT(*) FROM messages WHERE sender_user_id=? AND client_request_id=?');
    $count->execute([(int)$sample['user_id'],$requestId]);
    $passed = $passed && (int)$count->fetchColumn() === 1;
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
echo json_encode(['result'=>$passed?'PASS':'FAIL','duplicate_insert_blocked'=>$passed]), PHP_EOL;
exit($passed ? 0 : 1);
