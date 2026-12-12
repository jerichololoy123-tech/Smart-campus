<?php
/**
 * Smart Campus - shared server-side helpers.
 * Loaded by includes/bootstrap.php. Never included from the browser directly.
 */

if (!defined('SMART_CAMPUS')) { http_response_code(403); exit('Forbidden'); }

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
    $portal = $query['portal'] ?? null;
    $validPortal = is_string($portal) && in_array($portal, ['student','office_a','office_b','admin'], true)
        ? $portal : null;

    if (str_starts_with($relative, '/student/')) return 'student';
    if (str_starts_with($relative, '/office-a/')) return 'office_a';
    if (str_starts_with($relative, '/staff/')) return 'office_b';
    if (str_starts_with($relative, '/admin/')) return in_array($validPortal, ['office_a','admin'], true) ? $validPortal : 'admin';
    if ($relative === '/student-verify.php' || $relative === '/register.php') return 'student';
    if (in_array($relative, ['/login.php','/forgot-password.php','/reset-password.php','/account.php'], true)) return $validPortal;
    return null;
}

function app_portal_context(): string {
    $validContexts = ['student', 'office_a', 'office_b', 'admin'];
    $requested = $_GET['portal'] ?? $_POST['portal'] ?? null;
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (str_starts_with($script, APP_URL . '/student/')
        || str_ends_with($script, '/student-verify.php')) {
        return 'student';
    }
    if (str_starts_with($script, APP_URL . '/office-a/')) {
        return 'office_a';
    }
    if (str_starts_with($script, APP_URL . '/admin/')) {
        return is_string($requested) && in_array($requested, ['office_a', 'admin'], true)
            ? $requested
            : 'admin';
    }
    if (str_starts_with($script, APP_URL . '/staff/')) {
        return 'office_b';
    }
    if (str_starts_with($script, APP_URL . '/api/')) {
        $refererContext = portal_context_from_referrer();
        if ($refererContext === null) return 'public';
        if ($requested !== null
            && (!is_string($requested) || !in_array($requested, $validContexts, true) || $requested !== $refererContext)) {
            return 'public';
        }
        return $refererContext;
    }
    if (is_string($requested) && in_array($requested, $validContexts, true)) {
        return $requested;
    }
    if (str_ends_with($script, '/login.php')) {
        return 'student';
    }

    return 'public';
}

function app_session_name(?string $context = null): string {
    return match ($context ?? app_portal_context()) {
        'student' => 'SC_STUDENT',
        'office_a' => 'SC_OFFICE_A',
        'office_b' => 'SC_OFFICE_B',
        'admin' => 'SC_ADMIN',
        default => 'SC_PUBLIC',
    };
}

function remember_cookie_name(?string $context = null): ?string {
    return match ($context ?? app_portal_context()) {
        'student' => 'SC_REMEMBER_STUDENT',
        'office_a' => 'SC_REMEMBER_OFFICE_A',
        'office_b' => 'SC_REMEMBER_OFFICE_B',
        'admin' => 'SC_REMEMBER_ADMIN',
        default => null,
    };
}

