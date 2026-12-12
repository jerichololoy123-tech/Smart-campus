<?php
/** POST /api/auth/register.php — create a student account. */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_method('POST');

$in = request_input();
require_csrf($in['csrf_token'] ?? null);
$priorTabToken = is_string($_SERVER['HTTP_X_SMART_AUTH_CONTEXT'] ?? null)
    ? (string)$_SERVER['HTTP_X_SMART_AUTH_CONTEXT'] : null;

$remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
$clientIp = filter_var($remoteAddress, FILTER_VALIDATE_IP) ? $remoteAddress : null;
$registrationIdentifier = 'REGISTRATION:' . hash('sha256', $clientIp ?? 'unknown');
$rateLimit = $pdo->prepare(
    "SELECT COUNT(*) FROM login_attempts
      WHERE identifier = ? AND attempted_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)"
);
$rateLimit->execute([$registrationIdentifier]);
if ((int)$rateLimit->fetchColumn() >= 5) {
    json_response([
        'ok' => false,
        'error' => 'Too many registration attempts. Please wait 15 minutes before trying again.',
    ], 429);
}
$pdo->prepare(
    "INSERT INTO login_attempts (user_id, identifier, success, ip_address)
     VALUES (NULL, ?, 0, ?)"
)->execute([$registrationIdentifier, $clientIp]);

$studentNumber = strtoupper(trim((string)($in['student_number'] ?? '')));
$email         = strtolower(trim((string)($in['email'] ?? '')));
$firstName     = trim((string)($in['first_name'] ?? ''));
$lastName      = trim((string)($in['last_name'] ?? ''));
$program       = trim((string)($in['program'] ?? ''));
$yearLevel     = (int)($in['year_level'] ?? 0);
$contact       = trim((string)($in['contact_number'] ?? ''));
$section       = trim((string)($in['section'] ?? ''));
$department    = trim((string)($in['department'] ?? ''));
$password      = (string)($in['password'] ?? '');
$confirm       = (string)($in['password_confirm'] ?? '');

$errors = [];
if (!preg_match('/^[A-Z0-9\-]{4,30}$/', $studentNumber)) $errors[] = 'Student number looks wrong (letters, numbers and dashes only).';
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !str_ends_with($email, '@gmail.com')) {
    $errors[] = 'Please enter a valid Gmail address ending in @gmail.com.';
}
if (strlen($email) > 120)                               $errors[] = 'Email address must be 120 characters or fewer.';
if ($firstName === '' || $lastName === '')               $errors[] = 'First and last name are required.';
if (mb_strlen($firstName) > 60 || mb_strlen($lastName) > 60) $errors[] = 'Names must be 60 characters or fewer.';
if ($program === '')                                     $errors[] = 'Program or department is required.';
if (mb_strlen($program) > 100)                           $errors[] = 'Program must be 100 characters or fewer.';
if ($yearLevel < 1 || $yearLevel > 6)                    $errors[] = 'Choose a year level between 1 and 6.';
if (mb_strlen($section) > 60)                            $errors[] = 'Section must be 60 characters or fewer.';
if (mb_strlen($department) > 120)                        $errors[] = 'Department or college must be 120 characters or fewer.';
if ($contact !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $contact)) {
    $errors[] = 'Enter a valid contact number.';
}
if (mb_strlen($contact) > 30)                            $errors[] = 'Contact number must be 30 characters or fewer.';
if ($passwordError = password_policy_error($password)) $errors[] = $passwordError;
if ($password !== $confirm)                              $errors[] = 'The two passwords do not match.';
if (empty($in['agree']))                                 $errors[] = 'Confirm that the details are yours.';
if ($errors) json_response(['ok' => false, 'error' => implode(' ', $errors)], 422);

$stmt = $pdo->prepare("SELECT 1 FROM users WHERE LOWER(email) = ?");
$stmt->execute([$email]);
if ($stmt->fetchColumn()) json_response(['ok' => false, 'error' => 'That Gmail address is already registered.'], 409);

$stmt = $pdo->prepare("SELECT 1 FROM students WHERE student_number = ?");
$stmt->execute([$studentNumber]);
if ($stmt->fetchColumn()) json_response(['ok' => false, 'error' => 'That student number already has an account.'], 409);

