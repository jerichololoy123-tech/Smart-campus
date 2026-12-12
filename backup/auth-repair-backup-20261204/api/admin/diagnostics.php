<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once APP_ROOT . '/config/mail.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');
$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$action = (string)($in['action'] ?? 'health');
if ($action === 'smtp_test') {
    if (!smtp_ready()) {
        audit('SMTP_TEST_FAILED', 'system', null, null, 'configuration_placeholder_or_missing');
        json_response([
            'ok' => false,
            'error' => 'SMTP is not configured. Set a real Gmail App Password in the protected server environment.',
            'smtp' => ['configured' => false, 'delivered' => false],
        ], 503);
    }
    $recipient = trim((string)(getenv('SMTP_TEST_RECIPIENT') ?: getenv('SMTP_USERNAME') ?: getenv('MAIL_USERNAME') ?: ''));
    if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
        json_response([
            'ok' => false,
            'error' => 'A valid SMTP test recipient is not configured.',
            'smtp' => ['configured' => true, 'delivered' => false],
        ], 422);
    }
    try {
        send_mail_message(
            $recipient,
            'Smart Campus SMTP Diagnostic Test',
            'This is an authorized Smart Campus SMTP delivery test.',
            '<p>This is an authorized <strong>Smart Campus</strong> SMTP delivery test.</p>'
        );
        audit('SMTP_TEST_SENT', 'system', null, null, 'test_delivery_completed');
        json_response([
            'ok' => true,
            'message' => 'A test email was sent successfully.',
            'smtp' => ['configured' => true, 'delivered' => true],
        ]);
    } catch (Throwable $exception) {
        error_log('SMTP diagnostic test failed: ' . get_class($exception));
        audit('SMTP_TEST_FAILED', 'system', null, null, 'delivery_failed');
        json_response([
            'ok' => false,
            'error' => 'The SMTP server could not authenticate or deliver the test email.',
            'smtp' => ['configured' => true, 'delivered' => false],
        ], 502);
    }
}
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
