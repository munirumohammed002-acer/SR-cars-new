<?php
session_start();
require_once '../db.php';
require_once __DIR__ . '/../includes/maintenance-check.php';
enforceMaintenanceMode($pdo);
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/system-settings.php';
require_once __DIR__ . '/../includes/operational-logic.php';
require_once __DIR__ . '/../includes/notification-dispatch.php';

if (empty($_SESSION['user_id']) || empty($_SESSION['logged_in'])) {
    header('Location: login.php');
    exit();
}

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'Customer') {
    header('Location: login.php');
    exit();
}

$accountStatusStmt = $pdo->prepare('SELECT account_status FROM Users WHERE user_id = :user_id LIMIT 1');
$accountStatusStmt->execute(['user_id' => $_SESSION['user_id']]);
$accountStatus = $accountStatusStmt->fetchColumn();
if ($accountStatus !== 'Active') {
    header('Location: verify-email.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: browse.php');
    exit();
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'customer-payment')) {
    $_SESSION['payment_error'] = 'Security check failed. Please try again.';
    header('Location: payment.php?cart_item_id=' . urlencode((string) (filter_input(INPUT_POST, 'cart_item_id', FILTER_VALIDATE_INT) ?: '')));
    exit();
}

function ensureEscrowTable(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS Escrows (
            escrow_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            booking_id BIGINT UNSIGNED NOT NULL,
            amount DECIMAL(10, 2) NOT NULL,
            status VARCHAR(50) NOT NULL DEFAULT "held",
            held_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            release_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_escrow_booking FOREIGN KEY (booking_id) REFERENCES Bookings(booking_id) ON DELETE CASCADE
        )'
    );
}

function findAvailableChauffeur(PDO $pdo, int $vehicleId, DateTimeInterface $startDate, DateTimeInterface $endDate): ?array
{
    $bufferHours = getBookingBufferHours($pdo);

    $stmt = $pdo->prepare(
        'SELECT c.chauffeur_id, c.full_name, c.hourly_rate
         FROM Chauffeurs c
         LEFT JOIN Bookings b ON b.chauffeur_id = c.chauffeur_id
            AND b.booking_status IN ("Pending", "Confirmed", "Active")
            AND ? < DATE_ADD(b.end_date, INTERVAL ? HOUR)
            AND ? > DATE_SUB(b.start_date, INTERVAL ? HOUR)
         WHERE c.availability_status = 1
           AND b.booking_id IS NULL
         ORDER BY c.chauffeur_id ASC
         LIMIT 1'
    );
    $stmt->execute([
        $startDate->format('Y-m-d H:i:s'),
        $bufferHours,
        $endDate->format('Y-m-d H:i:s'),
        $bufferHours,
    ]);

    $chauffeur = $stmt->fetch();
    if ($chauffeur === false) {
        return null;
    }

    $pdo->prepare('UPDATE Chauffeurs SET availability_status = 0 WHERE chauffeur_id = :chauffeur_id')->execute([
        'chauffeur_id' => (int) $chauffeur['chauffeur_id'],
    ]);

    return [
        'chauffeur_id' => (int) $chauffeur['chauffeur_id'],
        'full_name' => (string) ($chauffeur['full_name'] ?? ''),
        'hourly_rate' => (float) ($chauffeur['hourly_rate'] ?? 0.0),
    ];
}

function sendGatewayRequest(string $endpoint, array $payload, array $headers = [], string $method = 'POST'): array
{
    if ($endpoint === '') {
        return ['success' => true, 'status' => 'simulated'];
    }

    if (!function_exists('curl_init')) {
        return ['success' => true, 'status' => 'simulated'];
    }

    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    $decoded = [];
    if ($response !== false && $response !== '') {
        $decoded = json_decode($response, true);
    }

    return [
        'success' => $response !== false && ($httpCode >= 200 && $httpCode < 300),
        'http_code' => $httpCode,
        'error' => $curlError,
        'response' => is_array($decoded) ? $decoded : [],
    ];
}

