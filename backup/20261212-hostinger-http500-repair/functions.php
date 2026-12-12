<?php
/**
 * Smart Campus - shared server-side helpers.
 * Loaded by includes/bootstrap.php. Never included from the browser directly.
 */

if (!defined('SMART_CAMPUS')) { http_response_code(403); exit('Forbidden'); }

if (!function_exists('mb_strlen')) {
    function mb_strlen(string $value, ?string $encoding = null): int {
        unset($encoding);
        $characters = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
        return $characters === false ? strlen($value) : count($characters);
    }
}

if (!function_exists('mb_substr')) {
    function mb_substr(string $value, int $start, ?int $length = null, ?string $encoding = null): string {
        unset($encoding);
        $characters = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
        if ($characters === false) return substr($value, $start, $length);
        $slice = $length === null
            ? array_slice($characters, $start)
            : array_slice($characters, $start, $length);
        return implode('', $slice);
    }
}

if (!function_exists('mb_strtolower')) {
    function mb_strtolower(string $value, ?string $encoding = null): string {
        unset($encoding);
        return strtolower($value);
    }
}

if (!function_exists('mb_strtoupper')) {
    function mb_strtoupper(string $value, ?string $encoding = null): string {
        unset($encoding);
        return strtoupper($value);
    }
}

if (!function_exists('mb_strimwidth')) {
    function mb_strimwidth(string $value, int $start, int $width, string $trimMarker = '', ?string $encoding = null): string {
        unset($encoding);
        $characters = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
        if ($characters === false) return substr($value, $start, $width);
        $slice = array_slice($characters, $start, $width);
        $result = implode('', $slice);
        if (count($characters) > $start + $width) {
            $result .= $trimMarker;
        }
        return $result;
    }
}

/* ------------------------------------------------------------------ *
 * Output escaping
 * ------------------------------------------------------------------ */
function e(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function smart_campus_icon(string $name, array $attributes = []): string {
    $icons = [
        'dot' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="5.5"></circle></svg>',
        'menu' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M4 12h16M4 17h16"></path></svg>',
        'bell' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M7 10a5 5 0 0 1 10 0v4.6L18.5 17H5.5L7 14.6V10Z"></path><path d="M10 19a2 2 0 0 0 4 0"></path></svg>',
        'dashboard' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5"></rect><rect x="13.5" y="3.5" width="7" height="4.5" rx="1.5"></rect><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"></rect><rect x="3.5" y="13.5" width="7" height="4.5" rx="1.5"></rect></svg>',
        'layout-dashboard' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5"></rect><rect x="13.5" y="3.5" width="7" height="4.5" rx="1.5"></rect><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"></rect><rect x="3.5" y="13.5" width="7" height="4.5" rx="1.5"></rect></svg>',
        'search' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="5.5"></circle><path d="M16 16l4 4"></path></svg>',
        'package-plus' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M9 8.75 4.75 11l7.5 3.75L19.75 11 15.5 8.75"></path><path d="M4.75 11v6.5l7.5 3.75 7.5-3.75V11"></path><path d="M12 5v8M8 9h8"></path></svg>',
        'package-search' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M9 8.75 4.75 11l7.5 3.75L19.75 11 15.5 8.75"></path><path d="M4.75 11v6.5l7.5 3.75 7.5-3.75V11"></path><circle cx="15.5" cy="15.5" r="3.5"></circle><path d="M17.75 17.75 20.5 20.5"></path></svg>',
        'message-circle' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12A8 8 0 0 1 7.4 18.2L4 20l1.8-3.4A8 8 0 1 1 20 12Z"></path></svg>',
        'message-square' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M5.5 18.5 4 20V6.5A2.5 2.5 0 0 1 6.5 4h11A2.5 2.5 0 0 1 20 6.5v7A2.5 2.5 0 0 1 17.5 16h-9Z"></path></svg>',
        'megaphone' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 13.5v-3l10-4.5v12L4 13.5Z"></path><path d="M14 8.5 18.5 7v10l-4.5-1.5"></path><path d="M9 16.5V19a2 2 0 0 1-2 2H6.5"></path></svg>',
        'circle-help' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.5"></circle><path d="M9.5 9.5A2.8 2.8 0 1 1 14 12.2c-1.2.9-2.2 1.5-2.2 3.3"></path><path d="M12 17.8h.01"></path></svg>',
        'clipboard-list' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5.5h7.5A1.5 1.5 0 0 1 18 7v11.5A1.5 1.5 0 0 1 16.5 20h-9A1.5 1.5 0 0 1 6 18.5V7A1.5 1.5 0 0 1 7.5 5.5H9Z"></path><path d="M9 5.5V4.5A1.5 1.5 0 0 1 10.5 3h3A1.5 1.5 0 0 1 15 4.5v1"></path><path d="M8 9h8M8 13h8M8 17h6"></path></svg>',
        'file-check' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3.5h4.5V9"></path><path d="M14 3.5v5h5"></path><path d="M5 4.5h6v5h5v10H5z"></path><path d="m8.5 14.5 1.7 1.7 3.3-4.2"></path></svg>',
        'user-round' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="3.5"></circle><path d="M5 18.5c1.5-2.4 4-3.5 7-3.5s5.5 1.1 7 3.5"></path></svg>',
        'package-check' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M9 8.75 4.75 11l7.5 3.75L19.75 11 15.5 8.75"></path><path d="M4.75 11v6.5l7.5 3.75 7.5-3.75V11"></path><path d="m9 12.5 2 2 4-5"></path></svg>',
        'scan-face' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M9 9.4a3 3 0 0 1 6 0v1A3 3 0 0 1 9 10.4v-1Z"></path><path d="M4 12a8 8 0 1 0 16 0"></path><path d="M7 17.2c1.2-1.5 3.1-2.2 5-2.2s3.8.7 5 2.2"></path></svg>',
        'history' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3.5 12a8.5 8.5 0 1 0 2.5-5.9"></path><path d="M3.5 4.5v5h5"></path><path d="M12 7.5v5l3 2"></path></svg>',
        'tags' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M7 7.5h4l7.5 7.5-4 4L7 11.5V7.5Z"></path><circle cx="10" cy="10" r="1.25"></circle><path d="M14 4h5v5"></path></svg>',
        'map-pin' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20.5s6-5.3 6-10.3A6 6 0 1 0 6 10.2c0 5 6 10.3 6 10.3Z"></path><circle cx="12" cy="10" r="2.25"></circle></svg>',
        'users' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M9 12.5a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"></path><path d="M4.5 18.5a5.5 5.5 0 0 1 9-4.2"></path><path d="M15.5 11a2.8 2.8 0 1 0 0-5.6 2.8 2.8 0 0 0 0 5.6Z"></path><path d="M18.5 18.5a4.6 4.6 0 0 0-3.5-4.5"></path></svg>',
        'activity' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12h4l2.5-6 4 12 2.5-6H21"></path></svg>',
        'bar-chart-3' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M5 19V9M12 19V5M19 19v-8"></path></svg>',
        'settings' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3.4"></circle><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.85l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06A1.7 1.7 0 0 0 15.8 19.4a1.7 1.7 0 0 0-1 .66 1.7 1.7 0 0 0-.2 1.11V21a2 2 0 1 1-4 0v-.08A1.7 1.7 0 0 0 9.1 19.4a1.7 1.7 0 0 0-1-.66 1.7 1.7 0 0 0-1.11.2l-.07.05a2 2 0 1 1-2.83-2.83l.06-.06A1.7 1.7 0 0 0 4.6 15.8a1.7 1.7 0 0 0-.66-1 1.7 1.7 0 0 0-1.11-.2H2.8a2 2 0 1 1 0-4h.08A1.7 1.7 0 0 0 4.6 9.1a1.7 1.7 0 0 0 .66-1 1.7 1.7 0 0 0-.2-1.11l-.05-.07a2 2 0 1 1 2.83-2.83l.06.06A1.7 1.7 0 0 0 9.1 4.6a1.7 1.7 0 0 0 1-.66 1.7 1.7 0 0 0 .2-1.11V2.7a2 2 0 1 1 4 0v.08A1.7 1.7 0 0 0 14.9 4.6a1.7 1.7 0 0 0 1 .66 1.7 1.7 0 0 0 1.11-.2l.07-.05a2 2 0 1 1 2.83 2.83l-.06.06A1.7 1.7 0 0 0 19.4 9.1a1.7 1.7 0 0 0 .66 1 1.7 1.7 0 0 0 1.11.2h.08a2 2 0 1 1 0 4h-.08A1.7 1.7 0 0 0 19.4 15Z"></path></svg>',
        'log-out' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M10 17v2.5A1.5 1.5 0 0 1 8.5 21h-5A1.5 1.5 0 0 1 2 19.5v-15A1.5 1.5 0 0 1 3.5 3h5A1.5 1.5 0 0 1 10 4.5V7"></path><path d="M15.5 9.5 21 15l-5.5 5.5"></path><path d="M21 15H10"></path></svg>',
        'warehouse' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9.5 12 4l9 5.5"></path><path d="M6 9.5V18h12V9.5"></path><path d="M9 12h6"></path></svg>',
        'calendar' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15.5" rx="2"></rect><path d="M7.5 3.5V7M16.5 3.5V7M3.5 10.5h17"></path></svg>',
        'calendar-check' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15.5" rx="2"></rect><path d="M7.5 3.5V7M16.5 3.5V7M3.5 10.5h17"></path><path d="m8.8 15 2 2 4.4-5.2"></path></svg>',
        'file-search' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3.5h4.5V9"></path><path d="M14 3.5v5h5"></path><path d="M5 4.5h6v5h5v10H5z"></path><circle cx="13.5" cy="15.5" r="2.8"></circle><path d="M15.3 17.2 18 19.9"></path></svg>',
        'chart-no-axes-combined' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M5 18V7M12 18V4M19 18v-9"></path><path d="M3.5 18.5h17"></path></svg>',
        'shield-check' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3.5 18.5 6v5.3A8.8 8.8 0 0 1 12 20a8.8 8.8 0 0 1-6.5-8.7V6L12 3.5Z"></path><path d="m8.8 12.3 2.1 2.1 4.3-4.9"></path></svg>',
        'box' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8.5 12 4l8 4.5v7L12 20l-8-4.5v-7Z"></path><path d="M12 4v16"></path><path d="M4 8.5l8 4.5 8-4.5"></path></svg>',
        'plus' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"></path></svg>',
        'x' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6 6l12 12M18 6 6 18"></path></svg>',
        'archive' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7.5h16v11.5a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7.5Z"></path><path d="M9 11.5h6"></path><path d="M8 4.5h8l1 3H7l1-3Z"></path></svg>',
        'arrow-left' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14.5 7 9 12l5.5 5"></path><path d="M9 12h9"></path></svg>',
        'arrow-right-left' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M8 7H18V17"></path><path d="M16 17H6V7"></path><path d="M4 4l2 3"></path><path d="M20 20l-2-3"></path></svg>',
    ];

    $selected = $icons[$name] ?? $icons['dot'];
    $extra = [];
    foreach ($attributes as $key => $value) {
        $extra[] = sprintf('%s="%s"', htmlspecialchars((string)$key, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }
    if ($extra !== []) {
        $replacementCount = 0;
        return str_replace('<svg', '<svg ' . implode(' ', $extra), $selected, $replacementCount);
    }
    return $selected;
}

function item_type_indicator(string $type): string {
    $type = strtoupper($type);
    if ($type === 'LOST') {
        return '<span class="item-type item-type-lost"><span class="item-type-dot" aria-hidden="true"></span>LOST</span>';
    }
    if ($type === 'FOUND') {
        return '<span class="item-type item-type-found"><span class="item-type-dot" aria-hidden="true"></span>FOUND</span>';
    }
    return '';
}

/* ------------------------------------------------------------------ *
 * Session
 * ------------------------------------------------------------------ */
function normalize_portal_context($context): ?string {
    if (!is_string($context)) return null;
    return match (strtolower(trim($context))) {
        'student' => 'student',
        'staff', 'office_a' => 'staff',
        'security', 'office_b' => 'security',
        'admin' => 'admin',
        default => null,
    };
}

function portal_context_from_referrer(): ?string {
    if (empty($_SERVER['HTTP_REFERER']) || !defined('APP_ORIGIN') || !defined('APP_URL')) return null;
    $referer = parse_url((string)$_SERVER['HTTP_REFERER']);
    if ($referer === false || !isset($referer['scheme'], $referer['host'], $referer['path'])) return null;
    $refererOrigin = strtolower($referer['scheme']) . '://' . strtolower($referer['host'])
        . (isset($referer['port']) ? ':' . (int)$referer['port'] : '');
    if (!hash_equals(strtolower(APP_ORIGIN), $refererOrigin)) return null;
    $path = (string)$referer['path'];
    if (APP_URL !== '' && !str_starts_with($path, APP_URL . '/')) return null;
    $relative = APP_URL === '' ? $path : substr($path, strlen(APP_URL));
    $query = [];
    parse_str((string)($referer['query'] ?? ''), $query);
    $validPortal = normalize_portal_context($query['portal'] ?? null);

    // These two pages are explicitly shared by more than one portal role.
    // Their URL directories alone do not identify the caller's portal, so
    // honor a validated portal context from the page URL.
    if ($relative === '/student/profile-view.php') {
        return in_array($validPortal, ['student', 'staff', 'admin'], true)
            ? $validPortal
            : 'student';
    }
    if ($relative === '/admin/notifications.php') {
        return in_array($validPortal, ['staff', 'admin'], true)
            ? $validPortal
            : 'admin';
    }

    if (str_starts_with($relative, '/student/')) return 'student';
    if (str_starts_with($relative, '/office-a/')) return 'staff';
    if (str_starts_with($relative, '/staff/')) return 'security';
    if (str_starts_with($relative, '/admin/')) return 'admin';
    if ($relative === '/administrative-oversight-request.php') {
        return in_array($validPortal, ['staff','security'], true) ? $validPortal : null;
    }
    if ($relative === '/student-verify.php' || $relative === '/register.php') return 'student';
    if (in_array($relative, ['/login.php','/forgot-password.php','/reset-password.php','/account.php','/help.php'], true)) return $validPortal;
    return null;
}

function app_portal_context(): string {
    $hasRequestedPortal = array_key_exists('portal', $_GET) || array_key_exists('portal', $_POST);
    $requested = normalize_portal_context($_GET['portal'] ?? $_POST['portal'] ?? null);
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (str_ends_with($script, '/student/profile-view.php')) {
        if (in_array($requested, ['student', 'staff', 'admin'], true)) {
            return $requested;
        }
        $refererContext = portal_context_from_referrer();
        return in_array($refererContext, ['student', 'staff', 'admin'], true)
            ? $refererContext
            : 'student';
    }
    if (str_ends_with($script, '/admin/notifications.php')) {
        if (in_array($requested, ['staff', 'admin'], true)) {
            return $requested;
        }
        $refererContext = portal_context_from_referrer();
        return in_array($refererContext, ['staff', 'admin'], true)
            ? $refererContext
            : 'admin';
    }
    if (str_starts_with($script, APP_URL . '/student/')
        || str_ends_with($script, '/student-verify.php')) {
        return 'student';
    }
    if (str_starts_with($script, APP_URL . '/office-a/')) {
        return 'staff';
    }
    if (str_ends_with($script, '/admin/reports.php')
        || str_ends_with($script, '/admin/claims.php')
        || str_ends_with($script, '/admin/claim-details.php')) {
        $refererContext = portal_context_from_referrer();
        if (in_array($requested, ['staff','security','admin'], true)) {
            return $requested;
        }
        if (in_array($refererContext, ['staff','security','admin'], true)) {
            return $refererContext;
        }
        return 'admin';
    }
    if (str_starts_with($script, APP_URL . '/admin/')) {
        return 'admin';
    }
    if (str_starts_with($script, APP_URL . '/staff/')) {
        return 'security';
    }
    if (str_ends_with($script, '/administrative-oversight-request.php')) {
        return is_string($requested) && in_array($requested, ['staff','security'], true)
            ? $requested
            : 'public';
    }
    if (str_starts_with($script, APP_URL . '/api/')) {
        $refererContext = portal_context_from_referrer();
        // Fetch clients can legitimately omit Referer (privacy settings,
        // extensions, or a strict referrer policy). The explicit portal query
        // only selects the matching anonymous session/CSRF namespace; it never
        // establishes identity or role, which still comes from tab_auth_resolve.
        if ($refererContext === null) return $requested ?? 'public';
        if ($hasRequestedPortal && ($requested === null || $requested !== $refererContext)) {
            return 'public';
        }
        return $refererContext;
    }
    if ($requested !== null) {
        return $requested;
    }
    if (str_ends_with($script, '/login.php')) {
        return 'public';
    }

    return 'public';
}

function app_session_name(?string $context = null): string {
    unset($context);
    return 'SC_AUTH';
}

function student_portal_access_state(array $account): string {
    $accountStatus = strtoupper(trim((string)($account['account_status'] ?? '')));
    $studentStatus = strtoupper(trim((string)($account['student_status'] ?? '')));
    $verificationStatus = strtoupper(trim((string)($account['student_id_verification_status'] ?? 'PENDING')));
    $accountApprovalStatus = strtoupper(trim((string)($account['security_account_status'] ?? 'PENDING')));
    $documentStatus = strtoupper(trim((string)($account['required_document_status'] ?? 'NOT_SUBMITTED')));

    if ($accountStatus === 'SUSPENDED' || $studentStatus === 'SUSPENDED') {
        return 'ACCOUNT_SUSPENDED';
    }
    if ($accountStatus === 'DISABLED') {
        return 'ACCOUNT_NOT_ACTIVE';
    }
    if ($accountApprovalStatus === 'REJECTED') {
        return 'ACCOUNT_REJECTED';
    }
    if ($accountStatus !== 'ACTIVE' || $studentStatus !== 'ENROLLED') {
        return 'ACCOUNT_NOT_ACTIVE';
    }
    if (empty($account['email_verified_at'])) {
        return 'EMAIL_NOT_VERIFIED';
    }
    if ($verificationStatus === 'REJECTED') {
        return 'SECURITY_STUDENT_ID_REJECTED';
    }
    if ($documentStatus === 'RESUBMISSION_REQUIRED') {
        return 'RESUBMISSION_REQUIRED';
    }
    if ($documentStatus === 'NOT_SUBMITTED') {
        return 'DOCUMENTS_INCOMPLETE';
    }
    if ($documentStatus !== 'VERIFIED') {
        return 'DOCUMENTS_PENDING';
    }
    if (in_array($verificationStatus, ['REQUIRES_REVIEW','MISMATCH','NEEDS_MANUAL_REVIEW','UNDER_REVIEW'], true)) {
        return 'UNDER_REVIEW';
    }
    if ($verificationStatus !== 'VERIFIED') {
        return 'SECURITY_STUDENT_ID_PENDING';
    }
    return $accountApprovalStatus === 'APPROVED' ? 'ELIGIBLE' : 'SECURITY_ACCOUNT_PENDING';
}

function student_required_document_status(PDO $pdo, int $userId): string {
    if ($userId < 1) return 'NOT_SUBMITTED';

    $stmt = $pdo->prepare(
        "SELECT status,file_reference
           FROM identification_documents
          WHERE owner_user_id=? AND subject_role='student' AND is_current=1
            AND document_type IN ('STUDENT_ID_FRONT','COR')"
    );
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $statuses = [];
    $hasAvailableFile = false;
    foreach ($rows as $row) {
        $reference = (string)$row['file_reference'];
        $path = UPLOAD_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $reference);
        if (!is_file($path) || !is_readable($path)) continue;
        $statuses[] = (string)$row['status'];
        $hasAvailableFile = true;
    }
    if (!$hasAvailableFile) return 'NOT_SUBMITTED';

    if (in_array('VERIFIED', $statuses, true)) return 'VERIFIED';
    if (array_intersect($statuses, ['REJECTED', 'REQUIRES_RESUBMISSION'])) {
        return 'RESUBMISSION_REQUIRED';
    }
    if (array_intersect($statuses, ['PENDING', 'UPLOADED', 'UNDER_REVIEW'])) {
        return 'PENDING';
    }
    return 'NOT_SUBMITTED';
}

function student_verification_snapshot(PDO $pdo, int $userId): array {
    if ($userId < 1) {
        return [
            'account_status' => 'NOT_FOUND',
            'email_status' => 'NOT_VERIFIED',
            'student_id_submission_status' => 'NOT_SUBMITTED',
            'student_id_review_status' => 'NOT_SUBMITTED',
            'required_document_status' => 'NOT_SUBMITTED',
            'security_account_status' => 'PENDING',
            'account_access_status' => 'RESTRICTED',
            'mismatch' => false,
            'mismatch_reasons' => [],
            'documents' => [],
        ];
    }

    $accountStmt = $pdo->prepare(
        "SELECT u.status AS account_status,u.email_verified_at,
                s.student_id,s.student_number,s.first_name,s.last_name,s.program,s.year_level,
                s.status AS student_status,s.security_account_status,
                siv.verification_status AS student_id_review_status,
                siv.rejection_reason AS student_id_rejection_reason
           FROM users u
           JOIN roles r ON r.role_id=u.role_id AND r.role_name='student'
           JOIN students s ON s.user_id=u.user_id
           LEFT JOIN student_id_verifications siv ON siv.student_id=s.student_id
          WHERE u.user_id=? LIMIT 1"
    );
    $accountStmt->execute([$userId]);
    $account = $accountStmt->fetch(PDO::FETCH_ASSOC);
    if (!$account) {
        return student_verification_snapshot($pdo, 0);
    }

    $documentStmt = $pdo->prepare(
        "SELECT document_id,document_type,file_reference,status,submitted_at,reviewed_at,
                rejection_reason,verification_notes
           FROM identification_documents
          WHERE owner_user_id=? AND subject_role='student' AND is_current=1
            AND document_type IN ('STUDENT_ID_FRONT','STUDENT_ID_BACK','COR')
          ORDER BY FIELD(document_type,'STUDENT_ID_FRONT','STUDENT_ID_BACK','COR')"
    );
    $documentStmt->execute([$userId]);
    $documents = $documentStmt->fetchAll(PDO::FETCH_ASSOC);

    $documentsByType = [];
    foreach ($documents as $document) {
        $reference = (string)$document['file_reference'];
        $path = UPLOAD_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $reference);
        $document['file_available'] = is_file($path) && is_readable($path);
        $document['submission_status'] = $document['file_available'] ? 'UPLOADED' : 'UPLOAD_FAILED';
        $documentsByType[(string)$document['document_type']] = $document;
    }

    $front = $documentsByType['STUDENT_ID_FRONT'] ?? null;
    $cor = $documentsByType['COR'] ?? null;
    $studentIdSubmission = $front && $front['file_available']
        ? 'UPLOADED'
        : ($front ? 'UPLOAD_FAILED' : 'NOT_SUBMITTED');
    $requiredDocumentStatus = student_required_document_status($pdo, $userId);

    $mismatchReasons = [];
    $officialStmt = $pdo->prepare(
        'SELECT first_name,last_name,program,year_level,status
           FROM official_student_records
          WHERE student_number=? LIMIT 1'
    );
    $officialStmt->execute([(string)$account['student_number']]);
    $official = $officialStmt->fetch(PDO::FETCH_ASSOC);
    if ($official) {
        if (strcasecmp(trim((string)$official['first_name']), trim((string)$account['first_name'])) !== 0) {
            $mismatchReasons[] = 'First name differs from the official record';
        }
        if (strcasecmp(trim((string)$official['last_name']), trim((string)$account['last_name'])) !== 0) {
            $mismatchReasons[] = 'Last name differs from the official record';
        }
        if (!empty($official['program'])
            && strcasecmp(trim((string)$official['program']), trim((string)($account['program'] ?? ''))) !== 0) {
            $mismatchReasons[] = 'Program differs from the official record';
        }
        if (!empty($official['year_level'])
            && (int)$official['year_level'] !== (int)($account['year_level'] ?? 0)) {
            $mismatchReasons[] = 'Year level differs from the official record';
        }
        if (!in_array((string)$official['status'], ['ACTIVE', 'INACTIVE'], true)) {
            $mismatchReasons[] = 'Institutional status requires review';
        }
    }

    $idReviewStatus = strtoupper(trim((string)($account['student_id_review_status'] ?? '')));
    if (!$idReviewStatus) $idReviewStatus = $studentIdSubmission === 'NOT_SUBMITTED'
        ? 'NOT_SUBMITTED'
        : 'PENDING';
    if ($mismatchReasons && $idReviewStatus !== 'VERIFIED') {
        $idReviewStatus = 'MISMATCH';
    }

    $accessStatus = student_portal_access_state([
        'account_status' => $account['account_status'],
        'student_status' => $account['student_status'],
        'security_account_status' => $account['security_account_status'],
        'email_verified_at' => $account['email_verified_at'],
        'student_id_verification_status' => $idReviewStatus,
        'required_document_status' => $requiredDocumentStatus,
    ]) === 'ELIGIBLE' ? 'ALLOWED' : 'RESTRICTED';

    return [
        'account_status' => (string)$account['account_status'],
        'email_status' => $account['email_verified_at'] ? 'VERIFIED' : 'NOT_VERIFIED',
        'email_verified_at' => $account['email_verified_at'],
        'student_id_submission_status' => $studentIdSubmission,
        'student_id_review_status' => $idReviewStatus,
        'student_id_rejection_reason' => $account['student_id_rejection_reason'],
        'required_document_status' => $requiredDocumentStatus,
        'security_account_status' => (string)$account['security_account_status'],
        'account_access_status' => $accessStatus,
        'mismatch' => $mismatchReasons !== [],
        'mismatch_reasons' => $mismatchReasons,
        'documents' => $documentsByType,
    ];
}

function revoke_user_remember_tokens(int $userId): void {
    global $pdo;
    $stmt = $pdo->prepare('UPDATE remember_tokens SET revoked_at=COALESCE(revoked_at,NOW()) WHERE user_id=? AND revoked_at IS NULL');
    $stmt->execute([$userId]);
}

function tab_auth_table_available(): bool {
    global $pdo;
    static $available = null;
    if ($available !== null) return $available;
    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.tables
              WHERE table_schema=DATABASE() AND table_name='auth_contexts'"
        );
        $stmt->execute();
        $available = (int)$stmt->fetchColumn() === 1;
    } catch (Throwable $exception) {
        $available = false;
    }
    return $available;
}

