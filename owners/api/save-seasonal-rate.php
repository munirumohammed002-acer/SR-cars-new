<?php
/**
 * API Endpoint: Save Vehicle Seasonal Rate
 * Creates or updates a seasonal pricing configuration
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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Method not allowed.'], JSON_UNESCAPED_SLASHES);
    exit;
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-seasonal-pricing')) {
    http_response_code(400);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Security check failed.'], JSON_UNESCAPED_SLASHES);
    exit;
}

$vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
$seasonalRateId = (int) ($_POST['seasonal_rate_id'] ?? 0);
$seasonName = trim((string) ($_POST['season_name'] ?? ''));
$seasonType = (string) ($_POST['season_type'] ?? 'Regular');
$startDate = (string) ($_POST['start_date'] ?? '');
$endDate = (string) ($_POST['end_date'] ?? '');
$multiplier = (float) ($_POST['base_rate_multiplier'] ?? 1.0);
$description = trim((string) ($_POST['description'] ?? ''));
$isActive = isset($_POST['is_active']) ? 1 : 0;

if ($vehicleId <= 0) {
    http_response_code(400);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Invalid vehicle ID.'], JSON_UNESCAPED_SLASHES);
    exit;
}

if ($seasonName === '' || $startDate === '' || $endDate === '') {
    http_response_code(400);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Season name, start date, and end date are required.'], JSON_UNESCAPED_SLASHES);
    exit;
}

if (!in_array($seasonType, ['Peak', 'Regular', 'Off-Season'], true)) {
    http_response_code(400);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Invalid season type.'], JSON_UNESCAPED_SLASHES);
    exit;
}

if ($multiplier <= 0 || $multiplier > 10) {
    http_response_code(400);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Multiplier must be between 0 and 10.'], JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    // Validate dates
    $startDateTime = DateTime::createFromFormat('Y-m-d', $startDate);
    $endDateTime = DateTime::createFromFormat('Y-m-d', $endDate);

    if (!$startDateTime || !$endDateTime || $endDateTime < $startDateTime) {
        http_response_code(400);
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Invalid dates. End date must be after start date.'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Verify vehicle belongs to this owner
    $vehicleCheck = $pdo->prepare('SELECT vehicle_id FROM Vehicles WHERE vehicle_id = :vehicle_id AND owner_id = :owner_id LIMIT 1');
    $vehicleCheck->execute(['vehicle_id' => $vehicleId, 'owner_id' => $ownerId]);

    if (!$vehicleCheck->fetch()) {
        http_response_code(403);
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'That vehicle does not belong to your fleet.'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Ensure table exists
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

    if ($seasonalRateId > 0) {
        // Update existing rate
        $stmt = $pdo->prepare(
            'UPDATE Vehicle_Seasonal_Rates 
             SET season_name = :season_name, season_type = :season_type, start_date = :start_date, 
                 end_date = :end_date, base_rate_multiplier = :multiplier, description = :description, is_active = :is_active
             WHERE seasonal_rate_id = :seasonal_rate_id AND vehicle_id = :vehicle_id'
        );
        $stmt->execute([
            'seasonal_rate_id' => $seasonalRateId,
            'vehicle_id' => $vehicleId,
            'season_name' => $seasonName,
            'season_type' => $seasonType,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'multiplier' => $multiplier,
            'description' => $description,
            'is_active' => $isActive,
        ]);

        if ($stmt->rowCount() === 0) {
            http_response_code(403);
            ob_end_clean();
            echo json_encode(['success' => false, 'message' => 'Rate not found or does not belong to your vehicle.'], JSON_UNESCAPED_SLASHES);
            exit;
        }
    } else {
        // Insert new rate
        $stmt = $pdo->prepare(
            'INSERT INTO Vehicle_Seasonal_Rates (vehicle_id, season_name, season_type, start_date, end_date, base_rate_multiplier, description, is_active) 
             VALUES (:vehicle_id, :season_name, :season_type, :start_date, :end_date, :multiplier, :description, :is_active)'
        );
        $stmt->execute([
            'vehicle_id' => $vehicleId,
            'season_name' => $seasonName,
            'season_type' => $seasonType,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'multiplier' => $multiplier,
            'description' => $description,
            'is_active' => $isActive,
        ]);
        $seasonalRateId = (int) $pdo->lastInsertId();
    }

    ob_end_clean();
    echo json_encode([
        'success' => true,
        'message' => 'Seasonal rate saved successfully.',
        'seasonal_rate_id' => $seasonalRateId,
    ], JSON_UNESCAPED_SLASHES);
    exit;
} catch (PDOException $e) {
    error_log('Seasonal rate save failed: ' . $e->getMessage());
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to save seasonal rate. Please try again later.'], JSON_UNESCAPED_SLASHES);
    exit;
} catch (Throwable $e) {
    error_log('Unexpected error in save-seasonal-rate: ' . $e->getMessage());
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'An unexpected error occurred.'], JSON_UNESCAPED_SLASHES);
    exit;
}
?>