function portal_cookie_options(int $expires): array {
    $path = defined('APP_URL') && APP_URL !== '' ? APP_URL : '/';
    return [
        'expires' => $expires,
        'path' => $path,
        'secure' => APP_ENV === 'production' || (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

function clear_portal_remember_token(?string $context = null): void {
    global $pdo;
    $context ??= app_portal_context();
    $cookieName = remember_cookie_name($context);
    if ($cookieName === null) return;
    $token = $_COOKIE[$cookieName] ?? '';
    if (is_string($token) && preg_match('/\A[a-f0-9]{64}\z/', $token)) {
        try {
            $stmt = $pdo->prepare("UPDATE remember_tokens SET revoked_at=COALESCE(revoked_at,NOW()) WHERE portal=? AND token_hash=? AND revoked_at IS NULL");
            $stmt->execute([$context, hash('sha256', $token)]);
        } catch (Throwable $exception) {
            error_log('Could not revoke portal remember token.');
        }
    }
    setcookie($cookieName, '', portal_cookie_options(time() - 3600));
    unset($_COOKIE[$cookieName]);
}

function issue_portal_remember_token(int $userId, string $context): void {
    global $pdo;
    $cookieName = remember_cookie_name($context);
    if ($cookieName === null) return;
    clear_portal_remember_token($context);
    $token = bin2hex(random_bytes(32));
    $stmt = $pdo->prepare("INSERT INTO remember_tokens (user_id,portal,token_hash,expires_at) VALUES (?,?,?,DATE_ADD(NOW(),INTERVAL 30 DAY))");
    $stmt->execute([$userId, $context, hash('sha256', $token)]);
    setcookie($cookieName, $token, portal_cookie_options(time() + 30 * 86400));
}

function revoke_user_remember_tokens(int $userId): void {
    global $pdo;
    $stmt = $pdo->prepare('UPDATE remember_tokens SET revoked_at=COALESCE(revoked_at,NOW()) WHERE user_id=? AND revoked_at IS NULL');
    $stmt->execute([$userId]);
}

function restore_portal_remembered_session(string $context): bool {
    global $pdo;
    $cookieName = remember_cookie_name($context);
    if ($cookieName === null) return false;
    $token = $_COOKIE[$cookieName] ?? '';
    if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token)) return false;
    $expectedRole = match ($context) {
        'student' => 'student', 'office_a' => 'office_a', 'office_b' => 'staff', 'admin' => 'admin', default => null,
    };
    if ($expectedRole === null) return false;
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "SELECT t.token_id,t.user_id,t.created_at,t.expires_at,t.revoked_at,u.status,u.password_changed_at,u.email_verified_at,
                    r.role_name,s.student_id
               FROM remember_tokens t JOIN users u ON u.user_id=t.user_id
               JOIN roles r ON r.role_id=u.role_id LEFT JOIN students s ON s.user_id=u.user_id
              WHERE t.portal=? AND t.token_hash=?
              LIMIT 1 FOR UPDATE"
        );
        $stmt->execute([$context, hash('sha256', $token)]);
        $row = $stmt->fetch();
        $valid = $row && $row['revoked_at'] === null && strtotime($row['expires_at']) > time()
            && $row['status'] === 'ACTIVE' && $row['role_name'] === $expectedRole
            && ($row['password_changed_at'] === null || strtotime($row['created_at']) >= strtotime($row['password_changed_at']))
            && ($context !== 'student' || ((int)$row['student_id'] > 0 && $row['email_verified_at'] !== null));
        if (!$valid) {
            if ($row) {
                $pdo->prepare("UPDATE remember_tokens SET revoked_at=COALESCE(revoked_at,NOW()) WHERE token_id=?")->execute([(int)$row['token_id']]);
            }
            $pdo->commit();
            // A hash miss can mean another concurrent request already rotated this browser token.
            // Keep the cookie so that response ordering cannot erase the winner's replacement.
            if ($row) {
                setcookie($cookieName, '', portal_cookie_options(time() - 3600));
                unset($_COOKIE[$cookieName]);
            }
            return false;
        }
        $replacement = bin2hex(random_bytes(32));
        $pdo->prepare("UPDATE remember_tokens SET token_hash=?,created_at=NOW(),expires_at=DATE_ADD(NOW(),INTERVAL 30 DAY),last_used_at=NOW() WHERE token_id=?")
            ->execute([hash('sha256', $replacement), (int)$row['token_id']]);
        $pdo->prepare('UPDATE users SET last_login_at=NOW() WHERE user_id=?')->execute([(int)$row['user_id']]);
        $pdo->commit();
        session_regenerate_id(true);
        $_SESSION['authenticated'] = true;
        $_SESSION['user_id'] = (int)$row['user_id'];
        $_SESSION['role'] = $expectedRole;
        $_SESSION['portal'] = $context;
        $_SESSION['login_time'] = time();
        $_SESSION['last_seen'] = time();
        $_SESSION['auth_password_changed_at'] = $row['password_changed_at'];
        if ($context === 'student') $_SESSION['student_email_verified_user_id'] = (int)$row['user_id'];
        unset($_SESSION['csrf_token']);
        csrf_token();
        setcookie($cookieName, $replacement, portal_cookie_options(time() + 30 * 86400));
        return true;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Portal remember-token restoration failed.');
        return false;
    }
}

function app_session_destroy(): void {
    clear_portal_remember_token(app_portal_context());
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
}

