<?php
require_once __DIR__ . '/../db.php';

try {
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS Vehicle_Geofences (
            geofence_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            vehicle_id BIGINT UNSIGNED NOT NULL,
            center_latitude DECIMAL(10, 8) NULL,
            center_longitude DECIMAL(11, 8) NULL,
            radius_meters INT UNSIGNED NULL DEFAULT 100,
            boundary_type VARCHAR(20) NOT NULL DEFAULT "radius",
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_vehicle_geofence_vehicle FOREIGN KEY (vehicle_id) REFERENCES Vehicles(vehicle_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS Notifications (
            notification_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            recipient_user_id BIGINT UNSIGNED NULL,
            recipient_role VARCHAR(50) NULL,
            title VARCHAR(255) NOT NULL,
            message TEXT NOT NULL,
            notification_type VARCHAR(50) NOT NULL DEFAULT "System",
            channel VARCHAR(50) NOT NULL DEFAULT "in_app",
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            related_entity_type VARCHAR(50) NULL,
            related_entity_id BIGINT UNSIGNED NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_notification_user FOREIGN KEY (recipient_user_id) REFERENCES Users(user_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    echo "Operational tables ensured successfully.\n";
} catch (PDOException $e) {
    error_log('Operational migration failed: ' . $e->getMessage());
    echo 'Migration error: ' . $e->getMessage() . "\n";
}
