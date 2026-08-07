<?php
require __DIR__ . '/../config/bootstrap.php';
require __DIR__ . '/../vendor/autoload.php';
$config = require __DIR__ . '/../config/app.php';

use PHPMailer\PHPMailer\PHPMailer;

$mail = new PHPMailer(true);
$mail->SMTPDebug = 2;
$mail->Debugoutput = function($str, $level) { echo "[$level] $str\n"; };
$mail->isSMTP();
$mail->Host = $config['brevo']['host'];
$mail->SMTPAuth = true;
$mail->Username = $config['brevo']['username'];
$mail->Password = $config['brevo']['password'];
$mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
$mail->Port = $config['brevo']['port'];
$mail->setFrom('smarental.cv@gmail.com', 'Smart Rental - Owner Portal');
$mail->addAddress('test@example.com', 'Test');
$mail->Subject = 'Test';
$mail->Body = 'Test';
$mail->AltBody = 'Test';

try {
    $mail->send();
    echo "SENT\n";
} catch (Exception $e) {
    echo 'FAILED: ' . $e->getMessage() . "\n";
}
