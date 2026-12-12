<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once APP_ROOT . '/config/mail.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');
$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$started = microtime(true);
$checks = [];
$add = static function(string $name, bool $ok, string $message, ?float $ms = null) use (&$checks): void {
    $checks[] = ['name'=>$name,'status'=>$ok?'Operational':'Critical','message'=>$message,'response_ms'=>$ms===null?null:round($ms,2)];
};
try {
    $t=microtime(true); $db=$pdo->query('SELECT DATABASE()')->fetchColumn(); $add('Database connection', $db!==false && $db!=='', $db ? 'Connected to configured application database.' : 'No database selected.', (microtime(true)-$t)*1000);
    $required=['users','roles','permissions','system_settings','audit_logs','notifications','items','lost_reports','found_reports','claims','custody_records','release_transactions'];
    $missing=[];
    foreach($required as $table){$q=$pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');$q->execute([$table]);if(!$q->fetchColumn())$missing[]=$table;}
    $add('Required database tables', !$missing, $missing ? 'Missing required tables: '.implode(', ',$missing) : 'All required workflow tables are present.');
} catch(Throwable $e) { $add('Database checks', false, 'Database diagnostics failed. Check the secure server log.'); error_log('admin diagnostics database: '.$e->getMessage()); }
$version=PHP_VERSION; $add('PHP environment', version_compare($version,'8.0.0','>=' ) && extension_loaded('pdo_mysql'), 'PHP '.$version.'; PDO MySQL '.(extension_loaded('pdo_mysql')?'available':'unavailable').'.');
$apiRoutes=['Authentication API'=>'api/auth/me.php','Reports API'=>'api/reports/dashboard.php','Claims API'=>'api/claims/review.php','Inventory API'=>'api/items/search.php','Notifications API'=>'api/notifications/list.php','Admin API'=>'api/admin/manage.php'];
foreach($apiRoutes as $name=>$route){$available=is_file(APP_ROOT.'/'.$route)&&is_readable(APP_ROOT.'/'.$route);$add($name,$available,$available?'Route file is present and readable.':'Route is unavailable.');}
$uploadOk=is_dir(UPLOAD_PATH)&&is_readable(UPLOAD_PATH)&&is_writable(UPLOAD_PATH); $add('File storage', $uploadOk, $uploadOk?'Upload storage is readable and writable.':'Upload storage is unavailable or not writable.');
$add('Email configuration', function_exists('smtp_ready') ? smtp_ready() : false, function_exists('smtp_ready')&&smtp_ready()?'SMTP configuration is present; delivery was not tested.':'Email transport is not configured.');
$add('Session', session_status()===PHP_SESSION_ACTIVE, session_status()===PHP_SESSION_ACTIVE?'Authenticated application session is active.':'Application session is unavailable.');
$overall='Operational'; foreach($checks as $c){if($c['status']==='Critical'){$overall='Critical';break;}}
$checkedAt=date('Y-m-d H:i:s');
try { audit('SYSTEM_HEALTH_CHECK','system',null,null,json_encode(['status'=>$overall,'checked_at'=>$checkedAt,'checks'=>$checks], JSON_UNESCAPED_SLASHES)); } catch(Throwable $e) { error_log('admin diagnostics audit: '.$e->getMessage()); }
json_response(['ok'=>true,'status'=>$overall,'checked_at'=>$checkedAt,'duration_ms'=>round((microtime(true)-$started)*1000,2),'checks'=>$checks]);
