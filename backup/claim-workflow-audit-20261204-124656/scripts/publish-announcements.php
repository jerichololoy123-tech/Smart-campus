<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/bootstrap.php';
require_once APP_ROOT . '/includes/announcements.php';

try {
    $published = publish_due_announcements();
    fwrite(STDOUT, 'Scheduled announcements published: ' . $published . PHP_EOL);
} catch (Throwable $e) {
    error_log('Scheduled announcement publishing failed: ' . $e->getMessage());
    fwrite(STDERR, 'Scheduled announcements could not be processed.' . PHP_EOL);
    exit(1);
}
