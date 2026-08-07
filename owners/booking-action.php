<?php
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('Content-Type: application/json; charset=utf-8');

try {
    require_once __DIR__ . '/../db.php';
    require_once __DIR__ . '/../includes/security.php';
    require_once __DIR__ . '/../includes/operational-logic.php';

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
    echo json_encode([
        'success' => false,
        'message' => 'Please sign in to continue.',
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    ob_end_clean();
    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed.',
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-booking-action')) {
    http_response_code(400);
    ob_end_clean();
    echo json_encode([
        'success' => false,
        'message' => 'Security check failed. Please refresh and try again.',
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

$bookingId = (int) ($_POST['booking_id'] ?? 0);
$bookingAction = (string) ($_POST['booking_action'] ?? '');

if ($bookingId <= 0 || !in_array($bookingAction, ['accept', 'decline', 'confirm_delivery', 'confirm_return'], true)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'The requested booking action is invalid.',
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $bookingCheck = $pdo->prepare(
        'SELECT b.booking_id, b.booking_status, b.chauffeur_toggle FROM Bookings b JOIN Vehicles v ON v.vehicle_id = b.vehicle_id WHERE b.booking_id = :booking_id AND v.owner_id = :owner_id LIMIT 1'
    );
    $bookingCheck->execute([
        'booking_id' => $bookingId,
        'owner_id' => $ownerId,
    ]);
    $bookingRow = $bookingCheck->fetch(PDO::FETCH_ASSOC);

    if (!$bookingRow) {
        ob_end_clean();
        echo json_encode([
            'success' => false,
            'message' => 'That booking does not belong to your fleet.',
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }

    $currentStatus = (string) ($bookingRow['booking_status'] ?? '');
    $transition = determineOwnerBookingTransition($bookingAction, $currentStatus);
    $newStatus = $transition['new_status'] ?? null;
    $successMessage = $transition['success_message'] ?? 'Booking request updated successfully.';

    if (($transition['allowed'] ?? false) === false) {
        ob_end_clean();
        echo json_encode([
            'success' => false,
            'message' => $transition['error_message'] ?? 'Unsupported booking action.',
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }

    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        'UPDATE Bookings SET booking_status = :status WHERE booking_id = :booking_id AND vehicle_id IN (SELECT vehicle_id FROM Vehicles WHERE owner_id = :owner_id)'
    );
    $stmt->execute([
        'status' => $newStatus,
        'booking_id' => $bookingId,
        'owner_id' => $ownerId,
    ]);

    if ($stmt->rowCount() > 0) {
        if ($bookingAction === 'accept' && !empty($bookingRow['chauffeur_toggle'])) {
            $existingChauffeurStmt = $pdo->prepare('SELECT chauffeur_id FROM Bookings WHERE booking_id = :booking_id LIMIT 1');
            $existingChauffeurStmt->execute(['booking_id' => $bookingId]);
            $existingChauffeurId = $existingChauffeurStmt->fetchColumn();

            if (empty($existingChauffeurId)) {
                $chauffeurStmt = $pdo->prepare('SELECT chauffeur_id FROM Chauffeurs WHERE availability_status = 1 ORDER BY chauffeur_id ASC LIMIT 1');
                $chauffeurStmt->execute();
                $assignedChauffeurId = $chauffeurStmt->fetchColumn();
                if ($assignedChauffeurId) {
                    $assignStmt = $pdo->prepare('UPDATE Bookings SET chauffeur_id = :chauffeur_id WHERE booking_id = :booking_id');
                    $assignStmt->execute([
                        'chauffeur_id' => (int) $assignedChauffeurId,
                        'booking_id' => $bookingId,
                    ]);
                    $pdo->prepare('UPDATE Chauffeurs SET availability_status = 0 WHERE chauffeur_id = :chauffeur_id')->execute([
                        'chauffeur_id' => (int) $assignedChauffeurId,
                    ]);
                }
            }
        }

        if ($bookingAction === 'confirm_return') {
            $transactionCheck = $pdo->prepare('SELECT transaction_id FROM Transactions WHERE booking_id = :booking_id LIMIT 1');
            $transactionCheck->execute(['booking_id' => $bookingId]);
            if ($transactionCheck->fetch()) {
                $paymentStmt = $pdo->prepare('UPDATE Transactions SET payment_status = :payment_status WHERE booking_id = :booking_id');
                $paymentStmt->execute([
                    'payment_status' => 'Paid',
                    'booking_id' => $bookingId,
                ]);

                $releaseChauffeurStmt = $pdo->prepare('SELECT chauffeur_id FROM Bookings WHERE booking_id = :booking_id LIMIT 1');
                $releaseChauffeurStmt->execute(['booking_id' => $bookingId]);
                $releasedChauffeurId = $releaseChauffeurStmt->fetchColumn();
                if ($releasedChauffeurId) {
                    $pdo->prepare('UPDATE Chauffeurs SET availability_status = 1 WHERE chauffeur_id = :chauffeur_id')->execute([
                        'chauffeur_id' => (int) $releasedChauffeurId,
                    ]);
                }
            } else {
                $paymentStmt = $pdo->prepare('INSERT INTO Transactions (booking_id, base_vehicle_cost, chauffeur_cost, service_fees, insurance_fees, total_price, payment_status, payment_method) VALUES (:booking_id, 0, 0, 0, 0, 0, :payment_status, :payment_method)');
                $paymentStmt->execute([
                    'booking_id' => $bookingId,
                    'payment_status' => 'Paid',
                    'payment_method' => 'MOMO',
                ]);
            }
        }

        $pdo->commit();
        ob_end_clean();
        echo json_encode([
            'success' => true,
            'message' => $successMessage,
            'booking_id' => $bookingId,
            'new_status' => $newStatus,
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }

    $pdo->rollBack();
    ob_end_clean();
    echo json_encode([
        'success' => false,
        'message' => 'We could not update that booking request.',
    ], JSON_UNESCAPED_SLASHES);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Owner booking action failed: ' . $e->getMessage());
    http_response_code(500);
    ob_end_clean();
    echo json_encode([
        'success' => false,
        'message' => 'We could not update that booking request at the moment.',
    ], JSON_UNESCAPED_SLASHES);
}