function portal_context_url(string $url, ?string $context = null): string {
    $context ??= app_portal_context();
    if (!in_array($context, ['student', 'office_a', 'office_b', 'admin'], true)) {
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
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => APP_ENV === 'production' || $isHttps,
    ]);
    session_name(app_session_name($portal));
    session_start();

    $absoluteExpired = isset($_SESSION['login_time']) && time() - (int)$_SESSION['login_time'] > $absoluteLifetimeSeconds;
    if (isset($_SESSION['last_seen']) && (time() - (int)$_SESSION['last_seen'] > $timeoutMinutes * 60 || $absoluteExpired)) {
        session_unset();
        session_destroy();
        session_id('');
        session_start();
        session_regenerate_id(true);
        $_SESSION['session_expired'] = true;
        $_SESSION['reauth_required'] = true;
    }
    $_SESSION['last_seen'] = time();
    if (in_array($portal, ['student','office_a','office_b','admin'], true)
        && empty($_SESSION['authenticated']) && empty($_SESSION['reauth_required'])) {
        restore_portal_remembered_session($portal);
    }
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
    return strtolower(trim($role));
}

function require_csrf(?string $token): void {
    if (!csrf_valid($token)) {
        json_response(['ok' => false, 'error' => 'Your session token expired. Refresh the page and try again.'], 403);
    }
}

/* ------------------------------------------------------------------ *
 * Current user
 * ------------------------------------------------------------------ */
function current_user(): ?array {
    global $pdo;
    static $cache = null;
    if ($cache !== null) return $cache;
    if (($_SESSION['authenticated'] ?? false) !== true) return null;
    if (empty($_SESSION['user_id'])) return null;

    $stmt = $pdo->prepare(
        "SELECT u.user_id, u.username, u.email, u.email_verified_at, u.password_changed_at, u.display_name AS account_display_name, u.contact_number, u.profile_picture AS account_profile_picture,
                u.status, r.role_name,
                s.student_id, s.student_number, s.first_name, s.last_name,
                s.program, s.year_level, s.profile_picture AS student_profile_picture,
                s.status AS student_status
           FROM users u
           JOIN roles r ON r.role_id = u.role_id
           LEFT JOIN students s ON s.user_id = u.user_id
          WHERE u.user_id = ?"
    );
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || $user['status'] !== 'ACTIVE') {
        session_unset();
        return null;
    }
    $user['role_name'] = normalize_role_name((string)$user['role_name']);
    $expectedPortal = match ($user['role_name']) {
        'student' => 'student', 'office_a' => 'office_a', 'staff' => 'office_b', 'admin' => 'admin', default => null,
    };
    if ($expectedPortal === null
        || ($expectedPortal !== app_portal_context() && app_portal_context() !== 'public')
        || (!empty($_SESSION['portal']) && $_SESSION['portal'] !== $expectedPortal)
        || (array_key_exists('auth_password_changed_at', $_SESSION)
            && $_SESSION['auth_password_changed_at'] !== $user['password_changed_at'])) {
        session_unset();
        $_SESSION['reauth_required'] = true;
        return null;
    }
    $user['profile_picture'] = $user['role_name'] === 'student'
        ? $user['student_profile_picture']
        : $user['account_profile_picture'];
    $contextRole = match (app_portal_context()) {
        'student' => 'student',
        'office_b' => 'staff',
        'office_a' => 'office_a',
        'admin' => 'admin',
        default => null,
    };
    if ($contextRole !== null
        && (is_array($contextRole)
            ? !in_array($user['role_name'], $contextRole, true)
            : $user['role_name'] !== $contextRole)) {
        session_unset();
        return null;
    }
    if ($user['role_name'] === 'student'
        && (int)($_SESSION['student_email_verified_user_id'] ?? 0) !== (int)$user['user_id']) {
        session_unset();
        $_SESSION['reauth_required'] = true;
        return null;
    }
    $_SESSION['portal'] = $expectedPortal;
    $_SESSION['auth_password_changed_at'] = $user['password_changed_at'];
    $_SESSION['login_time'] ??= time();
    $cache = $user;
    return $cache;
}

function display_name(array $u): string {
    if (!empty($u['first_name'])) return $u['first_name'] . ' ' . $u['last_name'];
    if (!empty($u['account_display_name'])) return (string)$u['account_display_name'];
    return ucfirst($u['username']);
}

function lock_staff_capacity(PDO $pdo): void {
    if (!$pdo->inTransaction()) throw new LogicException('Staff capacity must be checked in a transaction.');
    $pdo->query("SELECT role_id FROM roles WHERE role_name IN ('office_a','staff') ORDER BY role_id FOR UPDATE")->fetchAll();
}