function processGatewayPayment(array $config, string $paymentMethod, array $input, float $amount, string $reference): array
{
    $paymentMethod = strtoupper($paymentMethod);
    $gatewayReference = trim($reference);

    if ($paymentMethod === 'MOMO') {
        $momoConfig = $config['payments']['momo'] ?? [];
        if ($gatewayReference === '') {
            $gatewayReference = 'SR-MOMO-' . strtoupper(bin2hex(random_bytes(4)));
        }

        $payload = [
            'amount' => number_format($amount, 2, '.', ''),
            'currency' => 'GHS',
            'reference' => $gatewayReference,
            'provider' => $input['provider'] ?? 'mtn',
            'mobile_number' => preg_replace('/\D+/', '', (string) ($input['momo_number'] ?? '')),
            'customer_name' => trim((string) ($input['momo_name'] ?? '')),
        ];

        $endpoint = (string) ($momoConfig['endpoint'] ?? '');
        if ($endpoint !== '' && !empty($momoConfig['api_key'])) {
            $headers = [
                'Content-Type: application/json',
                'Authorization: Bearer ' . ($momoConfig['api_key'] ?? ''),
                'Ocp-Apim-Subscription-Key: ' . ($momoConfig['subscription_key'] ?? ''),
            ];
            $gatewayResult = sendGatewayRequest($endpoint, $payload, $headers);
            if ($gatewayResult['success'] ?? false) {
                return ['success' => true, 'reference' => $gatewayReference, 'response' => $gatewayResult['response']];
            }

            return ['success' => false, 'reference' => $gatewayReference, 'response' => $gatewayResult['response'], 'message' => 'MOMO gateway rejected the request.'];
        }

        return ['success' => true, 'reference' => $gatewayReference, 'response' => ['status' => 'simulated', 'provider' => $payload['provider']]];
    }

    $cardConfig = $config['payments']['card'] ?? [];
    $cardReference = trim((string) ($input['paystack_reference'] ?? $input['gateway_reference'] ?? $gatewayReference));
    if ($cardReference === '') {
        $cardReference = 'SR-CARD-' . strtoupper(bin2hex(random_bytes(4)));
    }

    $endpoint = rtrim((string) ($cardConfig['base_url'] ?? ''), '/') . '/' . trim((string) ($cardConfig['verify_path'] ?? '/transaction/verify/'), '/') . rawurlencode($cardReference);
    if ($endpoint !== '/' && !empty($cardConfig['secret_key'])) {
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $cardConfig['secret_key'],
        ];
        $gatewayResult = sendGatewayRequest($endpoint, [], $headers, 'GET');
        if (($gatewayResult['success'] ?? false) && (($gatewayResult['response']['status'] ?? '') === 'success' || ($gatewayResult['response']['data']['status'] ?? '') === 'success')) {
            return ['success' => true, 'reference' => $cardReference, 'response' => $gatewayResult['response']];
        }

        return ['success' => false, 'reference' => $cardReference, 'response' => $gatewayResult['response'], 'message' => 'Card gateway verification failed.'];
    }

    return ['success' => true, 'reference' => $cardReference, 'response' => ['status' => 'simulated']];
}

function generateBookingReference(int $bookingId): string
{
    return 'SR-' . date('Ymd') . '-' . str_pad((string) $bookingId, 6, '0', STR_PAD_LEFT) . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
}

function normalizeMomoNumber(string $value): string
{
    $digits = preg_replace('/\D+/', '', $value);
    if ($digits === '') {
        return '';
    }

    if (strlen($digits) === 10 && str_starts_with($digits, '0')) {
        $digits = substr($digits, 1);
    }

    if (strlen($digits) === 12 && str_starts_with($digits, '233')) {
        $digits = substr($digits, 3);
    }

    return strlen($digits) === 9 ? $digits : '';
}

$userId = (int) $_SESSION['user_id'];
$cartItemId = filter_input(INPUT_POST, 'cart_item_id', FILTER_VALIDATE_INT);
$paymentMethod = trim($_POST['payment_method'] ?? 'MOMO');
$gatewayReference = trim($_POST['paystack_reference'] ?? '');
$recordType = trim($_POST['record_type'] ?? 'cart_item');
$submittedAmount = (float) ($_POST['grand_total'] ?? 0.00);

