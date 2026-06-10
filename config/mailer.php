<?php
// ============================================================
// Ambula Health System — PHPMailer Factory
// ============================================================
require_once __DIR__ . '/config.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

function sendEmail(string $toEmail, string $toName, string $subject, string $htmlBody): bool {
    // Development mode — log to file instead of sending
    if (!MAIL_USE_SMTP) {
        $logDir  = LOG_PATH;
        if (!is_dir($logDir)) mkdir($logDir, 0755, true);
        $logFile = $logDir . 'email_log.txt';
        $entry   = "[" . date('Y-m-d H:i:s') . "] TO: $toEmail | SUBJECT: $subject\n$htmlBody\n" . str_repeat('-', 60) . "\n";
        file_put_contents($logFile, $entry, FILE_APPEND);
        return true;
    }

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = MAIL_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = MAIL_USERNAME;
        $mail->Password   = MAIL_PASSWORD;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = MAIL_PORT;

        $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
        $mail->addAddress($toEmail, $toName);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = strip_tags($htmlBody);

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('Mail Error: ' . $mail->ErrorInfo);
        return false;
    }
}

function sendOTPEmail(string $toEmail, string $toName, string $otp, string $purpose): bool {
    $purposeLabel = $purpose === 'registration' ? 'Account Verification' : 'First Login Verification';
    $subject      = APP_NAME . " — Your OTP for $purposeLabel";

    $html = <<<HTML
    <!DOCTYPE html>
    <html>
    <head><meta charset="UTF-8"><style>
        body{font-family:'Segoe UI',Arial,sans-serif;background:#f0f4f8;margin:0;padding:0}
        .wrap{max-width:520px;margin:40px auto;background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,.1)}
        .header{background:linear-gradient(135deg,#1a56db,#6366f1);padding:32px;text-align:center}
        .header h1{color:#fff;margin:0;font-size:24px;font-weight:700}
        .body{padding:32px}
        .otp-box{background:#f0f4ff;border:2px dashed #6366f1;border-radius:12px;text-align:center;padding:24px;margin:24px 0}
        .otp{font-size:40px;font-weight:800;letter-spacing:12px;color:#1a56db}
        .note{color:#6b7280;font-size:13px;margin-top:16px}
        .footer{background:#f8fafc;padding:16px;text-align:center;color:#9ca3af;font-size:12px}
    </style></head>
    <body>
    <div class="wrap">
        <div class="header"><h1>🏥 Ambula Health</h1></div>
        <div class="body">
            <p>Hello <strong>$toName</strong>,</p>
            <p>Your One-Time Password for <strong>$purposeLabel</strong> is:</p>
            <div class="otp-box"><div class="otp">$otp</div></div>
            <p class="note">⏱ This OTP expires in <strong>10 minutes</strong>. Do not share it with anyone.</p>
            <p>If you didn't request this, please ignore this email.</p>
        </div>
        <div class="footer">© 2024 Ambula Health · Secure Health Management</div>
    </div>
    </body></html>
    HTML;

    return sendEmail($toEmail, $toName, $subject, $html);
}

function sendAppointmentConfirmationEmail(string $toEmail, string $toName, array $appointment): bool {
    $subject = APP_NAME . ' — Appointment Confirmed #' . $appointment['booking_id'];
    $html = <<<HTML
    <!DOCTYPE html>
    <html>
    <head><meta charset="UTF-8"><style>
        body{font-family:'Segoe UI',Arial,sans-serif;background:#f0f4f8;margin:0;padding:0}
        .wrap{max-width:520px;margin:40px auto;background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,.1)}
        .header{background:linear-gradient(135deg,#059669,#10b981);padding:32px;text-align:center}
        .header h1{color:#fff;margin:0;font-size:24px}
        .body{padding:32px}
        .card{background:#f0fdf4;border-left:4px solid #10b981;border-radius:8px;padding:16px;margin:16px 0}
        .row{display:flex;justify-content:space-between;margin:8px 0;font-size:14px}
        .label{color:#6b7280;font-weight:500}
        .value{color:#111827;font-weight:700}
        .booking-id{font-size:24px;font-weight:800;color:#059669;letter-spacing:4px;text-align:center;margin:16px 0}
        .footer{background:#f8fafc;padding:16px;text-align:center;color:#9ca3af;font-size:12px}
    </style></head>
    <body>
    <div class="wrap">
        <div class="header"><h1>✅ Appointment Confirmed</h1></div>
        <div class="body">
            <p>Hi <strong>$toName</strong>, your appointment has been confirmed!</p>
            <div class="booking-id">{$appointment['booking_id']}</div>
            <div class="card">
                <div class="row"><span class="label">Doctor</span><span class="value">{$appointment['doctor_name']}</span></div>
                <div class="row"><span class="label">Specialization</span><span class="value">{$appointment['specialization']}</span></div>
                <div class="row"><span class="label">Date</span><span class="value">{$appointment['slot_date']}</span></div>
                <div class="row"><span class="label">Time</span><span class="value">{$appointment['slot_time']}</span></div>
                <div class="row"><span class="label">Queue No.</span><span class="value">#{$appointment['queue_number']}</span></div>
            </div>
            <p>Please present your Booking ID at the reception. Save this for prescription pickup at the Medicine Counter.</p>
        </div>
        <div class="footer">© 2024 Ambula Health</div>
    </div>
    </body></html>
    HTML;
    return sendEmail($toEmail, $toName, $subject, $html);
}
