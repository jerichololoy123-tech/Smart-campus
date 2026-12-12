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

$authenticatedUser = current_user();
if (!$authenticatedUser) {
    $requestedPortal = app_portal_context();
    $providedTabToken = is_string($_SERVER['HTTP_X_SMART_AUTH_CONTEXT'] ?? null)
        ? (string)$_SERVER['HTTP_X_SMART_AUTH_CONTEXT'] : '';
    $resolvedTab = $providedTabToken !== '' ? tab_auth_resolve($providedTabToken) : null;

    // A valid identity requesting another portal is an authorization failure,
    // not an expired login. Keep API clients from treating a valid but
    // wrong-portal context as a reason to sign in again.
    if ($resolvedTab !== null && $resolvedTab['portal'] !== $requestedPortal) {
        if ($IS_API) {
            json_response([
                'ok' => false,
                'error' => 'This account is not authorized for the requested portal.',
                'error_code' => 'PORTAL_CONTEXT_MISMATCH',
            ], 403);
        }
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('This account is not authorized for the requested portal.');
    }

    if ($IS_API) {
        json_response([
            'ok' => false,
            'error' => 'This tab authentication context expired or is unavailable. Sign in again.',
            'error_code' => 'TAB_CONTEXT_INVALID',
        ], 401);
    }

    $requestUri = $_SERVER['REQUEST_URI'] ?? '';
    $return = safe_return_url($requestUri, $requestedPortal);
    $expired = !empty($_SESSION['session_expired'])
        || ($providedTabToken !== '' && $resolvedTab === null);
    unset($_SESSION['session_expired']);
    $query = [];
    $query['tab_restore'] = '1';
    if ($expired) $query['expired'] = '1';
    if ($return !== null) $query['return'] = $return;
    $loginUrl = APP_URL . '/login.php';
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

if (($authenticatedUser['role_name'] ?? '') === 'student') {
    $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $verificationAllowed = str_ends_with($scriptName, '/student-status.php')
        || str_contains($scriptName, '/api/auth/')
        || str_ends_with($scriptName, '/api/identifications.php')
        || str_ends_with($scriptName, '/api/students/profile.php')
        || str_ends_with($scriptName, '/api/files/identification-document.php')
        || str_ends_with($scriptName, '/logout.php');
    $accountState = student_portal_access_state($authenticatedUser);
    if (!$verificationAllowed && $accountState !== 'ELIGIBLE') {
        audit('STUDENT_PORTAL_ACCESS_BLOCKED', 'student',
            (int)($authenticatedUser['student_id'] ?? 0), null, $accountState);
        if ($IS_API) {
            json_response([
                'ok' => false,
                'error' => 'This Student Portal feature is unavailable until account verification is approved.',
                'error_code' => 'STUDENT_VERIFICATION_REQUIRED',
                'account_state' => $accountState,
            ], 403);
        }
        header('Location: ' . APP_URL . '/student-status.php');
        exit;
    }
}