function tab_auth_normalize_portal(string $role): ?string {
    return normalize_portal_context($role);
}

function tab_auth_create(int $userId, string $role, ?int $ttlSeconds = null, ?string $pendingChallenge = null, ?int $pendingStudentId = null): array {
    global $pdo;
    if (!tab_auth_table_available()) {
        throw new RuntimeException('Authentication context storage is unavailable.');
    }
    $portal = tab_auth_normalize_portal($role);
    if ($portal === null) throw new InvalidArgumentException('Invalid authentication role.');
    $token = bin2hex(random_bytes(32));
    $csrf = bin2hex(random_bytes(32));
    $seconds = $ttlSeconds ?? (12 * 60 * 60);
    $stmt = $pdo->prepare(
        "INSERT INTO auth_contexts
            (user_id,portal,token_hash,csrf_hash,auth_state,pending_user_id,pending_student_id,pending_challenge_hash,
             ip_address,user_agent,created_at,last_used_at,expires_at)
         VALUES
            (?,?,?,?,?,?,?,?,?,?,NOW(),NOW(),DATE_ADD(NOW(),INTERVAL ? SECOND))"
    );
    $stmt->execute([
        $userId,
        $portal,
        hash('sha256', $token),
        hash('sha256', $csrf),
        $pendingChallenge === null ? 'ACTIVE' : 'PENDING',
        $pendingChallenge === null ? null : $userId,
        $pendingStudentId,
        $pendingChallenge === null ? null : hash('sha256', $pendingChallenge),
        is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : null,
        is_string($_SERVER['HTTP_USER_AGENT'] ?? null) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
        $seconds,
    ]);
    return [
        'token' => $token,
        'csrf' => $csrf,
        'portal' => $portal,
        'context_id' => (int)$pdo->lastInsertId(),
    ];
}

function tab_auth_resolve(?string $token = null): ?array {
    global $pdo;
    if (!tab_auth_table_available()) return null;
    $token ??= is_string($_SERVER['HTTP_X_SMART_AUTH_CONTEXT'] ?? null)
        ? $_SERVER['HTTP_X_SMART_AUTH_CONTEXT']
        : null;
    if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token)) return null;
    $stmt = $pdo->prepare(
        "SELECT ac.context_id,ac.user_id,ac.portal,ac.auth_state,ac.pending_user_id,
                ac.pending_student_id,ac.pending_challenge_hash,ac.csrf_hash,
                ac.created_at,ac.last_used_at,ac.expires_at,
                u.status AS user_status,u.password_changed_at,r.role_name,
                s.status AS student_status,s.student_id
           FROM auth_contexts ac
           JOIN users u ON u.user_id=ac.user_id
           JOIN roles r ON r.role_id=u.role_id
           LEFT JOIN students s ON s.user_id=u.user_id
          WHERE ac.token_hash=? AND ac.revoked_at IS NULL
            AND ac.expires_at>NOW()
          LIMIT 1"
    );
    $stmt->execute([hash('sha256', $token)]);
    $row = $stmt->fetch();
    if (!$row || $row['user_status'] !== 'ACTIVE') return null;
    $contextLifetime = max(0, strtotime((string)$row['expires_at']) - strtotime((string)$row['created_at']));
    $timeoutSeconds = $contextLifetime > 12 * 60 * 60
        ? 30 * 24 * 60 * 60
        : max(5, min(240, (int)setting('session_timeout_minutes', '30'))) * 60;
    if (strtotime((string)$row['last_used_at']) + $timeoutSeconds <= time()
        || ($row['password_changed_at'] !== null
            && strtotime((string)$row['created_at']) < strtotime((string)$row['password_changed_at']))) {
        $pdo->prepare('UPDATE auth_contexts SET revoked_at=COALESCE(revoked_at,NOW()) WHERE context_id=?')
            ->execute([(int)$row['context_id']]);
        return null;
    }
    $role = normalize_role_name((string)$row['role_name']);
    if ($row['portal'] !== $role) return null;
    if ($role === 'student' && empty($row['student_id'])) return null;
    $pdo->prepare(
        "UPDATE auth_contexts SET last_used_at=NOW()
          WHERE context_id=? AND revoked_at IS NULL"
    )->execute([(int)$row['context_id']]);
    return $row;
}

function tab_auth_revoke(?string $token = null): bool {
    global $pdo;
    if (!tab_auth_table_available()) return false;
    $token ??= is_string($_SERVER['HTTP_X_SMART_AUTH_CONTEXT'] ?? null)
        ? $_SERVER['HTTP_X_SMART_AUTH_CONTEXT']
        : null;
    if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token)) return false;
    $stmt = $pdo->prepare(
        "UPDATE auth_contexts SET revoked_at=COALESCE(revoked_at,NOW())
          WHERE token_hash=? AND revoked_at IS NULL"
    );
    $stmt->execute([hash('sha256', $token)]);
    return $stmt->rowCount() === 1;
}

function tab_auth_revoke_user(int $userId): int {
    global $pdo;
    if (!tab_auth_table_available() || $userId < 1) return 0;
    $stmt = $pdo->prepare(
        "UPDATE auth_contexts
            SET revoked_at=COALESCE(revoked_at,NOW()), auth_state='REVOKED',
                pending_user_id=NULL,pending_student_id=NULL,pending_challenge_hash=NULL
          WHERE user_id=? AND revoked_at IS NULL"
    );
    $stmt->execute([$userId]);
    revoke_user_remember_tokens($userId);
    return $stmt->rowCount();
}

function tab_auth_resolve_pending_session(): ?array {
    global $pdo;
    $pending = $_SESSION['pending_student_verification'] ?? null;
    if (!is_array($pending) || (int)($pending['expires_at'] ?? 0) < time()) {
        app_session_unbind_pending_student();
        return null;
    }
    $contextId = (int)($pending['context_id'] ?? 0);
    $userId = (int)($pending['user_id'] ?? 0);
    $challengeHash = $pending['challenge_hash'] ?? null;
    if ($contextId < 1 || $userId < 1 || !is_string($challengeHash)
        || !preg_match('/\A[a-f0-9]{64}\z/', $challengeHash)) {
        app_session_unbind_pending_student();
        return null;
    }
    $stmt = $pdo->prepare(
        "SELECT ac.context_id,ac.user_id,ac.portal,ac.auth_state,ac.pending_user_id,
                ac.pending_student_id,ac.pending_challenge_hash,ac.csrf_hash,
                ac.created_at,ac.last_used_at,ac.expires_at,
                u.status AS user_status,u.password_changed_at,r.role_name,
                s.status AS student_status,s.student_id
           FROM auth_contexts ac
           JOIN users u ON u.user_id=ac.user_id
           JOIN roles r ON r.role_id=u.role_id
           LEFT JOIN students s ON s.user_id=u.user_id
          WHERE ac.context_id=? AND ac.pending_user_id=? 
            AND ac.pending_challenge_hash=? AND ac.auth_state='PENDING'
            AND ac.revoked_at IS NULL AND ac.expires_at>NOW()
          LIMIT 1"
    );
    $stmt->execute([$contextId, $userId, $challengeHash]);
    $row = $stmt->fetch();
    if (!$row || $row['user_status'] !== 'ACTIVE') return null;
    $role = normalize_role_name((string)$row['role_name']);
    if ($role !== 'student' || $row['portal'] !== 'student' || empty($row['student_id'])) return null;
    return $row;
}

