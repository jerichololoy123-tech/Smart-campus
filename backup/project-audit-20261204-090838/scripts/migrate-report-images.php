<?php
/** Rehome legacy item photos into lost-items/ or found-items/ and repair database references. */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    require_once dirname(__DIR__) . '/middleware/auth.php';
    $ALLOWED_ROLES = ['admin'];
    require_once dirname(__DIR__) . '/middleware/role.php';
    require_method('POST');
    $in = request_input();
    require_csrf($in['csrf_token'] ?? null);
}

$pdo->beginTransaction();
$photos = $pdo->query(
    "SELECT p.photo_id, p.item_id, p.file_reference,
            i.kind, fm.mime_type
       FROM item_photos p
       JOIN items i ON i.item_id=p.item_id
       LEFT JOIN file_metadata fm ON fm.file_reference=p.file_reference
      WHERE p.file_reference LIKE 'items/%'
      FOR UPDATE"
)->fetchAll();

$moved = 0;
$missing = 0;
foreach ($photos as $photo) {
    $oldReference = (string)$photo['file_reference'];
    if (!preg_match('#^items/[a-f0-9]{32}\.(jpg|jpeg|png|webp|gif)$#', $oldReference)) {
        continue;
    }
    $targetSubdir = $photo['kind'] === 'FOUND' ? 'found-items' : 'lost-items';
    $filename = basename($oldReference);
    $source = UPLOAD_PATH . '/items/' . $filename;
    $targetDir = UPLOAD_PATH . '/' . $targetSubdir;
    $target = $targetDir . '/' . $filename;
    $targetReference = $targetSubdir . '/' . $filename;

    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0775, true);
    }
    if (!is_file($source)) {
        $missing++;
        continue;
    }
    if (!is_file($target) && !rename($source, $target)) {
        throw new RuntimeException('Could not move legacy item photo: ' . $filename);
    }

    $pdo->prepare('UPDATE item_photos SET file_reference=? WHERE photo_id=?')
        ->execute([$targetReference, (int)$photo['photo_id']]);
    $pdo->prepare('UPDATE file_metadata SET file_reference=? WHERE file_reference=?')
        ->execute([$targetReference, $oldReference]);
    $moved++;
}
$pdo->commit();

echo "Moved $moved legacy item photos; $missing legacy files were missing.\n";
