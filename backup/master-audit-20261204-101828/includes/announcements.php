<?php
if (!defined('SMART_CAMPUS')) { http_response_code(403); exit('Forbidden'); }

/**
 * Promote due scheduled announcements once, so scheduled posts become live
 * when the Admin or Student announcements page is next requested.
 */
function publish_due_announcements(): int {
    global $pdo;
    $pdo->beginTransaction();
    try {
        $due = $pdo->query(
            "SELECT announcement_id, title, summary, priority
               FROM announcements
              WHERE status = 'SCHEDULED' AND publish_at <= NOW()
              FOR UPDATE"
        )->fetchAll();
        $update = $pdo->prepare(
            "UPDATE announcements SET status = 'PUBLISHED'
              WHERE announcement_id = ? AND status = 'SCHEDULED'"
        );
        foreach ($due as $announcement) {
            $update->execute([(int)$announcement['announcement_id']]);
            if ($update->rowCount() !== 1) continue;
            audit('ANNOUNCEMENT_PUBLISHED', 'announcement', (int)$announcement['announcement_id'], 'SCHEDULED', 'PUBLISHED');
            if (in_array($announcement['priority'], ['IMPORTANT', 'URGENT'], true)) {
                notify_role(
                    'student',
                    'ANNOUNCEMENT',
                    mb_substr($announcement['title'], 0, 120),
                    $announcement['summary'],
                    APP_URL . '/student/announcement.php?id=' . (int)$announcement['announcement_id']
                );
            }
        }
        $pdo->commit();
        return count($due);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