function tab_auth_revoke_pending_session(): bool {
    global $pdo;
    $pending = $_SESSION['pending_student_verification'] ?? null;
    if (!is_array($pending)) return false;
    $contextId = (int)($pending['context_id'] ?? 0);
    if ($contextId < 1) return false;
    $stmt = $pdo->prepare(
        "UPDATE auth_contexts SET auth_state='REVOKED',revoked_at=COALESCE(revoked_at,NOW()),
                pending_user_id=NULL,pending_student_id=NULL,pending_challenge_hash=NULL
          WHERE context_id=? AND auth_state='PENDING'"
    );
    $stmt->execute([$contextId]);
    app_session_unbind_pending_student();
    return $stmt->rowCount() === 1;
}

function portal_context_url(string $url, ?string $context = null): string {
    $context ??= app_portal_context();
    if ($context === 'staff') $context = 'staff';
    if ($context === 'security') $context = 'security';
    if (!in_array($context, ['student', 'staff', 'security', 'admin'], true)) {
        return $url;
    }
    $parts = parse_url($url);
    if ($parts === false) {
        return $url;
    }

    $query = [];
    if (isset($parts['query'])) {
        parse_str($parts['query'], $query);
    }
    $query['portal'] = $context;
    $path = $parts['path'] ?? '';
    $fragment = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';
    return $path . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) . $fragment;
}

function app_session_start(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $portal = app_portal_context();
    $timeoutMinutes = max(5, min(240, (int)setting('session_timeout_minutes', '30')));
    $absoluteLifetimeSeconds = 12 * 60 * 60;
    // PHP's process-wide default is 24 minutes, shorter than the app's 30-minute
    // idle timeout. Keep session files through the app's full absolute lifetime
    // plus a small buffer so app checks, not PHP GC, decide when to expire them.
    $gcLifetimeSeconds = max($timeoutMinutes * 60, $absoluteLifetimeSeconds + 300);

    // Use an app-specific session directory. Sharing PHP's global session
    // directory lets other local PHP apps garbage-collect these files using
    // their own shorter gc_maxlifetime setting.
    $configuredDirectory = trim((string)(getenv('APP_SESSION_DIR') ?: ''));
    if ($configuredDirectory === '') {
        if (APP_ENV === 'production') {
            error_log('APP_SESSION_DIR must be configured in production.');
            http_response_code(500);
            exit('Session storage configuration error.');
        }
        $configuredDirectory = APP_ROOT . DIRECTORY_SEPARATOR . 'runtime' . DIRECTORY_SEPARATOR . 'sessions';
    } else {
        $isAbsolute = str_starts_with($configuredDirectory, '/')
            || str_starts_with($configuredDirectory, '\\\\')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $configuredDirectory) === 1;
        if (!$isAbsolute) {
            error_log('APP_SESSION_DIR must be an absolute path.');
            http_response_code(500);
            exit('Session storage configuration error.');
        }
    }
    if (!is_dir($configuredDirectory)
        && !@mkdir($configuredDirectory, 0700, true)
        && !is_dir($configuredDirectory)) {
        error_log('Could not create the Smart Campus session directory.');
        http_response_code(500);
        exit('Session storage configuration error.');
    }
    $sessionDirectory = realpath($configuredDirectory);
    $applicationDirectory = realpath(APP_ROOT);
    if ($sessionDirectory === false || !is_dir($sessionDirectory) || !is_writable($sessionDirectory)
        || ($applicationDirectory !== false && APP_ENV === 'production'
            && strncasecmp(rtrim($sessionDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR,
                rtrim($applicationDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR,
                strlen(rtrim($applicationDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) === 0)) {
        error_log('Smart Campus session storage must be writable and private; production storage must be outside the web root.');
        http_response_code(500);
        exit('Session storage configuration error.');
    }

    // Preserve existing active sessions during the one-time move from PHP's
    // shared save directory into this application's private directory.
    $legacySavePath = trim((string)ini_get('session.save_path'));
    $legacyParts = explode(';', $legacySavePath);
    $legacyDirectory = end($legacyParts);
    $legacyDirectory = is_string($legacyDirectory) && $legacyDirectory !== ''
        ? $legacyDirectory : sys_get_temp_dir();
    $sessionCookieName = app_session_name($portal);
    $existingSessionId = $_COOKIE[$sessionCookieName] ?? '';
    $legacySessionMigration = false;
    if (!is_string($existingSessionId) || !preg_match('/\A[A-Za-z0-9,-]{16,128}\z/', $existingSessionId)) {
        $existingSessionId = '';
        foreach (['SC_STUDENT', 'SC_STAFF', 'SC_SECURITY', 'SC_ADMIN', 'SC_PUBLIC'] as $legacyCookieName) {
            $legacySessionId = $_COOKIE[$legacyCookieName] ?? '';
            if (is_string($legacySessionId)
                && preg_match('/\A[A-Za-z0-9,-]{16,128}\z/', $legacySessionId)) {
                $existingSessionId = $legacySessionId;
                $legacySessionMigration = true;
                break;
            }
        }
    }
    if (is_string($existingSessionId)
        && preg_match('/\A[A-Za-z0-9,-]{16,128}\z/', $existingSessionId)) {
        $legacySessionFile = rtrim($legacyDirectory, '\\/') . DIRECTORY_SEPARATOR . 'sess_' . $existingSessionId;
        $privateSessionFile = rtrim($sessionDirectory, '\\/') . DIRECTORY_SEPARATOR . 'sess_' . $existingSessionId;
        if (!is_file($privateSessionFile) && is_file($legacySessionFile)) {
            $source = @fopen($legacySessionFile, 'rb');
            if ($source !== false) {
                if (flock($source, LOCK_SH)) {
                    $contents = stream_get_contents($source, 2 * 1024 * 1024 + 1);
                    flock($source, LOCK_UN);
                    if (is_string($contents) && strlen($contents) <= 2 * 1024 * 1024) {
                        $destination = @fopen($privateSessionFile, 'x+b');
                        if ($destination !== false) {
                            if (flock($destination, LOCK_EX)) {
                                $written = fwrite($destination, $contents);
                                fflush($destination);
                                flock($destination, LOCK_UN);
                                if ($written !== strlen($contents)) {
                                    fclose($destination);
                                    @unlink($privateSessionFile);
                                    $destination = false;
                                }
                            } else {
                                fclose($destination);
                                @unlink($privateSessionFile);
                                $destination = false;
                            }
                            if ($destination !== false) fclose($destination);
                        }
                    }
                }
                fclose($source);
            }
        }
    }

    $isHttps = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.save_path', $sessionDirectory);
    ini_set('session.gc_maxlifetime', (string)$gcLifetimeSeconds);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => defined('APP_URL') && APP_URL !== '' ? APP_URL : '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => APP_ENV === 'production' || $isHttps,
    ]);
    session_name(app_session_name($portal));
    if (is_string($existingSessionId)
        && preg_match('/\A[A-Za-z0-9,-]{16,128}\z/', $existingSessionId)) {
        session_id($existingSessionId);
    }
    if ($legacySessionMigration) {
        setcookie(
            app_session_name($portal),
            $existingSessionId,
            session_get_cookie_params()
        );
    }
    session_start();

    // PHP sessions hold shared, non-identity form and CSRF state only. Every
    // protected request must carry its own server-validated tab context.
    $_SESSION['last_seen'] = time();
}

function app_session_bind_authenticated_user(int $userId, string $role, ?string $portal = null): void {
    if (session_status() !== PHP_SESSION_ACTIVE) app_session_start();
    $normalizedRole = normalize_role_name($role);
    $normalizedPortal = normalize_portal_context($portal ?? $normalizedRole);
    if ($normalizedRole === '' || $normalizedPortal === null) {
        throw new InvalidArgumentException('Invalid authenticated session identity.');
    }
    if (empty($_SESSION['authenticated_user_id'])
        || (int)$_SESSION['authenticated_user_id'] !== $userId
        || ($_SESSION['authenticated_role'] ?? null) !== $normalizedRole
        || ($_SESSION['authenticated_portal'] ?? null) !== $normalizedPortal) {
        session_regenerate_id(true);
    }
    $_SESSION['authenticated_user_id'] = $userId;
    $_SESSION['authenticated_role'] = $normalizedRole;
    $_SESSION['authenticated_portal'] = $normalizedPortal;
    $_SESSION['login_time'] = time();
    $_SESSION['last_seen'] = time();
}

function app_session_unbind_authenticated_user(): void {
    unset(
        $_SESSION['authenticated_user_id'],
        $_SESSION['authenticated_role'],
        $_SESSION['authenticated_portal'],
        $_SESSION['login_time'],
        $_SESSION['last_seen']
    );
}

function app_session_destroy(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) app_session_start();

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 3600,
            'path' => $params['path'] ?? '/',
            'domain' => $params['domain'] ?? '',
            'secure' => (bool)($params['secure'] ?? false),
            'httponly' => (bool)($params['httponly'] ?? true),
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }

    foreach (['SC_AUTH', 'SC_STUDENT', 'SC_STAFF', 'SC_SECURITY', 'SC_ADMIN', 'SC_PUBLIC'] as $cookieName) {
        if (isset($_COOKIE[$cookieName])) {
            setcookie($cookieName, '', [
                'expires' => time() - 3600,
                'path' => defined('APP_URL') && APP_URL !== '' ? APP_URL : '/',
                'secure' => APP_ENV === 'production' || (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off'),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            unset($_COOKIE[$cookieName]);
        }
    }

    session_destroy();
}

function app_session_bind_pending_student(int $contextId, int $userId, int $studentId, string $challengeToken): void {
    if (session_status() !== PHP_SESSION_ACTIVE) app_session_start();
    $_SESSION['pending_student_verification'] = [
        'context_id' => $contextId,
        'user_id' => $userId,
        'student_id' => $studentId,
        'challenge_hash' => hash('sha256', $challengeToken),
        'expires_at' => time() + (15 * 60),
    ];
}

function app_session_unbind_pending_student(): void {
    unset($_SESSION['pending_student_verification']);
}

/* ------------------------------------------------------------------ *
 * CSRF
 * ------------------------------------------------------------------ */
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_valid(?string $token): bool {
    return !empty($_SESSION['csrf_token']) && is_string($token)
        && hash_equals($_SESSION['csrf_token'], $token);
}

function normalize_role_name(string $role): string {
    $role = strtolower(trim($role));
    return match ($role) {
        'office_a' => 'staff',
        'office_b' => 'security',
        default => $role,
    };
}

function require_csrf(?string $token): void {
    $tabToken = is_string($_SERVER['HTTP_X_SMART_AUTH_CONTEXT'] ?? null)
        ? $_SERVER['HTTP_X_SMART_AUTH_CONTEXT'] : null;
    $tabCsrf = is_string($_SERVER['HTTP_X_SMART_CSRF'] ?? null)
        ? $_SERVER['HTTP_X_SMART_CSRF'] : null;
    if ($tabToken !== null && $tabCsrf !== null) {
        $tab = tab_auth_resolve($tabToken);
        if ($tab !== null
            && hash_equals((string)$tab['csrf_hash'], hash('sha256', $tabCsrf))) {
            return;
        }
        json_response([
            'ok' => false,
            'error' => 'Your tab session expired. Sign in again.',
            'error_code' => 'TAB_CONTEXT_INVALID',
        ], 403);
    }
    if (!csrf_valid($token)) {
        json_response([
            'ok' => false,
            'error' => 'Your security token is invalid or expired. Refresh the token and try again.',
            'error_code' => 'CSRF_INVALID',
        ], 403);
    }
}

/* ------------------------------------------------------------------ *
 * Current user
 * ------------------------------------------------------------------ */
function current_user(): ?array {
    global $pdo;
    static $cache = null;
    if ($cache !== null) return $cache;
    $token = $_SERVER['HTTP_X_SMART_AUTH_CONTEXT'] ?? null;
    $tabUserId = null;
    $authenticatedPortal = null;
    if (is_string($token) && $token !== '') {
        $tab = tab_auth_resolve($token);
        if (!$tab || ($tab['auth_state'] ?? '') !== 'ACTIVE') return null;
        $tabUserId = (int)$tab['user_id'];
        $authenticatedPortal = normalize_role_name((string)$tab['portal']);
    } else {
        $sessionUserId = (int)($_SESSION['authenticated_user_id'] ?? 0);
        $sessionRole = normalize_role_name((string)($_SESSION['authenticated_role'] ?? ''));
        $sessionPortal = normalize_portal_context($_SESSION['authenticated_portal'] ?? null);
        $loginTime = (int)($_SESSION['login_time'] ?? 0);
        $lastSeen = (int)($_SESSION['last_seen'] ?? 0);
        $timeoutMinutes = max(5, min(240, (int)setting('session_timeout_minutes', '30')));
        if ($sessionUserId < 1 || $sessionRole === '' || $sessionPortal === null
            || $loginTime < 1 || $lastSeen < 1
            || $lastSeen + ($timeoutMinutes * 60) < time()
            || $loginTime + (12 * 60 * 60) < time()) {
            app_session_unbind_authenticated_user();
            return null;
        }
        $tabUserId = $sessionUserId;
        $authenticatedPortal = $sessionPortal;
        $_SESSION['last_seen'] = time();
        $liveContext = $pdo->prepare(
            "SELECT 1 FROM auth_contexts
              WHERE user_id=? AND portal=? AND auth_state='ACTIVE'
                AND revoked_at IS NULL AND expires_at>NOW()
              LIMIT 1"
        );
        $liveContext->execute([$sessionUserId, $sessionPortal]);
        if (!$liveContext->fetchColumn()) {
            app_session_unbind_authenticated_user();
            return null;
        }
    }
    $stmt = $pdo->prepare(
        "SELECT u.user_id,u.username,u.email,u.email_verified_at,u.password_changed_at,
                u.display_name AS account_display_name,u.contact_number,
                u.profile_picture AS account_profile_picture,u.status,u.status AS account_status,
                r.role_name,s.student_id,s.student_number,s.first_name,s.last_name,
                s.program,s.year_level,s.profile_picture AS student_profile_picture,
                s.status AS student_status,s.security_account_status,
                s.security_account_rejection_reason,
                siv.verification_status AS student_id_verification_status,
                siv.verification_method AS student_id_verification_method,
                siv.rejection_reason AS student_id_rejection_reason
           FROM users u
           JOIN roles r ON r.role_id=u.role_id
           LEFT JOIN students s ON s.user_id=u.user_id
           LEFT JOIN student_id_verifications siv ON siv.student_id=s.student_id
          WHERE u.user_id=? LIMIT 1"
    );
    $stmt->execute([$tabUserId]);
    $user = $stmt->fetch();
    if (!$user || $user['status'] !== 'ACTIVE') return null;
    $user['role_name'] = normalize_role_name((string)$user['role_name']);
    if ($authenticatedPortal !== null && $user['role_name'] !== $authenticatedPortal) return null;
    $expectedPortal = app_portal_context();
    if ($expectedPortal !== 'public' && $expectedPortal !== $user['role_name']) return null;
    $user['profile_picture'] = $user['role_name'] === 'student'
        ? $user['student_profile_picture']
        : $user['account_profile_picture'];
    if ($user['role_name'] === 'student') {
        $user['required_document_status'] = student_required_document_status($pdo, (int)$user['user_id']);
    }
    $cache = $user;
    return $cache;
}

function student_id_verification_stats(PDO $pdo): array {
    $stats = $pdo->query(
        "SELECT COUNT(*) AS registered,
                COALESCE(SUM(COALESCE(siv.verification_status,'PENDING')='PENDING'),0) AS pending,
                COALESCE(SUM(siv.verification_status='VERIFIED'),0) AS verified,
                COALESCE(SUM(siv.verification_status='REJECTED'),0) AS rejected,
                COALESCE(SUM(siv.verification_status IN ('REQUIRES_REVIEW','NEEDS_MANUAL_REVIEW','MISMATCH')),0) AS requires_review,
                COALESCE(SUM(siv.verification_status='VERIFIED'
                    AND LOWER(siv.verification_method) LIKE '%automatic%'),0) AS automatic,
                COALESCE(SUM(siv.verification_status='VERIFIED'
                    AND DATE(siv.verified_at)=CURDATE()),0) AS completed_today
           FROM students s
           JOIN users u ON u.user_id=s.user_id
           JOIN roles r ON r.role_id=u.role_id AND r.role_name='student'
           LEFT JOIN student_id_verifications siv ON siv.student_id=s.student_id"
    )->fetch(PDO::FETCH_ASSOC);

    foreach ($stats as $key => $value) {
        $stats[$key] = (int)$value;
    }
    return $stats;
}

function display_name(array $u): string {
    if (!empty($u['first_name'])) return $u['first_name'] . ' ' . $u['last_name'];
    if (!empty($u['account_display_name'])) return (string)$u['account_display_name'];
    return ucfirst($u['username']);
}

function lock_staff_capacity(PDO $pdo): void {
    if (!$pdo->inTransaction()) throw new LogicException('Staff capacity must be checked in a transaction.');
    $pdo->query("SELECT role_id FROM roles WHERE role_name IN ('staff','security') ORDER BY role_id FOR UPDATE")->fetchAll();
}

function staff_capacity_counts(PDO $pdo): array {
    $stmt = $pdo->query("SELECT r.role_name, COUNT(*) AS total FROM users u JOIN roles r ON r.role_id=u.role_id WHERE r.role_name IN ('staff','security') AND u.status IN ('ACTIVE','PENDING','SUSPENDED') GROUP BY r.role_name");
    $counts = ['staff'=>0,'security'=>0];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $counts[$row['role_name']] = (int)$row['total'];
    return ['staff'=>$counts['staff'],'security'=>$counts['security'],'total'=>array_sum($counts),'limit'=>5];
}

function password_policy_error(string $password): ?string {
    if (strlen($password) < 12 || strlen($password) > 72
        || !preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password)
        || !preg_match('/\d/', $password) || !preg_match('/[^A-Za-z0-9]/', $password)) {
        return 'Use 12–72 characters with uppercase and lowercase letters, a number, and a special character.';
    }
    return null;
}

function role_display_label(string $role): string {
    return match (normalize_role_name($role)) {
        'student' => 'Student',
        'staff' => 'Lost & Found Officer',
        'security' => 'Campus Security Officer',
        'admin' => 'System Administrator',
        default => ucfirst($role),
    };
}

function portal_display_label(string $role): string {
    return match (normalize_role_name($role)) {
        'student' => 'Student Portal',
        'staff' => 'Lost & Found Office',
        'security' => 'Campus Security Office',
        'admin' => 'System Administration',
        default => APP_NAME,
    };
}

function user_initials(array $u): string {
    return initials_from_name(display_name($u));
}

function initials_from_name(string $name): string {
    $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (!$parts) return '?';
    $initials = mb_substr($parts[0], 0, 1, 'UTF-8');
    if (count($parts) > 1) {
        $initials .= mb_substr($parts[count($parts) - 1], 0, 1, 'UTF-8');
    }
    return mb_strtoupper($initials, 'UTF-8');
}

function user_has_permission(string $key): bool {
    global $pdo;
    $u = current_user();
    if (!$u) return false;
    $stmt = $pdo->prepare(
        "SELECT 1 FROM users us
           JOIN role_permissions rp ON rp.role_id = us.role_id
           JOIN permissions p ON p.permission_id = rp.permission_id
          WHERE us.user_id = ? AND p.permission_key = ? LIMIT 1"
    );
    $stmt->execute([$u['user_id'], $key]);
    return (bool)$stmt->fetchColumn();
}

function dashboard_url(string $role): string {
    $area = match (normalize_role_name($role)) {
        'student' => 'student',
        'staff' => 'office-a',
        'security' => 'staff',
        'admin' => 'admin',
        default => null,
    };
    if ($area === null) return APP_URL . '/index.php';
    $url = APP_URL . '/' . $area . '/dashboard.php';
    $context = normalize_role_name($role);
    return in_array($area, ['office-a', 'staff', 'admin'], true)
        ? portal_context_url($url, $context)
        : $url;
}

function safe_return_url(?string $candidate, string $role): ?string {
    if ($candidate === null || $candidate === '' || preg_match('/[\x00-\x1F\x7F]/', $candidate)) {
        return null;
    }

    $parts = parse_url($candidate);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host'])
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
        return null;
    }

    $path = $parts['path'] ?? '';
    if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//') || str_contains($path, '\\')) {
        return null;
    }

    if (APP_URL !== '') {
        if (!str_starts_with($path, APP_URL . '/')) {
            return null;
        }
        $path = substr($path, strlen(APP_URL));
    }

    $role = normalize_role_name($role);
    $area = match ($role) {
        'student' => 'student',
        'staff' => 'office-a',
        'security' => 'staff',
        'admin' => 'admin',
        default => null,
    };
    if ($area === null || !preg_match('#^/' . $area . '/[A-Za-z0-9._/-]+\.php$#D', $path)) {
        return null;
    }
    foreach (explode('/', $path) as $segment) {
        if ($segment === '.' || $segment === '..') {
            return null;
        }
    }
    if (!is_file(APP_ROOT . $path)) {
        return null;
    }

    $query = isset($parts['query']) ? '?' . $parts['query'] : '';
    return APP_URL . $path . $query;
}