try {
    $pdo->beginTransaction();
    $profilePicture = null;

    // Student numbers are already validated and unique in the students table.
    // Use their canonical value so very long names and same-name students
    // cannot create usernames longer than users.username or collide by suffix.
    $usernameBase = 'student-' . strtolower($studentNumber);
    $username = $usernameBase;
    $usernameCheck = $pdo->prepare('SELECT 1 FROM users WHERE username=? LIMIT 1');
    $usernameCheck->execute([$username]);
    if ($usernameCheck->fetchColumn()) {
        $disambiguator = '-' . substr(hash('sha256', $studentNumber), 0, 12);
        $username = substr($usernameBase, 0, 60 - strlen($disambiguator)) . $disambiguator;
        $attempt = 1;
        while (true) {
            $usernameCheck->execute([$username]);
            if (!$usernameCheck->fetchColumn()) break;
            $suffix = '-' . $attempt++;
            $username = substr($usernameBase, 0, 60 - strlen($suffix)) . $suffix;
        }
    }

    $pdo->prepare(
        "INSERT INTO users (username, display_name, email, password_hash, role_id, status)
         VALUES (?,?,?,?, (SELECT role_id FROM roles WHERE role_name='student'), 'ACTIVE')"
    )->execute([$username, trim($firstName . ' ' . $lastName), $email, password_hash($password, PASSWORD_DEFAULT)]);
    $userId = (int)$pdo->lastInsertId();

    try {
        $profilePicture = store_upload('profile_picture', 'profiles', 'PRIVATE', $userId);
    } catch (RuntimeException $ex) {
        if ($ex instanceof PDOException) throw $ex;
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => $ex->getMessage()], 422);
    }
    if ($profilePicture) {
        $pdo->prepare("UPDATE file_metadata SET owner_user_id=? WHERE file_reference=?")
            ->execute([$userId, $profilePicture]);
    }

    $pdo->prepare(
        "INSERT INTO students (user_id, student_number, first_name, last_name, program, year_level,
                               section, department, contact_number, profile_picture)
         VALUES (?,?,?,?,?,?,?,?,?,?)"
    )->execute([$userId, $studentNumber, $firstName, $lastName, $program, $yearLevel,
                $section ?: null, $department ?: null, $contact ?: null, $profilePicture]);
    $studentId = (int)$pdo->lastInsertId();

    $pdo->prepare(
        "INSERT INTO student_id_verifications
            (student_id, verification_status, verification_method)
         VALUES (?, 'PENDING', 'manual_security_verification')"
    )->execute([$studentId]);

    $pdo->prepare(
        "INSERT INTO user_preferences
            (user_id, theme, layout_density, font_size, reduced_motion)
         VALUES (?, 'system', 'comfortable', 'normal', 0)
         ON DUPLICATE KEY UPDATE user_id=user_id"
    )->execute([$userId]);
    $notificationPreferences = [
        'messages', 'item_updates', 'claim_updates', 'account_updates', 'announcements',
    ];
    $preferenceStatement = $pdo->prepare(
        "INSERT INTO notification_preferences (user_id, category, is_enabled)
         VALUES (?, ?, 1)
         ON DUPLICATE KEY UPDATE is_enabled=VALUES(is_enabled)"
    );
    foreach ($notificationPreferences as $category) {
        $preferenceStatement->execute([$userId, $category]);
    }

    $pdo->prepare(
        "INSERT INTO campus_ids (student_id, id_number, issue_date, expiry_date, status)
         VALUES (?,?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 4 YEAR), 'ACTIVE')"
    )->execute([$studentId, 'CID-' . $studentNumber]);

    audit('USER_REGISTERED', 'user', $userId, null, $studentNumber, $userId);
    notify_role('admin', 'NEW_STUDENT_REGISTRATION', 'New student registration',
        $firstName . ' ' . $lastName . ' (' . $studentNumber . ') created a Smart Campus account.',
        APP_URL . '/admin/users.php');
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (!empty($profilePicture)) {
        $uploadedPath = UPLOAD_PATH . '/' . $profilePicture;
        try {
            $pdo->prepare('DELETE FROM file_metadata WHERE file_reference=?')->execute([$profilePicture]);
        } catch (Throwable $cleanupException) {
            error_log('register: could not remove uncommitted profile image metadata');
        }
        if (is_file($uploadedPath) && !unlink($uploadedPath)) {
            error_log('register: could not remove uncommitted profile image');
        }
    }
    if ($ex instanceof PDOException && $ex->getCode() === '23000') {
        $stmt = $pdo->prepare("SELECT 1 FROM users WHERE LOWER(email) = ? LIMIT 1");
        $stmt->execute([$email]);
        if ($stmt->fetchColumn()) {
            json_response(['ok' => false, 'error' => 'That Gmail address is already registered.'], 409);
        }
        $stmt = $pdo->prepare("SELECT 1 FROM students WHERE student_number = ? LIMIT 1");
        $stmt->execute([$studentNumber]);
        if ($stmt->fetchColumn()) {
            json_response(['ok' => false, 'error' => 'That student number already has an account.'], 409);
        }
    }
    error_log('register: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => 'The account could not be created. Try again.'], 500);
}

require_once APP_ROOT . '/includes/email-verification.php';
$challengeToken = bin2hex(random_bytes(32));
try {
    issue_student_email_code($pdo, $userId, $challengeToken, $clientIp, 'EMAIL');
} catch (Throwable $exception) {
    error_log('Registration verification email failed for user ID ' . $userId . '.');
    if ($exception instanceof StudentEmailVerificationException) {
        json_response([
            'ok' => false,
            'error' => $exception->getMessage(),
            'retry_after' => $exception->retryAfterSeconds,
        ], $exception->httpStatus);
    }
    json_response([
        'ok' => false,
        'error' => 'The account was saved, but we could not send your verification code. Use the sign-in page with the password you created to request a safe retry; do not register again.',
    ], 503);
}
$tabContext = tab_auth_create($userId, 'student', 15 * 60, $challengeToken, $studentId);
if ($priorTabToken !== null) tab_auth_revoke($priorTabToken);
$_SESSION['pending_user_id'] = $userId;
$_SESSION['pending_student_id'] = $studentId;
$_SESSION['student_verification_pending'] = true;
$_SESSION['student_verification_token'] = $challengeToken;
$_SESSION['auth_context_id'] = (int)$tabContext['context_id'];
json_response([
    'ok' => true,
    'message' => 'Account created. Enter the six-digit verification code sent to your registered email.',
    'redirect' => portal_context_url(APP_URL . '/student-verify.php', 'student'),
    'auth_context' => $tabContext['token'],
    'auth_csrf' => $tabContext['csrf'],
    'auth_portal' => 'student',
    'auth_state' => 'PENDING',
]);
