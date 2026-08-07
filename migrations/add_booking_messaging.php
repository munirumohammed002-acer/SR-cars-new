<?php
/**
 * Migration: Add Booking Messaging Tables
 * Enables real-time customer-owner communication for each booking request
 */

declare(strict_types=1);

function addBookingMessagingTables(PDO $pdo): void
{
    // Booking_Messages: Stores all messages between owner and customer for a specific booking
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

    // Booking_Message_Notifications: Tracks which messages have been notified
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS Booking_Message_Notifications (
            notification_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            message_id BIGINT UNSIGNED NOT NULL UNIQUE,
            recipient_user_id BIGINT UNSIGNED NOT NULL,
            notified_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_msg_notif_message FOREIGN KEY (message_id) REFERENCES Booking_Messages(message_id) ON DELETE CASCADE,
            CONSTRAINT fk_msg_notif_recipient FOREIGN KEY (recipient_user_id) REFERENCES Users(user_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

// Execute migration if called directly
if (php_sapi_name() === 'cli' || (isset($_GET['run_migration']) && $_GET['run_migration'] === 'add_booking_messaging')) {
    try {
        require_once __DIR__ . '/../db.php';
        addBookingMessagingTables($pdo);
        echo "Booking messaging tables created successfully.\n";
    } catch (PDOException $e) {
        echo "Migration error: " . $e->getMessage() . "\n";
        exit(1);
    }
}
?>