/* ------------------------------------------------------------------ *
 * JSON helpers (API layer)
 * ------------------------------------------------------------------ */
function json_response($payload, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode($payload);
    exit;
}

/** Reads JSON body or falls back to normal POST fields. */
function request_input(): array {
    $raw = file_get_contents('php://input');
    if ($raw && str_contains((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            json_response(['ok' => false, 'error' => 'The request body contains invalid JSON.'], 400);
        }
        return $decoded;
    }
    return $_POST;
}

function require_method(string $method): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
    }
}

/* ------------------------------------------------------------------ *
 * Audit + notifications
 * ------------------------------------------------------------------ */
function audit(string $action, ?string $entityType = null, ?int $entityId = null,
               $oldValue = null, $newValue = null, ?int $actorId = null): void {
    global $pdo;
    $current = $actorId === null ? current_user() : null;
    $actor = $actorId ?? ($current['user_id'] ?? null);
    $stmt = $pdo->prepare(
        "INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, old_value, new_value, ip_address)
         VALUES (?,?,?,?,?,?,?)"
    );
    $stmt->execute([
        $actor, $action, $entityType, $entityId,
        is_null($oldValue) ? null : (is_scalar($oldValue) ? (string)$oldValue : json_encode($oldValue)),
        is_null($newValue) ? null : (is_scalar($newValue) ? (string)$newValue : json_encode($newValue)),
        $_SERVER['REMOTE_ADDR'] ?? null,
    ]);
}

function notification_priority(string $type): string {
    $type = strtoupper($type);
    if (preg_match('/FAILED|REJECT|MISMATCH|DENIED|SECURITY|OVERDUE|SUSPENDED|DISABLED|ESCALAT/', $type)) return 'HIGH';
    if (preg_match('/MESSAGE_RECEIVED|CONVERSATION_/', $type)) return 'MEDIUM';
    if (preg_match('/HANDOVER_COMPLETED|REPORT_SUBMITTED|ACCOUNT_REGISTERED|EMAIL_VERIFIED|REACTIVATED|PROFILE_UPDATED|PASSWORD_CHANGED/', $type)) return 'LOW';
    if (preg_match('/CLAIM|REPORT|MORE_INFO|READY_FOR_RELEASE|HANDOVER|NEW_STUDENT|VERIFICATION_REQUIRED/', $type)) return 'MEDIUM';
    return 'LOW';
}

function notification_tone(string $type): string {
    $type = strtoupper($type);
    if (preg_match('/FAILED|REJECT|MISMATCH|DENIED|SECURITY|OVERDUE|SUSPENDED|DISABLED/', $type)) return 'critical';
    if (str_contains($type, 'ESCALAT')) return 'warning';
    if (in_array($type, ['FOUND_ITEM_AVAILABLE', 'MATCH_CONFIRMED', 'POSSIBLE_MATCH'], true)) return 'info';
    if (preg_match('/VERIFIED|APPROVED|RELEASED|PUBLISHED|AVAILABLE|CONFIRMED|SUFFICIENT|HANDOVER_COMPLETED|REPORT_SUBMITTED|ACCOUNT_REGISTERED|REACTIVATED|PROFILE_UPDATED|PASSWORD_CHANGED|CONVERSATION_RESOLVED/', $type)) return 'success';
    if (preg_match('/CLAIM|OWNERSHIP|REPORT_REPORTED|NEW_STUDENT|MORE_INFO|READY_FOR_RELEASE|HANDOVER|PAUSED|VERIFICATION_REQUIRED/', $type)) return 'warning';
    if ($type === 'MESSAGE_RECEIVED' || str_starts_with($type, 'CONVERSATION_')) return 'info';
    if (preg_match('/REPORT|ANNOUNCEMENT|CREATED|UPDATED|UNDER_REVIEW|MATCH|ROLE_CHANGED/', $type)) return 'info';
    return 'neutral';
}

function notify(int $userId, string $type, string $title, string $message,
                ?string $link = null, ?string $recipientRole = null,
                ?int $senderUserId = null, ?int $conversationId = null,
                ?int $messageId = null): void {
    global $pdo;
    if ($recipientRole === null) {
        $roleStmt = $pdo->prepare(
            "SELECT r.role_name FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ?"
        );
        $roleStmt->execute([$userId]);
        $recipientRole = $roleStmt->fetchColumn();
        if ($recipientRole === false) {
            throw new RuntimeException('Cannot notify a user without an assigned role.');
        }
    }
    if (!notification_preference_enabled($userId, $type, (string)$recipientRole)) {
        return;
    }
    $duplicate = $pdo->prepare(
        "SELECT 1 FROM notifications
          WHERE recipient_user_id=? AND recipient_role=? AND type=? AND link <=> ?
            AND title=? AND message=? AND created_at >= DATE_SUB(NOW(),INTERVAL 30 MINUTE)
          LIMIT 1"
    );
    $duplicate->execute([
        $userId, (string)$recipientRole, $type, $link,
        mb_substr($title, 0, 120), mb_substr($message, 0, 500),
    ]);
    if ($duplicate->fetchColumn()) return;
    $stmt = $pdo->prepare(
        "INSERT INTO notifications
            (recipient_user_id, recipient_role, sender_user_id, conversation_id, message_id,
             type, title, message, link, priority)
         VALUES (?,?,?,?,?,?,?,?,?,?)"
    );
    $stmt->execute([
        $userId, $recipientRole, $senderUserId, $conversationId, $messageId,
        $type, mb_substr($title, 0, 120), mb_substr($message, 0, 500), $link,
        notification_priority($type),
    ]);
}

function record_claim_history(int $claimId, string $event, ?string $oldStatus = null,
                              ?string $newStatus = null, ?string $note = null,
                              ?int $actorId = null): void {
    global $pdo;
    $current = $actorId === null ? current_user() : null;
    $stmt = $pdo->prepare(
        "INSERT INTO claim_history (claim_id, actor_user_id, event_type, old_status, new_status, note)
         VALUES (?,?,?,?,?,?)"
    );
    $stmt->execute([
        $claimId, $actorId ?? ($current['user_id'] ?? null), $event, $oldStatus, $newStatus,
        $note === null ? null : mb_substr($note, 0, 500),
    ]);
}

function notify_role(string $roleName, string $type, string $title, string $message, ?string $link = null): void {
    global $pdo;
    $stmt = $pdo->prepare("SELECT u.user_id FROM users u JOIN roles r ON r.role_id=u.role_id
                            WHERE r.role_name = ? AND u.status='ACTIVE'");
    $stmt->execute([$roleName]);
    foreach ($stmt->fetchAll() as $row) {
        notify((int)$row['user_id'], $type, $title, $message, $link, $roleName);
    }
}

function normalize_notification_route(?string $link): string {
    if ($link === null) {
        return '';
    }
    $link = trim($link);
    if ($link === '') {
        return '';
    }
    $parts = parse_url($link);
    if ($parts === false) {
        return '';
    }
    $path = (string)($parts['path'] ?? '');
    if ($path === '') {
        return '';
    }
    $path = preg_replace('#/+#', '/', $path) ?: $path;
    if ($path[0] !== '/') {
        $path = '/' . $path;
    }
    $basePath = rtrim((string)parse_url(APP_URL, PHP_URL_PATH) ?: '', '/');
    if ($basePath !== '') {
        if (str_starts_with($path, $basePath . '/')) {
            $path = substr($path, strlen($basePath));
        }
        if (!str_starts_with($path, '/')) {
            $path = '/' . $path;
        }
        $path = $basePath . $path;
    }
    return $path;
}

function unread_notification_count(int $userId, string $roleName): int {
    global $pdo;
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM notifications
          WHERE recipient_user_id = ? AND recipient_role = ? AND read_at IS NULL"
    );
    $stmt->execute([$userId, $roleName]);
    return (int)$stmt->fetchColumn();
}

function unread_notification_routes(int $userId, string $roleName): array {
    global $pdo;
    $stmt = $pdo->prepare(
        "SELECT DISTINCT link FROM notifications
          WHERE recipient_user_id=? AND recipient_role=? AND read_at IS NULL
            AND link IS NOT NULL"
    );
    $stmt->execute([$userId, $roleName]);
    $routes = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $link) {
        $normalized = normalize_notification_route((string)$link);
        if ($normalized !== '') {
            $routes[$normalized] = true;
        }
    }
    return array_keys($routes);
}

