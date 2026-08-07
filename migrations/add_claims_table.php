<?php
// Migration: Add Claims table for dispute and damage claim tracking
require_once __DIR__ . '/../db.php';

try {
    $createTableSQL = "
    CREATE TABLE IF NOT EXISTS Claims (
        claim_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        booking_id BIGINT UNSIGNED NOT NULL,
        owner_id BIGINT UNSIGNED NOT NULL,
        customer_id BIGINT UNSIGNED NOT NULL,
        claim_type ENUM('Damage', 'Dispute', 'Late_Return', 'Fuel', 'Other') DEFAULT 'Damage',
        claim_amount DECIMAL(10, 2),
        claim_description LONGTEXT,
        owner_response LONGTEXT,
        evidence_photos JSON,
        inspection_notes JSON,
        claim_status ENUM('Open', 'Under_Review', 'Owner_Responded', 'Resolved', 'Rejected') DEFAULT 'Open',
        resolution_type ENUM('Full_Refund', 'Partial_Refund', 'No_Refund', 'Platform_Arbitration') DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        resolved_at DATETIME DEFAULT NULL,
        CONSTRAINT fk_claim_booking FOREIGN KEY (booking_id) REFERENCES Bookings(booking_id) ON DELETE CASCADE,
        CONSTRAINT fk_claim_owner FOREIGN KEY (owner_id) REFERENCES Users(user_id) ON DELETE CASCADE,
        CONSTRAINT fk_claim_customer FOREIGN KEY (customer_id) REFERENCES Users(user_id) ON DELETE CASCADE,
        INDEX idx_owner_status (owner_id, claim_status),
        INDEX idx_booking (booking_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $pdo->exec($createTableSQL);
    echo "Claims table created successfully.\n";
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'already exists') !== false) {
        echo "Claims table already exists.\n";
    } else {
        error_log('Migration failed: ' . $e->getMessage());
        echo 'Migration error: ' . $e->getMessage() . "\n";
    }
}
?>
