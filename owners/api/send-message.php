<?php
/**
 * API Endpoint: Send Booking Message
 * Creates a new message in a booking conversation thread
 */

ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('Content-Type: application/json; charset=utf-8');

try {
    require_once __DIR__ . '/../db.php';
    require_once __DIR__ . '/../../includes/security.php';
    require_once __DIR__ . '/../../includes/notification-dispatch.php';

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
} catch (Throwable $e) {
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error occurred.'], JSON_UNESCAPED_SLASHES);
    exit;
}

$ownerId = (int) ($_SESSION['owner_id'] ?? 0);
if ($ownerId <= 0 || empty($_SESSION['owner_logged_in'])) {
    http_response_code(403);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Please sign in to continue.'], JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Method not allowed.'], JSON_UNESCAPED_SLASHES);
    exit;
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-booking-message')) {
    http_response_code(400);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Security check failed. Please refresh and try again.'], JSON_UNESCAPED_SLASHES);
    exit;
}

$bookingId = (int) ($_POST['booking_id'] ?? 0);
$messageText = trim((string) ($_POST['message_text'] ?? ''));

if ($bookingId <= 0) {
    http_response_code(400);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Invalid booking ID.'], JSON_UNESCAPED_SLASHES);
    exit;
}

if ($messageText === '' || strlen($messageText) > 5000) {
    http_response_code(400);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Message must be between 1 and 5000 characters.'], JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    // Verify booking belongs to this owner
    $bookingCheck = $pdo->prepare(
        'SELECT b.booking_id, b.customer_id FROM Bookings b 
         JOIN Vehicles v ON v.vehicle_id = b.vehicle_id 
         WHERE b.booking_id = :booking_id AND v.owner_id = :owner_id LIMIT 1'
    );
    $bookingCheck->execute(['booking_id' => $bookingId, 'owner_id' => $ownerId]);
    $booking = $bookingCheck->fetch(PDO::FETCH_ASSOC);

    if (!$booking) {
        http_response_code(403);
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'That booking does not belong to your fleet.'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Ensure messaging tables exist
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS Booking_Messages (
            message_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            booking_id BIGINT UNSIGNED NOT NULL,
            sender_user_id BIGINT UNSIGNED NOT NULL,
            sender_role ENUM('Owner', 'Customer') NOT NULL,
            message_text LONGTEXT NOT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            read_at DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_booking_message_booking FOREIGN KEY (booking_id) REFERENCES Bookings(booking_id) ON DELETE CASCADE,
            CONSTRAINT fk_booking_message_sender FOREIGN KEY (sender_user_id) REFERENCES Users(user_id) ON DELETE CASCADE,
            KEY idx_booking_id (booking_id),
            KEY idx_sender_user_id (sender_user_id),
            KEY idx_created_at (created_at),
            KEY idx_is_read (is_read)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    // Insert message
    $stmt = $pdo->prepare(
        'INSERT INTO Booking_Messages (booking_id, sender_user_id, sender_role, message_text) 
         VALUES (:booking_id, :sender_user_id, :sender_role, :message_text)'
    );
    $stmt->execute([
        'booking_id' => $bookingId,
        'sender_user_id' => $ownerId,
        'sender_role' => 'Owner',
        'message_text' => $messageText,
    ]);

    $messageId = (int) $pdo->lastInsertId();

    // Fetch owner profile info for notification
    $ownerProfile = $pdo->prepare(
        'SELECT p.full_name FROM User_Profiles p WHERE p.user_id = :user_id LIMIT 1'
    );
    $ownerProfile->execute(['user_id' => $ownerId]);
    $ownerData = $ownerProfile->fetch(PDO::FETCH_ASSOC);
    $ownerName = $ownerData ? ($ownerData['full_name'] ?? 'Property Owner') : 'Property Owner';

    // Fetch customer email
    $customerEmail = $pdo->prepare('SELECT email FROM Users WHERE user_id = :user_id LIMIT 1');
    $customerEmail->execute(['user_id' => $booking['customer_id']]);
    $customerEmailAddr = $customerEmail->fetchColumn();

    // Send notification to customer via NotificationDispatch
    try {
        $notificationService = new NotificationDispatchService($pdo, [
            'brevo' => [
                'host' => getenv('BREVO_HOST') ?: 'smtp-relay.brevo.com',
                'port' => (int) getenv('BREVO_PORT') ?: 587,
                'username' => getenv('BREVO_USERNAME') ?: '',
                'password' => getenv('BREVO_PASSWORD') ?: '',
                'from_email' => 'bookings@smartrental.app',
                'from_name' => 'Smart Rental',
            ],
        ]);

        $notificationService->dispatch([
            'recipient_user_id' => $booking['customer_id'],
            'recipient_email' => $customerEmailAddr,
            'recipient_role' => 'Customer',
            'title' => 'New Message from ' . $ownerName,
            'message' => $messageText,
            'subject' => 'Message About Your Booking (#' . $bookingId . ')',
            'body' => '<p>Hello,</p><p><strong>' . htmlspecialchars($ownerName, ENT_QUOTES, 'UTF-8') . '</strong> sent you a message about your booking:</p><p style="margin: 16px 0; padding: 12px; background: #f5f5f5; border-left: 4px solid #1b4b4b;">' . nl2br(htmlspecialchars($messageText, ENT_QUOTES, 'UTF-8')) . '</p><p><a href="https://smartrental.app/customer/notifications.php?booking_id=' . $bookingId . '">View Full Conversation</a></p>',
            'notification_type' => 'BookingMessage',
            'related_entity_type' => 'Booking',
            'related_entity_id' => $bookingId,
            'channels' => ['in_app', 'email'],
        ]);
    } catch (Throwable $e) {
        error_log('Failed to dispatch notification for message #' . $messageId . ': ' . $e->getMessage());
    }

    ob_end_clean();
    echo json_encode([
        'success' => true,
        'message' => 'Message sent successfully.',
        'message_id' => $messageId,
        'created_at' => date('Y-m-d H:i:s'),
    ], JSON_UNESCAPED_SLASHES);
    exit;
} catch (PDOException $e) {
    error_log('Message send failed: ' . $e->getMessage());
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to send message. Please try again later.'], JSON_UNESCAPED_SLASHES);
    exit;
} catch (Throwable $e) {
    error_log('Unexpected error in send-message: ' . $e->getMessage());
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'An unexpected error occurred.'], JSON_UNESCAPED_SLASHES);
    exit;
}
?>
