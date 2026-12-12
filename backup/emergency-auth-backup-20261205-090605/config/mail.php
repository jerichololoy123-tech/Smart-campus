<?php
declare(strict_types=1);

if (!defined('SMART_CAMPUS')) { http_response_code(403); exit('Forbidden'); }

$autoload = APP_ROOT . '/vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
} else {
    $localMailerDir = APP_ROOT . '/PHPMailer-master/src';
    foreach (['Exception.php', 'PHPMailer.php', 'SMTP.php'] as $file) {
        $candidate = $localMailerDir . '/' . $file;
        if (is_file($candidate)) require_once $candidate;
    }
}

function smtp_ready(): bool {
    $username = trim((string)(getenv('SMTP_USERNAME') ?: getenv('MAIL_USERNAME') ?: ''));
    $password = trim((string)(getenv('SMTP_PASSWORD') ?: getenv('MAIL_PASSWORD') ?: ''));
    $host = trim((string)(getenv('SMTP_HOST') ?: getenv('MAIL_HOST') ?: 'smtp.gmail.com'));
    $port = (int)(getenv('SMTP_PORT') ?: getenv('MAIL_PORT') ?: 587);
    $secure = strtolower((string)(getenv('SMTP_SECURE') ?: getenv('MAIL_ENCRYPTION') ?: ($port === 587 ? 'tls' : 'ssl')));
    $placeholderPasswords = [
        'PUT_NEW_GMAIL_APP_PASSWORD_HERE',
        'YOUR_NEW_GMAIL_APP_PASSWORD',
        'YOUR_NEW_GMAIL_APP_PASSWORD_HERE',
        'replace_with_gmail_app_password',
    ];
    return filter_var($username, FILTER_VALIDATE_EMAIL) !== false
        && $password !== ''
        && $host !== ''
        && in_array($port, [465, 587], true)
        && (($port === 465 && $secure === 'ssl') || ($port === 587 && $secure === 'tls'))
        && !in_array(strtolower($password), array_map('strtolower', $placeholderPasswords), true);
}

function mailer(): PHPMailer\PHPMailer\PHPMailer {
    if (!smtp_ready()) {
        throw new RuntimeException('SMTP credentials are not configured.');
    }
    if (!class_exists(PHPMailer\PHPMailer\PHPMailer::class)) {
        throw new RuntimeException('PHPMailer is unavailable.');
    }
    $port = (int)(getenv('SMTP_PORT') ?: getenv('MAIL_PORT') ?: 587);
    $secure = strtolower((string)(getenv('SMTP_SECURE') ?: getenv('MAIL_ENCRYPTION') ?: ($port === 587 ? 'tls' : 'ssl')));
    if (!(($port === 465 && $secure === 'ssl') || ($port === 587 && $secure === 'tls'))) {
        throw new RuntimeException('Invalid SMTP transport configuration.');
    }
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Timeout = 20;
    $mail->SMTPKeepAlive = false;
    $mail->SMTPAutoTLS = $secure === 'tls';
    $mail->Host = getenv('SMTP_HOST') ?: getenv('MAIL_HOST') ?: 'smtp.gmail.com';
    $mail->Port = $port;
    $mail->SMTPAuth = true;
    $mail->SMTPSecure = $secure;
    $mail->Username = getenv('SMTP_USERNAME') ?: getenv('MAIL_USERNAME') ?: '';
    $mail->Password = getenv('SMTP_PASSWORD') ?: getenv('MAIL_PASSWORD') ?: '';
    $debugLevel = filter_var(getenv('SMTP_DEBUG') ?: '0', FILTER_VALIDATE_INT);
    $mail->SMTPDebug = $debugLevel !== false ? max(0, min(2, (int)$debugLevel)) : 0;
    if ($mail->SMTPDebug > 0) {
        $mail->Debugoutput = static function (string $message): void {
            error_log('PHPMailer SMTP: ' . preg_replace('/[\r\n]+/', ' ', $message));
        };
    }
    $mail->setFrom(
        getenv('SMTP_FROM_EMAIL') ?: getenv('MAIL_FROM_ADDRESS') ?: $mail->Username,
        getenv('SMTP_FROM_NAME') ?: getenv('MAIL_FROM_NAME') ?: APP_NAME
    );
    return $mail;
}

function send_mail_message(string $recipient, string $subject, string $textBody, ?string $htmlBody = null): void {
    $mail = mailer();
    $mail->addAddress($recipient);
    $mail->Subject = $subject;
    if ($htmlBody !== null) {
        $mail->isHTML(true);
        $mail->Body = $htmlBody;
        $mail->AltBody = $textBody;
    } else {
        $mail->isHTML(false);
        $mail->Body = $textBody;
    }
    $mail->send();
}