function staff_capacity_counts(PDO $pdo): array {
    $stmt = $pdo->query("SELECT r.role_name, COUNT(*) AS total FROM users u JOIN roles r ON r.role_id=u.role_id WHERE r.role_name IN ('office_a','staff') AND u.status IN ('ACTIVE','PENDING','SUSPENDED') GROUP BY r.role_name");
    $counts = ['office_a'=>0,'staff'=>0];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $counts[$row['role_name']] = (int)$row['total'];
    return ['office_a'=>$counts['office_a'],'staff'=>$counts['staff'],'total'=>array_sum($counts),'limit'=>5];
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
        'office_a' => 'Lost & Found Officer',
        'staff' => 'Campus Security Officer',
        'admin' => 'System Administrator',
        default => ucfirst($role),
    };
}

function portal_display_label(string $role): string {
    return match (normalize_role_name($role)) {
        'student' => 'Student Portal',
        'office_a' => 'Lost & Found Office',
        'staff' => 'Campus Security Office',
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
        'staff' => 'staff',
        'office_a' => 'office-a',
        'admin' => 'admin',
        default => null,
    };
    if ($area === null) return APP_URL . '/index.php';
    $url = APP_URL . '/' . $area . '/dashboard.php';
    return in_array($area, ['staff', 'admin'], true) ? portal_context_url($url) : $url;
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
    $area = ['student' => 'student', 'admin' => 'admin', 'staff' => 'staff',
        'office_a' => 'office-a'][$role] ?? null;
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
    echo json_encode($payload);
    exit;
}

