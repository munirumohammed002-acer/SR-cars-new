<?php
/**
 * API Endpoint: Get Vehicle Seasonal Rates
 * Retrieves all seasonal pricing configurations for a vehicle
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

$vehicleId = (int) ($_GET['vehicle_id'] ?? 0);

if ($vehicleId <= 0) {
    http_response_code(400);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Invalid vehicle ID.'], JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    // Verify vehicle belongs to this owner
    $vehicleCheck = $pdo->prepare(
        'SELECT v.vehicle_id, v.base_rate FROM Vehicles v WHERE v.vehicle_id = :vehicle_id AND v.owner_id = :owner_id LIMIT 1'
    );
    $vehicleCheck->execute(['vehicle_id' => $vehicleId, 'owner_id' => $ownerId]);
    $vehicle = $vehicleCheck->fetch(PDO::FETCH_ASSOC);

    if (!$vehicle) {
        http_response_code(403);
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'That vehicle does not belong to your fleet.'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Ensure seasonal pricing tables exist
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

    // Fetch seasonal rates
    $stmt = $pdo->prepare(
        'SELECT seasonal_rate_id, season_name, season_type, start_date, end_date, base_rate_multiplier, description, is_active 
         FROM Vehicle_Seasonal_Rates 
         WHERE vehicle_id = :vehicle_id 
         ORDER BY start_date ASC'
    );
    $stmt->execute(['vehicle_id' => $vehicleId]);
    $rates = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $formattedRates = array_map(function ($rate) {
        return [
            'seasonal_rate_id' => (int) $rate['seasonal_rate_id'],
            'season_name' => $rate['season_name'],
            'season_type' => $rate['season_type'],
            'start_date' => $rate['start_date'],
            'end_date' => $rate['end_date'],
            'base_rate_multiplier' => (float) $rate['base_rate_multiplier'],
            'description' => $rate['description'],
            'is_active' => (int) $rate['is_active'],
        ];
    }, $rates);

    ob_end_clean();
    echo json_encode([
        'success' => true,
        'vehicle_id' => $vehicleId,
        'base_rate' => (float) $vehicle['base_rate'],
        'seasonal_rates' => $formattedRates,
    ], JSON_UNESCAPED_SLASHES);
    exit;
} catch (PDOException $e) {
    error_log('Seasonal rates fetch failed: ' . $e->getMessage());
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to fetch seasonal rates. Please try again later.'], JSON_UNESCAPED_SLASHES);
    exit;
} catch (Throwable $e) {
    error_log('Unexpected error in get-seasonal-rates: ' . $e->getMessage());
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'An unexpected error occurred.'], JSON_UNESCAPED_SLASHES);
    exit;
}
?>
