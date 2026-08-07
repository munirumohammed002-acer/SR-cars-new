<?php
/**
 * Migration: Add Seasonal Pricing Tables
 * Enables owners to configure peak season multipliers and seasonal pricing
 */

declare(strict_types=1);

function addSeasonalPricingTables(PDO $pdo): void
{
    // Vehicle_Seasonal_Rates: Stores seasonal pricing configurations per vehicle
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS Vehicle_Seasonal_Rates (
            seasonal_rate_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            vehicle_id BIGINT UNSIGNED NOT NULL,
            season_name VARCHAR(100) NOT NULL,
            season_type ENUM('Peak', 'Regular', 'Off-Season') DEFAULT 'Regular',
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            base_rate_multiplier DECIMAL(5, 2) DEFAULT 1.00,
            description VARCHAR(255),
            is_active TINYINT(1) DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_seasonal_rate_vehicle FOREIGN KEY (vehicle_id) REFERENCES Vehicles(vehicle_id) ON DELETE CASCADE,
            KEY idx_vehicle_id (vehicle_id),
            KEY idx_start_date (start_date),
            KEY idx_end_date (end_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    // Vehicle_Blocked_Dates: Tracks dates when owner blocks the vehicle from booking
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS Vehicle_Blocked_Dates (
            blocked_date_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            vehicle_id BIGINT UNSIGNED NOT NULL,
            blocked_date DATE NOT NULL,
            reason VARCHAR(255),
            created_by BIGINT UNSIGNED NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_blocked_vehicle FOREIGN KEY (vehicle_id) REFERENCES Vehicles(vehicle_id) ON DELETE CASCADE,
            CONSTRAINT fk_blocked_created_by FOREIGN KEY (created_by) REFERENCES Users(user_id) ON DELETE CASCADE,
            UNIQUE KEY uq_vehicle_date (vehicle_id, blocked_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

// Execute migration if called directly
if (php_sapi_name() === 'cli' || (isset($_GET['run_migration']) && $_GET['run_migration'] === 'add_seasonal_pricing')) {
    try {
        require_once __DIR__ . '/../db.php';
        addSeasonalPricingTables($pdo);
        echo "Seasonal pricing tables created successfully.\n";
    } catch (PDOException $e) {
        echo "Migration error: " . $e->getMessage() . "\n";
        exit(1);
    }
}
?>
