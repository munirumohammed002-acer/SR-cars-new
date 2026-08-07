<?php
// Migration: Add Booking_Inspections table for pre/post-rental inspections
require_once __DIR__ . '/../db.php';

try {
    $createTableSQL = "
    CREATE TABLE IF NOT EXISTS Booking_Inspections (
        inspection_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        booking_id BIGINT UNSIGNED NOT NULL,
        inspection_type ENUM('pre_rental', 'post_rental') NOT NULL,
        mileage INT UNSIGNED,
        fuel_level VARCHAR(50),
        exterior_condition TEXT,
        interior_condition TEXT,
        inspection_notes LONGTEXT,
        photos_json JSON,
        conducted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        owner_id BIGINT UNSIGNED,
        CONSTRAINT fk_booking_inspection FOREIGN KEY (booking_id) REFERENCES Bookings(booking_id) ON DELETE CASCADE,
        CONSTRAINT fk_inspection_owner FOREIGN KEY (owner_id) REFERENCES Users(user_id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $pdo->exec($createTableSQL);
    echo "Booking_Inspections table created successfully.\n";
} catch (PDOException $e) {
    error_log('Migration failed: ' . $e->getMessage());
    echo 'Migration error: ' . $e->getMessage() . "\n";
}
?>
