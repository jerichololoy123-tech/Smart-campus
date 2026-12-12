<?php
/** Historical appointment records are read-only; future appointment changes are retired. */
require_once __DIR__.'/../../includes/bootstrap.php';require_once __DIR__.'/../../middleware/auth.php';$ALLOWED_ROLES=['admin'];require_once __DIR__.'/../../middleware/role.php';
require_method('POST');$in=request_input();require_csrf($in['csrf_token']??null);json_response(['ok'=>false,'error'=>'Appointment scheduling and changes are retired. Existing appointment records remain available in history.'],410);
