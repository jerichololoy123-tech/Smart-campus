<?php
/** GET /api/auth/csrf.php?portal=... — initialize the selected portal session token. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_method('GET');

$portal = app_portal_context();
if (!in_array($portal, ['student', 'staff', 'security', 'admin'], true)) {
    json_response(['ok' => false, 'error' => 'Choose a valid portal.'], 400);
}

header('Cache-Control: no-store, private');
json_response(['ok' => true, 'csrf_token' => csrf_token()]);