function pending_action_routes(int $userId, string $roleName): array {
    global $pdo;
    $routes = [];
    $roleName = normalize_role_name($roleName);

    if ($roleName === 'student') {
        $stmt = $pdo->prepare(
            "SELECT 1 FROM lost_reports
             WHERE reporter_user_id=? AND status IN ('OPEN','MATCHED')
               AND (review_status IN ('INFORMATION_REQUIRED','UNDER_REVIEW')
                    OR status='MATCHED') LIMIT 1"
        );
        $stmt->execute([$userId]);
        if ($stmt->fetchColumn()) $routes[] = APP_URL . '/student/my-reports.php';

        $stmt = $pdo->prepare(
            "SELECT 1 FROM found_reports fr
             JOIN items i ON i.item_id=fr.item_id
             WHERE fr.finder_user_id=? AND fr.status IN ('OPEN','MATCHED')
               AND fr.review_status='INFORMATION_REQUIRED' LIMIT 1"
        );
        $stmt->execute([$userId]);
        if ($stmt->fetchColumn()) $routes[] = APP_URL . '/student/report-found.php';

        $stmt = $pdo->prepare(
            "SELECT 1 FROM claims
             WHERE claimant_user_id=? AND status IN ('PENDING','UNDER_REVIEW','MORE_INFO','APPROVED','READY_FOR_RELEASE')
               AND status NOT IN ('REJECTED','WITHDRAWN','COMPLETED','RELEASED') LIMIT 1"
        );
        $stmt->execute([$userId]);
        if ($stmt->fetchColumn()) $routes[] = APP_URL . '/student/my-claims.php';

        $stmt = $pdo->prepare(
            "SELECT 1 FROM claims c
             JOIN handover_tasks ht ON ht.claim_id=c.claim_id
             LEFT JOIN release_transactions rt ON rt.claim_id=c.claim_id
             WHERE c.claimant_user_id=? AND rt.release_id IS NULL
               AND (
                    (c.status='READY_FOR_RELEASE' AND ht.status='READY_FOR_COLLECTION')
                    OR ht.status='IN_COLLECTION'
                    OR (c.status='COMPLETED' AND rt.student_acknowledged=0)
               ) LIMIT 1"
        );
        $stmt->execute([$userId]);
        if ($stmt->fetchColumn()) $routes[] = APP_URL . '/student/return-schedule.php';

        $stmt = $pdo->prepare(
            "SELECT 1 FROM matches m
             JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
             WHERE lr.reporter_user_id=? AND m.status IN ('POSSIBLE','UNDER_REVIEW','CONFIRMED') LIMIT 1"
        );
        $stmt->execute([$userId]);
        if ($stmt->fetchColumn()) $routes[] = APP_URL . '/student/browse.php';
    } elseif ($roleName === 'staff') {
        $stmt = $pdo->query(
            "SELECT 1 FROM lost_reports lr WHERE lr.status IN ('OPEN','MATCHED')
              AND lr.review_status IN ('NOT_REVIEWED','UNDER_REVIEW','INFORMATION_REQUIRED','SEARCHING') LIMIT 1"
        );
        if ($stmt->fetchColumn()) $routes[] = APP_URL . '/office-a/lost-reports.php';

        $stmt = $pdo->query(
            "SELECT 1 FROM found_reports fr
             JOIN items i ON i.item_id=fr.item_id
             LEFT JOIN security_transfers st ON st.found_report_id=fr.found_report_id
             WHERE fr.status IN ('OPEN','MATCHED')
               AND i.status NOT IN ('RELEASED','RETURNED','ARCHIVED','UNCLAIMED')
               AND (
                    fr.review_status IN ('NOT_REVIEWED','UNDER_REVIEW','INFORMATION_REQUIRED')
                    OR (st.status='PENDING')
                    OR NOT EXISTS (
                        SELECT 1 FROM custody_records cu
                        WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
                    )
               ) LIMIT 1"
        );
        if ($stmt->fetchColumn()) $routes[] = APP_URL . '/office-a/found-items.php';

        $stmt = $pdo->query(
            "SELECT 1 FROM matches WHERE status IN ('POSSIBLE','UNDER_REVIEW') LIMIT 1"
        );
        if ($stmt->fetchColumn()) $routes[] = APP_URL . '/office-a/matches.php';

        $stmt = $pdo->query(
            "SELECT 1 FROM security_transfers st
             JOIN found_reports fr ON fr.found_report_id=st.found_report_id
             JOIN items i ON i.item_id=st.item_id
             WHERE st.status='PENDING'
               AND i.status NOT IN ('RELEASED','RETURNED','ARCHIVED','UNCLAIMED')
               AND fr.status IN ('OPEN','MATCHED') LIMIT 1"
        );
        if ($stmt->fetchColumn()) $routes[] = APP_URL . '/office-a/custody.php';

        $stmt = $pdo->query(
            "SELECT 1 FROM claims
             WHERE status IN ('PENDING','UNDER_REVIEW','MORE_INFO','READY_FOR_RELEASE')
               AND status NOT IN ('REJECTED','WITHDRAWN','COMPLETED','RELEASED') LIMIT 1"
        );
        if ($stmt->fetchColumn()) $routes[] = APP_URL . '/office-a/claims.php';

        $stmt = $pdo->query(
            "SELECT 1 FROM handover_tasks ht JOIN claims c ON c.claim_id=ht.claim_id
             LEFT JOIN release_transactions rt ON rt.claim_id=c.claim_id
             WHERE rt.release_id IS NULL
               AND c.status='READY_FOR_RELEASE'
               AND ht.status IN ('AWAITING_COLLECTION','READY_FOR_COLLECTION','IN_COLLECTION','RETURNED_FOR_CLARIFICATION','ON_HOLD')
             LIMIT 1"
        );
        if ($stmt->fetchColumn()) $routes[] = APP_URL . '/office-a/release.php';

        $stmt = $pdo->query(
            "SELECT 1 FROM security_transfers st
             JOIN found_reports fr ON fr.found_report_id=st.found_report_id
             JOIN items i ON i.item_id=st.item_id
             WHERE st.status='PENDING'
               AND i.status NOT IN ('RELEASED','RETURNED','ARCHIVED','UNCLAIMED')
               AND fr.status IN ('OPEN','MATCHED') LIMIT 1"
        );
        if ($stmt->fetchColumn()) $routes[] = APP_URL . '/office-a/found-items.php';
    } elseif ($roleName === 'security') {
        $securityCounts = get_security_dashboard_counts($userId);
        if (array_sum(array_intersect_key(
            $securityCounts,
            array_flip(['awaiting','ready','walkins','holds','checks'])
        )) > 0) {
            $routes[] = APP_URL . '/staff/dashboard.php';
        }

        $stmt = $pdo->prepare(
            "SELECT 1 FROM found_reports fr
             JOIN items i ON i.item_id=fr.item_id
             LEFT JOIN security_transfers st ON st.found_report_id=fr.found_report_id
             LEFT JOIN custody_records cu ON cu.item_id=i.item_id AND cu.status='IN_CUSTODY'
             WHERE fr.status IN ('OPEN','MATCHED')
               AND i.status NOT IN ('RELEASED','RETURNED','ARCHIVED','UNCLAIMED')
               AND (
                    (fr.finder_user_id=? AND cu.custody_id IS NULL AND st.transfer_id IS NULL)
                    OR (st.transferring_user_id=? AND st.status='PENDING')
                    OR (st.status='PENDING' AND st.discrepancy_note IS NOT NULL)
               ) LIMIT 1"
        );
        $stmt->execute([$userId, $userId]);
        if ($stmt->fetchColumn()) $routes[] = APP_URL . '/staff/found-items.php';

        $stmt = $pdo->prepare(
            "SELECT 1 FROM security_transfers
             WHERE transferring_user_id=? AND status='PENDING' LIMIT 1"
        );
        $stmt->execute([$userId]);
        if ($stmt->fetchColumn()) $routes[] = APP_URL . '/staff/handover-history.php';

        if ((int)$securityCounts['walkins'] > 0) {
            $routes[] = APP_URL . '/staff/walk-ins.php';
        }
        if ((int)$securityCounts['unread_messages'] > 0) {
            $routes[] = APP_URL . '/staff/messages.php';
        }
        if (unread_notification_count($userId, 'security') > 0) {
            $routes[] = APP_URL . '/staff/notifications.php';
        }
    } elseif ($roleName === 'admin') {
        $stmt = $pdo->query(
            "SELECT 1 FROM users u
             JOIN roles r ON r.role_id=u.role_id
             WHERE u.status IN ('PENDING','DISABLED','SUSPENDED')
                OR r.role_name IN ('security','staff') LIMIT 1"
        );
        if ($stmt->fetchColumn()) $routes[] = APP_URL . '/admin/users.php';

        $stmt = $pdo->query(
            "SELECT 1 FROM security_transfers
             WHERE status='PENDING' AND discrepancy_note IS NOT NULL LIMIT 1"
        );
        if ($stmt->fetchColumn()) $routes[] = APP_URL . '/admin/claims-monitor.php';

        if (unread_notification_count($userId, 'admin') > 0) {
            $routes[] = APP_URL . '/admin/notifications.php';
        }
    }

    return array_values(array_unique($routes));
}

function get_security_dashboard_counts(int $userId): array {
    global $pdo;

    $awaiting = (int)$pdo->query(
        "SELECT COUNT(*) FROM handover_tasks ht
         JOIN claims c ON c.claim_id=ht.claim_id
         WHERE c.status='READY_FOR_RELEASE'
           AND c.admin_approval_status IN ('APPROVED','NOT_REQUIRED')
           AND ht.status='AWAITING_COLLECTION'"
    )->fetchColumn();

    $ready = (int)$pdo->query(
        "SELECT COUNT(*) FROM handover_tasks ht
         JOIN claims c ON c.claim_id=ht.claim_id
         WHERE c.status='READY_FOR_RELEASE'
           AND c.admin_approval_status IN ('APPROVED','NOT_REQUIRED')
           AND ht.status='READY_FOR_COLLECTION'"
    )->fetchColumn();

    $walkins = (int)$pdo->query(
        "SELECT COUNT(*) FROM collection_requests
         WHERE status IN ('READY_FOR_ARRIVAL','ARRIVED','UNDER_VERIFICATION')"
    )->fetchColumn();

    $holds = (int)$pdo->query(
        "SELECT COUNT(*) FROM handover_tasks ht
         JOIN claims c ON c.claim_id=ht.claim_id
         WHERE ht.status IN ('ON_HOLD','RETURNED_FOR_CLARIFICATION')
            OR c.admin_approval_status IN ('ON_HOLD','RETURNED_FOR_CLARIFICATION')"
    )->fetchColumn();
    try {
        $holdTransferCount = (int)$pdo->query(
            "SELECT COUNT(*) FROM security_transfers
             WHERE status='PENDING' AND discrepancy_note IS NOT NULL"
        )->fetchColumn();
        $holds += $holdTransferCount;
    } catch (Throwable $exception) {
        error_log('Security hold transfer count unavailable: ' . $exception->getMessage());
    }

    $checks = (int)$pdo->query(
        "SELECT COUNT(*) FROM handover_tasks ht
         JOIN claims c ON c.claim_id=ht.claim_id
         WHERE c.status='READY_FOR_RELEASE'
           AND ht.status='IN_COLLECTION'"
    )->fetchColumn();

    $released = (int)$pdo->query(
        "SELECT COUNT(*) FROM release_transactions
         WHERE released_at >= DATE_SUB(NOW(),INTERVAL 30 DAY)"
    )->fetchColumn();

    $registered = (int)$pdo->query(
        "SELECT COUNT(*) FROM students s
         JOIN users u ON u.user_id=s.user_id
         JOIN roles r ON r.role_id=u.role_id AND r.role_name='student'"
    )->fetchColumn();
    $pendingReviews = (int)$pdo->query(
        "SELECT COUNT(*) FROM students s
         JOIN users u ON u.user_id=s.user_id
         JOIN roles r ON r.role_id=u.role_id AND r.role_name='student'
         LEFT JOIN student_id_verifications siv ON siv.student_id=s.student_id
         WHERE u.email_verified_at IS NOT NULL
           AND COALESCE(siv.verification_status,'PENDING') IN ('PENDING','REQUIRES_REVIEW')"
    )->fetchColumn();
    $pendingIds = (int)$pdo->query(
        "SELECT COUNT(*) FROM students s
         JOIN users u ON u.user_id=s.user_id
         LEFT JOIN student_id_verifications siv ON siv.student_id=s.student_id
         WHERE u.email_verified_at IS NOT NULL
           AND (siv.verification_status IS NULL OR siv.verification_status='PENDING')"
    )->fetchColumn();
    $verifiedIds = (int)$pdo->query(
        "SELECT COUNT(*) FROM student_id_verifications
         WHERE verification_status='VERIFIED'"
    )->fetchColumn();
    $approvedAccounts = (int)$pdo->query(
        "SELECT COUNT(*) FROM students s
         JOIN users u ON u.user_id=s.user_id
         JOIN roles r ON r.role_id=u.role_id AND r.role_name='student'
         JOIN student_id_verifications siv ON siv.student_id=s.student_id
         WHERE u.status='ACTIVE'
           AND s.status='ENROLLED'
           AND siv.verification_status='VERIFIED'"
    )->fetchColumn();
    $rejectedAccounts = (int)$pdo->query(
        "SELECT COUNT(*) FROM students s
         JOIN users u ON u.user_id=s.user_id
         JOIN roles r ON r.role_id=u.role_id AND r.role_name='student'
         LEFT JOIN student_id_verifications siv ON siv.student_id=s.student_id
         WHERE s.security_account_status='REJECTED'
            OR siv.verification_status='REJECTED'"
    )->fetchColumn();
    $approvalsToday = (int)$pdo->query(
        "SELECT COUNT(*) FROM student_id_verifications
         WHERE verification_status='VERIFIED'
           AND DATE(verified_at)=CURDATE()"
    )->fetchColumn();

    $user = current_user();
    $unreadMessages = $user ? messaging_unread_count($user) : 0;

    return [
        'awaiting' => $awaiting,
        'ready' => $ready,
        'walkins' => $walkins,
        'holds' => $holds,
        'checks' => $checks,
        'released' => $released,
        'registered' => $registered,
        'pending_reviews' => $pendingReviews,
        'pending_ids' => $pendingIds,
        'verified_ids' => $verifiedIds,
        'approved_accounts' => $approvedAccounts,
        'rejected_accounts' => $rejectedAccounts,
        'approvals_today' => $approvalsToday,
        'unread_messages' => $unreadMessages,
    ];
}

function student_has_unread_announcements(int $studentId): bool {
    if ($studentId < 1) return false;
    global $pdo;
    $stmt = $pdo->prepare(
        "SELECT 1
           FROM announcements announcement
          WHERE announcement.status='PUBLISHED'
            AND announcement.publish_at<=NOW()
            AND (announcement.expires_at IS NULL OR announcement.expires_at>NOW())
            AND NOT EXISTS (
                SELECT 1 FROM announcement_reads read_state
                 WHERE read_state.announcement_id=announcement.announcement_id
                   AND read_state.student_id=?
            )
          LIMIT 1"
    );
    $stmt->execute([$studentId]);
    return (bool)$stmt->fetchColumn();
}

/* ------------------------------------------------------------------ *
 * Settings
 * ------------------------------------------------------------------ */
function setting(string $key, string $default = ''): string {
    global $pdo;
    static $cache = [];
    if ($cache === []) {
        foreach ($pdo->query("SELECT setting_key, setting_value FROM system_settings") as $row) {
            $cache[$row['setting_key']] = $row['setting_value'];
        }
    }
    return $cache[$key] ?? $default;
}

function user_preferences(int $userId): array {
    global $pdo;
    $stmt = $pdo->prepare(
        'SELECT theme, layout_density, font_size, reduced_motion FROM user_preferences WHERE user_id = ?'
    );
    $stmt->execute([$userId]);
    $preferences = $stmt->fetch();
    return $preferences ?: [
        'theme' => 'system',
        'layout_density' => 'comfortable',
        'font_size' => 'normal',
        'reduced_motion' => 0,
    ];
}

function notification_preference_categories(string $role): array {
    $shared = [
        'messages' => 'Messages',
        'item_updates' => 'Lost & Found updates',
        'claim_updates' => 'Claim updates',
        'account_updates' => 'Account updates',
    ];
    return match ($role) {
        'student' => $shared + ['announcements' => 'Announcements'],
        'staff' => $shared + ['work_updates' => 'Verification and handover updates'],
        'security' => $shared + ['work_updates' => 'Verification and handover updates'],
        'admin' => [
            'messages' => 'Messages',
            'item_updates' => 'Lost & Found updates',
            'claim_updates' => 'Claim updates',
            'work_updates' => 'Verification and handover updates',
            'announcements' => 'Announcements',
            'account_updates' => 'Account updates',
        ],
        default => [],
    };
}

function notification_category_for_type(string $type, string $role): ?string {
    $type = strtoupper($type);
    if ($type === 'MESSAGE_RECEIVED' || str_starts_with($type, 'CONVERSATION_')) {
        return 'messages';
    }
    if ($type === 'ANNOUNCEMENT') {
        return 'announcements';
    }
    if (str_contains($type, 'CLAIM')) {
        return $role === 'staff' ? 'work_updates' : 'claim_updates';
    }
    if (preg_match('/LOST|FOUND|REPORT|MATCH|ITEM/', $type)) {
        return 'item_updates';
    }
    if (preg_match('/HANDOVER|RELEASE|VERIFICATION|CUSTODY/', $type)) {
        return in_array($role, ['student', 'staff'], true) ? 'claim_updates' : 'work_updates';
    }
    if (preg_match('/ACCOUNT|STUDENT/', $type)) {
        return 'account_updates';
    }
    if ($type === 'PROFILE_UPDATED') {
        return 'account_updates';
    }
    return null;
}

function notification_preference_enabled(int $userId, string $type, string $role): bool {
    $type = strtoupper($type);
    if (preg_match('/SECURITY|PASSWORD|EMAIL_VERIFIED|ROLE_CHANGED|SUSPENDED|DISABLED|LOCKOUT|RECOVERY|VERIFICATION_FAILED|IDENTITY_VERIFICATION|ITEM_VERIFICATION_FAILED/', $type)) {
        return true;
    }
    $category = notification_category_for_type($type, $role);
    if ($category === null || !array_key_exists($category, notification_preference_categories($role))) {
        return true;
    }

    static $cache = [];
    $cacheKey = $userId . ':' . $category;
    if (!array_key_exists($cacheKey, $cache)) {
        global $pdo;
        $stmt = $pdo->prepare(
            'SELECT is_enabled FROM notification_preferences WHERE user_id = ? AND category = ?'
        );
        $stmt->execute([$userId, $category]);
        $saved = $stmt->fetchColumn();
        $cache[$cacheKey] = $saved === false || (int)$saved === 1;
    }
    return $cache[$cacheKey];
}

/* ------------------------------------------------------------------ *
 * Reference codes
 * ------------------------------------------------------------------ */
function generate_reference_code(string $prefix): string {
    global $pdo;
    do {
        $code = $prefix . '-' . date('y') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $stmt = $pdo->prepare("SELECT 1 FROM items WHERE reference_code = ?");
        $stmt->execute([$code]);
    } while ($stmt->fetchColumn());
    return $code;
}

function claim_reference(int $claimId): string {
    return 'CLM-' . str_pad((string)$claimId, 6, '0', STR_PAD_LEFT);
}

