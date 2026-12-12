<?php
/** POST /api/admin/manage.php — administration actions (categories, locations, users, settings). */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/messaging.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();
$action = (string)($in['action'] ?? '');

switch ($action) {

case 'category_add':
    $name = trim((string)($in['name'] ?? ''));
    if (mb_strlen($name) < 2) json_response(['ok' => false, 'error' => 'Enter a category name.'], 422);
    try {
        $pdo->prepare("INSERT INTO categories (name) VALUES (?)")->execute([$name]);
    } catch (PDOException $e) { json_response(['ok' => false, 'error' => 'That category already exists.'], 409); }
    audit('SETTINGS_CHANGED', 'category', (int)$pdo->lastInsertId(), null, $name);
    json_response(['ok' => true, 'message' => 'Category added.']);

case 'category_update':
    $id = filter_var($in['category_id'] ?? null, FILTER_VALIDATE_INT);
    $name = trim((string)($in['name'] ?? ''));
    if (!$id || $id < 1 || mb_strlen($name) < 2 || mb_strlen($name) > 60) {
        json_response(['ok' => false, 'error' => 'Enter a category name between 2 and 60 characters.'], 422);
    }
    $stmt = $pdo->prepare('SELECT name FROM categories WHERE category_id=?');
    $stmt->execute([$id]);
    $oldName = $stmt->fetchColumn();
    if ($oldName === false) json_response(['ok' => false, 'error' => 'That category no longer exists.'], 404);
    try {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE categories SET name=? WHERE category_id=?')->execute([$name, $id]);
        audit('CATEGORY_UPDATED', 'category', $id, $oldName, $name);
        $pdo->commit();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($exception->getCode() === '23000') json_response(['ok' => false, 'error' => 'A category with that name already exists.'], 409);
        error_log('admin/manage category_update: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The category could not be updated.'], 500);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('admin/manage category_update: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The category could not be updated.'], 500);
    }
    json_response(['ok' => true, 'message' => 'Category updated.']);

case 'category_toggle':
    $id = (int)($in['category_id'] ?? 0);
    $pdo->prepare("UPDATE categories SET is_active = 1 - is_active WHERE category_id = ?")->execute([$id]);
    audit('SETTINGS_CHANGED', 'category', $id, null, 'toggled');
    json_response(['ok' => true, 'message' => 'Category updated.']);

case 'location_add':
    $name = trim((string)($in['name'] ?? ''));
    $building = trim((string)($in['building'] ?? ''));
    if (mb_strlen($name) < 2) json_response(['ok' => false, 'error' => 'Enter a location name.'], 422);
    $pdo->prepare("INSERT INTO locations (name, building) VALUES (?,?)")->execute([$name, $building ?: null]);
    audit('SETTINGS_CHANGED', 'location', (int)$pdo->lastInsertId(), null, $name);
    json_response(['ok' => true, 'message' => 'Location added.']);

case 'location_update':
    $id = filter_var($in['location_id'] ?? null, FILTER_VALIDATE_INT);
    $name = trim((string)($in['name'] ?? ''));
    $building = trim((string)($in['building'] ?? ''));
    if (!$id || $id < 1 || mb_strlen($name) < 2 || mb_strlen($name) > 100 || mb_strlen($building) > 100) {
        json_response(['ok' => false, 'error' => 'Enter a location name (2–100 characters) and a building name up to 100 characters.'], 422);
    }
    $stmt = $pdo->prepare('SELECT name, building FROM locations WHERE location_id=?');
    $stmt->execute([$id]);
    $old = $stmt->fetch();
    if (!$old) json_response(['ok' => false, 'error' => 'That location no longer exists.'], 404);
    $duplicate = $pdo->prepare('SELECT 1 FROM locations WHERE name=? AND building <=> ? AND location_id<>? LIMIT 1');
    $duplicate->execute([$name, $building ?: null, $id]);
    if ($duplicate->fetchColumn()) json_response(['ok' => false, 'error' => 'A location with that name and building already exists.'], 409);
    try {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE locations SET name=?, building=? WHERE location_id=?')
            ->execute([$name, $building ?: null, $id]);
        audit('LOCATION_UPDATED', 'location', $id, $old, ['name' => $name, 'building' => $building ?: null]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('admin/manage location_update: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The location could not be updated.'], 500);
    }
    json_response(['ok' => true, 'message' => 'Location updated.']);

case 'location_toggle':
    $id = (int)($in['location_id'] ?? 0);
    $pdo->prepare("UPDATE locations SET is_active = 1 - is_active WHERE location_id = ?")->execute([$id]);
    audit('SETTINGS_CHANGED', 'location', $id, null, 'toggled');
    json_response(['ok' => true, 'message' => 'Location updated.']);

