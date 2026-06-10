<?php
/**
 * SRP — Mailer stub
 *
 * If PHPMailer is installed (via composer or unzipped into /lib/PHPMailer),
 * this will send real email. Otherwise it logs to the notifications table only.
 *
 * To enable real email:
 *   1. composer require phpmailer/phpmailer
 *      OR drop PHPMailer's src/ into /lib/PHPMailer/src/
 *   2. Set SMTP settings in the `settings` table (or via Admin > Settings page).
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/../includes/functions.php';

function srp_send_email(mysqli $conn, string $to, string $subject, string $bodyHtml): array {
    // Try Composer autoload first
    $autoload = __DIR__ . '/../vendor/autoload.php';
    $manualPath = __DIR__ . '/../lib/PHPMailer/src/PHPMailer.php';
    $loaded = false;

    if (file_exists($autoload)) {
        require_once $autoload;
        $loaded = class_exists('PHPMailer\\PHPMailer\\PHPMailer');
    } elseif (file_exists($manualPath)) {
        require_once __DIR__ . '/../lib/PHPMailer/src/Exception.php';
        require_once __DIR__ . '/../lib/PHPMailer/src/PHPMailer.php';
        require_once __DIR__ . '/../lib/PHPMailer/src/SMTP.php';
        $loaded = class_exists('PHPMailer\\PHPMailer\\PHPMailer');
    }

    if (!$loaded) {
        return ['ok' => false, 'status' => 'phpmailer_missing',
                'message' => 'PHPMailer not installed — notification logged only.'];
    }

    try {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = srp_get_setting($conn, 'smtp_host', 'localhost');
        $mail->SMTPAuth   = true;
        $mail->Username   = srp_get_setting($conn, 'smtp_user', '');
        $mail->Password   = srp_get_setting($conn, 'smtp_pass', '');
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = (int) srp_get_setting($conn, 'smtp_port', '587');

        $fromName = srp_get_setting($conn, 'smtp_from_name', 'SRP System');
        $mail->setFrom($mail->Username, $fromName);
        $mail->addAddress($to);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $bodyHtml;
        $mail->AltBody = strip_tags($bodyHtml);

        $mail->send();
        return ['ok' => true, 'status' => 'sent', 'message' => 'Email dispatched.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'status' => 'smtp_error', 'message' => $e->getMessage()];
    }
}