function return_process_steps(array $state): array {
    $claimStatus = strtoupper((string)($state['claim_status'] ?? ''));
    $matchStatus = strtoupper((string)($state['match_status'] ?? ''));
    $handoverStatus = strtoupper((string)($state['handover_status'] ?? ''));
    $approvalStatus = strtoupper((string)($state['admin_approval_status'] ?? ''));
    $identityResult = strtoupper((string)($state['identity_result'] ?? ''));
    $itemResult = strtoupper((string)($state['item_result'] ?? ''));
    $approved = in_array($claimStatus, ['APPROVED','READY_FOR_RELEASE','COMPLETED','RELEASED'], true)
        && in_array($approvalStatus, ['APPROVED','NOT_REQUIRED'], true);
    $arrived = !empty($state['arrived_at']) && strtolower((string)($state['arrival_role'] ?? '')) === 'security';
    $prepared = !empty($state['task_id'])
        && in_array($handoverStatus, ['READY_FOR_COLLECTION','IN_COLLECTION','COMPLETED'], true);
    $reviewed = !empty($state['review_started_at']) || !empty($state['reviewed_at'])
        || in_array($claimStatus, ['APPROVED','READY_FOR_RELEASE','REJECTED','COMPLETED','RELEASED'], true);
    $released = !empty($state['release_id']) && !empty($state['released_at']);

    $matchState = $matchStatus === 'CONFIRMED' ? 'done' : ($matchStatus === 'REJECTED' ? 'issue' : 'pending');
    $reviewState = $claimStatus === 'MORE_INFO' ? 'issue' : ($reviewed ? 'done' : 'pending');
    $approvalState = $claimStatus === 'REJECTED' ? 'issue' : ($approved ? 'done' : 'pending');
    $identityState = $identityResult === 'VERIFIED' ? 'done' : ($identityResult === 'FAILED' ? 'issue' : 'pending');
    $itemState = $itemResult === 'VERIFIED' ? 'done' : ($itemResult === 'FAILED' ? 'issue' : 'pending');

    return [
        ['Reported', $state['found_reported_at'] ?? null, !empty($state['found_reported_at']) ? 'done' : 'pending', 'Found Report submitted.'],
        ['Match suggested', $state['match_suggested_at'] ?? null, !empty($state['match_suggested_at']) ? 'done' : 'pending', 'A possible match was created for Staff review.'],
        ['Match confirmed', $state['match_confirmed_at'] ?? null, $matchState, $matchState === 'done' ? 'Staff confirmed the report relationship.' : ($matchState === 'issue' ? 'Staff rejected this match.' : 'Waiting for Staff to review a suggested match.')],
        ['Ownership claim submitted', $state['claim_created_at'] ?? null, !empty($state['claim_created_at']) ? 'done' : 'pending', 'Ownership evidence was submitted by the Lost Report owner.'],
        ['Ownership review', $state['review_started_at'] ?? ($reviewed ? ($state['reviewed_at'] ?? null) : null), $reviewState, $reviewState === 'issue' ? 'Staff requested additional information.' : ($reviewState === 'done' ? 'Staff reviewed the ownership claim.' : 'Waiting for Staff to review the claim.')],
        ['Ownership approved', $state['admin_approved_at'] ?? ($approved ? ($state['reviewed_at'] ?? null) : null), $approvalState, $approvalState === 'issue' ? 'Ownership was not approved.' : ($approvalState === 'done' ? 'Staff approved the ownership claim.' : 'Ownership approval is still pending.')],
        ['Handover prepared', $state['handover_created_at'] ?? null, $prepared ? 'done' : 'pending', $prepared ? 'Staff A prepared the item for collection.' : 'Waiting for Staff A to prepare the handover.'],
        ['Student arrival recorded', $arrived ? ($state['arrived_at'] ?? null) : null, $arrived ? 'done' : 'pending', $arrived ? 'Campus Security recorded the student arrival.' : 'Waiting for Campus Security to record the physical arrival.'],
        ['Student ID verified by Security', $state['identity_at'] ?? null, $identityState, $identityState === 'done' ? 'Campus Security verified the student identity.' : ($identityState === 'issue' ? 'Identity verification needs follow-up.' : 'Waiting for Campus Security to verify the student ID in person.')],
        ['Physical item verified by Security', $state['item_at'] ?? null, $itemState, $itemState === 'done' ? 'Campus Security verified the physical item.' : ($itemState === 'issue' ? 'Physical item verification needs follow-up.' : 'Waiting for Campus Security to inspect the physical item.')],
        ['Handover completed', $released ? ($state['released_at'] ?? null) : null, $released ? 'done' : 'pending', $released ? 'Campus Security recorded the physical handover.' : 'Campus Security will complete the handover after all checks pass.'],
    ];
}

function render_return_process_timeline(array $state): void {
    echo '<ol class="return-timeline">';
    foreach (return_process_steps($state) as [$title, $at, $status, $detail]) {
        $marker = $status === 'done' ? '+' : ($status === 'issue' ? '!' : '-');
        echo '<li class="return-step is-' . e($status) . '"><span class="return-step-marker" aria-hidden="true">'
            . $marker . '</span><div><strong>' . e($title) . '</strong><p>' . e($detail);
        if ($at) {
            echo ' <span class="tiny muted">&middot; ' . e(human_date((string)$at)) . '</span>';
        }
        echo '</p></div></li>';
    }
    echo '</ol>';
}

