<?php
/**
 * Owner Email Verification Helper
 * 
 * Handles generation and delivery of email verification codes for owner registration.
 * Uses PHPMailer with Brevo SMTP for reliable email delivery.
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../db.php';

/**
 * Generate a secure 6-digit verification code
 *
 * @return string 6-digit code
 */
function generateOwnerVerificationCode(): string
{
    return str_pad((string) rand(0, 999999), 6, '0', STR_PAD_LEFT);
}

function ownerVerificationColumnsAvailable(PDO $pdo): bool
{
    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) AS column_exists
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :table
               AND COLUMN_NAME IN (:code_column, :expires_column)'
        );
        $stmt->execute([
            'table' => 'Users',
            'code_column' => 'email_verification_code',
            'expires_column' => 'email_verification_expires',
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return ((int) ($row['column_exists'] ?? 0)) === 2;
    } catch (PDOException $e) {
        error_log('Unable to verify owner verification columns: ' . $e->getMessage());
        return false;
    }
}

function sendOwnerVerificationEmail(
    PDO $pdo,
    int $userId,
    string $recipientEmail,
    string $fullName,
    ?string $code = null
): bool
{
    if ($code === null) {
        $code = generateOwnerVerificationCode();
    }

    if (empty($code) || !preg_match('/^\d{6}$/', $code)) {
        error_log('Invalid owner verification code provided');
        return false;
    }

    if (!ownerVerificationColumnsAvailable($pdo)) {
        error_log('Owner verification columns are unavailable; unable to persist verification code.');
        return false;
    }

    try {
        $expiresAt = (new DateTime('+10 minutes'))->format('Y-m-d H:i:s');
        error_log('Generated owner verification code for user_id ' . $userId . ': ' . $code);

        $stmt = $pdo->prepare(
            'UPDATE Users
             SET email_verification_code = :code,
                 email_verification_expires = :expires,
                 email_verification_attempts = COALESCE(email_verification_attempts, 0) + 1
             WHERE user_id = :user_id'
        );
        $stmt->execute([
            'code' => $code,
            'expires' => $expiresAt,
            'user_id' => $userId,
        ]);

        if ($stmt->rowCount() === 0) {
            throw new Exception('No user row updated when persisting owner verification code for user_id ' . $userId);
        }

        error_log('Persisted owner verification code for user_id ' . $userId . ' until ' . $expiresAt);

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $_SESSION['owner_email_otp'] = $code;
        $_SESSION['owner_otp_expires'] = time() + 600;
    } catch (Throwable $e) {
        error_log('Failed to persist owner verification code: ' . $e->getMessage());
        return false;
    }

    $verificationUrl = buildOwnerVerificationUrl($code);
    $config = require __DIR__ . '/../../config/app.php';
    $brevoConfig = $config['brevo'];

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = $brevoConfig['host'];
        $mail->SMTPAuth = true;
        $mail->Username = $brevoConfig['username'];
        $mail->Password = $brevoConfig['password'];
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = $brevoConfig['port'];

        $fromEmail = $brevoConfig['from_email'] ?? ($brevoConfig['username'] ?? 'smarental.cv@gmail.com');
        $fromName = $brevoConfig['from_name'] ?? 'Smart Rental - Owner Portal';

        $mail->setFrom($fromEmail, $fromName);
        $mail->addAddress($recipientEmail, $fullName ?: 'Owner');

        $mail->isHTML(true);
        $mail->Subject = 'Smart Rental - Your Owner Verification Code';
        $mail->Body = buildOwnerVerificationHtml($fullName ?: 'Owner', $code, $verificationUrl);
        $mail->AltBody = 'Hello ' . $fullName . ',\n\n'
            . 'Your Smart Rental verification code is: ' . $code . '.\n'
            . 'This code expires in 10 minutes.\n\n'
            . 'You can also verify directly with this link: ' . $verificationUrl . '\n\n'
            . 'If you did not request this code, ignore this email.\n'
            . 'Smart Rental Owner Portal';

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('Owner verification email send failed: ' . $mail->ErrorInfo);
        return false;
    }
}

function buildOwnerVerificationUrl(string $code): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

    return $scheme . '://' . $host . '/SR-cars-new/owners/verify-email.php?token=' . rawurlencode($code);
}

function buildOwnerVerificationHtml(string $ownerName, string $code, string $verificationUrl): string
{
    $safeName = htmlspecialchars($ownerName, ENT_QUOTES, 'UTF-8');
    $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
    $safeUrl = htmlspecialchars($verificationUrl, ENT_QUOTES, 'UTF-8');

    return '<!doctype html>
<html>
<body style="margin:0;padding:0;background:#f9f9f8;font-family:Arial,Helvetica,sans-serif;color:#1b4b4b;">
  <div style="max-width:640px;margin:0 auto;padding:40px 20px;">
    <div style="background:#ffffff;border:1px solid #e5e7eb;border-radius:24px;padding:40px;box-shadow:0 10px 30px rgba(0,0,0,0.04);">
      <div style="font-size:14px;font-weight:700;letter-spacing:0.2em;text-transform:uppercase;color:#facd05;margin-bottom:18px;">Smart Rental</div>
      <h1 style="margin:0 0 16px;font-size:28px;line-height:1.2;color:#1b4b4b;">Your Owner Verification Code</h1>
      <p style="margin:0 0 20px;font-size:16px;line-height:1.6;color:#374151;">Hello ' . $safeName . ',</p>
      <p style="margin:0 0 28px;font-size:16px;line-height:1.6;color:#374151;">Use the 6-digit code below to verify your owner account. The code is valid for 10 minutes.</p>
      <div style="display:inline-block;background:#1b4b4b;color:#ffffff;font-size:32px;font-weight:800;letter-spacing:0.25em;padding:18px 28px;border-radius:18px;margin-bottom:28px;">' . $safeCode . '</div>
      <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#374151;">Alternatively, verify instantly by clicking this secure link:</p>
      <p style="margin:0 0 24px;font-size:14px;line-height:1.6;word-break:break-all;"><a href="' . $safeUrl . '" style="color:#1b4b4b;font-weight:700;">' . $safeUrl . '</a></p>
      <p style="margin:0;font-size:14px;line-height:1.6;color:#6b7280;">If you did not request this code, ignore this message or contact support.</p>
      <p style="margin:24px 0 0;font-size:12px;letter-spacing:0.18em;text-transform:uppercase;color:#9ca3af;">Smart Rental Owner Portal - Secure Account Verification</p>
    </div>
  </div>
</body>
</html>';
}
