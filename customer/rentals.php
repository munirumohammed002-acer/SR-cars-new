<?php
session_start();
require_once '../db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/operational-logic.php';

function generateReceiptText(int $bookingId, array $booking): string
{
    return "Smart Rental Receipt\nBooking #: " . $bookingId . "\nVehicle: " . trim((string) ($booking['make'] ?? '') . ' ' . (string) ($booking['model'] ?? '')) . "\nStatus: " . ($booking['booking_status'] ?? 'Confirmed') . "\nAmount: GHS " . number_format((float) ($booking['total_price'] ?? 0.0), 2);
}

// Security Route Guard: Kick unauthenticated guests back to login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$userId = (int) $_SESSION['user_id'];
$customerName = $_SESSION['user_name'] ?? 'Customer';
$successMessage = $_SESSION['auth_success'] ?? '';
$errorMessage = $_SESSION['auth_error'] ?? '';
unset($_SESSION['auth_success'], $_SESSION['auth_error']);

$rentalsStmt = $pdo->prepare(
    'SELECT b.booking_id, b.start_date, b.end_date, b.booking_status, b.chauffeur_toggle,
            v.make, v.model, v.base_rate,
            t.total_price
     FROM Bookings b
     JOIN Vehicles v ON b.vehicle_id = v.vehicle_id
     LEFT JOIN Transactions t ON t.booking_id = b.booking_id
     WHERE b.customer_id = :customer_id
     ORDER BY b.start_date DESC'
);
$rentalsStmt->execute(['customer_id' => $userId]);
$rentals = $rentalsStmt->fetchAll();

if (isset($_GET['download_receipt']) && verifyCsrfToken($_GET['csrf_token'] ?? null, 'customer-rentals')) {
    $receiptBookingId = filter_input(INPUT_GET, 'download_receipt', FILTER_VALIDATE_INT);
    if ($receiptBookingId) {
        $receiptStmt = $pdo->prepare(
            'SELECT b.booking_id, b.booking_status, v.make, v.model, t.total_price
             FROM Bookings b
             JOIN Vehicles v ON b.vehicle_id = v.vehicle_id
             LEFT JOIN Transactions t ON t.booking_id = b.booking_id
             WHERE b.booking_id = :booking_id AND b.customer_id = :customer_id LIMIT 1'
        );
        $receiptStmt->execute(['booking_id' => $receiptBookingId, 'customer_id' => $userId]);
        $receiptBooking = $receiptStmt->fetch();
        if ($receiptBooking) {
            header('Content-Type: text/plain; charset=utf-8');
            header('Content-Disposition: attachment; filename="receipt-' . (int) $receiptBookingId . '.txt"');
            echo generateReceiptText((int) $receiptBookingId, $receiptBooking);
            exit;
        }
    }
}

if (isset($_GET['cancel_booking']) && verifyCsrfToken($_GET['csrf_token'] ?? null, 'customer-rentals')) {
    $cancelBookingId = filter_input(INPUT_GET, 'cancel_booking', FILTER_VALIDATE_INT);
    if ($cancelBookingId) {
        $cancelStmt = $pdo->prepare(
            'UPDATE Bookings
             SET booking_status = :status
             WHERE booking_id = :booking_id AND customer_id = :customer_id AND booking_status IN ("Pending", "Confirmed")'
        );
        $cancelStmt->execute([
            'status' => 'Cancelled',
            'booking_id' => $cancelBookingId,
            'customer_id' => $userId,
        ]);

        // Only show success when a row was actually updated.
        if ($cancelStmt->rowCount() > 0) {
            $_SESSION['auth_success'] = 'Booking cancelled successfully.';
        } else {
            $_SESSION['auth_error'] = 'Unable to cancel booking. It may have already been processed.';
        }

        header('Location: rentals.php');
        exit;
    }
}