if (!$cartItemId || $recordType !== 'cart_item' || !in_array($paymentMethod, ['MOMO', 'CARD'], true)) {
    $_SESSION['payment_error'] = 'Unable to verify payment details.';
    header('Location: payment.php?cart_item_id=' . urlencode((string) $cartItemId));
    exit();
}

try {
    $config = require __DIR__ . '/../config/app.php';
    $pdo->beginTransaction();
    ensureEscrowTable($pdo);

    $cartStmt = $pdo->prepare(
        'SELECT ci.cart_id, ci.customer_id, ci.vehicle_id, ci.chauffeur_selected, ci.temp_start_date, ci.temp_end_date, ci.pickup_location,
                v.base_rate, v.owner_id, v.status
         FROM Cart_Items ci
         JOIN Vehicles v ON ci.vehicle_id = v.vehicle_id
         WHERE ci.cart_id = ? AND ci.customer_id = ?
         LIMIT 1'
    );
    $cartStmt->execute([$cartItemId, $userId]);
    $cartItem = $cartStmt->fetch();

    if (!$cartItem) {
        throw new RuntimeException('Cart item not found.');
    }

    if (($cartItem['status'] ?? '') !== 'Active') {
        throw new RuntimeException('The selected vehicle is no longer available.');
    }

    $startDate = new DateTime($cartItem['temp_start_date']);
    $endDate = new DateTime($cartItem['temp_end_date']);
    $totalDays = max(1, (int) $startDate->diff($endDate)->days);

    $baseVehicleCost = (float) $cartItem['base_rate'] * $totalDays;
    $assignedChauffeur = null;
    if (!empty($cartItem['chauffeur_selected'])) {
        $assignedChauffeur = findAvailableChauffeur($pdo, (int) $cartItem['vehicle_id'], $startDate, $endDate);
        if ($assignedChauffeur === null) {
            throw new RuntimeException('No chauffeur is available for the selected dates.');
        }
    }

    $chauffeurCost = !empty($cartItem['chauffeur_selected']) ? ((float) ($assignedChauffeur['hourly_rate'] ?? 150.00) * $totalDays) : 0.00;
    $settings = getGlobalSystemSettings($pdo);
    $financialSummary = calculateBookingFinancials($baseVehicleCost + $chauffeurCost, 0.0, $settings, $paymentMethod);
    $serviceFees = $financialSummary['platform_commission_amount'];
    $insuranceFees = $financialSummary['insurance_premium_amount'];
    $totalPrice = $financialSummary['customer_total'];
    $paymentAmount = $submittedAmount > 0.00 ? $submittedAmount : $totalPrice;

    if ($paymentMethod === 'MOMO') {
        $mobileNumber = normalizeMomoNumber((string) ($_POST['momo_number'] ?? ''));
        if ($mobileNumber === '') {
            throw new RuntimeException('Please provide a valid MOMO mobile number.');
        }
        if (!in_array(trim((string) ($_POST['provider'] ?? 'mtn')), ['mtn', 'telecel', 'at'], true)) {
            throw new RuntimeException('Please select a valid MOMO provider.');
        }
    }

    $gatewayResult = processGatewayPayment($config, $paymentMethod, $_POST, (float) $paymentAmount, $gatewayReference);
    if (!($gatewayResult['success'] ?? false)) {
        throw new RuntimeException($gatewayResult['message'] ?? 'The payment gateway rejected the request.');
    }

    $gatewayReference = (string) ($gatewayResult['reference'] ?? $gatewayReference);

    $bookingBufferHours = getBookingBufferHours($pdo);
    if (isVehicleBookingConflict($pdo, (int) $cartItem['vehicle_id'], $cartItem['temp_start_date'], $cartItem['temp_end_date'], $bookingBufferHours)) {
        throw new RuntimeException('The selected dates are no longer available.');
    }

    $bookingStmt = $pdo->prepare(
        'INSERT INTO Bookings (customer_id, vehicle_id, chauffeur_id, start_date, end_date, chauffeur_toggle, booking_status)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $bookingStmt->execute([
        $userId,
        $cartItem['vehicle_id'],
        !empty($cartItem['chauffeur_selected']) && $assignedChauffeur !== null ? (int) $assignedChauffeur['chauffeur_id'] : null,
        $cartItem['temp_start_date'],
        $cartItem['temp_end_date'],
        !empty($cartItem['chauffeur_selected']) ? 1 : 0,
        'Confirmed',
    ]);

    $bookingId = (int) $pdo->lastInsertId();
    $bookingReference = generateBookingReference($bookingId);
    $releaseDate = (new DateTimeImmutable($cartItem['temp_start_date']))->modify('+24 hours');

    $transactionStmt = $pdo->prepare(
        'INSERT INTO Transactions (
            booking_id,
            base_vehicle_cost,
            chauffeur_cost,
            service_fees,
            insurance_fees,
            total_price,
            payment_method,
            payment_status,
            momo_transaction_ref
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $transactionStmt->execute([
        $bookingId,
        $baseVehicleCost,
        $chauffeurCost,
        $serviceFees,
        $insuranceFees,
        $paymentAmount,
        $paymentMethod,
        'Escrow',
        $gatewayReference . '|' . $bookingReference,
    ]);

    $escrowStmt = $pdo->prepare(
        'INSERT INTO Escrows (booking_id, amount, status, held_at, release_at)
         VALUES (?, ?, ?, ?, ?)'
    );
    $escrowStmt->execute([
        $bookingId,
        $paymentAmount,
        'held',
        (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
        $releaseDate->format('Y-m-d H:i:s'),
    ]);

    $notificationService = new NotificationDispatchService($pdo, $config);
    $notificationService->dispatch([
        'recipient_role' => 'Admin',
        'title' => 'New confirmed booking',
        'message' => 'Booking #' . $bookingId . ' was confirmed and funds were placed in escrow for vehicle #' . (int) $cartItem['vehicle_id'] . '.',
        'notification_type' => 'Booking',
        'channels' => ['in_app'],
        'related_entity_type' => 'Bookings',
        'related_entity_id' => $bookingId,
    ]);
    $notificationService->dispatch([
        'recipient_user_id' => $userId,
        'title' => 'Booking confirmed',
        'message' => 'Your booking #' . $bookingId . ' is confirmed and protected by escrow.',
        'notification_type' => 'Booking',
        'channels' => ['in_app'],
        'related_entity_type' => 'Bookings',
        'related_entity_id' => $bookingId,
    ]);

    $deleteCartStmt = $pdo->prepare('DELETE FROM Cart_Items WHERE cart_id = ? AND customer_id = ?');
    $deleteCartStmt->execute([$cartItemId, $userId]);

    $pdo->commit();

    $receiptReference = $gatewayReference . '|' . $bookingReference;
    $emailService = new NotificationDispatchService($pdo, $config);
    $emailService->dispatch([
        'recipient_email' => $_SESSION['user_email'] ?? '',
        'subject' => 'Booking confirmed - ' . $bookingReference,
        'body' => '<p>Your booking has been confirmed.</p><p>Reference: ' . htmlspecialchars($receiptReference, ENT_QUOTES, 'UTF-8') . '</p>',
        'alt_body' => 'Your booking has been confirmed. Reference: ' . $receiptReference,
        'message' => 'Your booking has been confirmed. Reference: ' . $receiptReference,
        'channels' => ['in_app'],
        'related_entity_type' => 'Bookings',
        'related_entity_id' => $bookingId,
    ]);

    $_SESSION['booking_success'] = 'Payment received and your booking is now confirmed with escrow protection.';
    $_SESSION['last_booking_id'] = $bookingId;
    $_SESSION['last_transaction_reference'] = $gatewayReference;
    $_SESSION['booking_reference'] = $bookingReference;

    header('Location: booking-confirm&status.php?booking_id=' . urlencode((string) $bookingId));
    exit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $errorMessage = trim((string) $e->getMessage());
    error_log('Payment processing failed: ' . $errorMessage);

    if ($errorMessage !== '' && $errorMessage !== 'Payment could not be completed. Please try again.') {
        $_SESSION['payment_error'] = $errorMessage;
    } else {
        $_SESSION['payment_error'] = 'Payment could not be completed. Please try again.';
    }

    header('Location: payment.php?cart_item_id=' . urlencode((string) $cartItemId));
    exit();
}