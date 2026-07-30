<?php
// includes/mailer.php - Direct SSL SMTP Mailer for Gmail
if (!defined('SMTP_HOST'))       define('SMTP_HOST', 'ssl://smtp.gmail.com');
if (!defined('SMTP_PORT'))       define('SMTP_PORT', 465);
if (!defined('SMTP_USER'))       define('SMTP_USER', 'rohinigp032912@gmail.com');
if (!defined('SMTP_PASS'))       define('SMTP_PASS', 'answxofvuuzvzzhe');
if (!defined('SMTP_FROM_EMAIL')) define('SMTP_FROM_EMAIL', 'rohinigp032912@gmail.com');
if (!defined('SMTP_FROM_NAME'))  define('SMTP_FROM_NAME', 'AMS Portal');

/**
 * Send OTP Email via Socket-based SSL SMTP to Gmail
 * Returns array ['success' => bool, 'message' => string]
 */
function send_otp_email($to_email, $to_name, $otp) {
    $subject = "Your Password Reset OTP - " . APP_NAME;
    
    $bodyHtml = "
    <div style='font-family: Arial, sans-serif; max-width: 520px; margin: 0 auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 12px; background: #ffffff;'>
        <div style='text-align: center; padding-bottom: 15px; border-bottom: 1px solid #f1f5f9;'>
            <h2 style='color: #4f46e5; margin: 0;'>Achievement Management System</h2>
            <p style='color: #64748b; font-size: 0.85rem; margin-top: 4px;'>Password Reset Request</p>
        </div>
        <div style='padding: 20px 0;'>
            <p style='font-size: 0.95rem; color: #334155;'>Hello <strong>" . htmlspecialchars($to_name) . "</strong>,</p>
            <p style='font-size: 0.9rem; color: #475569;'>You requested a password reset for your account. Please use the following 6-digit One-Time Password (OTP) to reset your password:</p>
            <div style='text-align: center; margin: 25px 0;'>
                <span style='font-size: 2.2rem; font-weight: 800; letter-spacing: 8px; color: #4f46e5; background: #eef2ff; padding: 12px 24px; border-radius: 10px; border: 1px dashed #6366f1; display: inline-block;'>
                    " . htmlspecialchars($otp) . "
                </span>
            </div>
            <p style='font-size: 0.82rem; color: #64748b; text-align: center;'>This OTP is valid for <strong>10 minutes</strong>. Do not share this OTP with anyone.</p>
        </div>
        <div style='border-top: 1px solid #f1f5f9; padding-top: 15px; text-align: center; font-size: 0.78rem; color: #94a3b8;'>
            &copy; " . date('Y') . " " . APP_NAME . ". If you did not request this, please ignore this email.
        </div>
    </div>";

    $pass = str_replace(' ', '', SMTP_PASS);

    try {
        $socket = @fsockopen(SMTP_HOST, SMTP_PORT, $errno, $errstr, 12);
        if (!$socket) {
            return ['success' => false, 'message' => "SMTP Connection failed: $errstr ($errno)"];
        }

        fgets($socket, 512);

        fputs($socket, "EHLO " . gethostname() . "\r\n");
        while ($line = fgets($socket, 512)) {
            if (substr($line, 3, 1) === ' ') break;
        }

        fputs($socket, "AUTH LOGIN\r\n");
        fgets($socket, 512);

        fputs($socket, base64_encode(SMTP_USER) . "\r\n");
        fgets($socket, 512);

        fputs($socket, base64_encode($pass) . "\r\n");
        $auth_res = fgets($socket, 512);

        if (strpos($auth_res, '235') === false) {
            fclose($socket);
            return ['success' => false, 'message' => "SMTP Authentication failed: " . trim($auth_res)];
        }

        fputs($socket, "MAIL FROM: <" . SMTP_FROM_EMAIL . ">\r\n");
        fgets($socket, 512);

        fputs($socket, "RCPT TO: <" . $to_email . ">\r\n");
        fgets($socket, 512);

        fputs($socket, "DATA\r\n");
        fgets($socket, 512);

        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=utf-8\r\n";
        $headers .= "From: " . SMTP_FROM_NAME . " <" . SMTP_FROM_EMAIL . ">\r\n";
        $headers .= "To: <" . $to_email . ">\r\n";
        $headers .= "Subject: " . $subject . "\r\n";

        fputs($socket, $headers . "\r\n" . $bodyHtml . "\r\n.\r\n");
        $send_res = fgets($socket, 512);

        fputs($socket, "QUIT\r\n");
        fclose($socket);

        if (strpos($send_res, '250') !== false) {
            return ['success' => true, 'message' => "OTP sent successfully to $to_email"];
        } else {
            return ['success' => false, 'message' => "SMTP Delivery failed: " . trim($send_res)];
        }
    } catch (Exception $e) {
        return ['success' => false, 'message' => "SMTP Exception: " . $e->getMessage()];
    }
}

