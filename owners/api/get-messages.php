<?php
/**
 * API Endpoint: Get Booking Messages
 * Retrieves all messages for a specific booking conversation
 */

ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('Content-Type: application/json; charset=utf-8');

try {
    require_once __DIR__ . '/../db.php';
    require_once __DIR__ . '/../../includes/security.php';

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

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Method not allowed.'], JSON_UNESCAPED_SLASHES);
    exit;
}

$bookingId = (int) ($_GET['booking_id'] ?? 0);
$since = (string) ($_GET['since'] ?? '');

if ($bookingId <= 0) {
    http_response_code(400);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Invalid booking ID.'], JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    // Verify booking belongs to this owner
    $bookingCheck = $pdo->prepare(
        'SELECT b.booking_id FROM Bookings b 
         JOIN Vehicles v ON v.vehicle_id = b.vehicle_id 
         WHERE b.booking_id = :booking_id AND v.owner_id = :owner_id LIMIT 1'
    );
    $bookingCheck->execute(['booking_id' => $bookingId, 'owner_id' => $ownerId]);

    if (!$bookingCheck->fetch()) {
        http_response_code(403);
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'That booking does not belong to your fleet.'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Ensure messaging table exists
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

    // Fetch messages with optional since filter
    $query = 'SELECT bm.message_id, bm.sender_user_id, bm.sender_role, bm.message_text, bm.is_read, bm.created_at, up.full_name 
              FROM Booking_Messages bm 
              LEFT JOIN User_Profiles up ON up.user_id = bm.sender_user_id
              WHERE bm.booking_id = :booking_id';

    $params = ['booking_id' => $bookingId];

    if (!empty($since) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $since)) {
        $query .= ' AND bm.created_at > :since';
        $params['since'] = $since;
    }

    $query .= ' ORDER BY bm.created_at ASC LIMIT 100';

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Mark owner's unread messages as read
    $unreadStmt = $pdo->prepare(
        'UPDATE Booking_Messages SET is_read = 1, read_at = NOW() 
         WHERE booking_id = :booking_id AND sender_role = :sender_role AND is_read = 0'
    );
    $unreadStmt->execute(['booking_id' => $bookingId, 'sender_role' => 'Customer']);

    $formattedMessages = array_map(function ($msg) {
        return [
            'message_id' => (int) $msg['message_id'],
            'sender_user_id' => (int) $msg['sender_user_id'],
            'sender_role' => $msg['sender_role'],
            'sender_name' => $msg['full_name'] ?: ($msg['sender_role'] === 'Owner' ? 'Owner' : 'Customer'),
            'message_text' => $msg['message_text'],
            'is_read' => (int) $msg['is_read'],
            'created_at' => $msg['created_at'],
            'time_formatted' => date('H:i', strtotime($msg['created_at'])),
        ];
    }, $messages);

    ob_end_clean();
    echo json_encode([
        'success' => true,
        'messages' => $formattedMessages,
        'total' => count($formattedMessages),
    ], JSON_UNESCAPED_SLASHES);
    exit;
} catch (PDOException $e) {
    error_log('Message fetch failed: ' . $e->getMessage());
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to fetch messages. Please try again later.'], JSON_UNESCAPED_SLASHES);
    exit;
} catch (Throwable $e) {
    error_log('Unexpected error in get-messages: ' . $e->getMessage());
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'An unexpected error occurred.'], JSON_UNESCAPED_SLASHES);
    exit;
}
?>