function send_authentication_code(string $recipient, string $code): void {
    $safeCode = htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $text = "Hello, Student!\n\nThank you for registering with the North Eastern Mindanao State University Cantilan Campus Smart Campus system.\n\nTo complete your registration, enter the following verification code on the website:\n\n$code\n\nThis code expires in five minutes and can only be used once. Do not share this code with anyone.\n\nIf you did not request this registration, you may ignore this email.\n\nNorth Eastern Mindanao State University\nCantilan Campus — Smart Campus";
    $html = '<!doctype html><html lang="en"><body style="margin:0;background:#eef5fb;font-family:Arial,Helvetica,sans-serif;color:#142b45">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="padding:28px 12px;background:#eef5fb"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:520px;background:#fff;border:1px solid #d7e4f0;border-radius:12px"><tr><td style="padding:30px 28px">'
        . '<p style="margin:0 0 6px;color:#1769aa;font-size:12px;font-weight:bold;letter-spacing:1px">SMART CAMPUS LOST &amp; FOUND</p>'
        . '<p style="margin:0 0 22px;color:#52677c;font-size:13px">North Eastern Mindanao State University · Cantilan Campus</p>'
        . '<h1 style="margin:0 0 18px;font-size:24px;line-height:1.3;color:#142b45">Verify your email</h1>'
        . '<p style="font-size:16px;line-height:1.6">Hello, Student!</p>'
        . '<p style="font-size:16px;line-height:1.6">Thank you for registering with the North Eastern Mindanao State University Cantilan Campus Smart Campus system.</p>'
        . '<p style="font-size:16px;line-height:1.6">To complete your registration, enter the following verification code on the website:</p>'
        . '<p style="margin:24px 0;padding:18px;text-align:center;background:#edf6ff;border:1px solid #c7dff5;border-radius:8px;color:#125a94;font-size:36px;font-weight:bold;letter-spacing:8px">' . $safeCode . '</p>'
        . '<p style="font-size:14px;line-height:1.6">This code expires in five minutes and can only be used once. Do not share this code with anyone.</p>'
        . '<p style="font-size:14px;line-height:1.6">If you did not request this registration, you may ignore this email.</p>'
        . '<p style="margin:26px 0 0;font-size:14px;color:#52677c">North Eastern Mindanao State University<br>Cantilan Campus — Smart Campus</p>'
        . '</td></tr></table></td></tr></table></body></html>';

    send_mail_message($recipient, 'Smart Campus — Your Email Verification Code', $text, $html);
}

function send_login_authentication_code(string $recipient, string $code): void {
    $safeCode = htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $text = "Hello, Student.\n\nYou are attempting to sign in to your Smart Campus Student Portal.\n\nYour six-digit verification code is:\n\n$code\n\nThis code expires in five minutes and can only be used once. Do not share this code with anyone.\n\nIf you did not attempt to sign in, please ignore this email and secure your account.\n\nNorth Eastern Mindanao State University\nSmart Campus Security System";
    $html = '<!doctype html><html lang="en"><body style="margin:0;background:#eef5fb;font-family:Arial,Helvetica,sans-serif;color:#142b45">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="padding:28px 12px;background:#eef5fb"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:520px;background:#fff;border:1px solid #d7e4f0;border-radius:12px"><tr><td style="padding:30px 28px">'
        . '<p style="margin:0 0 6px;color:#1769aa;font-size:12px;font-weight:bold">SMART CAMPUS SECURITY SYSTEM</p>'
        . '<p style="margin:0 0 22px;color:#52677c;font-size:13px">North Eastern Mindanao State University · Cantilan Campus</p>'
        . '<h1 style="margin:0 0 18px;font-size:24px;line-height:1.3;color:#142b45">Your Login Security Code</h1>'
        . '<p style="font-size:16px;line-height:1.6">Hello, Student.</p>'
        . '<p style="font-size:16px;line-height:1.6">You are attempting to sign in to your Smart Campus Student Portal.</p>'
        . '<p style="margin:24px 0;padding:18px;text-align:center;background:#edf6ff;border:1px solid #c7dff5;border-radius:8px;color:#125a94;font-size:36px;font-weight:bold;letter-spacing:8px">' . $safeCode . '</p>'
        . '<p style="font-size:14px;line-height:1.6">This code expires in five minutes and can only be used once. Do not share this code with anyone.</p>'
        . '<p style="font-size:14px;line-height:1.6">If you did not attempt to sign in, please ignore this email and secure your account.</p>'
        . '<p style="margin:26px 0 0;font-size:14px;color:#52677c">North Eastern Mindanao State University<br>Smart Campus Security System</p>'
        . '</td></tr></table></td></tr></table></body></html>';
    send_mail_message($recipient, 'Smart Campus — Your Login Security Code', $text, $html);
}