/** Reads JSON body or falls back to normal POST fields. */
function request_input(): array {
    $raw = file_get_contents('php://input');
    if ($raw && str_contains((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) return $decoded;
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
    $actor = $actorId ?? ($_SESSION['user_id'] ?? null);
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
    $stmt = $pdo->prepare(
        "INSERT INTO claim_history (claim_id, actor_user_id, event_type, old_status, new_status, note)
         VALUES (?,?,?,?,?,?)"
    );
    $stmt->execute([
        $claimId, $actorId ?? ($_SESSION['user_id'] ?? null), $event, $oldStatus, $newStatus,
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
        'office_a' => $shared,
        'staff' => [
            'messages' => 'Messages',
            'item_updates' => 'Lost & Found updates',
            'work_updates' => 'Verification and handover updates',
            'account_updates' => 'Account updates',
        ],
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
        return in_array($role, ['student', 'office_a'], true) ? 'claim_updates' : 'work_updates';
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

/* ------------------------------------------------------------------ *
 * Uploads
 * ------------------------------------------------------------------ */
/**
 * Validates and stores an uploaded image. Returns the stored file reference
 * (relative to /uploads) or null when no file was supplied.
 * Throws RuntimeException with a user-safe message on validation failure.
 */
function store_upload(string $field, string $subdir, string $visibility = 'PUBLIC'): ?string {
    global $pdo;
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The file could not be uploaded. Try a smaller image.');
    }
    $maxUploadMb = max(1, min(10, (int)setting('max_upload_mb', '5')));
    $maxBytes = $maxUploadMb * 1024 * 1024;
    if ($file['size'] > $maxBytes) {
        throw new RuntimeException('Image is larger than ' . $maxUploadMb . ' MB.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($file['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if ($subdir !== 'items') $allowed['image/gif'] = 'gif';
    if ($subdir === 'evidence' && $field === 'evidence') $allowed['application/pdf'] = 'pdf';
    if (!isset($allowed[$mime])) {
        throw new RuntimeException($subdir === 'evidence'
            ? 'Choose a JPG, PNG, WEBP, GIF image or PDF document.'
            : 'Only JPG, PNG, WEBP or GIF images are accepted.');
    }
    if ($mime === 'application/pdf') {
        $signature = file_get_contents($file['tmp_name'], false, null, 0, 5);
        if ($signature !== '%PDF-') throw new RuntimeException('That PDF file is not valid.');
    } elseif (@getimagesize($file['tmp_name']) === false) {
        throw new RuntimeException('That file is not a readable image.');
    }
    $name   = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    $dir    = UPLOAD_PATH . '/' . $subdir;
    if (!is_dir($dir)) { mkdir($dir, 0775, true); }
    $target = $dir . '/' . $name;
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        throw new RuntimeException('The image could not be saved on the server.');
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
            (int)$file['size'], $_SESSION['user_id'] ?? null, $visibility,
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

/* ------------------------------------------------------------------ *
 * Matching engine
 * ------------------------------------------------------------------ */
function keyword_tokens(?string $text): array {
    $stop = ['the','and','with','that','this','from','have','was','for','a','an','of','in','on','my','it','is','to'];
    $words = preg_split('/[^a-z0-9]+/', mb_strtolower((string)$text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    return array_values(array_unique(array_filter($words, fn($w) => mb_strlen($w) > 2 && !in_array($w, $stop, true))));
}

/**
 * Scores a lost report against a found report using the documented weights.
 * Category 20, Location 20, Date proximity 20, Brand/Model 15, Color 10, Keywords 15.
 */
function score_pair(array $lost, array $found): int {
    $score = 0;

    if ((int)$lost['category_id'] === (int)$found['category_id']) $score += 20;
    if ((int)$lost['location_id'] === (int)$found['location_id']) $score += 20;

    $lostTs  = strtotime($lost['lost_at']);
    $foundTs = strtotime($found['found_at']);
    $diffDays = abs($foundTs - $lostTs) / 86400;
    if ($foundTs < $lostTs) {
        $score += 0;                       // found clearly before it was lost
    } elseif ($diffDays <= 0.5) { $score += 20; }
    elseif ($diffDays <= 1)     { $score += 16; }
    elseif ($diffDays <= 3)     { $score += 12; }
    elseif ($diffDays <= 7)     { $score += 8; }
    elseif ($diffDays <= 14)    { $score += 4; }

    $same = fn($a, $b) => $a !== null && $b !== null && trim((string)$a) !== ''
        && mb_strtolower(trim((string)$a)) === mb_strtolower(trim((string)$b));
    if ($same($lost['brand'] ?? null, $found['brand'] ?? null)) $score += 8;
    if ($same($lost['model'] ?? null, $found['model'] ?? null)) $score += 7;
    if ($same($lost['color'] ?? null, $found['color'] ?? null)) $score += 10;

    $a = keyword_tokens(($lost['name'] ?? '') . ' ' . ($lost['description'] ?? ''));
    $b = keyword_tokens(($found['name'] ?? '') . ' ' . ($found['description'] ?? ''));
    if ($a && $b) {
        $overlap = count(array_intersect($a, $b));
        $score += (int)round(15 * min(1, $overlap / max(2, min(count($a), count($b)))));
    }
    return min(100, $score);
}

function fetch_lost_reports_open(): array {
    global $pdo;
    return $pdo->query(
        "SELECT lr.lost_report_id, lr.reporter_user_id, lr.lost_at, lr.location_id,
                i.category_id, i.name, i.description, i.brand, i.model, i.color
           FROM lost_reports lr JOIN items i ON i.item_id = lr.item_id
          WHERE lr.status = 'OPEN'"
    )->fetchAll();
}

function fetch_found_reports_open(): array {
    global $pdo;
    return $pdo->query(
        "SELECT fr.found_report_id, fr.found_at, fr.location_id,
                i.category_id, i.name, i.description, i.brand, i.model, i.color, i.reference_code
           FROM found_reports fr JOIN items i ON i.item_id = fr.item_id
          WHERE fr.status = 'OPEN' AND fr.publicly_available_at IS NOT NULL
            AND (SELECT COUNT(*) FROM custody_records cu
                  WHERE cu.item_id=i.item_id AND cu.status='IN_CUSTODY')=1
            AND EXISTS (SELECT 1 FROM custody_records cu
                         JOIN users receiver ON receiver.user_id=cu.received_by
                         JOIN roles receiver_role ON receiver_role.role_id=receiver.role_id
                        WHERE cu.item_id = i.item_id AND cu.status = 'IN_CUSTODY'
                          AND receiver_role.role_name IN ('office_a','admin'))"
    )->fetchAll();
}

/** Records a possible match and notifies the student who lost the item. */
function record_match(array $lost, array $found, int $score): bool {
    global $pdo;
    $stmt = $pdo->prepare("INSERT IGNORE INTO matches (lost_report_id, found_report_id, score) VALUES (?,?,?)");
    $stmt->execute([$lost['lost_report_id'], $found['found_report_id'], $score]);
    if ($stmt->rowCount() === 1) {
        $matchId = (int)$pdo->lastInsertId();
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
        $pdo->prepare("UPDATE matches SET score=? WHERE lost_report_id=? AND found_report_id=? AND status='POSSIBLE'")
            ->execute([$score, $lost['lost_report_id'], $found['found_report_id']]);
        return false;
    }
}

/** Runs matching for one new lost report against all open found reports. */
function run_matching_for_lost(int $lostReportId): int {
    global $pdo;
    $stmt = $pdo->prepare(
        "SELECT lr.lost_report_id, lr.reporter_user_id, lr.lost_at, lr.location_id,
                i.category_id, i.name, i.description, i.brand, i.model, i.color
           FROM lost_reports lr JOIN items i ON i.item_id = lr.item_id
          WHERE lr.lost_report_id = ?"
    );
    $stmt->execute([$lostReportId]);
    $lost = $stmt->fetch();
    if (!$lost) return 0;

    $threshold = (int)setting('match_threshold', '40');
    $created = 0;
    foreach (fetch_found_reports_open() as $found) {
        $score = score_pair($lost, $found);
        if ($score >= $threshold && record_match($lost, $found, $score)) $created++;
    }
    return $created;
}

/** Runs matching for one new found report against all open lost reports. */
function run_matching_for_found(int $foundReportId): int {
    global $pdo;
    $stmt = $pdo->prepare(
        "SELECT fr.found_report_id, fr.found_at, fr.location_id,
                i.category_id, i.name, i.description, i.brand, i.model, i.color
           FROM found_reports fr JOIN items i ON i.item_id = fr.item_id
          WHERE fr.found_report_id = ? AND fr.publicly_available_at IS NOT NULL
            AND EXISTS (SELECT 1 FROM custody_records cu
                         WHERE cu.item_id = i.item_id AND cu.status = 'IN_CUSTODY')"
    );
    $stmt->execute([$foundReportId]);
    $found = $stmt->fetch();
    if (!$found) return 0;

    $threshold = (int)setting('match_threshold', '40');
    $created = 0;
    foreach (fetch_lost_reports_open() as $lost) {
        $score = score_pair($lost, $found);
        if ($score >= $threshold && record_match($lost, $found, $score)) $created++;
    }
    return $created;
}

/* ------------------------------------------------------------------ *
 * Presentation helpers
 * ------------------------------------------------------------------ */
function status_badge(string $status): string {
    $map = [
        'OPEN' => 'info', 'REPORTED' => 'info', 'DRAFT' => 'muted', 'UNDER_REVIEW' => 'info',
        'POSSIBLE_MATCH' => 'warn', 'CLAIM_PENDING' => 'warn', 'PENDING' => 'warn',
        'NOT_CHECKED' => 'muted', 'NOT_REVIEWED' => 'muted',
        'IN_REVIEW' => 'info', 'SUFFICIENT' => 'ok', 'INSUFFICIENT' => 'orange',
        'FAILED' => 'bad', 'MORE_INFO_REQUESTED' => 'warn',
        'MORE_INFO' => 'warn', 'MATCHED' => 'info', 'VERIFIED' => 'ok', 'APPROVED' => 'ok',
        'READY_FOR_RELEASE' => 'warn', 'COMPLETED' => 'ok', 'CONFIRMED' => 'ok', 'RELEASED' => 'ok', 'RETURNED' => 'ok',
        'IN_CUSTODY' => 'ok', 'REJECTED' => 'bad', 'CANCELLED' => 'bad', 'BLOCKED' => 'bad',
        'EXPIRED' => 'bad', 'UNCLAIMED' => 'muted', 'ARCHIVED' => 'muted', 'CLOSED' => 'muted',
        'ACTIVE' => 'ok', 'SUSPENDED' => 'bad', 'DISABLED' => 'bad', 'POSSIBLE' => 'warn',
        'PUBLISHED' => 'ok', 'SCHEDULED' => 'warn', 'IMPORTANT' => 'warn', 'URGENT' => 'bad',
    ];
    $labels = [
        'NOT_CHECKED' => 'Not checked',
        'NOT_REVIEWED' => 'Not reviewed',
        'UNDER_REVIEW' => 'Under review',
        'IN_REVIEW' => 'Under review',
        'INSUFFICIENT' => 'Insufficient evidence',
        'SUFFICIENT' => 'Sufficient evidence',
        'FAILED' => 'Failed verification',
        'MORE_INFO' => 'Additional evidence required',
        'MORE_INFO_REQUESTED' => 'Additional information required',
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

function human_date(?string $dt): string {
    if (!$dt) return '—';
    return date('M j, Y g:i A', strtotime($dt));
}
