<?php
require_once __DIR__ . '/../db.php';

try {
    $columnsStmt = $pdo->query('SHOW COLUMNS FROM GPS_Telemetry');
    $existingColumns = [];
    while ($column = $columnsStmt->fetch(PDO::FETCH_ASSOC)) {
        $existingColumns[$column['Field']] = true;
    }

    if (!isset($existingColumns['speed'])) {
        $pdo->exec('ALTER TABLE GPS_Telemetry ADD COLUMN speed DECIMAL(8, 2) NULL AFTER current_longitude');
    }

    if (!isset($existingColumns['recorded_at'])) {
        $pdo->exec('ALTER TABLE GPS_Telemetry ADD COLUMN recorded_at DATETIME NULL AFTER speed');
    }

    if (!isset($existingColumns['geofence_violation'])) {
        $pdo->exec('ALTER TABLE GPS_Telemetry ADD COLUMN geofence_violation TINYINT(1) NOT NULL DEFAULT 0 AFTER route_history');
    }

    echo "GPS_Telemetry columns verified successfully.\n";
} catch (PDOException $e) {
    error_log('GPS telemetry migration failed: ' . $e->getMessage());
    echo 'Migration error: ' . $e->getMessage() . "\n";
}
