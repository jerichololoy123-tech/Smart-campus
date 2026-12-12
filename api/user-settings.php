<?php
/** GET/POST /api/user-settings.php — authenticated personal settings. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$ALLOWED_ROLES = ['student', 'staff', 'security', 'admin'];
require_once __DIR__ . '/../middleware/role.php';

$U = current_user();
$userId = (int)$U['user_id'];
$method = $_SERVER['REQUEST_METHOD'] ?? '';

if ($method === 'GET') {
    header('Cache-Control: no-store, private');
    $preferences = user_preferences($userId);
    $categories = notification_preference_categories((string)$U['role_name']);
    $stmt = $pdo->prepare(
        'SELECT category, is_enabled FROM notification_preferences WHERE user_id = ?'
    );
    $stmt->execute([$userId]);
    $savedCategories = [];
    foreach ($stmt->fetchAll() as $row) {
        $savedCategories[(string)$row['category']] = (bool)$row['is_enabled'];
    }

    $notificationPreferences = [];
    foreach ($categories as $category => $label) {
        $notificationPreferences[$category] = $savedCategories[$category] ?? true;
    }
    json_response([
        'ok' => true,
        'preferences' => $preferences,
        'notification_preferences' => $notificationPreferences,
        'default_theme' => setting('default_theme', 'light'),
    ]);
}

require_method('POST');
$in = request_input();
require_csrf($in['csrf_token'] ?? null);
if (($in['action'] ?? '') !== 'save_preferences') {
    json_response(['ok' => false, 'error' => 'Unknown settings action.'], 422);
}

$postedPreferences = $in['preferences'] ?? null;
$postedNotifications = $in['notification_preferences'] ?? null;
if (!is_array($postedPreferences) || !is_array($postedNotifications)) {
    json_response(['ok' => false, 'error' => 'Submit both your preferences and notification settings.'], 422);
}

$allowedPreferences = [
    'theme' => ['system', 'light', 'dark'],
    'layout_density' => ['comfortable', 'compact'],
    'font_size' => ['normal', 'large'],
];
$currentPreferences = user_preferences($userId);
$nextPreferences = $currentPreferences;
foreach ($postedPreferences as $key => $value) {
    if ($key === 'reduced_motion') {
        if (!in_array($value, [true, false, 0, 1, '0', '1'], true)) {
            json_response(['ok' => false, 'error' => 'Choose a valid motion preference.'], 422);
        }
        $nextPreferences[$key] = (int)(bool)$value;
        continue;
    }
    if (!isset($allowedPreferences[$key])
        || !is_string($value)
        || !in_array($value, $allowedPreferences[$key], true)) {
        json_response(['ok' => false, 'error' => 'One or more appearance settings are invalid.'], 422);
    }
    $nextPreferences[$key] = $value;
}

$allowedCategories = notification_preference_categories((string)$U['role_name']);
foreach ($postedNotifications as $category => $enabled) {
    if (!isset($allowedCategories[$category])
        || !in_array($enabled, [true, false, 0, 1, '0', '1'], true)) {
        json_response(['ok' => false, 'error' => 'One or more notification settings are invalid.'], 422);
    }
}

try {
    $pdo->beginTransaction();
    $pdo->prepare(
        'INSERT INTO user_preferences (user_id, theme, layout_density, font_size, reduced_motion)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE theme=VALUES(theme), layout_density=VALUES(layout_density),
           font_size=VALUES(font_size), reduced_motion=VALUES(reduced_motion)'
    )->execute([
        $userId,
        $nextPreferences['theme'],
        $nextPreferences['layout_density'],
        $nextPreferences['font_size'],
        (int)$nextPreferences['reduced_motion'],
    ]);
    $notificationStmt = $pdo->prepare(
        'INSERT INTO notification_preferences (user_id, category, is_enabled)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE is_enabled=VALUES(is_enabled)'
    );
    foreach ($postedNotifications as $category => $enabled) {
        $notificationStmt->execute([$userId, $category, (int)(bool)$enabled]);
    }
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('user-settings: ' . $exception->getMessage());
    json_response(['ok' => false, 'error' => 'Your settings could not be saved. Please try again.'], 500);
}

json_response(['ok' => true, 'message' => 'Your settings were saved.']);
