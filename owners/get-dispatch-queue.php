<?php
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('Content-Type: application/json; charset=utf-8');

try {
    require_once __DIR__ . '/includes/guard.php';
    require_once __DIR__ . '/../db.php';

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
} catch (Throwable $e) {
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error occurred.']);
    exit;
}

$ownerId = (int) ($_SESSION['owner_id'] ?? 0);
if ($ownerId <= 0 || empty($_SESSION['owner_logged_in'])) {
    http_response_code(403);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Please sign in to continue.'], JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $stmt = $pdo->prepare(
        'SELECT b.booking_id, b.booking_status, b.start_date, b.end_date, v.make, v.model, v.year, cu.user_id AS customer_id, up.full_name AS customer_name FROM Bookings b JOIN Vehicles v ON v.vehicle_id = b.vehicle_id JOIN Users cu ON cu.user_id = b.customer_id LEFT JOIN User_Profiles up ON up.user_id = cu.user_id WHERE v.owner_id = :owner_id ORDER BY b.start_date ASC'
    );
    $stmt->execute(['owner_id' => $ownerId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $dispatches = [];
    foreach ($rows as $row) {
        $status = (string) ($row['booking_status'] ?? 'Pending');
        if (!in_array($status, ['Pending', 'Confirmed', 'Active', 'Completed', 'Cancelled'], true)) {
            $status = 'Pending';
        }
        $dispatches[] = [
            'booking_id' => (int) $row['booking_id'],
            'status' => $status,
            'vehicle' => trim((string) ($row['make'] ?? '') . ' ' . (string) ($row['model'] ?? '')),
            'year' => (int) ($row['year'] ?? 0),
            'customer' => (string) ($row['customer_name'] ?? 'Verified Renter'),
            'start_date' => (string) ($row['start_date'] ?? ''),
            'end_date' => (string) ($row['end_date'] ?? ''),
        ];
    }

    ob_end_clean();
    echo json_encode([
        'success' => true,
        'dispatches' => $dispatches,
        'message' => 'Dispatch queue loaded.',
    ], JSON_UNESCAPED_SLASHES);
} catch (PDOException $e) {
    error_log('Owner dispatch queue failed: ' . $e->getMessage());
    http_response_code(500);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'We could not load the dispatch queue right now.'], JSON_UNESCAPED_SLASHES);
}
