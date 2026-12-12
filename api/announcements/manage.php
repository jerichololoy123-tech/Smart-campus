<?php
/** Admin-only announcement management operations. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['admin'];
require_once __DIR__ . '/../../middleware/role.php';
require_once APP_ROOT . '/includes/announcements.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$user = current_user();
$action = (string)($in['action'] ?? '');
$uploadedReference = null;

function announcement_datetime(?string $value): ?string {
    if ($value === null || trim($value) === '') return null;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', trim($value));
    $errors = DateTimeImmutable::getLastErrors();
    if (!$date || ($errors && ($errors['warning_count'] || $errors['error_count']))
        || $date->format('Y-m-d\TH:i') !== trim($value)) {
        json_response(['ok' => false, 'error' => 'Enter a valid date and time.'], 422);
    }
    return $date->format('Y-m-d H:i:s');
}

function announcement_form_values(array $input): array {
    $title = trim((string)($input['title'] ?? ''));
    $summary = trim((string)($input['summary'] ?? ''));
    $content = trim((string)($input['content'] ?? ''));
    $category = trim((string)($input['category'] ?? ''));
    $priority = strtoupper((string)($input['priority'] ?? 'NORMAL'));
    $status = strtoupper((string)($input['status'] ?? 'DRAFT'));
    $allowedCategories = [
        'General', 'Lost & Found Updates', 'Campus Advisory', 'Important Notice',
        'Events', 'Maintenance', 'Emergency Notice',
    ];

    if (mb_strlen($title) < 3 || mb_strlen($title) > 255) {
        json_response(['ok' => false, 'error' => 'Title must be between 3 and 255 characters.'], 422);
    }
    if (mb_strlen($summary) < 5 || mb_strlen($summary) > 500) {
        json_response(['ok' => false, 'error' => 'Summary must be between 5 and 500 characters.'], 422);
    }
    if (mb_strlen($content) < 10 || mb_strlen($content) > 50000) {
        json_response(['ok' => false, 'error' => 'Announcement content must be between 10 and 50,000 characters.'], 422);
    }
    if (!in_array($category, $allowedCategories, true)) {
        json_response(['ok' => false, 'error' => 'Choose a valid announcement category.'], 422);
    }
    if (!in_array($priority, ['NORMAL', 'IMPORTANT', 'URGENT'], true)) {
        json_response(['ok' => false, 'error' => 'Choose a valid priority.'], 422);
    }
    if (!in_array($status, ['DRAFT', 'SCHEDULED', 'PUBLISHED', 'ARCHIVED'], true)) {
        json_response(['ok' => false, 'error' => 'Choose Draft, Publish now, or Schedule.'], 422);
    }

    $publishAt = null;
    if ($status === 'PUBLISHED') {
        $publishAt = date('Y-m-d H:i:s');
    } elseif ($status === 'SCHEDULED') {
        $publishAt = announcement_datetime((string)($input['publish_at'] ?? ''));
        if (!$publishAt || strtotime($publishAt) <= time()) {
            json_response(['ok' => false, 'error' => 'Choose a future publication date and time.'], 422);
        }
    }
    $expiresAt = announcement_datetime(isset($input['expires_at']) ? (string)$input['expires_at'] : null);

    return [$title, $summary, $content, $category, $priority, $status, $publishAt, $expiresAt];
}

try {
    publish_due_announcements();
    $pdo->beginTransaction();

    if ($action === 'save') {
        [$title, $summary, $content, $category, $priority, $status, $publishAt, $expiresAt] =
            announcement_form_values($in);
        $idInput = $in['announcement_id'] ?? null;
        if ($idInput !== null && $idInput !== '' && !is_string($idInput) && !is_int($idInput)) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Select a valid announcement.'], 422);
        }
        $id = $idInput === null || $idInput === '' ? 0
            : filter_var($idInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Select a valid announcement.'], 422);
        }
        if ($id > 0) {
            $find = $pdo->prepare(
                "SELECT status, cover_image, publish_at FROM announcements WHERE announcement_id = ? FOR UPDATE"
            );
            $find->execute([$id]);
            $old = $find->fetch();
            if (!$old) {
                $pdo->rollBack();
                json_response(['ok' => false, 'error' => 'Announcement not found.'], 404);
            }
        } else {
            $old = null;
        }
        if ($old && $status !== 'PUBLISHED' && in_array($old['status'], ['PUBLISHED', 'ARCHIVED'], true)) {
            $publishAt = $old['publish_at'];
        } elseif ($old && $old['status'] === 'PUBLISHED' && $status === 'PUBLISHED') {
            $publishAt = $old['publish_at'];
        }
        if ($expiresAt && $publishAt && strtotime($expiresAt) <= strtotime($publishAt)) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Expiration must be later than publication.'], 422);
        }

        $cover = $old['cover_image'] ?? null;
        if (!empty($_POST['remove_cover_image']) && $old) $cover = null;
        if (isset($_FILES['cover_image']) && $_FILES['cover_image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $uploadedReference = store_upload('cover_image', 'announcements', 'PUBLIC');
            $cover = $uploadedReference;
        }

        if ($old) {
            $save = $pdo->prepare(
                "UPDATE announcements
                    SET title=?, summary=?, content=?, category=?, priority=?, status=?,
                        cover_image=?, publish_at=?, expires_at=?
                  WHERE announcement_id=?"
            );
            $save->execute([$title, $summary, $content, $category, $priority, $status,
                $cover, $publishAt, $expiresAt, $id]);
            $auditAction = $status === 'ARCHIVED' ? 'ANNOUNCEMENT_ARCHIVED'
                : ($status === 'SCHEDULED' ? 'ANNOUNCEMENT_SCHEDULED'
                : ($status === 'PUBLISHED' && $old['status'] !== 'PUBLISHED' ? 'ANNOUNCEMENT_PUBLISHED'
                : ($status === 'DRAFT' && $old['status'] !== 'DRAFT' ? 'ANNOUNCEMENT_UNPUBLISHED' : 'ANNOUNCEMENT_UPDATED')));
            audit($auditAction, 'announcement', $id, $old['status'], $status);
            if ($old['status'] === 'PUBLISHED' && $status !== 'PUBLISHED') {
                $pdo->prepare("UPDATE notifications SET link=? WHERE type='ANNOUNCEMENT' AND recipient_role='student' AND link=?")
                    ->execute([APP_URL . '/student/announcements.php', APP_URL . '/student/announcement.php?id=' . $id]);
            }
        } else {
            $save = $pdo->prepare(
                "INSERT INTO announcements
                    (title, summary, content, category, priority, status, cover_image,
                     author_user_id, publish_at, expires_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?)"
            );
            $save->execute([$title, $summary, $content, $category, $priority, $status,
                $cover, (int)$user['user_id'], $publishAt, $expiresAt]);
            $id = (int)$pdo->lastInsertId();
            audit($status === 'SCHEDULED' ? 'ANNOUNCEMENT_SCHEDULED'
                : ($status === 'PUBLISHED' ? 'ANNOUNCEMENT_PUBLISHED' : 'ANNOUNCEMENT_CREATED'),
                'announcement', $id, null, $status);
        }

        if ($status === 'PUBLISHED' && (!$old || $old['status'] !== 'PUBLISHED')
            && in_array($priority, ['IMPORTANT', 'URGENT'], true)) {
            notify_role('student', 'ANNOUNCEMENT', mb_substr($title, 0, 120), $summary,
                APP_URL . '/student/announcement.php?id=' . $id);
        }
        $pdo->commit();
        json_response([
            'ok' => true,
            'message' => $old ? 'Announcement updated.' : 'Announcement created.',
            'announcement_id' => $id,
        ]);
    }

    $id = filter_var($in['announcement_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Select a valid announcement.'], 422);
    }
    $find = $pdo->prepare("SELECT title, summary, priority, status, publish_at FROM announcements WHERE announcement_id=? FOR UPDATE");
    $find->execute([(int)$id]);
    $old = $find->fetch();
    if (!$old) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Announcement not found.'], 404);
    }

    if ($action === 'delete') {
        if ($old['status'] !== 'DRAFT') {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Only draft announcements can be permanently deleted. Archive published announcements to preserve their history.'], 409);
        }
        audit('ANNOUNCEMENT_DELETED', 'announcement', (int)$id, $old['title'], $old['status']);
        $pdo->prepare("UPDATE notifications SET link=? WHERE type='ANNOUNCEMENT' AND recipient_role='student' AND link=?")
            ->execute([APP_URL . '/student/announcements.php', APP_URL . '/student/announcement.php?id=' . (int)$id]);
        $pdo->prepare("DELETE FROM announcements WHERE announcement_id=?")->execute([(int)$id]);
        $message = 'Announcement deleted.';
    } elseif ($action === 'set_status') {
        $status = strtoupper((string)($in['status'] ?? ''));
        if (!in_array($status, ['DRAFT', 'PUBLISHED', 'ARCHIVED'], true)) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Choose a valid status action.'], 422);
        }
        $publishAt = $status === 'PUBLISHED' ? date('Y-m-d H:i:s')
            : (in_array($old['status'], ['PUBLISHED', 'ARCHIVED'], true) ? $old['publish_at'] : null);
        $pdo->prepare("UPDATE announcements SET status=?, publish_at=? WHERE announcement_id=?")
            ->execute([$status, $publishAt, (int)$id]);
        $auditAction = $status === 'PUBLISHED' ? 'ANNOUNCEMENT_PUBLISHED'
            : ($status === 'ARCHIVED' ? 'ANNOUNCEMENT_ARCHIVED' : 'ANNOUNCEMENT_UNPUBLISHED');
        audit($auditAction, 'announcement', (int)$id, $old['status'], $status);
        if ($old['status'] === 'PUBLISHED' && $status !== 'PUBLISHED') {
            $pdo->prepare("UPDATE notifications SET link=? WHERE type='ANNOUNCEMENT' AND recipient_role='student' AND link=?")
                ->execute([APP_URL . '/student/announcements.php', APP_URL . '/student/announcement.php?id=' . (int)$id]);
        }
        if ($status === 'PUBLISHED' && $old['status'] !== 'PUBLISHED'
            && in_array($old['priority'], ['IMPORTANT', 'URGENT'], true)) {
            notify_role('student', 'ANNOUNCEMENT', mb_substr($old['title'], 0, 120), $old['summary'],
                APP_URL . '/student/announcement.php?id=' . (int)$id);
        }
        $message = $status === 'PUBLISHED' ? 'Announcement published.'
            : ($status === 'ARCHIVED' ? 'Announcement archived.' : 'Announcement unpublished.');
    } else {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Unknown announcement action.'], 422);
    }

    $pdo->commit();
    json_response(['ok' => true, 'message' => $message]);
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($uploadedReference) {
        $file = UPLOAD_PATH . '/' . $uploadedReference;
        if (is_file($file) && !unlink($file)) error_log('Could not remove an uncommitted announcement image.');
    }
    json_response(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($uploadedReference) {
        $file = UPLOAD_PATH . '/' . $uploadedReference;
        if (is_file($file) && !unlink($file)) error_log('Could not remove an uncommitted announcement image.');
    }
    error_log('Announcement management failed: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'The announcement could not be saved. Please try again.'], 500);
}
