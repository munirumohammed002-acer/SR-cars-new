<?php
/**
 * API Endpoint: Get Booking Pricing Preview
 * Calculates pricing with seasonal multipliers for customer preview
 */

ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('Content-Type: application/json; charset=utf-8');

try {
    require_once __DIR__ . '/../db.php';
    require_once __DIR__ . '/../includes/seasonal-pricing-engine.php';
} catch (Throwable $e) {
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error occurred.'], JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Method not allowed.'], JSON_UNESCAPED_SLASHES);
    exit;
}

$vehicleId = (int) ($_GET['vehicle_id'] ?? 0);
$startDate = (string) ($_GET['start_date'] ?? '');
$endDate = (string) ($_GET['end_date'] ?? '');
$chauffeur = isset($_GET['chauffeur']) && $_GET['chauffeur'] === '1';

if ($vehicleId <= 0 || $startDate === '' || $endDate === '') {
    http_response_code(400);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Missing required parameters.'], JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    // Validate and parse dates
    $start = DateTime::createFromFormat('Y-m-d', $startDate);
    $end = DateTime::createFromFormat('Y-m-d', $endDate);

    if (!$start || !$end || $end <= $start) {
        http_response_code(400);
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Invalid date range.'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Fetch vehicle
    $vehicleStmt = $pdo->prepare('SELECT vehicle_id, make, model, base_rate FROM Vehicles WHERE vehicle_id = :vehicle_id LIMIT 1');
    $vehicleStmt->execute(['vehicle_id' => $vehicleId]);
    $vehicle = $vehicleStmt->fetch(PDO::FETCH_ASSOC);

    if (!$vehicle) {
        http_response_code(404);
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Vehicle not found.'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Calculate pricing with seasonal multipliers
    $pricingEngine = getSeasonalPricingEngine($pdo);
    $pricing = $pricingEngine->getPricingSummary(
        $vehicleId,
        (float) $vehicle['base_rate'],
        $start,
        $end
    );

    // Get cost breakdown (with or without chauffeur)
    $costBreakdown = $chauffeur ? $pricing['with_chauffeur'] : $pricing['base_pricing'];

    ob_end_clean();
    echo json_encode([
        'success' => true,
        'vehicle' => [
            'vehicle_id' => (int) $vehicle['vehicle_id'],
            'make' => $vehicle['make'],
            'model' => $vehicle['model'],
            'base_rate' => (float) $vehicle['base_rate'],
        ],
        'rental_period' => [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'total_days' => $costBreakdown['rental_days'],
        ],
        'pricing' => [
            'base_rate_per_day' => round($costBreakdown['base_rate'], 2),
            'seasonal_multiplier' => round($costBreakdown['seasonal_multiplier'], 2),
            'effective_rate_per_day' => round($costBreakdown['effective_rate'], 2),
            'base_vehicle_cost' => $costBreakdown['base_vehicle_cost'],
            'chauffeur_cost' => $costBreakdown['chauffeur_cost'],
            'service_fees' => $costBreakdown['service_fees'],
            'insurance_fees' => $costBreakdown['insurance_fees'],
            'total_price' => $costBreakdown['total_price'],
            'seasonal_adjustment' => $costBreakdown['seasonal_adjustment_amount'],
        ],
        'seasonal_info' => [
            'applicable_seasons' => $pricing['applicable_seasons'],
            'price_increase_percentage' => $pricing['price_increase_percentage'],
        ],
        'breakdown_summary' => 'Base rate ($' . round($costBreakdown['base_rate'], 2) . ') × ' . $costBreakdown['rental_days'] . ' days × ' . round($costBreakdown['seasonal_multiplier'], 2) . ' seasonal multiplier = $' . $costBreakdown['base_vehicle_cost'],
    ], JSON_UNESCAPED_SLASHES);
    exit;
} catch (PDOException $e) {
    error_log('Pricing preview failed: ' . $e->getMessage());
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to calculate pricing.'], JSON_UNESCAPED_SLASHES);
    exit;
}
?>
