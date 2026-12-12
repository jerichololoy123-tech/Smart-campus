<?php
/** Legacy collection booking endpoint. New claims use Campus Security readiness and direct walk-in. */
require_once __DIR__.'/../../includes/bootstrap.php';require_once __DIR__.'/../../middleware/auth.php';$ALLOWED_ROLES=['student'];require_once __DIR__.'/../../middleware/role.php';require_method('POST');$in=request_input();require_csrf($in['csrf_token']??null);
json_response(['ok'=>false,'error'=>'Appointment booking has been retired. After Staff A marks your approved item ready, visit the Lost & Found Office and present your active campus ID. No appointment is required.'],410);