function password_recovery_code(): string {
    return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

function send_password_recovery_code(string $recipient, string $code): void {
    $safeCode = htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $text = "Hello,\n\nWe received a request to reset your Smart Campus account password.\n\nYour verification code is:\n# $code\n\nThis six-digit code expires in 10 minutes and can be used only once. Do not share it with anyone.\n\nIf you did not request this password reset, you can ignore this email.\n\nNorth Eastern Mindanao State University — Cantilan Campus\nSmart Campus System";
    $html = '<!doctype html><html lang="en"><body style="margin:0;background:#eef5fb;font-family:Arial,Helvetica,sans-serif;color:#142b45">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="padding:28px 12px;background:#eef5fb"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:520px;background:#fff;border:1px solid #d7e4f0;border-radius:12px"><tr><td style="padding:30px 28px">'
        . '<p style="margin:0 0 6px;color:#1769aa;font-size:12px;font-weight:bold;letter-spacing:1px">NEMSU CANTILAN LOST &amp; FOUND</p>'
        . '<p style="margin:0 0 22px;color:#52677c;font-size:13px">North Eastern Mindanao State University · Cantilan Campus</p>'
        . '<h1 style="margin:0 0 20px;font-size:24px;line-height:1.3;color:#142b45">Password Reset Verification</h1>'
        . '<p style="font-size:16px;line-height:1.6">Hello,</p><p style="font-size:16px;line-height:1.6">We received a request to reset your Smart Campus account password. Enter this six-digit code on the Account Recovery page:</p>'
        . '<p style="margin:24px 0;padding:18px;text-align:center;background:#edf6ff;border:1px solid #c7dff5;border-radius:8px;color:#125a94;font-size:36px;font-weight:bold;letter-spacing:8px">' . $safeCode . '</p>'
        . '<p style="font-size:14px;line-height:1.6">This code expires in 10 minutes, can be used only once, and should not be shared. If you did not request a reset, ignore this email.</p>'
        . '<p style="margin:26px 0 0;font-size:14px;color:#52677c">North Eastern Mindanao State University — Cantilan Campus<br>Smart Campus System</p></td></tr></table></td></tr></table></body></html>';
    send_mail_message($recipient, 'Smart Campus — Password Reset Verification Code', $text, $html);
}

function send_password_changed_notice(string $recipient): void {
    $text = "Hello,\n\nYour Smart Campus account password was changed successfully. If you did not make this change, contact the campus Lost & Found office as soon as possible.\n\nNorth Eastern Mindanao State University — Cantilan Campus\nSmart Campus System";
    $html = '<!doctype html><html lang="en"><body style="margin:0;background:#eef5fb;font-family:Arial,Helvetica,sans-serif;color:#142b45">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="padding:28px 12px;background:#eef5fb"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:520px;background:#fff;border:1px solid #d7e4f0;border-radius:12px"><tr><td style="padding:30px 28px">'
        . '<p style="margin:0 0 6px;color:#1769aa;font-size:12px;font-weight:bold;letter-spacing:1px">SMART CAMPUS LOST &amp; FOUND</p>'
        . '<p style="margin:0 0 22px;color:#52677c;font-size:13px">North Eastern Mindanao State University · Cantilan Campus</p>'
        . '<h1 style="margin:0 0 18px;font-size:24px;line-height:1.3;color:#142b45">Password changed</h1>'
        . '<p style="font-size:16px;line-height:1.6">Your Smart Campus account password was changed successfully.</p>'
        . '<p style="font-size:14px;line-height:1.6">If you did not make this change, contact the campus Lost &amp; Found office as soon as possible.</p>'
        . '<p style="margin:26px 0 0;font-size:14px;color:#52677c">Smart Campus Support Team</p></td></tr></table></td></tr></table></body></html>';
    send_mail_message($recipient, 'Smart Campus — Password Changed', $text, $html);
}

function send_email_change_code(string $recipient, string $code): void {
    $safe = htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $text = "Your Smart Campus email change verification code is $code. It expires in 10 minutes. If you did not request this change, ignore this message.";
    $html = '<p>Your Smart Campus email change verification code is:</p><p style="font-size:28px;font-weight:bold;letter-spacing:6px">'.$safe.'</p><p>It expires in 10 minutes. If you did not request this change, ignore this message.</p>';
    send_mail_message($recipient, 'Smart Campus - Verify your new email', $text, $html);
}

function send_email_changed_notice(string $recipient): void {
    send_mail_message($recipient, 'Smart Campus - Email address changed', 'The email address for your Smart Campus account was changed. If you did not make this change, contact the system administrator.');
}
