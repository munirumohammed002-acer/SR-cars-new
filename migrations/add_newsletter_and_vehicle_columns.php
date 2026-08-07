<?php
declare(strict_types=1);

require_once __DIR__ . '/../db.php';

try {
    // Create newsletter_subscribers table
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS newsletter_subscribers (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(255) NOT NULL UNIQUE,
            subscribed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    // Add vehicle_type column if missing (requires MySQL 8+ for IF NOT EXISTS in ADD COLUMN)
    // Fallback: check information_schema
    $col = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'Vehicles' AND COLUMN_NAME = 'vehicle_type'");
    $col->execute();
    $hasVehicleType = (int) $col->fetchColumn() > 0;
    if (! $hasVehicleType) {
        $pdo->exec("ALTER TABLE Vehicles ADD COLUMN vehicle_type VARCHAR(100) DEFAULT 'Any'");
    }

    $col2 = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'Vehicles' AND COLUMN_NAME = 'region'");
    $col2->execute();
    $hasRegion = (int) $col2->fetchColumn() > 0;
    if (! $hasRegion) {
        $pdo->exec("ALTER TABLE Vehicles ADD COLUMN region VARCHAR(100) DEFAULT 'All Regions'");
    }

    echo "Migration completed: newsletter_subscribers, vehicle_type, region\n";
} catch (PDOException $e) {
    error_log('Migration add_newsletter_and_vehicle_columns failed: ' . $e->getMessage());
    echo 'Migration error: ' . $e->getMessage() . "\n";
}
