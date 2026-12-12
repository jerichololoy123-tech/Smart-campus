<?php
/** GET /api/chat/unread-count.php — count messages unread by the signed-in user. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/messaging.php';
require_once __DIR__ . '/../../middleware/auth.php';
$U = current_user();
require_method('GET');
json_response(['ok' => true, 'unread' => messaging_unread_count($U)]);