/** Send one ready-for-collection update only after the recorded visit and both Campus Security checks pass. */
function notify_return_ready_for_collection(int $claimId): bool {
    global $pdo;
    $stmt = $pdo->prepare(
        "SELECT c.claimant_user_id, c.status, c.identity_verified, c.identity_verification_status,
                c.ownership_assessment, i.item_id, i.name AS item_name, i.reference_code,
                ht.task_id, ht.status AS handover_status,
                EXISTS (SELECT 1 FROM collection_requests cr
                         JOIN users arrival_user ON arrival_user.user_id=cr.arrived_by
                         JOIN roles arrival_role ON arrival_role.role_id=arrival_user.role_id
                         WHERE cr.task_id=ht.task_id AND cr.status='UNDER_VERIFICATION'
                           AND cr.arrived_at IS NOT NULL AND arrival_role.role_name='security') AS attended,
                (SELECT iv.result FROM identity_verifications iv
                  JOIN users u ON u.user_id=iv.verifier_user_id JOIN roles r ON r.role_id=u.role_id
                  WHERE iv.claim_id=c.claim_id AND r.role_name='security'
                  ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS identity_result,
                (SELECT iv.physical_id_present FROM identity_verifications iv
                  JOIN users u ON u.user_id=iv.verifier_user_id JOIN roles r ON r.role_id=u.role_id
                  WHERE iv.claim_id=c.claim_id AND r.role_name='security'
                  ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS physical_id_present,
                (SELECT iv.name_matches FROM identity_verifications iv
                  JOIN users u ON u.user_id=iv.verifier_user_id JOIN roles r ON r.role_id=u.role_id
                  WHERE iv.claim_id=c.claim_id AND r.role_name='security'
                  ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS name_matches,
                (SELECT iv.student_id_matches FROM identity_verifications iv
                  JOIN users u ON u.user_id=iv.verifier_user_id JOIN roles r ON r.role_id=u.role_id
                  WHERE iv.claim_id=c.claim_id AND r.role_name='security'
                  ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS student_id_matches,
                (SELECT iv.claimant_matches FROM identity_verifications iv
                  JOIN users u ON u.user_id=iv.verifier_user_id JOIN roles r ON r.role_id=u.role_id
                  WHERE iv.claim_id=c.claim_id AND r.role_name='security'
                  ORDER BY iv.verified_at DESC,iv.verification_id DESC LIMIT 1) AS claimant_matches,
                (SELECT iv.result FROM item_verifications iv
                  JOIN users u ON u.user_id=iv.verifier_user_id JOIN roles r ON r.role_id=u.role_id
                  WHERE iv.claim_id=c.claim_id AND r.role_name='security'
                  ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS item_result,
                (SELECT iv.item_present FROM item_verifications iv
                  JOIN users u ON u.user_id=iv.verifier_user_id JOIN roles r ON r.role_id=u.role_id
                  WHERE iv.claim_id=c.claim_id AND r.role_name='security'
                  ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS item_present,
                (SELECT iv.description_matches FROM item_verifications iv
                  JOIN users u ON u.user_id=iv.verifier_user_id JOIN roles r ON r.role_id=u.role_id
                  WHERE iv.claim_id=c.claim_id AND r.role_name='security'
                  ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS description_matches,
                (SELECT iv.appearance_matches FROM item_verifications iv
                  JOIN users u ON u.user_id=iv.verifier_user_id JOIN roles r ON r.role_id=u.role_id
                  WHERE iv.claim_id=c.claim_id AND r.role_name='security'
                  ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS appearance_matches,
                (SELECT iv.identifying_marks_match FROM item_verifications iv
                  JOIN users u ON u.user_id=iv.verifier_user_id JOIN roles r ON r.role_id=u.role_id
                  WHERE iv.claim_id=c.claim_id AND r.role_name='security'
                  ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS identifying_marks_match,
                (SELECT iv.ready_for_release FROM item_verifications iv
                  JOIN users u ON u.user_id=iv.verifier_user_id JOIN roles r ON r.role_id=u.role_id
                  WHERE iv.claim_id=c.claim_id AND r.role_name='security'
                  ORDER BY iv.verified_at DESC,iv.item_verification_id DESC LIMIT 1) AS ready_for_release,
                EXISTS (SELECT 1 FROM release_transactions rt WHERE rt.claim_id=c.claim_id) AS released
           FROM claims c
           JOIN found_reports fr ON fr.found_report_id=c.found_report_id
           JOIN items i ON i.item_id=fr.item_id
           JOIN handover_tasks ht ON ht.claim_id=c.claim_id
          WHERE c.claim_id=? AND ht.received_at IS NOT NULL LIMIT 1"
    );
    $stmt->execute([$claimId]);
    $row = $stmt->fetch();
    if (!$row || $row['status'] !== 'READY_FOR_RELEASE'
        || $row['handover_status'] !== 'IN_COLLECTION' || !(int)$row['attended']
        || (int)$row['identity_verified'] !== 1 || $row['identity_verification_status'] !== 'VERIFIED'
        || $row['ownership_assessment'] !== 'SUFFICIENT' || $row['identity_result'] !== 'VERIFIED'
        || !(int)$row['physical_id_present'] || !(int)$row['name_matches']
        || !(int)$row['student_id_matches'] || !(int)$row['claimant_matches']
        || $row['item_result'] !== 'VERIFIED' || !(int)$row['item_present']
        || !(int)$row['description_matches'] || !(int)$row['appearance_matches']
        || !(int)$row['identifying_marks_match'] || !(int)$row['ready_for_release']
        || (int)$row['released']) {
        return false;
    }
    $stmt = $pdo->prepare("SELECT 1 FROM claim_history WHERE claim_id=? AND event_type='SECURITY_READY_FOR_HANDOVER' LIMIT 1");
    $stmt->execute([$claimId]);
    if ($stmt->fetchColumn()) return false;

    record_claim_history($claimId, 'SECURITY_READY_FOR_HANDOVER', 'READY_FOR_RELEASE', 'READY_FOR_RELEASE',
        'Campus Security recorded the student arrival and both verification checklists passed.');
    notify((int)$row['claimant_user_id'], 'SECURITY_READY_FOR_HANDOVER', 'Your item is ready for handover',
        $row['item_name'] . ' (' . claim_reference($claimId) . ') passed the Campus Security checks. An officer will complete the physical handover now.',
        APP_URL . '/student/my-claims.php#claim-' . $claimId);
    notify_role('staff', 'SECURITY_READY_FOR_HANDOVER', 'Handover ready for completion',
        claim_reference($claimId) . ' for ' . $row['item_name'] . ' (' . $row['reference_code'] . ') passed Campus Security checks.',
        APP_URL . '/office-a/release.php?status=READY_FOR_RELEASE');
    notify_role('admin', 'SECURITY_READY_FOR_HANDOVER', 'Handover ready for completion',
        claim_reference($claimId) . ' for ' . $row['item_name'] . ' (' . $row['reference_code'] . ') passed Campus Security checks.',
        APP_URL . '/office-a/release.php?status=READY_FOR_RELEASE');
    return true;
}

/* ------------------------------------------------------------------ *
 * Uploads
 * ------------------------------------------------------------------ */
function upload_size_limit_mb(): int {
    return max(1, min(4, (int)setting('max_upload_mb', '4')));
}

/** Convert PHP's shorthand upload-size settings to bytes. */
function upload_ini_bytes(string $value): int {
    $value = trim($value);
    if ($value === '' || $value === '-1') return 0;
    if (!preg_match('/^([0-9]+(?:\.[0-9]+)?)\s*([kmgt]?)b?$/i', $value, $match)) return 0;
    $power = match (strtolower($match[2])) { 'k' => 1, 'm' => 2, 'g' => 3, 't' => 4, default => 0 };
    return (int)((float)$match[1] * (1024 ** $power));
}

/** Explain PHP's upload error codes without exposing server paths or configuration secrets. */
function upload_error_message(int $error): string {
    return match ($error) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The selected file exceeds a PHP hosting upload limit. The application accepts images up to ' . upload_size_limit_mb() . ' MB, but the server limit may be lower.',
        UPLOAD_ERR_PARTIAL => 'The upload was interrupted. Check your connection and choose the image again.',
        UPLOAD_ERR_NO_TMP_DIR => 'The server is not configured with a temporary upload folder. Please contact the site administrator.',
        UPLOAD_ERR_CANT_WRITE => 'The server could not write the uploaded file. Please try again or contact the site administrator.',
        UPLOAD_ERR_EXTENSION => 'A server extension stopped the upload. Please contact the site administrator.',
        default => 'The file could not be uploaded. Try again with a smaller image.',
    };
}

function image_processing_capabilities(): array {
    $gdAvailable = extension_loaded('gd')
        && function_exists('imagecreatefromstring')
        && function_exists('imagecreatefromjpeg')
        && function_exists('imagecreatefrompng')
        && function_exists('imagecreatefromwebp');
    $imagickAvailable = extension_loaded('imagick')
        && class_exists('Imagick');

    $gdFormats = [];
    if ($gdAvailable && function_exists('gd_info')) {
        $gdInfo = gd_info();
        $gdFormats['jpeg'] = !empty($gdInfo['JPEG Support']);
        $gdFormats['png'] = !empty($gdInfo['PNG Support']);
        $gdFormats['gif'] = !empty($gdInfo['GIF Read Support']) || !empty($gdInfo['GIF Create Support']);
        $gdFormats['webp'] = !empty($gdInfo['WebP Support']);
    }

    $imagickFormats = [];
    if ($imagickAvailable) {
        try {
            $imagickClass = 'Imagick';
            $imagickFormats = array_change_key_case(
                array_flip((new $imagickClass())->queryFormats()),
                CASE_LOWER
            );
        } catch (Throwable $exception) {
            error_log('Image processing capability check failed: ' . $exception->getMessage());
        }
    }

    return [
        'gd' => $gdAvailable,
        'gd_formats' => $gdFormats,
        'imagick' => $imagickAvailable,
        'imagick_formats' => $imagickFormats,
    ];
}

function decode_uploaded_image(string $tmpName, string $mime, array $capabilities): bool {
    $imageInfo = @getimagesize($tmpName);
    if ($imageInfo === false) {
        return false;
    }

    $gdFormats = $capabilities['gd_formats'] ?? [];
    $imagickFormats = $capabilities['imagick_formats'] ?? [];
    $formatKey = match ($mime) {
        'image/jpeg' => 'jpeg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        default => '',
    };

    if ($capabilities['gd'] && ($gdFormats[$formatKey] ?? false)) {
        $imageBytes = @file_get_contents($tmpName);
        $decoded = is_string($imageBytes) ? @imagecreatefromstring($imageBytes) : false;
        unset($imageBytes);
        if ($decoded !== false) {
            imagedestroy($decoded);
            return true;
        }
        return false;
    }

    if ($capabilities['imagick']) {
        $imagickType = match ($mime) {
            'image/jpeg' => 'jpeg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            default => '',
        };
        if ($imagickType !== '' && isset($imagickFormats[$imagickType])) {
            try {
                $imagickClass = 'Imagick';
                $imagick = new $imagickClass();
                $imagick->readImage($tmpName);
                $imagick->setIteratorIndex(0);
                $valid = (int)$imagick->getImageWidth() > 0
                    && (int)$imagick->getImageHeight() > 0;
                $imagick->clear();
                $imagick->destroy();
                return $valid;
            } catch (Throwable $exception) {
                error_log('Imagick upload validation failed: ' . $exception->getMessage());
                return false;
            }
        }
    }

    // If no decoder is loaded, getimagesize plus MIME validation is the safe
    // verification fallback. The original bytes are preserved without conversion.
    return true;
}

/**
 * Validates and stores an uploaded image. Returns the stored file reference
 * (relative to /uploads) or null when no file was supplied.
 * Throws RuntimeException with a user-safe message on validation failure.
 */
function store_upload(string $field, string $subdir, string $visibility = 'PUBLIC', ?int $ownerUserId = null): ?string {
    global $pdo;
    $subdir = strtolower(trim($subdir));
    $allowedSubdirs = ['items', 'lost-items', 'found-items', 'evidence', 'identifications', 'profiles', 'messages', 'announcements'];
    if (!in_array($subdir, $allowedSubdirs, true)) {
        throw new RuntimeException('The upload destination is not allowed.');
    }
    $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    $postLimit = upload_ini_bytes((string)ini_get('post_max_size'));
    if ($contentLength > 0 && $postLimit > 0 && $contentLength > $postLimit && empty($_FILES)) {
        throw new RuntimeException('The form and image exceed the server request limit. Try a smaller image or contact the site administrator about the PHP request limit.');
    }
    if (!isset($_FILES[$field])) {
        return null;
    }
    $file = $_FILES[$field];
    if (!is_array($file) || !isset($file['error']) || is_array($file['error'])) {
        throw new RuntimeException('The uploaded file information is invalid. Choose the image again.');
    }
    if ((int)$file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ((int)$file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException(upload_error_message((int)$file['error']));
    }
    if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('The uploaded file could not be verified.');
    }
    $maxUploadMb = upload_size_limit_mb();
    $maxBytes = $maxUploadMb * 1024 * 1024;
    if (!isset($file['size']) || !is_numeric($file['size']) || (int)$file['size'] < 1) {
        throw new RuntimeException('The selected file is empty or its size could not be verified.');
    }
    if ((int)$file['size'] > $maxBytes) {
        throw new RuntimeException('Image is larger than ' . $maxUploadMb . ' MB.');
    }
    if (!class_exists('finfo')) {
        error_log('Upload validation unavailable: PHP fileinfo extension is not enabled.');
        throw new RuntimeException('Image validation is unavailable on the server. Please contact the site administrator.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($file['tmp_name']);
    if (in_array($mime, ['image/heic','image/heif','image/heic-sequence','image/heif-sequence'], true)) {
        throw new RuntimeException('HEIC/HEIF images are not supported. Export or convert the image to JPG or PNG, then upload it again.');
    }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (in_array($subdir, ['profiles', 'announcements', 'messages', 'evidence'], true)) $allowed['image/gif'] = 'gif';
    if (in_array($subdir, ['evidence', 'identifications'], true)
        && ($subdir !== 'evidence' || $field === 'evidence')) {
        $allowed['application/pdf'] = 'pdf';
    }
    if (!isset($allowed[$mime])) {
        $submittedExtension = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        if (in_array($submittedExtension, ['jpg','jpeg','png','webp','gif'], true)) {
            throw new RuntimeException('The image is corrupted, uses an unsupported image format, or could not be decoded. Choose a readable JPG, PNG, or WEBP image.');
        }
        throw new RuntimeException(in_array($subdir, ['evidence', 'identifications'], true)
            ? ($subdir === 'identifications'
                ? 'Choose a JPG, PNG, WEBP image or PDF document.'
                : 'Choose a JPG, PNG, WEBP or GIF image, or a PDF document.')
            : 'Only JPG, PNG or WEBP images are accepted.');
    }
    $extension = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    $expectedExtension = $allowed[$mime];
    $validExtensions = $expectedExtension === 'jpg' ? ['jpg', 'jpeg'] : [$expectedExtension];
    if (!in_array($extension, $validExtensions, true)) {
        throw new RuntimeException('The file extension does not match the image or document content.');
    }
    if ($mime === 'application/pdf') {
        $signature = file_get_contents($file['tmp_name'], false, null, 0, 5);
        if ($signature !== '%PDF-') throw new RuntimeException('That PDF file is not valid.');
    } else {
        $imageInfo = @getimagesize($file['tmp_name']);
        if ($imageInfo === false) {
            throw new RuntimeException('That file is not a readable image.');
        }
        $width = (int)$imageInfo[0];
        $height = (int)$imageInfo[1];
        if ($width > 12000 || $height > 12000 || $width * $height > 40000000) {
            throw new RuntimeException('Image dimensions are too large. Choose an image no larger than 12,000 pixels per side or 40 megapixels.');
        }
        $memoryLimit = upload_ini_bytes((string)ini_get('memory_limit'));
        $decodeEstimate = $width * $height * 5;
        if ($memoryLimit > 0 && memory_get_usage(true) + $decodeEstimate > $memoryLimit) {
            throw new RuntimeException('This image is too large for the server to process safely. Choose a smaller image.');
        }
        $capabilities = image_processing_capabilities();
        if (!decode_uploaded_image($file['tmp_name'], $mime, $capabilities)) {
            throw new RuntimeException('That image is damaged or corrupted. Choose a readable JPG, PNG, WEBP, or GIF image.');
        }
    }
    $name   = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    $dir    = UPLOAD_PATH . DIRECTORY_SEPARATOR . $subdir;
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        error_log('Upload storage directory could not be created: ' . $subdir);
        throw new RuntimeException('The server could not prepare image storage. Please contact the site administrator.');
    }
    if (!is_writable($dir)) {
        error_log('Upload storage directory is not writable: ' . $subdir);
        throw new RuntimeException('The server cannot save images right now. Please contact the site administrator.');
    }
    $target = $dir . '/' . $name;
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        throw new RuntimeException('The image could not be saved on the server.');
    }
    if (!is_file($target) || !is_readable($target) || filesize($target) < 1) {
        if (is_file($target) && !unlink($target)) {
            error_log('upload: could not remove invalid moved file');
        }
        throw new RuntimeException('The image could not be confirmed after upload.');
    }
    @chmod($target, 0644);
    $reference = $subdir . '/' . $name;

    try {
        $stmt = $pdo->prepare(
            "INSERT INTO file_metadata (file_reference, original_name, mime_type, size_bytes, owner_user_id, visibility)
             VALUES (?,?,?,?,?,?)"
        );
        $stmt->execute([
            $reference, mb_substr((string)$file['name'], 0, 255), $mime,
            (int)$file['size'], $ownerUserId ?? (current_user()['user_id'] ?? null), $visibility,
        ]);
        audit('FILE_UPLOADED', 'file', (int)$pdo->lastInsertId(), null, $reference);
    } catch (Throwable $ex) {
        if (is_file($target) && !unlink($target)) {
            error_log('upload: could not remove file after metadata insert failure');
        }
        throw $ex;
    }
    return $reference;
}

/** Remove a just-uploaded file and its metadata when its owning transaction fails. */
function discard_uncommitted_upload(?string $reference): void {
    global $pdo;
    if (!$reference || !preg_match('#^(items|lost-items|found-items|evidence|identifications|profiles|messages|announcements)/[a-f0-9]{32}\.(jpg|jpeg|png|webp|gif|pdf)$#', $reference)) {
        return;
    }
    try {
        $pdo->prepare('DELETE FROM file_metadata WHERE file_reference=?')->execute([$reference]);
    } catch (Throwable $exception) {
        error_log('upload cleanup: could not remove file metadata');
    }
    $path = UPLOAD_PATH . '/' . $reference;
    if (is_file($path) && !unlink($path)) {
        error_log('upload cleanup: could not remove uncommitted file');
    }
}

/* ------------------------------------------------------------------ *
 * Matching engine
 * ------------------------------------------------------------------ */
function normalize_match_text(?string $text): string {
    $normalized = mb_strtolower(trim((string)$text), 'UTF-8');
    $normalized = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $normalized) ?? '';
    return trim(preg_replace('/\s+/u', ' ', $normalized) ?? '');
}

function keyword_tokens(?string $text): array {
    $stop = ['the','and','with','that','this','from','have','was','for','a','an','of','in','on','my','it','is','to'];
    $words = explode(' ', normalize_match_text($text));
    return array_values(array_unique(array_filter($words, fn($w) => mb_strlen($w) > 1 && !in_array($w, $stop, true))));
}

/**
 * Scores a lost report against a found report using configurable documented weights.
 * Image recognition is intentionally not claimed until image comparison is implemented.
 */
function score_pair(array $lost, array $found): int {
    $score = 0;
    $weights = [
        'name_description' => max(0, (int)setting('match_weight_name_description', '20')),
        'category' => max(0, (int)setting('match_weight_category', '10')),
        'brand_model' => max(0, (int)setting('match_weight_brand_model', '15')),
        'color' => max(0, (int)setting('match_weight_color', '10')),
        'location' => max(0, (int)setting('match_weight_location', '10')),
        'date' => max(0, (int)setting('match_weight_date', '10')),
        'unique_marks' => max(0, (int)setting('match_weight_unique_marks', '15')),
    ];

    if ((int)$lost['category_id'] === (int)$found['category_id']) $score += $weights['category'];
    if ((int)$lost['location_id'] === (int)$found['location_id']) $score += $weights['location'];

    $lostTs  = strtotime($lost['lost_at']);
    $foundTs = strtotime($found['found_at']);
    $diffDays = abs($foundTs - $lostTs) / 86400;
    if ($foundTs >= $lostTs) {
        if ($diffDays <= 0.5) { $score += (int)round($weights['date']); }
        elseif ($diffDays <= 1) { $score += (int)round($weights['date'] * 0.8); }
        elseif ($diffDays <= 3) { $score += (int)round($weights['date'] * 0.6); }
        elseif ($diffDays <= 7) { $score += (int)round($weights['date'] * 0.4); }
        elseif ($diffDays <= 14) { $score += (int)round($weights['date'] * 0.2); }
    }

    $same = fn($a, $b) => normalize_match_text($a) !== ''
        && normalize_match_text($a) === normalize_match_text($b);
    $brandModel = $weights['brand_model'];
    if ($same($lost['brand'] ?? null, $found['brand'] ?? null)) $score += (int)round($brandModel * 0.53);
    if ($same($lost['model'] ?? null, $found['model'] ?? null)) $score += (int)round($brandModel * 0.47);
    if ($same($lost['color'] ?? null, $found['color'] ?? null)) $score += $weights['color'];
    if ($same($lost['unique_marks'] ?? null, $found['unique_marks'] ?? null)) $score += $weights['unique_marks'];

    $a = keyword_tokens(($lost['name'] ?? '') . ' ' . ($lost['description'] ?? ''));
    $b = keyword_tokens(($found['name'] ?? '') . ' ' . ($found['description'] ?? ''));
    if ($a && $b) {
        $overlap = count(array_intersect($a, $b));
        $score += (int)round($weights['name_description'] * min(1, $overlap / max(2, min(count($a), count($b)))));
    }
    $totalWeight = array_sum($weights);
    return $totalWeight > 0 ? min(100, (int)round($score * 100 / $totalWeight)) : 0;
}

function fetch_lost_reports_open(): array {
    global $pdo;
    return $pdo->query(
        "SELECT lr.lost_report_id, lr.reporter_user_id, lr.lost_at, lr.location_id,
                i.category_id, i.name, i.description, i.brand, i.model, i.color, i.unique_marks
           FROM lost_reports lr JOIN items i ON i.item_id = lr.item_id
          WHERE lr.status IN ('OPEN','MATCHED')
            AND i.kind='LOST'
            AND i.status NOT IN ('RETURNED','RELEASED','ARCHIVED','UNCLAIMED')"
    )->fetchAll();
}

function fetch_found_reports_open(): array {
    global $pdo;
    return $pdo->query(
        "SELECT fr.found_report_id, fr.found_at, fr.location_id,
                i.category_id, i.name, i.description, i.brand, i.model, i.color, i.unique_marks, i.reference_code
           FROM found_reports fr JOIN items i ON i.item_id = fr.item_id
          WHERE fr.status IN ('OPEN','MATCHED')
            AND i.kind='FOUND'
            AND i.status NOT IN ('RELEASED','RETURNED','ARCHIVED','UNCLAIMED')"
    )->fetchAll();
}

function proposed_match_exists(int $lostReportId, int $foundReportId): bool {
    global $pdo;
    $stmt = $pdo->prepare(
        "SELECT 1 FROM matches
          WHERE lost_report_id=? AND found_report_id=? AND status='POSSIBLE'
          LIMIT 1"
    );
    $stmt->execute([$lostReportId, $foundReportId]);
    return (bool)$stmt->fetchColumn();
}

/** Records a possible match and notifies the student who lost the item. */
function record_match(array $lost, array $found, int $score): bool {
    global $pdo;
    $reasons = [];
    if ((int)$lost['category_id'] === (int)$found['category_id']) $reasons[] = 'Same category';
    if ((int)$lost['location_id'] === (int)$found['location_id']) $reasons[] = 'Same location';
    $same = fn($a,$b) => normalize_match_text($a) !== ''
        && normalize_match_text($a) === normalize_match_text($b);
    if ($same($lost['brand'] ?? null, $found['brand'] ?? null)) $reasons[] = 'Same brand';
    if ($same($lost['model'] ?? null, $found['model'] ?? null)) $reasons[] = 'Same model';
    if ($same($lost['color'] ?? null, $found['color'] ?? null)) $reasons[] = 'Same color';
    if ($same($lost['unique_marks'] ?? null, $found['unique_marks'] ?? null)) $reasons[] = 'Matching distinctive marks';
    $lostTokens = keyword_tokens(($lost['name'] ?? '') . ' ' . ($lost['description'] ?? ''));
    $foundTokens = keyword_tokens(($found['name'] ?? '') . ' ' . ($found['description'] ?? ''));
    if ($lostTokens && $foundTokens && count(array_intersect($lostTokens,$foundTokens)) > 0) $reasons[] = 'Similar item description';
    $lostAt = strtotime((string)($lost['lost_at'] ?? ''));
    $foundAt = strtotime((string)($found['found_at'] ?? ''));
    if ($lostAt && $foundAt && $foundAt >= $lostAt && $foundAt - $lostAt <= 14 * 86400) {
        $reasons[] = 'Found within 14 days after loss';
    }
    $classification = $score >= 80 ? 'HIGH' : ($score >= 60 ? 'MODERATE' : 'LOW');
    $reasonText = implode('; ', $reasons);
    $stmt = $pdo->prepare(
        "INSERT INTO matches
            (lost_report_id, found_report_id, score, classification, match_reasons)
         VALUES (?,?,?,?,?)"
         . " ON DUPLICATE KEY UPDATE match_id=LAST_INSERT_ID(match_id)"
    );
    $stmt->execute([$lost['lost_report_id'], $found['found_report_id'], $score, $classification, $reasonText ?: null]);
    if ($stmt->rowCount() === 1) {
        $matchId = (int)$pdo->lastInsertId();
        $pdo->prepare(
            "UPDATE lost_reports
                SET status='MATCHED', recovery_status='POSSIBLE_ITEM_FOUND',
                    matching_status='POSSIBLE_MATCH_FOUND'
              WHERE lost_report_id=? AND status='OPEN'"
        )->execute([$lost['lost_report_id']]);
        $pdo->prepare("UPDATE items i JOIN lost_reports lr ON lr.item_id=i.item_id
                          SET i.status='POSSIBLE_MATCH'
                        WHERE lr.lost_report_id=? AND i.status='REPORTED'")
            ->execute([$lost['lost_report_id']]);
        notify(
            (int)$lost['reporter_user_id'], 'POSSIBLE_MATCH', 'A found item may be yours',
            'A recovered item scored ' . $score . '/100 against your report for "' . $lost['name'] .
            '". Open the match to review it and submit a claim.',
            APP_URL . '/student/my-reports.php'
        );
        audit('MATCH_CREATED', 'match', $matchId, null, 'score=' . $score);
        return true;
    } else {
        $existing = $pdo->prepare(
            "SELECT match_id FROM matches
              WHERE lost_report_id=? AND found_report_id=? AND status='POSSIBLE'
              FOR UPDATE"
        );
        $existing->execute([$lost['lost_report_id'], $found['found_report_id']]);
        $matchId = $existing->fetchColumn();
        if ($matchId === false) return false;
        $pdo->prepare(
            "UPDATE matches
                SET score=?, classification=?, match_reasons=COALESCE(?,match_reasons)
              WHERE match_id=? AND status='POSSIBLE'"
        )->execute([$score,$classification,$reasonText ?: null,$matchId]);
        return false;
    }
}

/** Flags likely duplicate found reports for Staff review. This is never an automatic merge. */
function detect_duplicate_found_reports(int $foundReportId): int {
    global $pdo;
    $stmt = $pdo->prepare(
        "SELECT fr.found_report_id, fr.found_at, fr.location_id,
                i.category_id, i.name, i.description, i.brand, i.model, i.color, i.unique_marks
           FROM found_reports fr JOIN items i ON i.item_id=fr.item_id
          WHERE fr.found_report_id=?"
    );
    $stmt->execute([$foundReportId]);
    $new = $stmt->fetch();
    if (!$new) return 0;

    $existing = $pdo->prepare(
        "SELECT fr.found_report_id, fr.found_at, fr.location_id,
                i.category_id, i.name, i.description, i.brand, i.model, i.color, i.unique_marks
           FROM found_reports fr JOIN items i ON i.item_id=fr.item_id
          WHERE fr.found_report_id<>?
            AND fr.status IN ('OPEN','MATCHED')
            AND fr.duplicate_status NOT IN ('CONFIRMED_DUPLICATE','DIFFERENT_ITEM','FALSE_REPORT')"
    );
    $existing->execute([$foundReportId]);
    $created = 0;
    foreach ($existing->fetchAll() as $other) {
        $score = 0;
        $reasons = [];
        if ((int)$new['category_id'] === (int)$other['category_id']) {
            $score += 20; $reasons[] = 'Same category';
        }
        if ((int)$new['location_id'] === (int)$other['location_id']) {
            $score += 15; $reasons[] = 'Same found location';
        }
        $sameBrand = mb_strtolower(trim((string)$new['brand'])) !== ''
            && mb_strtolower(trim((string)$new['brand'])) === mb_strtolower(trim((string)$other['brand']));
        if ($sameBrand) { $score += 12; $reasons[] = 'Same brand'; }
        $sameModel = mb_strtolower(trim((string)$new['model'])) !== ''
            && mb_strtolower(trim((string)$new['model'])) === mb_strtolower(trim((string)$other['model']));
        if ($sameModel) { $score += 12; $reasons[] = 'Same model'; }
        $sameColor = mb_strtolower(trim((string)$new['color'])) !== ''
            && mb_strtolower(trim((string)$new['color'])) === mb_strtolower(trim((string)$other['color']));
        if ($sameColor) { $score += 10; $reasons[] = 'Same color'; }
        $sameMarks = mb_strtolower(trim((string)$new['unique_marks'])) !== ''
            && mb_strtolower(trim((string)$new['unique_marks'])) === mb_strtolower(trim((string)$other['unique_marks']));
        if ($sameMarks) { $score += 20; $reasons[] = 'Matching distinguishing marks'; }
        $sameName = mb_strtolower(trim((string)$new['name'])) === mb_strtolower(trim((string)$other['name']));
        $dateDiff = abs(strtotime($new['found_at']) - strtotime($other['found_at'])) / 86400;
        if ($dateDiff <= 3) { $score += 11; $reasons[] = 'Similar found date'; }
        $a = keyword_tokens(($new['name'] ?? '') . ' ' . ($new['description'] ?? ''));
        $b = keyword_tokens(($other['name'] ?? '') . ' ' . ($other['description'] ?? ''));
        $overlap = 0;
        if ($a && $b) {
            $overlap = count(array_intersect($a, $b));
            if ($overlap) { $score += (int)round(15 * min(1, $overlap / max(2, min(count($a), count($b))))); $reasons[] = 'Similar item description'; }
        }
        if (!$sameName && !$sameBrand && !$sameModel && !$sameMarks && $overlap < 2) continue;
        $score = min(100, $score);
        if ($score < 40) continue;
        $first = min((int)$new['found_report_id'], (int)$other['found_report_id']);
        $second = max((int)$new['found_report_id'], (int)$other['found_report_id']);
        $insert = $pdo->prepare(
            "INSERT IGNORE INTO found_report_duplicates
                (first_found_report_id, second_found_report_id, score, match_reasons)
             VALUES (?,?,?,?)"
        );
        $insert->execute([$first, $second, $score, implode('; ', $reasons)]);
        if ($insert->rowCount() === 1) {
            $created++;
            $pdo->prepare("UPDATE found_reports SET duplicate_status='POSSIBLE_DUPLICATE' WHERE found_report_id IN (?,?)")
                ->execute([$first, $second]);
        }
    }
    if ($created) {
        notify_role('staff', 'DUPLICATE_FOUND_REPORTS', 'Possible duplicate found reports',
            'A possible duplicate relationship was detected for found report FR-' . str_pad((string)$foundReportId, 6, '0', STR_PAD_LEFT) . '.',
            APP_URL . '/office-a/duplicate-reports.php');
    }
    return $created;
}

/**
 * Shared backend claim-eligibility check.
 * Returns a specific reason whenever a student cannot submit an ownership claim.
 */
function claim_eligibility(int $foundReportId, int $studentUserId, ?int $matchId = null): array {
    global $pdo;

    $stmt=$pdo->prepare(
        "SELECT fr.found_report_id,fr.status AS found_status,fr.review_status,fr.finder_user_id,
                i.item_id,i.kind,i.status AS item_status,i.name,i.reference_code
           FROM found_reports fr JOIN items i ON i.item_id=fr.item_id
          WHERE fr.found_report_id=?"
    );
    $stmt->execute([$foundReportId]);$found=$stmt->fetch();
    if(!$found) return ['ok'=>false,'reason'=>'Found report not found.'];
    if(!in_array($found['found_status'],['OPEN','MATCHED'],true)) {
        return ['ok'=>false,'reason'=>'Found report is no longer active.'];
    }
    if($found['kind']!=='FOUND'
       || !in_array($found['item_status'],['REPORTED','UNDER_REVIEW','POSSIBLE_MATCH','CLAIM_PENDING'],true)) {
        return ['ok'=>false,'reason'=>'Claims closed for this item.'];
    }
    if($found['review_status']!=='VERIFIED') {
        return ['ok'=>false,'reason'=>'Report not verified.'];
    }
    if((int)$found['finder_user_id']===$studentUserId) {
        return ['ok'=>false,'reason'=>'The finder cannot claim an item they reported finding.'];
    }

    $matchSql="SELECT m.match_id,m.status,lr.reporter_user_id
               FROM matches m JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
               JOIN items lost_item ON lost_item.item_id=lr.item_id
               JOIN users owner ON owner.user_id=lr.reporter_user_id
               JOIN roles owner_role ON owner_role.role_id=owner.role_id
             WHERE m.found_report_id=? AND m.status='CONFIRMED' AND lr.reporter_user_id=?
               AND lr.status IN ('OPEN','MATCHED')
               AND lost_item.kind='LOST'
               AND lost_item.status IN ('REPORTED','POSSIBLE_MATCH','UNDER_REVIEW','CLAIM_PENDING')
               AND owner.status='ACTIVE' AND owner_role.role_name='student'";
    $params=[$foundReportId,$studentUserId];
    if($matchId){$matchSql.=" AND m.match_id=?";$params[]=$matchId;}
    $matchSql.=" LIMIT 1";
    $matchStmt=$pdo->prepare($matchSql);$matchStmt->execute($params);
    if(!$matchStmt->fetch()) return ['ok'=>false,'reason'=>'No confirmed match for this student Lost Report.'];

    $custody=$pdo->prepare(
        "SELECT COUNT(*) AS total,
                SUM(CASE WHEN r.role_name='staff' THEN 1 ELSE 0 END) AS office_a_custody_records,
                MAX(cu.storage_place) AS storage_place
           FROM custody_records cu JOIN users u ON u.user_id=cu.received_by
           JOIN roles r ON r.role_id=u.role_id
          WHERE cu.item_id=? AND cu.status='IN_CUSTODY'"
    );
    $custody->execute([(int)$found['item_id']]);
    $custodyState=$custody->fetch();
    if((int)$custodyState['total']!==1||(int)$custodyState['office_a_custody_records']!==1) {
        return ['ok'=>false,'reason'=>'The item must be in exactly one active Lost & Found Office custody record.'];
    }
    if(trim((string)($custodyState['storage_place']??''))==='') {
        return ['ok'=>false,'reason'=>'A valid storage location is required before an ownership claim can be submitted.'];
    }

    $claim=$pdo->prepare("SELECT 1 FROM claims WHERE found_report_id=? AND status IN ('APPROVED','READY_FOR_RELEASE','COMPLETED','RELEASED') LIMIT 1");
    $claim->execute([$foundReportId]);
    if($claim->fetchColumn()) return ['ok'=>false,'reason'=>'Item already reserved or released.'];

    $release=$pdo->prepare("SELECT 1 FROM release_transactions WHERE item_id=? LIMIT 1");
    $release->execute([(int)$found['item_id']]);
    if($release->fetchColumn()) return ['ok'=>false,'reason'=>'Item already released.'];

    return ['ok'=>true,'reason'=>'Eligible for claim.','found'=>$found];
}

/** Generates or refreshes candidates for one eligible active Lost Report. */
function run_matching_for_lost(int $lostReportId): int {
    global $pdo;
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "SELECT lr.lost_report_id, lr.reporter_user_id, lr.lost_at, lr.location_id,
                    i.category_id, i.name, i.description, i.brand, i.model, i.color, i.unique_marks
               FROM lost_reports lr JOIN items i ON i.item_id = lr.item_id
              WHERE lr.lost_report_id = ?
                AND lr.status IN ('OPEN','MATCHED')
                AND i.kind='LOST'
                AND i.status NOT IN ('RETURNED','RELEASED','ARCHIVED','UNCLAIMED')"
        );
        $stmt->execute([$lostReportId]);
        $lost = $stmt->fetch();
        if (!$lost) {
            if ($ownsTransaction) $pdo->commit();
            return 0;
        }

        $threshold = (int)setting('match_threshold', '40');
        $created = 0;
        foreach (fetch_found_reports_open() as $found) {
            $score = score_pair($lost, $found);
            if (($score >= $threshold || proposed_match_exists((int)$lost['lost_report_id'], (int)$found['found_report_id']))
                && record_match($lost, $found, $score)) {
                $created++;
            }
        }
        if ($ownsTransaction) $pdo->commit();
        return $created;
    } catch (Throwable $exception) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

/** Generates or refreshes candidates for one eligible active Found Report. */
function run_matching_for_found(int $foundReportId): int {
    global $pdo;
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "SELECT fr.found_report_id, fr.found_at, fr.location_id,
                    i.category_id, i.name, i.description, i.brand, i.model, i.color, i.unique_marks
               FROM found_reports fr JOIN items i ON i.item_id = fr.item_id
              WHERE fr.found_report_id = ?
                AND fr.status IN ('OPEN','MATCHED')
                AND i.kind='FOUND'
                AND i.status NOT IN ('RELEASED','RETURNED','ARCHIVED','UNCLAIMED')"
        );
        $stmt->execute([$foundReportId]);
        $found = $stmt->fetch();
        if (!$found) {
            if ($ownsTransaction) $pdo->commit();
            return 0;
        }

        $threshold = (int)setting('match_threshold', '40');
        $created = 0;
        foreach (fetch_lost_reports_open() as $lost) {
            $score = score_pair($lost, $found);
            if (($score >= $threshold || proposed_match_exists((int)$lost['lost_report_id'], (int)$found['found_report_id']))
                && record_match($lost, $found, $score)) {
                $created++;
            }
        }
        if ($ownsTransaction) $pdo->commit();
        return $created;
    } catch (Throwable $exception) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

/* ------------------------------------------------------------------ *
 * Presentation helpers
 * ------------------------------------------------------------------ */
function status_badge(string $status): string {
    $map = [
        'OPEN' => 'info', 'REPORTED' => 'info', 'AWAITING_PHYSICAL_TURNOVER' => 'info',
        'AWAITING_OFFICE_CONFIRMATION' => 'warn', 'PHYSICAL_ITEM_NOT_WITH_REPORTER' => 'muted',
        'DRAFT' => 'muted', 'UNDER_REVIEW' => 'info',
        'POSSIBLE_MATCH' => 'warn', 'CLAIM_PENDING' => 'warn', 'PENDING' => 'warn',
        'NOT_CHECKED' => 'muted', 'NOT_REVIEWED' => 'muted',
        'IN_REVIEW' => 'info', 'SUFFICIENT' => 'ok', 'INSUFFICIENT' => 'orange',
        'FAILED' => 'bad', 'MORE_INFO_REQUESTED' => 'warn',
        'MORE_INFO' => 'warn', 'MATCHED' => 'info', 'VERIFIED' => 'ok', 'APPROVED' => 'ok',
        'NOT_REQUIRED' => 'muted', 'AWAITING_APPROVAL' => 'warn', 'RETURNED_FOR_CLARIFICATION' => 'warn', 'ON_HOLD' => 'warn',
        'AWAITING_ADMIN_APPROVAL' => 'warn', 'AWAITING_COLLECTION' => 'info', 'READY_FOR_COLLECTION' => 'ok',
        'READY_FOR_ARRIVAL' => 'info', 'ARRIVED' => 'info', 'UNDER_VERIFICATION' => 'warn', 'ACCEPTED' => 'info',
        'READY_FOR_RELEASE' => 'warn', 'COMPLETED' => 'ok', 'CONFIRMED' => 'ok', 'RELEASED' => 'ok', 'RETURNED' => 'ok',
        'IN_CUSTODY' => 'ok', 'REJECTED' => 'bad', 'CANCELLED' => 'bad', 'BLOCKED' => 'bad',
        'EXPIRED' => 'bad', 'UNCLAIMED' => 'muted', 'ARCHIVED' => 'muted', 'CLOSED' => 'muted',
        'RESOLVED' => 'ok',
        'NOT_RECOVERED' => 'muted',
        'POSSIBLE_ITEM_FOUND' => 'warn',
        'ITEM_LOCATED' => 'info',
        'OWNERSHIP_CONFIRMED' => 'ok',
        'AWAITING_HANDOVER' => 'warn',
        'SELF_RECOVERED' => 'ok',
        'ACTIVE' => 'ok', 'SUSPENDED' => 'bad', 'DISABLED' => 'bad', 'POSSIBLE' => 'warn',
        'PUBLISHED' => 'ok', 'SCHEDULED' => 'warn', 'IMPORTANT' => 'warn', 'URGENT' => 'bad',
    ];
    $labels = [
        'NOT_CHECKED' => 'Not checked',
        'NOT_REVIEWED' => 'Not reviewed',
        'AWAITING_PHYSICAL_TURNOVER' => 'Awaiting physical turnover',
        'AWAITING_OFFICE_CONFIRMATION' => 'Awaiting Staff confirmation',
        'PHYSICAL_ITEM_NOT_WITH_REPORTER' => 'Reporter does not have the physical item',
        'UNDER_REVIEW' => 'Under review',
        'IN_REVIEW' => 'Under review',
        'INSUFFICIENT' => 'Insufficient evidence',
        'SUFFICIENT' => 'Sufficient evidence',
        'FAILED' => 'Failed verification',
        'MORE_INFO' => 'Additional evidence required',
        'MORE_INFO_REQUESTED' => 'Additional information required',
        'NOT_REQUIRED' => 'Not started',
        'AWAITING_APPROVAL' => 'Legacy approval status',
        'RETURNED_FOR_CLARIFICATION' => 'Returned for clarification',
        'ON_HOLD' => 'On hold',
        'AWAITING_ADMIN_APPROVAL' => 'Legacy approval status',
        'AWAITING_COLLECTION' => 'Awaiting Campus Security processing',
        'READY_FOR_COLLECTION' => 'Ready for Collection',
        'READY_FOR_ARRIVAL' => 'Ready for student arrival',
        'ARRIVED' => 'Student arrived',
        'UNDER_VERIFICATION' => 'Verification in progress',
        'ACCEPTED' => 'Collection request accepted',
        'PENDING' => 'Claim submitted',
        'SUSPENDED' => 'Suspended',
        'CLAIM_PENDING' => 'Claim submitted / under review',
        'APPROVED' => 'Claim approved',
        'READY_FOR_RELEASE' => 'Ready for handover',
        'COMPLETED' => 'Returned to owner',
        'RELEASED' => 'Returned to owner',
        'RETURNED' => 'Returned to owner',
        'IN_CUSTODY' => 'In custody',
        'WITHDRAWN' => 'Withdrawn',
        'RESOLVED' => 'Resolved - Item Returned',
        'NOT_RECOVERED' => 'Not recovered',
        'POSSIBLE_ITEM_FOUND' => 'Possible item found',
        'ITEM_LOCATED' => 'Item located',
        'OWNERSHIP_CONFIRMED' => 'Ownership confirmed',
        'AWAITING_HANDOVER' => 'Awaiting handover',
        'SELF_RECOVERED' => 'Self-recovered',
    ];
    $tone = $map[$status] ?? 'muted';
    $label = $labels[$status] ?? ucfirst(strtolower(str_replace('_', ' ', $status)));
    return '<span class="badge badge-' . $tone . '">' . e($label) . '</span>';
}

function photo_url(?string $reference): ?string {
    if (!$reference) return null;
    return APP_URL . '/uploads/' . $reference;
}

function item_photo_url(?string $reference): ?string {
    if (!$reference) return null;
    return portal_context_url(APP_URL . '/api/files/item-photo.php?ref=' . rawurlencode($reference));
}

function item_photo_available(?string $reference): bool {
    if (!$reference) return false;
    $path = UPLOAD_PATH . '/' . $reference;
    $available = is_file($path) && is_readable($path);
    if (!$available) error_log('Missing item photograph file: ' . $reference);
    return $available;
}

function human_date(?string $dt): string {
    if (!$dt) return '—';
    return date('M j, Y g:i A', strtotime($dt));
}
