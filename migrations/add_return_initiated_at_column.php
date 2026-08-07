<?php
require_once __DIR__ . '/../db.php';

try {
    $pdo->exec(
        'ALTER TABLE Bookings 
         ADD COLUMN IF NOT EXISTS return_initiated_at DATETIME NULL AFTER booking_status'
    );

    echo "Migration successful: Bookings table updated with return_initiated_at column.\n";
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'Duplicate column') !== false) {
        echo "Migration skipped: Column return_initiated_at already exists.\n";
    } else {
        echo "Migration failed: " . $e->getMessage() . "\n";
        exit(1);
    }
}
