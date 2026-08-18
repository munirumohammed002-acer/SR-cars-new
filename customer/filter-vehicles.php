<?php
declare(strict_types=1);
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('Content-Type: application/json; charset=utf-8');

try {
    session_start();
    require_once __DIR__ . '/../db.php';
    require_once __DIR__ . '/../includes/security.php';
    require_once __DIR__ . '/../includes/asset-helper.php';
    require_once __DIR__ . '/../includes/render-vehicle-card.php';
} catch (Throwable $e) {
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error occurred.']);
    exit;
}

// Allow GET or POST (search is read-only). CSRF validation removed for public browse filters.
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

// NOTE: CSRF validation intentionally skipped for this read-only public endpoint.

// Read filter values from GET for shareable URLs; fallback to POST for backward compatibility.
$type = trim((string)($_GET['type'] ?? $_POST['type'] ?? 'Any Type'));
$price = trim((string)($_GET['price'] ?? $_POST['price'] ?? 'Any Price'));
$gear = trim((string)($_GET['gear'] ?? $_POST['gear'] ?? ''));
$region = trim((string)($_GET['region'] ?? $_POST['region'] ?? 'All Regions'));

$where = ["status = 'Active'"];
$params = [];

if ($gear !== '') {
    // gear options likely 'Automatic' or 'Manual' — map to transmission
    $where[] = 'LOWER(transmission) = :transmission';
    $params['transmission'] = strtolower($gear);
}

if ($type !== '' && strtolower($type) !== 'any type') {
    $normalizedType = strtolower(trim($type));
    $typeAliases = [
        'suv' => ['suv', 'sports utility vehicle', 'sport utility vehicle'],
        'sedan' => ['sedan', 'saloon'],
        'luxury' => ['luxury', 'premium', 'executive'],
        'truck' => ['truck', 'pickup', 'pickup truck'],
        'hatchback' => ['hatchback'],
        'van' => ['van', 'minivan'],
        'jeep' => ['jeep', '4x4', '4wd'],
        'convertible' => ['convertible'],
        'bus' => ['bus'],
    ];

    $typeLikeClauses = [];
    if (isset($typeAliases[$normalizedType])) {
        foreach ($typeAliases[$normalizedType] as $alias) {
            $safeAlias = preg_replace('/[^a-z0-9]+/', '_', $alias);
            $typeLikeClauses[] = "LOWER(COALESCE(vehicle_type, '')) LIKE :type_{$safeAlias}";
            $params['type_' . $safeAlias] = '%' . strtolower($alias) . '%';
        }
    } else {
        $typeLikeClauses[] = "LOWER(COALESCE(vehicle_type, '')) LIKE :type_value";
        $params['type_value'] = '%' . $normalizedType . '%';
    }

    if ($typeLikeClauses !== []) {
        $where[] = '(' . implode(' OR ', $typeLikeClauses) . ' OR LOWER(COALESCE(make, "")) LIKE :type_make OR LOWER(COALESCE(model, "")) LIKE :type_model)';
        $params['type_make'] = '%' . $normalizedType . '%';
        $params['type_model'] = '%' . $normalizedType . '%';
    }
}

if ($price !== '' && $price !== 'Any Price') {
    if ($price === 'Below 1,000') {
        $where[] = 'base_rate < :pmax';
        $params['pmax'] = 1000;
    } elseif ($price === '1,000 - 2,500') {
        $where[] = 'base_rate BETWEEN :pmin AND :pmax';
        $params['pmin'] = 1000;
        $params['pmax'] = 2500;
    } elseif ($price === 'Above 2,500') {
        $where[] = 'base_rate > :pmin';
        $params['pmin'] = 2500;
    }
}

if ($region !== '' && strtolower($region) !== 'all regions') {
    $where[] = 'LOWER(COALESCE(region, "")) = :region';
    $params['region'] = strtolower($region);
}
$sql = 'SELECT v.vehicle_id, v.make, v.model, v.year, v.transmission, v.fuel_type, v.base_rate, v.instant_book_enabled, v.vehicle_type, v.region FROM Vehicles v LEFT JOIN Vehicle_Verifications vv ON vv.vehicle_id = v.vehicle_id WHERE ' . implode(' AND ', $where) . ' AND COALESCE(vv.verification_status, "Pending") = "Verified" ORDER BY v.vehicle_id DESC LIMIT 60';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$vehicles = $stmt->fetchAll();

ob_end_clean();

$html = '';
if (!$vehicles) {
    $html = '';
} else {
    foreach ($vehicles as $vehicle) {
        $html .= renderVehicleCard($pdo, $vehicle, $region);
    }
}

echo json_encode(['success' => true, 'count' => count($vehicles), 'html' => $html]);
exit;
exit;
