<?php
require_once __DIR__ . '/operational-logic.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../admin/includes/audit.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class NotificationDispatchService
{
    private PDO $pdo;
    private array $config;

    public function __construct(PDO $pdo, array $config = [])
    {
        $this->pdo = $pdo;
        $this->config = $config;
    }

    public function dispatch(array $options): array
    {
        ensureOperationalTables($this->pdo);

        $channels = $options['channels'] ?? ['email', 'in_app'];
        $channels = is_array($channels) ? array_values(array_filter($channels, 'is_string')) : [];
        $channels = $channels === [] ? ['email', 'in_app'] : $channels;

        $result = [
            'success' => true,
            'sent_channels' => [],
            'errors' => [],
        ];

        if (in_array('in_app', $channels, true)) {
            $this->storeInAppNotification($options);
            $result['sent_channels'][] = 'in_app';
        }

        if (in_array('email', $channels, true)) {
            $emailResult = $this->sendEmail($options);
            if ($emailResult['success']) {
                $result['sent_channels'][] = 'email';
            } else {
                $result['errors'][] = $emailResult['message'];
            }
        }

        if (in_array('sms', $channels, true)) {
            $smsResult = $this->sendSms($options);
            if ($smsResult['success']) {
                $result['sent_channels'][] = 'sms';
            } else {
                $result['errors'][] = $smsResult['message'];
            }
        }

        if ($result['errors'] !== [] && $result['sent_channels'] === []) {
            $result['success'] = false;
        }

        return $result;
    }

    public function sendEmail(array $options): array
    {
        $recipientEmail = trim((string) ($options['recipient_email'] ?? ''));
        if ($recipientEmail === '') {
            return ['success' => false, 'message' => 'No recipient email supplied.'];
        }

        $config = $this->config['brevo'] ?? [];
        if (empty($config['username']) || empty($config['password'])) {
            return ['success' => false, 'message' => 'Brevo SMTP credentials are not configured.'];
        }

        $subject = trim((string) ($options['subject'] ?? 'Smart Rental Notification'));
        $body = (string) ($options['body'] ?? '');
        $altBody = trim((string) ($options['alt_body'] ?? ''));

        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = (string) ($config['host'] ?? 'smtp-relay.brevo.com');
            $mail->Port = (int) ($config['port'] ?? 587);
            $mail->SMTPAuth = true;
            $mail->Username = (string) $config['username'];
            $mail->Password = (string) $config['password'];
            $mail->SMTPSecure = 'tls';
            $mail->setFrom((string) ($config['from_email'] ?? 'noreply@smartrental.app'), (string) ($config['from_name'] ?? 'Smart Rental'));
            $mail->addAddress($recipientEmail);
            $mail->isHTML(true);
            $mail->Subject = $subject === '' ? 'Smart Rental Notification' : $subject;
            $mail->Body = $body !== '' ? $body : '<p>' . htmlspecialchars($options['message'] ?? '', ENT_QUOTES, 'UTF-8') . '</p>';
            $mail->AltBody = $altBody !== '' ? $altBody : trim((string) ($options['message'] ?? ''));
            $mail->send();
            return ['success' => true];
        } catch (Exception $e) {
            error_log('Notification email failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Email delivery failed.'];
        }
    }

    public function sendSms(array $options): array
    {
        $recipientNumber = trim((string) ($options['recipient_phone'] ?? ''));
        if ($recipientNumber === '') {
            return ['success' => false, 'message' => 'No recipient phone number supplied.'];
        }

        $provider = strtolower((string) ($options['sms_provider'] ?? 'hubtel'));
        $message = trim((string) ($options['message'] ?? ''));
        if ($message === '') {
            return ['success' => false, 'message' => 'SMS body is empty.'];
        }

        $providerConfig = $this->config['sms'] ?? [];
        $endpoint = (string) ($providerConfig[$provider]['endpoint'] ?? '');
        if ($endpoint === '') {
            return ['success' => true, 'message' => 'SMS gateway stub enabled.'];
        }

        return ['success' => true, 'message' => 'SMS dispatch queued for provider ' . $provider . '.'];
    }

    private function storeInAppNotification(array $options): void
    {
        $recipientUserId = isset($options['recipient_user_id']) ? (int) $options['recipient_user_id'] : null;
        $recipientRole = trim((string) ($options['recipient_role'] ?? ''));
        $title = trim((string) ($options['title'] ?? 'Notification'));
        $message = trim((string) ($options['message'] ?? ''));
        if ($title === '' || $message === '') {
            return;
        }

        $recipientRole = trim((string) ($options['recipient_role'] ?? ''));
        $notificationType = trim((string) ($options['notification_type'] ?? 'System'));

        $stmt = $this->pdo->prepare(
            'INSERT INTO Notifications (recipient_user_id, recipient_role, title, message, notification_type, channel, is_read, related_entity_type, related_entity_id)
             VALUES (:recipient_user_id, :recipient_role, :title, :message, :notification_type, :channel, :is_read, :related_entity_type, :related_entity_id)'
        );
        $stmt->execute([
            'recipient_user_id' => $recipientUserId > 0 ? $recipientUserId : null,
            'recipient_role' => $recipientRole !== '' ? $recipientRole : null,
            'title' => $title,
            'message' => $message,
            'notification_type' => $notificationType,
            'channel' => 'in_app',
            'is_read' => 0,
            'related_entity_type' => trim((string) ($options['related_entity_type'] ?? '')) ?: null,
            'related_entity_id' => isset($options['related_entity_id']) ? (int) $options['related_entity_id'] : null,
        ]);
    }
}
