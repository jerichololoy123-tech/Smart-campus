<?php
/** POST /api/account/profile-picture.php — update the authenticated account's picture. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_method('POST');

$U = current_user();
$in = request_input();
require_csrf(is_string($in['csrf_token'] ?? null) ? $in['csrf_token'] : null);
$userId = (int)$U['user_id'];
$newPicture = null;
$oldPicture = null;

try {
    $pdo->beginTransaction();
    if ($U['role_name'] === 'student') {
        $stmt = $pdo->prepare('SELECT profile_picture FROM students WHERE user_id=? FOR UPDATE');
        $stmt->execute([$userId]);
        $oldPicture = $stmt->fetchColumn();
        if ($oldPicture === false) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Your student profile could not be found.'], 404);
        }
    } else {
        $stmt = $pdo->prepare('SELECT profile_picture FROM users WHERE user_id=? FOR UPDATE');
        $stmt->execute([$userId]);
        $oldPicture = $stmt->fetchColumn();
        if ($oldPicture === false) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Your account could not be found.'], 404);
        }
    }

    $newPicture = store_upload('profile_picture', 'profiles', 'PRIVATE', $userId);
    if ($newPicture === null) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Choose a profile picture to upload.'], 422);
    }

    if ($U['role_name'] === 'student') {
        $pdo->prepare('UPDATE students SET profile_picture=? WHERE user_id=?')
            ->execute([$newPicture, $userId]);
    } else {
        $pdo->prepare('UPDATE users SET profile_picture=? WHERE user_id=?')
            ->execute([$newPicture, $userId]);
    }
    audit('PROFILE_PICTURE_UPDATED', 'user', $userId, $oldPicture, $newPicture);
    $pdo->commit();
    if ($oldPicture && $oldPicture !== $newPicture) {
        $oldPath = UPLOAD_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldPicture);
        if (is_file($oldPath) && !unlink($oldPath)) {
            error_log('account/profile-picture: could not remove replaced profile image');
        }
        try {
            $pdo->prepare('DELETE FROM file_metadata WHERE file_reference=?')->execute([$oldPicture]);
        } catch (Throwable $exception) {
            error_log('account/profile-picture: could not remove replaced image metadata');
        }
    }
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($newPicture !== null) {
        $newPath = UPLOAD_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $newPicture);
        if (is_file($newPath) && !unlink($newPath)) {
            error_log('account/profile-picture: could not remove uncommitted image');
        }
    }
    error_log('account/profile-picture: ' . $exception->getMessage());
    $isValidationError = $exception instanceof RuntimeException && !($exception instanceof PDOException);
    json_response([
        'ok' => false,
        'error' => $isValidationError ? $exception->getMessage() : 'Your profile picture could not be saved. Please try again.',
    ], $isValidationError ? 422 : 500);
}

json_response([
    'ok' => true,
    'message' => 'Profile picture updated.',
    'profile_picture_url' => APP_URL . '/api/files/account-avatar.php?v=' . time(),
]);
