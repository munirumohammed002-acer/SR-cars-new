<?php
require_once __DIR__ . '/../db.php';

try {
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS Booking_Return_Notes (
            return_note_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            booking_id BIGINT UNSIGNED NOT NULL,
            customer_id BIGINT UNSIGNED NOT NULL,
            return_location VARCHAR(255),
            return_notes TEXT,
            overtime_charge DECIMAL(10, 2) DEFAULT 0.00,
            return_status ENUM("OnTime", "Overdue") DEFAULT "OnTime",
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_return_note_booking FOREIGN KEY (booking_id) REFERENCES Bookings(booking_id) ON DELETE CASCADE,
            CONSTRAINT fk_return_note_customer FOREIGN KEY (customer_id) REFERENCES Users(user_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    echo "Migration successful: Booking_Return_Notes table created or already exists.\n";
} catch (PDOException $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