case 'user_role':
    $userId = (int)($in['user_id'] ?? 0);
    $role   = (string)($in['role_name'] ?? '');
    if ($userId === (int)$U['user_id']) json_response(['ok' => false, 'error' => 'You cannot change your own role.'], 409);
    if (!in_array($role, ['student','staff','office_a','admin'], true)) json_response(['ok' => false, 'error' => 'Unknown role.'], 422);
    $stmt = $pdo->prepare(
        "SELECT r.role_name, u.status
           FROM users u JOIN roles r ON r.role_id=u.role_id
          WHERE u.user_id=?"
    );
    $stmt->execute([$userId]);
    $target = $stmt->fetch();
    if (!$target) json_response(['ok' => false, 'error' => 'No such user.'], 404);
    $old = (string)$target['role_name'];
    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE users SET role_id=(SELECT role_id FROM roles WHERE role_name=?) WHERE user_id=?")
            ->execute([$role, $userId]);
        messaging_clear_invalid_assignments($userId, $role, (string)$target['status']);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('admin/manage user_role: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The user role could not be updated. Please try again.'], 500);
    }
    audit('ROLE_CHANGED', 'user', $userId, $old, $role);
    notify($userId, 'ROLE_CHANGED', 'Your access level changed', 'Your account role is now ' . $role . '.');
    json_response(['ok' => true, 'message' => 'Role updated.']);

case 'user_status':
    $userId = (int)($in['user_id'] ?? 0);
    $status = strtoupper((string)($in['status'] ?? ''));
    if ($userId === (int)$U['user_id']) json_response(['ok' => false, 'error' => 'You cannot disable your own account.'], 409);
    if (!in_array($status, ['ACTIVE','PENDING','DISABLED'], true)) json_response(['ok' => false, 'error' => 'Unknown status.'], 422);
    $stmt = $pdo->prepare(
        "SELECT r.role_name FROM users u JOIN roles r ON r.role_id=u.role_id
          WHERE u.user_id=?"
    );
    $stmt->execute([$userId]);
    $role = $stmt->fetchColumn();
    if (!$role) json_response(['ok' => false, 'error' => 'No such user.'], 404);
    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE users SET status=? WHERE user_id=?")->execute([$status, $userId]);
        messaging_clear_invalid_assignments($userId, (string)$role, $status);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('admin/manage user_status: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The account status could not be updated. Please try again.'], 500);
    }
    audit('USER_STATUS_CHANGED', 'user', $userId, null, $status);
    json_response(['ok' => true, 'message' => 'Account status updated.']);

case 'campus_id_status':
    $campusId = (int)($in['campus_id'] ?? 0);
    $status   = strtoupper((string)($in['status'] ?? ''));
    if (!in_array($status, ['ACTIVE','EXPIRED','BLOCKED','REPLACED'], true)) {
        json_response(['ok' => false, 'error' => 'Unknown campus ID status.'], 422);
    }
    $pdo->prepare("UPDATE campus_ids SET status=? WHERE campus_id=?")->execute([$status, $campusId]);
    audit('SETTINGS_CHANGED', 'campus_id', $campusId, null, $status);
    json_response(['ok' => true, 'message' => 'Campus ID updated.']);

case 'setting_save':
    $key   = (string)($in['setting_key'] ?? '');
    $value = trim((string)($in['setting_value'] ?? ''));
    $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key=?");
    $stmt->execute([$key]);
    $old = $stmt->fetchColumn();
    if ($old === false) json_response(['ok' => false, 'error' => 'Unknown setting.'], 404);
    if ($value === '')  json_response(['ok' => false, 'error' => 'Enter a value.'], 422);

    $integerRanges = [
        'session_timeout_minutes' => [5, 240],
        'match_threshold' => [0, 100],
        'max_upload_mb' => [1, 20],
        'login_max_attempts' => [3, 10],
        'login_lockout_minutes' => [5, 60],
        'unclaimed_days' => [1, 3650],
    ];
    if ($key === 'default_theme' && !in_array($value, ['light', 'dark'], true)) {
        json_response(['ok' => false, 'error' => 'Choose light or dark as the system default theme.'], 422);
    }
    if (isset($integerRanges[$key])) {
        [$minimum, $maximum] = $integerRanges[$key];
        if (!ctype_digit($value) || (int)$value < $minimum || (int)$value > $maximum) {
            json_response([
                'ok' => false,
                'error' => ucfirst(str_replace('_', ' ', $key)) . " must be a whole number from {$minimum} to {$maximum}.",
            ], 422);
        }
    }
    if ($key === 'campus_help_email'
        && (!filter_var($value, FILTER_VALIDATE_EMAIL) || mb_strlen($value) > 120)) {
        json_response(['ok' => false, 'error' => 'Enter a valid contact email address.'], 422);
    }
    $validatedKeys = array_merge(array_keys($integerRanges), ['default_theme', 'campus_help_email']);
    if (!in_array($key, $validatedKeys, true)) {
        json_response(['ok' => false, 'error' => 'This setting cannot be edited here.'], 422);
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE system_settings SET setting_value=? WHERE setting_key=?")->execute([$value, $key]);
        audit('SETTINGS_CHANGED', 'setting', null, $key . '=' . $old, $key . '=' . $value);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('admin/manage setting_save: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The setting could not be saved. Please try again.'], 500);
    }
    json_response(['ok' => true, 'message' => 'Setting saved.']);
}

json_response(['ok' => false, 'error' => 'Unknown action.'], 422);
