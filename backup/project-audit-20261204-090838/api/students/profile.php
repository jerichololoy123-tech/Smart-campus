<?php
/**
 * POST /api/students/profile.php — update allowed student fields or remove the student's picture.
 * Name and student number are verified identity fields and are not editable here.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../middleware/auth.php';
$ALLOWED_ROLES = ['student'];
require_once __DIR__ . '/../../middleware/role.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$U = current_user();
if (empty($U['student_id'])) json_response(['ok' => false, 'error' => 'No student record on this account.'], 403);

if (($in['action'] ?? '') === 'resubmit_student_id_verification') {
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'SELECT verification_status FROM student_id_verifications
              WHERE student_id=? FOR UPDATE'
        );
        $stmt->execute([(int)$U['student_id']]);
        $status = $stmt->fetchColumn();
        if ($status !== 'REJECTED') {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'A rejected Student ID request is required before resubmission.'], 409);
        }
        $update = $pdo->prepare(
            "UPDATE student_id_verifications
                SET verification_status='PENDING',
                    verification_method='manual_security_verification',
                    verified_by_security_id=NULL,
                    verified_at=NULL,
                    rejected_by_security_id=NULL,
                    rejection_reason=NULL,
                    rejected_at=NULL
              WHERE student_id=? AND verification_status='REJECTED'"
        );
        $update->execute([(int)$U['student_id']]);
        if ($update->rowCount() !== 1) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'This verification request is no longer eligible for resubmission.'], 409);
        }
        audit('STUDENT_ID_VERIFICATION_RESUBMITTED', 'student', (int)$U['student_id'],
            'REJECTED', 'PENDING', (int)$U['user_id']);
        notify_role('security', 'STUDENT_ID_REVIEW_READY', 'Student ID review ready',
            'A rejected student corrected and resubmitted their Student ID verification request.',
            APP_URL . '/staff/student-id-verification.php');
        $pdo->commit();
        json_response(['ok' => true, 'message' => 'Your Student ID verification request was resubmitted for Campus Security review.']);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Student ID resubmission failed: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'The verification request could not be resubmitted.'], 500);
    }
}

if (($in['action'] ?? '') === 'remove_profile_picture') {
    $oldPicture = null;
    try {
        $pdo->beginTransaction();
        $pictureStmt = $pdo->prepare(
            'SELECT profile_picture FROM students WHERE student_id=? AND user_id=? FOR UPDATE'
        );
        $pictureStmt->execute([(int)$U['student_id'], (int)$U['user_id']]);
        $oldPicture = $pictureStmt->fetchColumn();
        if ($oldPicture === false) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'Your student profile could not be found.'], 404);
        }
        if ($oldPicture === null || $oldPicture === '') {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'There is no profile picture to remove.'], 409);
        }
        $pdo->prepare(
            'UPDATE students SET profile_picture=NULL WHERE student_id=? AND user_id=?'
        )->execute([(int)$U['student_id'], (int)$U['user_id']]);
        audit('PROFILE_PICTURE_REMOVED', 'user', (int)$U['user_id'], (string)$oldPicture, null);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('students/profile remove picture: ' . $exception->getMessage());
        json_response(['ok' => false, 'error' => 'Your profile picture could not be removed. Please try again.'], 500);
    }

    if (!preg_match('#^profiles/[a-f0-9]{32}\.(jpg|png|webp|gif)$#', (string)$oldPicture)) {
        error_log('students/profile remove picture: invalid stored image reference for user ' . (int)$U['user_id']);
    } else {
        try {
            $referenceStmt = $pdo->prepare(
                'SELECT 1 FROM students WHERE profile_picture=?
                 UNION ALL
                 SELECT 1 FROM users WHERE profile_picture=?
                 LIMIT 1'
            );
            $referenceStmt->execute([$oldPicture, $oldPicture]);
            $metadataStmt = $pdo->prepare(
                "SELECT owner_user_id FROM file_metadata
                  WHERE file_reference=? AND visibility='PRIVATE' LIMIT 1"
            );
            $metadataStmt->execute([$oldPicture]);
            $metadataOwner = $metadataStmt->fetchColumn();
            $ownedByStudent = $metadataOwner === null || (int)$metadataOwner === (int)$U['user_id'];
            if (!$referenceStmt->fetchColumn() && $metadataOwner !== false && $ownedByStudent) {
                $picturePath = UPLOAD_PATH . DIRECTORY_SEPARATOR
                    . str_replace('/', DIRECTORY_SEPARATOR, (string)$oldPicture);
                $removed = !is_file($picturePath) || unlink($picturePath);
                if ($removed) {
                    $pdo->prepare(
                        "DELETE FROM file_metadata
                          WHERE file_reference=? AND visibility='PRIVATE'
                            AND (owner_user_id=? OR owner_user_id IS NULL)"
                    )->execute([$oldPicture, (int)$U['user_id']]);
                } else {
                    error_log('students/profile remove picture: could not remove old image for user ' . (int)$U['user_id']);
                }
            }
        } catch (Throwable $exception) {
            error_log('students/profile remove picture cleanup: ' . $exception->getMessage());
        }
    }

    json_response(['ok' => true, 'message' => 'Profile picture removed. Your initials are now displayed.']);
}

$email   = strtolower(trim((string)($in['email'] ?? '')));
$contact = trim((string)($in['contact_number'] ?? ''));
$program = trim((string)($in['program'] ?? ''));
$yearLevel = filter_var($in['year_level'] ?? null, FILTER_VALIDATE_INT);
$section = trim((string)($in['section'] ?? ''));
$department = trim((string)($in['department'] ?? ''));

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
    json_response(['ok' => false, 'error' => 'Enter a valid email address of at most 120 characters.'], 422);
}
if ($program === '') json_response(['ok' => false, 'error' => 'Enter your course or program.'], 422);
if ($contact !== '' && (mb_strlen($contact) > 30 || !preg_match('/^[0-9+\-\s()]{7,20}$/', $contact))) {
    json_response(['ok' => false, 'error' => 'Enter a valid contact number.'], 422);
}
if (mb_strlen($program) > 100 || mb_strlen($section) > 60 || mb_strlen($department) > 120) {
    json_response(['ok' => false, 'error' => 'Program, section, or department is too long.'], 422);
}
if ($yearLevel === false || $yearLevel < 1 || $yearLevel > 6) {
    json_response(['ok' => false, 'error' => 'Choose a valid year level.'], 422);
}

$newPicture = null;
try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("SELECT email FROM users WHERE user_id=? FOR UPDATE");
    $stmt->execute([$U['user_id']]);
    $oldEmail = $stmt->fetchColumn();
    if ($oldEmail === false) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Your student account could not be found.'], 404);
    }

    $stmt = $pdo->prepare("SELECT 1 FROM users WHERE email = ? AND user_id <> ?");
    $stmt->execute([$email, $U['user_id']]);
    if ($stmt->fetchColumn()) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Another account already uses that email.'], 409);
    }

    $stmt = $pdo->prepare(
        "SELECT profile_picture, contact_number, program, year_level, section, department
           FROM students WHERE student_id=? AND user_id=? FOR UPDATE"
    );
    $stmt->execute([$U['student_id'], $U['user_id']]);
    $student = $stmt->fetch();
    if (!$student) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Your student record could not be found.'], 404);
    }
    $newPicture = store_upload('profile_picture', 'profiles', 'PRIVATE', (int)$U['user_id']);
    $profileChanged = $oldEmail !== $email
        || $student['contact_number'] !== ($contact ?: null)
        || $student['program'] !== ($program ?: null)
        || (int)$student['year_level'] !== $yearLevel
        || $student['section'] !== ($section ?: null)
        || $student['department'] !== ($department ?: null)
        || $newPicture !== null;
    $pdo->prepare("UPDATE users SET email=? WHERE user_id=?")->execute([$email, $U['user_id']]);
    $pdo->prepare(
        "UPDATE students SET contact_number=?, program=?, year_level=?, section=?, department=?,
                             profile_picture=COALESCE(?, profile_picture)
          WHERE student_id=? AND user_id=?"
    )->execute([
        $contact ?: null, $program ?: null, $yearLevel, $section ?: null, $department ?: null,
        $newPicture, $U['student_id'], $U['user_id'],
    ]);
    audit('PROFILE_UPDATED', 'user', (int)$U['user_id'], $oldEmail, $email);
    if ($profileChanged) {
        notify((int)$U['user_id'], 'PROFILE_UPDATED', 'Profile updated',
            'Your contact and academic profile information was updated successfully.',
            APP_URL . '/student/profile.php');
    }
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (!empty($newPicture)) {
        $uploadedPath = UPLOAD_PATH . '/' . $newPicture;
        if (is_file($uploadedPath) && !unlink($uploadedPath)) {
            error_log('students/profile: could not remove uncommitted profile image');
        }
    }
    error_log('students/profile: ' . $ex->getMessage());
    $isValidationError = $ex instanceof RuntimeException && !($ex instanceof PDOException);
    json_response([
        'ok' => false,
        'error' => $isValidationError ? $ex->getMessage() : 'Your profile could not be saved. Please try again.',
    ], $isValidationError ? 422 : 500);
}

if (!empty($newPicture) && !empty($student['profile_picture'])) {
    $oldPath = UPLOAD_PATH . '/' . $student['profile_picture'];
    if (is_file($oldPath) && !unlink($oldPath)) {
        error_log('students/profile: could not remove replaced profile image');
    }
    try {
        $pdo->prepare("DELETE FROM file_metadata WHERE file_reference=? AND owner_user_id=?")
            ->execute([$student['profile_picture'], $U['user_id']]);
    } catch (Throwable $ex) {
        error_log('students/profile: could not remove replaced profile image metadata: ' . $ex->getMessage());
    }
}
json_response([
    'ok' => true,
    'message' => 'Profile updated.',
    'profile_picture_url' => !empty($newPicture)
        ? APP_URL . '/api/files/account-avatar.php?v=' . time()
        : null,
]);
