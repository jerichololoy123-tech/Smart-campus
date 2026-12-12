<?php
/** Deprecated: ordinary Lost & Found claims do not require Admin approval. */
require_once __DIR__.'/../../includes/bootstrap.php';
require_method('POST');
json_response([
    'ok' => false,
    'error' => 'Administrative Oversight is separate from ordinary claim processing. Staff A retains ownership decisions.'
], 410);
