<?php
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('Content-Type: application/json; charset=utf-8');

try {
    session_start();
    require_once __DIR__ . '/db.php';
    require_once __DIR__ . '/includes/security.php';
    require_once __DIR__ . '/includes/operational-logic.php';
    require_once __DIR__ . '/includes/notification-dispatch.php';
} catch (Throwable $e) {
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error occurred.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'gps-telemetry')) {
    http_response_code(403);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Security check failed.']);
    exit;
}

$vehicleId = filter_input(INPUT_POST, 'vehicle_id', FILTER_VALIDATE_INT);
$latitude = filter_input(INPUT_POST, 'latitude', FILTER_VALIDATE_FLOAT);
$longitude = filter_input(INPUT_POST, 'longitude', FILTER_VALIDATE_FLOAT);
$speed = filter_input(INPUT_POST, 'speed', FILTER_VALIDATE_FLOAT);
$timestamp = trim((string) ($_POST['timestamp'] ?? ''));
$centerLatitude = filter_input(INPUT_POST, 'geofence_center_latitude', FILTER_VALIDATE_FLOAT);
$centerLongitude = filter_input(INPUT_POST, 'geofence_center_longitude', FILTER_VALIDATE_FLOAT);
$radiusMeters = filter_input(INPUT_POST, 'geofence_radius_meters', FILTER_VALIDATE_INT);
$geofenceBounds = $_POST['geofence_bounds'] ?? null;
$geofenceBoundsArray = null;
if (is_string($geofenceBounds) && $geofenceBounds !== '') {
    $decodedBounds = json_decode($geofenceBounds, true);
    if (is_array($decodedBounds)) {
        $geofenceBoundsArray = $decodedBounds;
    }
}

if ($vehicleId === null || $vehicleId <= 0 || $latitude === false || $longitude === false) {
    http_response_code(400);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Invalid telemetry payload.']);
    exit;
}

if ($timestamp === '') {
    $timestamp = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
}

try {
    $geofenceConfig = null;
    if ($vehicleId !== null && $vehicleId > 0) {
        $geofenceConfig = getVehicleGeofenceConfig($pdo, $vehicleId);
    }

    if ($geofenceConfig === null && $centerLatitude !== null && $centerLatitude !== false && $centerLongitude !== null && $centerLongitude !== false && $radiusMeters !== null && $radiusMeters !== false) {
        $geofenceConfig = upsertVehicleGeofenceConfig($pdo, $vehicleId, [
            'center_latitude' => $centerLatitude,
            'center_longitude' => $centerLongitude,
            'radius_meters' => $radiusMeters,
            'boundary_type' => 'radius',
        ]);
    }

    $geofenceBreach = false;
    if ($latitude !== false && $longitude !== false) {
        if (is_array($geofenceBoundsArray) && $geofenceBoundsArray !== []) {
            $geofenceBreach = evaluateGeofenceBoxBreach($latitude, $longitude, $geofenceBoundsArray);
        } elseif ($geofenceConfig !== null) {
            $geofenceBreach = evaluateGeofenceBreach($latitude, $longitude, $geofenceConfig['center_latitude'] ?? null, $geofenceConfig['center_longitude'] ?? null, $geofenceConfig['radius_meters'] ?? null);
        }
    }

    $routeHistory = json_encode([
        [
            'lat' => $latitude,
            'lng' => $longitude,
            'speed' => $speed !== false ? $speed : null,
            'captured_at' => $timestamp,
        ],
    ], JSON_UNESCAPED_SLASHES);

    $tableColumnsStmt = $pdo->query('SHOW COLUMNS FROM GPS_Telemetry');
    $telemetryColumns = [];
    while ($column = $tableColumnsStmt->fetch(PDO::FETCH_ASSOC)) {
        $telemetryColumns[$column['Field']] = true;
    }

    if (isset($telemetryColumns['speed']) && isset($telemetryColumns['recorded_at'])) {
        $stmt = $pdo->prepare(
            'INSERT INTO GPS_Telemetry (vehicle_id, current_latitude, current_longitude, speed, recorded_at, route_history, geofence_violation)
             VALUES (:vehicle_id, :latitude, :longitude, :speed, :recorded_at, :route_history, :geofence_violation)'
        );
        $stmt->execute([
            'vehicle_id' => $vehicleId,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'speed' => $speed !== false ? $speed : null,
            'recorded_at' => $timestamp,
            'route_history' => $routeHistory,
            'geofence_violation' => $geofenceBreach ? 1 : 0,
        ]);
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO GPS_Telemetry (vehicle_id, current_latitude, current_longitude, route_history, geofence_violation)
             VALUES (:vehicle_id, :latitude, :longitude, :route_history, :geofence_violation)'
        );
        $stmt->execute([
            'vehicle_id' => $vehicleId,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'route_history' => $routeHistory,
            'geofence_violation' => $geofenceBreach ? 1 : 0,
        ]);
    }

    if ($geofenceBreach) {
        $ownerStmt = $pdo->prepare('SELECT owner_id FROM Vehicles WHERE vehicle_id = :vehicle_id LIMIT 1');
        $ownerStmt->execute(['vehicle_id' => $vehicleId]);
        $ownerRow = $ownerStmt->fetch(PDO::FETCH_ASSOC);
        $ownerId = isset($ownerRow['owner_id']) ? (int) $ownerRow['owner_id'] : null;

        $ownerEmail = '';
        $ownerPhone = '';
        if ($ownerId !== null && $ownerId > 0) {
            $ownerProfileStmt = $pdo->prepare('SELECT email, phone_number FROM Users WHERE user_id = :user_id LIMIT 1');
            $ownerProfileStmt->execute(['user_id' => $ownerId]);
            $ownerProfile = $ownerProfileStmt->fetch(PDO::FETCH_ASSOC);
            $ownerEmail = trim((string) ($ownerProfile['email'] ?? ''));
            $ownerPhone = trim((string) ($ownerProfile['phone_number'] ?? ''));
        }

        $service = new NotificationDispatchService($pdo, []);
        $service->dispatch([
            'recipient_role' => 'Admin',
            'title' => 'Emergency geofence breach',
            'message' => 'Vehicle #' . $vehicleId . ' left its authorized operational zone at ' . $latitude . ', ' . $longitude . '.',
            'notification_type' => 'Security',
            'channels' => ['in_app'],
            'related_entity_type' => 'Vehicles',
            'related_entity_id' => $vehicleId,
        ]);

        if ($ownerId !== null && $ownerId > 0) {
            $service->dispatch([
                'recipient_user_id' => $ownerId,
                'title' => 'Geofence breach alert',
                'message' => 'Vehicle #' . $vehicleId . ' has exited its operational zone. Immediate review is required.',
                'notification_type' => 'Security',
                'channels' => ['in_app'],
                'related_entity_type' => 'Vehicles',
                'related_entity_id' => $vehicleId,
            ]);
        }

        if ($ownerEmail !== '') {
            $service->sendEmail([
                'recipient_email' => $ownerEmail,
                'subject' => 'Geofence breach alert for vehicle #' . $vehicleId,
                'message' => 'Vehicle #' . $vehicleId . ' has exited its authorized operational zone.',
                'body' => '<p>Vehicle #' . $vehicleId . ' has exited its authorized operational zone.</p>',
            ]);
        }
    }

    ob_end_clean();
    echo json_encode(['success' => true, 'message' => 'Telemetry recorded.']);
} catch (PDOException $e) {
    error_log('GPS telemetry ingestion failed: ' . $e->getMessage());
    http_response_code(500);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Could not store telemetry data.']);
}
