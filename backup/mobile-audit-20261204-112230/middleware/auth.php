<?php
/**
 * Authentication gate. Include after includes/bootstrap.php on any private page.
 * API endpoints get a JSON 401; pages are redirected to the login screen.
 */
if (!defined('SMART_CAMPUS')) { http_response_code(403); exit('Forbidden'); }

$IS_API = str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/');

if (!$IS_API) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}

if (!current_user()) {
    if ($IS_API) {
        json_response(['ok' => false, 'error' => 'Your session has expired. Sign in again.'], 401);
    }

    $requestUri = $_SERVER['REQUEST_URI'] ?? '';
    $return = safe_return_url($requestUri, app_portal_context());
    $expired = !empty($_SESSION['session_expired']);
    unset($_SESSION['session_expired']);
    $query = [];
    $query['portal'] = app_portal_context();
    if ($expired) $query['expired'] = '1';
    if ($return !== null) $query['return'] = $return;
    $loginUrl = portal_context_url(APP_URL . '/login.php', app_portal_context());
    if ($query) {
        $parts = parse_url($loginUrl);
        $existing = [];
        if ($parts !== false && isset($parts['query'])) {
            parse_str($parts['query'], $existing);
        }
        foreach ($query as $key => $value) {
            if ($value !== null && $value !== '') {
                $existing[$key] = $value;
            }
        }
        $loginUrl = ($parts['scheme'] ?? '') !== '' || ($parts['host'] ?? '') !== ''
            ? $parts['scheme'] . '://' . ($parts['host'] ?? '') . $parts['path'] . '?' . http_build_query($existing, '', '&', PHP_QUERY_RFC3986) . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '')
            : $parts['path'] . '?' . http_build_query($existing, '', '&', PHP_QUERY_RFC3986) . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
    }
    header('Location: ' . $loginUrl);
    exit;
}
