<?php
require_once __DIR__.'/../includes/bootstrap.php';require_once __DIR__.'/../middleware/auth.php';$ALLOWED_ROLES=['student'];require_once __DIR__.'/../middleware/role.php';
header('Location: '.portal_context_url(APP_URL.'/student/my-claims.php?view=tracking', 'student'),true,302);exit;
