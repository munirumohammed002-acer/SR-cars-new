<?php
/**
 * API Endpoint: Get Vehicle Availability Calendar
 * Retrieves all bookings and blocked dates for a vehicle to display in calendar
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
$month = (int) ($_GET['month'] ?? date('m'));
$year = (int) ($_GET['year'] ?? date('Y'));

if ($vehicleId <= 0) {
    http_response_code(400);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Invalid vehicle ID.'], JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    // Verify vehicle belongs to this owner
    $vehicleCheck = $pdo->prepare(
        'SELECT v.vehicle_id, v.make, v.model FROM Vehicles v WHERE v.vehicle_id = :vehicle_id AND v.owner_id = :owner_id LIMIT 1'
    );
    $vehicleCheck->execute(['vehicle_id' => $vehicleId, 'owner_id' => $ownerId]);
    $vehicle = $vehicleCheck->fetch(PDO::FETCH_ASSOC);

    if (!$vehicle) {
        http_response_code(403);
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'That vehicle does not belong to your fleet.'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Ensure blocked dates table exists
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

    // Build date range for the month
    $firstDay = new DateTime("$year-$month-01");
    $lastDay = new DateTime("$year-$month-01");
    $lastDay->modify('last day of this month');
    $monthStart = $firstDay->format('Y-m-d');
    $monthEnd = $lastDay->format('Y-m-d');

    // Fetch confirmed and pending bookings for the month
    $bookingsStmt = $pdo->prepare(
        'SELECT b.booking_id, DATE(b.start_date) AS start_date, DATE(b.end_date) AS end_date, b.booking_status 
         FROM Bookings b 
         WHERE b.vehicle_id = :vehicle_id 
         AND b.booking_status IN ("Confirmed", "Pending", "Active") 
         AND DATE(b.end_date) >= :month_start 
         AND DATE(b.start_date) <= :month_end'
    );
    $bookingsStmt->execute([
        'vehicle_id' => $vehicleId,
        'month_start' => $monthStart,
        'month_end' => $monthEnd,
    ]);
    $bookings = $bookingsStmt->fetchAll(PDO::FETCH_ASSOC);

    // Fetch blocked dates
    $blockedStmt = $pdo->prepare(
        'SELECT blocked_date, reason 
         FROM Vehicle_Blocked_Dates 
         WHERE vehicle_id = :vehicle_id 
         AND blocked_date >= :month_start 
         AND blocked_date <= :month_end'
    );
    $blockedStmt->execute([
        'vehicle_id' => $vehicleId,
        'month_start' => $monthStart,
        'month_end' => $monthEnd,
    ]);
    $blockedDates = $blockedStmt->fetchAll(PDO::FETCH_ASSOC);

    // Build calendar data
    $calendarData = [];
    $current = clone $firstDay;

    while ($current <= $lastDay) {
        $dateStr = $current->format('Y-m-d');
        $dayData = [
            'date' => $dateStr,
            'day' => $current->format('d'),
            'status' => 'available',
            'booking_id' => null,
            'reason' => null,
        ];

        // Check if blocked
        foreach ($blockedDates as $blocked) {
            if ($blocked['blocked_date'] === $dateStr) {
                $dayData['status'] = 'blocked';
                $dayData['reason'] = $blocked['reason'];
                break;
            }
        }

        // Check if in booking range
        if ($dayData['status'] === 'available') {
            foreach ($bookings as $booking) {
                $bookStart = new DateTime($booking['start_date']);
                $bookEnd = new DateTime($booking['end_date']);
                $current2 = new DateTime($dateStr);

                if ($current2 >= $bookStart && $current2 < $bookEnd) {
                    $dayData['status'] = $booking['booking_status'] === 'Pending' ? 'pending' : 'booked';
                    $dayData['booking_id'] = (int) $booking['booking_id'];
                    break;
                }
            }
        }

        $calendarData[] = $dayData;
        $current->modify('+1 day');
    }

    ob_end_clean();
    echo json_encode([
        'success' => true,
        'vehicle_id' => $vehicleId,
        'vehicle_name' => $vehicle['make'] . ' ' . $vehicle['model'],
        'month' => $month,
        'year' => $year,
        'calendar' => $calendarData,
        'booking_count' => count($bookings),
        'blocked_count' => count($blockedDates),
    ], JSON_UNESCAPED_SLASHES);
    exit;
} catch (PDOException $e) {
    error_log('Calendar fetch failed: ' . $e->getMessage());
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to fetch calendar data. Please try again later.'], JSON_UNESCAPED_SLASHES);
    exit;
} catch (Throwable $e) {
    error_log('Unexpected error in get-calendar: ' . $e->getMessage());
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'An unexpected error occurred.'], JSON_UNESCAPED_SLASHES);
    exit;
}
?>