$csrfToken = csrfToken('customer-rentals');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Rentals | Smart Rental</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; background-color: #f9fafb; margin: 0; }
        .logo h1 { font-size: 24px; font-weight: 900; text-transform: uppercase; letter-spacing: -1px; color: #1b4b4b; }
        .logo span { color: #facd05; }
    </style>
</head>
<body>
    <?php require_once 'includes/header.php'; ?>
    <main class="max-w-6xl mx-auto px-6 py-20">
        <div class="bg-white border border-gray-200 rounded-[1.5rem] shadow-sm p-12">
            <h1 class="text-3xl font-extrabold text-slate-900 mb-4">My Rentals</h1>
            <p class="text-sm text-slate-600 mb-8">View your active bookings, upcoming pick-ups, and rental history in one place.</p>
            <?php if (empty($rentals)): ?>
                <div class="empty-state">
                    <div class="es-icon">🚗</div>
                    <p class="text-slate-500 text-base">No current rentals yet.</p>
                    <a href="browse.php" class="inline-flex mt-6 items-center justify-center rounded-full bg-[#1b4b4b] px-6 py-3 text-sm font-semibold text-white hover:bg-[#143a3a] transition">Browse Cars</a>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <?php foreach ($rentals as $rental): ?>
                        <article class="rounded-3xl border border-gray-200 bg-white p-6 shadow-sm">
                            <p class="text-[10px] font-black uppercase tracking-widest text-gray-400">Booking #<?php echo htmlspecialchars((string) $rental['booking_id']); ?></p>
                            <h2 class="mt-2 text-xl font-black uppercase text-slate-900"><?php echo htmlspecialchars(trim($rental['make'] . ' ' . $rental['model'])); ?></h2>
                            <p class="mt-1 text-sm text-slate-600"><?php echo htmlspecialchars((new DateTime($rental['start_date']))->format('M d, Y')); ?> to <?php echo htmlspecialchars((new DateTime($rental['end_date']))->format('M d, Y')); ?></p>
                            <div class="mt-4 flex items-center justify-between">
                                <span class="inline-flex rounded-full bg-[#1b4b4b]/10 px-3 py-1 text-[10px] font-black uppercase tracking-widest text-[#1b4b4b]"><?php echo htmlspecialchars($rental['booking_status']); ?></span>
                                <a href="booking-confirm&status.php?booking_id=<?php echo urlencode((string) $rental['booking_id']); ?>" class="text-[10px] font-black uppercase tracking-widest text-[#1b4b4b] underline decoration-[#facd05]">View Details</a>
                            </div>
                            <div class="mt-5 flex flex-wrap gap-2">
                                <a href="rentals.php?download_receipt=<?php echo (int) $rental['booking_id']; ?>&csrf_token=<?php echo urlencode($csrfToken); ?>" class="rounded-full border border-gray-200 px-3 py-2 text-[10px] font-black uppercase tracking-widest text-slate-700 hover:border-[#1b4b4b] hover:text-[#1b4b4b]">Download Receipt</a>
                                <?php if (in_array($rental['booking_status'], ['Pending', 'Confirmed'], true)): ?>
                                    <a href="rentals.php?cancel_booking=<?php echo (int) $rental['booking_id']; ?>&csrf_token=<?php echo urlencode($csrfToken); ?>" data-cancel-booking="true" data-cancel-booking-id="<?php echo (int) $rental['booking_id']; ?>" class="rounded-full border border-red-200 px-3 py-2 text-[10px] font-black uppercase tracking-widest text-red-600 hover:border-red-400 hover:text-red-700">Cancel</a>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>
    
    <div id="cust-cancel-booking-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-sm px-4 transition-opacity">
    <div class="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl ring-1 ring-slate-200">
        
        <div class="flex items-center gap-3 border-b border-slate-100 bg-white px-6 py-4">
            <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-red-50">
                <svg class="h-5 w-5 text-red-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
            </div>
            <h2 class="text-lg font-semibold text-slate-900">Cancel Booking</h2>
        </div>
        
        <div class="px-6 py-6 bg-white">
            <p id="cust-cancel-booking-message" class="text-sm leading-relaxed text-slate-600">
                Are you sure you want to cancel this booking? This action cannot be undone, and the vehicle will be released back into the available fleet.
            </p>
        </div>
        
        <div class="flex items-center justify-end gap-3 border-t border-slate-100 bg-slate-50 px-6 py-4">
            <button type="button" data-cancel-close class="rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition-all hover:bg-slate-50">
                No, keep booking
            </button>
            <button type="button" data-cancel-confirm class="rounded-lg bg-red-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition-all hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2">
                Yes, cancel booking
            </button>
        </div>
    </div>
</div>

    <script src="./js/cust-ui.js"></script>
    <?php if ($successMessage !== ''): ?>
        <script>
            (function () {
                function showSuccessToast() {
                    if (window.CustUI && typeof window.CustUI.showToast === 'function') {
                        window.CustUI.showToast('success', <?php echo json_encode($successMessage); ?>);
                    }
                }
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', showSuccessToast);
                } else {
                    showSuccessToast();
                }
            })();
        </script>
    <?php elseif ($errorMessage !== ''): ?>
        <script>
            (function () {
                function showErrorToast() {
                    if (window.CustUI && typeof window.CustUI.showToast === 'function') {
                        window.CustUI.showToast('error', <?php echo json_encode($errorMessage); ?>);
                    }
                }
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', showErrorToast);
                } else {
                    showErrorToast();
                }
            })();
        </script>
    <?php endif; ?>
</body>
</html>


