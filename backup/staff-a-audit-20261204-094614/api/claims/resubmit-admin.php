<?php
/** Deprecated: claims are not resubmitted to Admin. */
require_once __DIR__.'/../../includes/bootstrap.php';
require_method('POST');
json_response([
    'ok' => false,
    'error' => 'Admin resubmission is no longer used. Staff handles claim clarification directly.'
], 410);
