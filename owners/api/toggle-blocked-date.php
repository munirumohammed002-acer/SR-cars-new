<?php
/**
 * API Endpoint: Toggle Vehicle Blocked Date
 * Adds or removes a date from the vehicle's blocked dates list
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

if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-availability-calendar')) {
    http_response_code(400);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Security check failed.'], JSON_UNESCAPED_SLASHES);
    exit;
}

$vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
$blockedDate = (string) ($_POST['blocked_date'] ?? '');
$action = (string) ($_POST['action'] ?? 'toggle');
$reason = trim((string) ($_POST['reason'] ?? ''));

if ($vehicleId <= 0 || $blockedDate === '') {
    http_response_code(400);
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Invalid vehicle ID or date.'], JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    // Validate date format
    $dateObj = DateTime::createFromFormat('Y-m-d', $blockedDate);
    if (!$dateObj || $dateObj->format('Y-m-d') !== $blockedDate) {
        http_response_code(400);
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Invalid date format.'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Cannot block dates in the past
    if ($dateObj < new DateTime('today')) {
        http_response_code(400);
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Cannot block dates in the past.'], JSON_UNESCAPED_SLASHES);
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

    // Check if date is already blocked
    $checkStmt = $pdo->prepare(
        'SELECT blocked_date_id FROM Vehicle_Blocked_Dates WHERE vehicle_id = :vehicle_id AND blocked_date = :blocked_date LIMIT 1'
    );
    $checkStmt->execute(['vehicle_id' => $vehicleId, 'blocked_date' => $blockedDate]);
    $existing = $checkStmt->fetch();

    if ($action === 'block' || ($action === 'toggle' && !$existing)) {
        // Add blocked date
        if ($existing) {
            ob_end_clean();
            echo json_encode([
                'success' => true,
                'message' => 'Date is already blocked.',
                'action' => 'already_blocked',
                'status' => 'blocked',
            ], JSON_UNESCAPED_SLASHES);
            exit;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO Vehicle_Blocked_Dates (vehicle_id, blocked_date, reason, created_by) 
             VALUES (:vehicle_id, :blocked_date, :reason, :created_by)'
        );
        $stmt->execute([
            'vehicle_id' => $vehicleId,
            'blocked_date' => $blockedDate,
            'reason' => $reason ?: null,
            'created_by' => $ownerId,
        ]);

        ob_end_clean();
        echo json_encode([
            'success' => true,
            'message' => 'Date blocked successfully.',
            'action' => 'blocked',
            'status' => 'blocked',
        ], JSON_UNESCAPED_SLASHES);
        exit;
    } else {
        // Remove blocked date
        if (!$existing) {
            ob_end_clean();
            echo json_encode([
                'success' => true,
                'message' => 'Date is not currently blocked.',
                'action' => 'not_blocked',
                'status' => 'available',
            ], JSON_UNESCAPED_SLASHES);
            exit;
        }

        $deleteStmt = $pdo->prepare(
            'DELETE FROM Vehicle_Blocked_Dates WHERE vehicle_id = :vehicle_id AND blocked_date = :blocked_date'
        );
        $deleteStmt->execute(['vehicle_id' => $vehicleId, 'blocked_date' => $blockedDate]);

        ob_end_clean();
        echo json_encode([
            'success' => true,
            'message' => 'Date unblocked successfully.',
            'action' => 'unblocked',
            'status' => 'available',
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
        ob_end_clean();
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'This date is already blocked.'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    error_log('Blocked date toggle failed: ' . $e->getMessage());
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to update availability. Please try again later.'], JSON_UNESCAPED_SLASHES);
    exit;
} catch (Throwable $e) {
    error_log('Unexpected error in toggle-blocked-date: ' . $e->getMessage());
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'An unexpected error occurred.'], JSON_UNESCAPED_SLASHES);
    exit;
}