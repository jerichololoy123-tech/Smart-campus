<?php
/** Appointment slot availability is retired; historical appointment rows remain stored. */
require_once __DIR__.'/../../includes/bootstrap.php';require_once __DIR__.'/../../middleware/auth.php';$ALLOWED_ROLES=['student','security','admin'];require_once __DIR__.'/../../middleware/role.php';
json_response(['ok'=>false,'error'=>'Appointment scheduling is retired. Collection proceeds through Campus Security readiness and walk-in arrival.'],410);
