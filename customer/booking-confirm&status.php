<?php
session_start();
require_once '../db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/asset-helper.php';
require_once __DIR__ . '/../vendor/autoload.php';

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Output\QRMarkupSVG;

function buildBookingQrCode(string $qrData): array
{
    $pngDataUri = '';
    $svgMarkup = '';

    try {
        $svgOptions = new QROptions([
            'version' => 5,
            'eccLevel' => 'M',
            'outputInterface' => QRMarkupSVG::class,
            'svgAddXmlHeader' => false,
            'svgPreserveAspectRatio' => 'xMidYMid meet',
            'cssClass' => 'qr-svg',
        ]);
        $svgQrCode = new QRCode($svgOptions);
        $svgMarkup = (string) $svgQrCode->render($qrData);
    } catch (Throwable $svgException) {
        error_log('SVG QR code generation failed: ' . $svgException->getMessage());
    }

    if ($svgMarkup !== '') {
        return [
            'png_data_uri' => '',
            'svg_markup' => $svgMarkup,
        ];
    }

    try {
        $pngOptions = new QROptions([
            'version' => 5,
            'eccLevel' => 'M',
            'outputInterface' => 'chillerlan\\QRCode\\Output\\QRGdImagePNG',
            'outputBase64' => true,
            'scale' => 6,
        ]);
        $pngQrCode = new QRCode($pngOptions);
        $pngDataUri = (string) $pngQrCode->render($qrData);
    } catch (Throwable $pngException) {
        error_log('PNG QR code generation failed: ' . $pngException->getMessage());
    }

    if ($pngDataUri === '') {
        $qrImageUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=' . rawurlencode($qrData);
        $pngDataUri = $qrImageUrl;
    }

    return [
        'png_data_uri' => $pngDataUri,
        'svg_markup' => $svgMarkup,
    ];
}

function generateBookingReceiptReference(int $bookingId): string
{
    return 'SR-' . date('Ymd') . '-' . str_pad((string) $bookingId, 6, '0', STR_PAD_LEFT) . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
}

function confirmBookingAndPreparePickup(PDO $pdo, int $bookingId, int $customerId): array
{
    $receiptReference = generateBookingReceiptReference($bookingId);

    $pdo->beginTransaction();
    try {
        $bookingStmt = $pdo->prepare(
            'UPDATE Bookings
             SET booking_status = :status
             WHERE booking_id = :booking_id AND customer_id = :customer_id'
        );
        $bookingStmt->execute([
            'status' => 'Confirmed',
            'booking_id' => $bookingId,
            'customer_id' => $customerId,
        ]);

        $transactionStmt = $pdo->prepare(
            'UPDATE Transactions
             SET momo_transaction_ref = :receipt_reference
             WHERE booking_id = :booking_id'
        );
        $transactionStmt->execute([
            'receipt_reference' => $receiptReference,
            'booking_id' => $bookingId,
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }

    return ['success' => true, 'receipt_reference' => $receiptReference];
}

// Security Route Guard: Kick unauthenticated guests back to login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'customer-booking-confirm')) {
        $_SESSION['booking_error'] = 'Security check failed. Please try again.';
        header('Location: booking-confirm&status.php?booking_id=' . urlencode((string) (filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT) ?: '')));
        exit();
    }

    $userId = (int) $_SESSION['user_id'];
    $bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
    if ($bookingId !== null && $bookingId > 0) {
        try {
            $result = confirmBookingAndPreparePickup($pdo, $bookingId, $userId);
            $_SESSION['booking_reference'] = $result['receipt_reference'];
            $_SESSION['booking_success'] = 'Your booking is confirmed and ready for pickup.';
            header('Location: booking-confirm&status.php?booking_id=' . urlencode((string) $bookingId));
            exit();
        } catch (Throwable $e) {
            error_log('Booking confirmation failed: ' . $e->getMessage());
            $_SESSION['booking_error'] = 'We could not confirm your booking right now.';
            header('Location: booking-confirm&status.php?booking_id=' . urlencode((string) $bookingId));
            exit();
        }
    }
}

$userId = (int) $_SESSION['user_id'];
$bookingId = filter_input(INPUT_GET, 'booking_id', FILTER_VALIDATE_INT) ?: (int) ($_SESSION['last_booking_id'] ?? 0);

if ($bookingId > 0) {
    $bookingStmt = $pdo->prepare(
        'SELECT b.booking_id, b.start_date, b.end_date, b.booking_status, b.chauffeur_toggle,
                v.vehicle_id, v.make, v.model, v.owner_id,
                o.full_name AS owner_name,
                t.total_price, t.payment_status, t.momo_transaction_ref
         FROM Bookings b
         JOIN Vehicles v ON b.vehicle_id = v.vehicle_id
         LEFT JOIN User_Profiles o ON o.user_id = v.owner_id
         LEFT JOIN Transactions t ON t.booking_id = b.booking_id
         WHERE b.booking_id = :booking_id AND b.customer_id = :customer_id
         LIMIT 1'
    );
    $bookingStmt->execute([
        'booking_id' => $bookingId,
        'customer_id' => $userId,
    ]);
    $booking = $bookingStmt->fetch();
} else {
    $bookingStmt = $pdo->prepare(
        'SELECT b.booking_id, b.start_date, b.end_date, b.booking_status, b.chauffeur_toggle,
                v.vehicle_id, v.make, v.model, v.owner_id,
                o.full_name AS owner_name,
                t.total_price, t.payment_status, t.momo_transaction_ref
         FROM Bookings b
         JOIN Vehicles v ON b.vehicle_id = v.vehicle_id
         LEFT JOIN User_Profiles o ON o.user_id = v.owner_id
         LEFT JOIN Transactions t ON t.booking_id = b.booking_id
         WHERE b.customer_id = :customer_id
         ORDER BY b.booking_id DESC
         LIMIT 1'
    );
    $bookingStmt->execute(['customer_id' => $userId]);
    $booking = $bookingStmt->fetch();
}

if (!$booking) {
    header('Location: rentals.php');
    exit();
}

$customerName = $_SESSION['user_name'] ?? 'Customer';
$customerInitials = strtoupper(substr(trim($customerName ?: 'CU'), 0, 2));
$bookingNumber = '#SR-' . str_pad((string) $booking['booking_id'], 7, '0', STR_PAD_LEFT);
$ownerName = $booking['owner_name'] ?: 'Vehicle Owner';
$vehicleName = trim($booking['make'] . ' ' . $booking['model']);
$vehicleImage = srVehiclePhotoFromDatabase(
    $pdo,
    (int) ($booking['vehicle_id'] ?? 0),
    (string) ($booking['make'] ?? ''),
    (string) ($booking['model'] ?? '')
);
$pickupDate = (new DateTime($booking['start_date']))->format('M d, Y, h:i A');
$returnDate = (new DateTime($booking['end_date']))->format('M d, Y, h:i A');
$bookingStatus = $booking['booking_status'] ?: 'Confirmed';
if ($bookingStatus !== 'Confirmed' && ($booking['payment_status'] ?? '') === 'Escrow') {
    try {
        $confirmationResult = confirmBookingAndPreparePickup($pdo, (int) $booking['booking_id'], $userId);
        $bookingStatus = 'Confirmed';
        $_SESSION['booking_reference'] = $confirmationResult['receipt_reference'];
        $booking['booking_status'] = 'Confirmed';
        $booking['momo_transaction_ref'] = $confirmationResult['receipt_reference'];
    } catch (Throwable $e) {
        error_log('Booking confirmation bootstrap failed: ' . $e->getMessage());
    }
}

$bookingHeadline = 'Booking Confirmed';
$bookingSubtext = 'Your reservation is now in motion.';
$journeyStage = 'Awaiting Pickup';
$journeyStageDetail = $pickupDate;
$journeyStageTone = 'text-[#1b4b4b]';
$journeyStageAccent = 'status-dot-active';
$handoverMessage = 'Present this QR code to the vehicle owner at the pickup location. Do not share this code until you have inspected the vehicle.';
$handoverBadge = 'Pickup Protocol';

if ($bookingStatus === 'Pending') {
    $bookingHeadline = 'Booking Request Submitted';
    $bookingSubtext = 'Awaiting owner approval and pickup coordination.';
} elseif ($bookingStatus === 'Confirmed') {
    $bookingHeadline = 'Booking Confirmed';
    $bookingSubtext = 'Your reservation is ready for pickup.';
    $journeyStage = 'Awaiting Pickup';
    $journeyStageDetail = $pickupDate;
    $journeyStageTone = 'text-[#1b4b4b]';
    $journeyStageAccent = 'status-dot-active';
    $handoverMessage = 'Present this QR code to the vehicle owner at the pickup location. Do not share this code until you have inspected the vehicle.';
    $handoverBadge = 'Pickup Protocol';
} elseif ($bookingStatus === 'Active') {
    $bookingHeadline = 'Vehicle In Rental';
    $bookingSubtext = 'Your trip is currently in progress.';
    $journeyStage = 'Rental In Progress';
    $journeyStageDetail = $returnDate;
    $journeyStageTone = 'text-emerald-700';
    $journeyStageAccent = 'bg-emerald-500';
    $handoverMessage = 'The handover has been confirmed. Your rental is now active and the vehicle is in your care.';
    $handoverBadge = 'Handover Confirmed';
} elseif ($bookingStatus === 'Completed') {
    $bookingHeadline = 'Booking Completed';
    $bookingSubtext = 'Your rental has been completed successfully.';
} elseif ($bookingStatus === 'Cancelled') {
    $bookingHeadline = 'Booking Cancelled';
    $bookingSubtext = 'This reservation has been cancelled.';
}

$totalPrice = isset($booking['total_price']) ? number_format((float) $booking['total_price'], 2) : '0.00';
$paymentStatus = $booking['payment_status'] ?: 'Escrow';
$transactionRef = $booking['momo_transaction_ref'] ?: ($_SESSION['booking_reference'] ?? 'Pending');
$canCancel = in_array($bookingStatus, ['Pending', 'Confirmed'], true);
$canExtend = in_array($bookingStatus, ['Confirmed', 'Active'], true);
$cancelCsrfToken = csrfToken('customer-rentals');

// Generate unique QR code data for this booking
$qrData = json_encode([
    'booking_id' => $booking['booking_id'],
    'customer_id' => $userId,
    'vehicle' => $vehicleName,
    'owner_id' => $booking['owner_id'],
    'start_date' => $booking['start_date'],
    'end_date' => $booking['end_date'],
    'transaction_ref' => $transactionRef,
    'timestamp' => time(),
    'hash' => hash('sha256', $booking['booking_id'] . $userId . $transactionRef . time())
]);

$qrResult = buildBookingQrCode($qrData);
$qrImage = $qrResult['png_data_uri'];
$qrSvg = $qrResult['svg_markup'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking Status | Smart Rental</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;700&family=Segoe+UI:wght@400;700&display=swap');
        :root {
            --brand-primary: #1b4b4b;
            --brand-accent: #facd05;
        }
        .logo h1 {
            font-size: 24px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: -1px;
            color: #1b4b4b;
            margin: 0;
        }
        .logo span { color: #facd05; }
        .status-dot-active { background-color: #10b981; box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.2); }
        .timeline-line { background: repeating-linear-gradient(to bottom, #e2e8f0, #e2e8f0 5px, transparent 5px, transparent 10px); }
    </style>
</head>
<body class="font-['Segoe_UI',Tahoma,Geneva,Verdana,sans-serif] bg-[#f9f9f8] text-[#1b4b4b] antialiased">

    <?php require_once 'includes/header.php'; ?>

    </header>

    <main class="max-w-4xl mx-auto px-6 py-10">
        
        <div class="text-center mb-12">
            <div class="inline-flex items-center justify-center w-16 h-16 bg-green-100 rounded-full mb-4">
                <svg class="w-8 h-8 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
            </div>
            <h2 class="text-3xl font-black uppercase tracking-tight"><?php echo htmlspecialchars($bookingHeadline); ?></h2>
            <p class="text-gray-500 font-bold text-sm uppercase mt-1">Order ID: <?php echo htmlspecialchars($bookingNumber); ?></p>
            <p class="text-gray-500 font-bold text-sm uppercase mt-1">Receipt: <?php echo htmlspecialchars($transactionRef); ?></p>
            <p class="text-gray-500 text-sm mt-2"><?php echo htmlspecialchars($bookingSubtext); ?></p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
            
            <div class="md:col-span-1 space-y-6">
                <div class="bg-white p-6 rounded-3xl shadow-sm border border-gray-100 relative overflow-hidden">
                    <h3 class="text-xs font-black uppercase tracking-widest text-gray-400 mb-8">Journey Status</h3>
                    
                    <div class="relative pl-8 space-y-10">
                        <div class="absolute left-[11px] top-2 bottom-2 w-0.5 timeline-line"></div>
                        
                        <div class="relative">
                            <div class="absolute -left-8 w-6 h-6 rounded-full bg-green-500 flex items-center justify-center text-white text-[10px] z-10">✓</div>
                            <p class="text-xs font-black uppercase">Payment Verified</p>
                            <p class="text-[10px] text-gray-400"><?php echo htmlspecialchars($paymentStatus === 'Escrow' ? 'Funds held in Escrow' : 'Payment ' . $paymentStatus); ?></p>
                        </div>

                        <div class="relative">
                            <div class="absolute -left-8 w-6 h-6 rounded-full <?= htmlspecialchars($journeyStageAccent, ENT_QUOTES, 'UTF-8') ?> border-4 border-white z-10"></div>
                            <p class="text-xs font-black uppercase <?= htmlspecialchars($journeyStageTone, ENT_QUOTES, 'UTF-8') ?>"><?php echo htmlspecialchars($journeyStage); ?></p>
                            <p class="text-[10px] text-gray-500 font-bold"><?php echo htmlspecialchars($journeyStageDetail); ?></p>
                        </div>

                        <div class="relative">
                            <div class="absolute -left-8 w-6 h-6 rounded-full bg-gray-200 border-4 border-white z-10"></div>
                            <p class="text-xs font-black uppercase text-gray-300">Scheduled Return</p>
                            <p class="text-[10px] text-gray-300"><?php echo htmlspecialchars($returnDate); ?></p>
                        </div>
                    </div>
                </div>

                    <a href="notifications.php" class="flex items-center justify-center gap-3 w-full bg-white border border-gray-200 py-4 rounded-2xl font-black text-[10px] uppercase tracking-widest hover:bg-gray-50 transition shadow-sm">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8h2a2 2 0 012 2v6a2 2 0 01-2 2h-2v4l-4-4H9a1.994 1.994 0 01-1.414-.586m0 0L11 14h4a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2v4l.586-.586z"></path></svg>
                        Contact Owner
                    </a>
                </div>

            <div class="md:col-span-2 space-y-6">
                
                <div class="bg-[#1b4b4b] rounded-[2rem] p-8 text-white shadow-xl relative overflow-hidden">
                    <div class="absolute top-0 right-0 w-32 h-32 bg-white/5 rounded-full -mr-16 -mt-16"></div>
                    
                    <div class="flex flex-col md:flex-row items-center gap-8">
                        <div class="bg-white p-4 rounded-3xl shrink-0 shadow-inner">
                            <?php if ($qrSvg): ?>
                                <div class="w-32 h-32 flex items-center justify-center overflow-hidden rounded-xl">
                                    <?php echo $qrSvg; ?>
                                </div>
                            <?php elseif ($qrImage): ?>
                                <img src="<?php echo htmlspecialchars($qrImage); ?>" alt="Handover QR Code" class="w-32 h-32 object-contain">
                            <?php else: ?>
                                <div class="w-32 h-32 bg-gray-100 flex items-center justify-center border-2 border-dashed border-gray-200">
                                    <span class="text-[8px] text-gray-400 font-black uppercase text-center px-4">QR Code Unavailable</span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div>
                            <h4 class="text-xl font-black uppercase mb-2">Pickup Protocol</h4>
                            <p class="text-xs text-white/70 leading-relaxed mb-4"><?php echo htmlspecialchars($handoverMessage); ?></p>
                            <div class="flex gap-2">
                                <span class="text-[10px] font-black bg-white/10 px-3 py-1 rounded-full uppercase tracking-tighter"><?php echo htmlspecialchars($bookingStatus); ?></span>
                                <span class="text-[10px] font-black bg-[#facd05] text-[#1b4b4b] px-3 py-1 rounded-full uppercase tracking-tighter"><?php echo htmlspecialchars($handoverBadge); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-[2rem] border border-gray-100 shadow-sm overflow-hidden">
                    <div class="flex flex-col sm:flex-row">
                        <div class="w-full sm:w-48 h-32 bg-gray-200">
                             <img src="<?php echo htmlspecialchars($vehicleImage, ENT_QUOTES, 'UTF-8'); ?>" alt="Vehicle preview" class="w-full h-full object-cover">
                        </div>
                        <div class="p-6 flex-grow">
                            <div class="flex justify-between">
                                <h4 class="text-sm font-black uppercase"><?php echo htmlspecialchars($vehicleName); ?></h4>
                                <span class="text-xs font-bold text-[#1b4b4b]">GHS <?php echo htmlspecialchars($totalPrice); ?> Total</span>
                            </div>
                            <p class="text-[10px] text-gray-400 font-bold uppercase mt-1"><?php echo htmlspecialchars($ownerName); ?></p>
                            
                            <div class="mt-4 flex gap-4">
                                <a href="rentals.php?download_receipt=<?= (int) $booking['booking_id']; ?>" class="text-[10px] font-black text-[#1b4b4b] uppercase underline decoration-[#facd05] decoration-2 underline-offset-4">View Receipt</a>
                                <?php if ($canCancel): ?>
                                    <a href="rentals.php?cancel_booking=<?= (int) $booking['booking_id']; ?>&csrf_token=<?= urlencode($cancelCsrfToken); ?>" data-cancel-booking="true" data-cancel-booking-id="<?= (int) $booking['booking_id']; ?>" class="text-[10px] font-black text-red-400 uppercase">Cancel Booking</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="bg-yellow-50 border border-yellow-100 p-6 rounded-3xl flex gap-4">
                    <div class="w-8 h-8 bg-yellow-400 rounded-full shrink-0 flex items-center justify-center font-bold text-[#1b4b4b]">!</div>
                    <div>
                        <p class="text-xs font-black text-yellow-800 uppercase">Handover Reminder</p>
                        <p class="text-[10px] text-yellow-700 mt-1">To ensure your insurance is active, you MUST take at least 4 photos of the vehicle (front, back, sides) within the Smart Rental app during pickup.</p>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <footer class="bg-white border-t border-gray-100">
        <div class="max-w-7xl mx-auto px-6 pt-20 pb-10">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-12">
                <div class="lg:col-span-4">
                    <div class="text-3xl font-black text-[#1b4b4b] leading-tight">
                        SMART<br/><span class="text-yellow-500">RENTAL</span>
                    </div>
                    <p class="mt-6 text-gray-500 leading-relaxed max-w-sm">
                        Building the future of shared mobility in Ghana through safety, transparency, and a commitment to quality.
                    </p>
                    <div class="mt-8 flex gap-4">
                        <a href="#" class="w-10 h-10 bg-gray-50 rounded-full flex items-center justify-center hover:bg-yellow-400 transition"><span class="text-sm font-bold">FB</span></a>
                        <a href="#" class="w-10 h-10 bg-gray-50 rounded-full flex items-center justify-center hover:bg-yellow-400 transition"><span class="text-sm font-bold">IG</span></a>
                        <a href="#" class="w-10 h-10 bg-gray-50 rounded-full flex items-center justify-center hover:bg-yellow-400 transition"><span class="text-sm font-bold">X</span></a>
                    </div>
                </div>

                <div class="lg:col-span-2 md:col-span-4">
                    <h4 class="text-sm font-black uppercase text-gray-900 tracking-widest mb-6">Quick Links</h4>
                    <ul class="space-y-4 text-gray-600 text-sm">
                        <li><a href="#hero" class="hover:text-yellow-600 transition">Home</a></li>
                        <li><a href="aboutus.php" class="hover:text-yellow-600 transition">Our Story</a></li>
                        <li><a href="#cotm" class="hover:text-yellow-600 transition">Special Offers</a></li>
                        <li><a href="#pricing" class="hover:text-yellow-600 transition">Pricing Plans</a></li>
                    </ul>
                </div>

                <div class="lg:col-span-2 md:col-span-4">
                    <h4 class="text-sm font-black uppercase text-gray-900 tracking-widest mb-6">Support</h4>
                    <ul class="space-y-4 text-gray-600 text-sm">
                        <li><a href="#faq" class="hover:text-yellow-600 transition">FAQs</a></li>
                        <li><a href="tel:+233200853940" class="hover:text-yellow-600 transition">Contact Us</a></li>
                        <li><a href="../privacy.php" class="hover:text-yellow-600 transition">Privacy Policy</a></li>
                        <li><a href="../terms.php" class="hover:text-yellow-600 transition">Terms of Service</a></li>
                    </ul>
                </div>

                <div class="lg:col-span-4 md:col-span-4">
                    <h4 class="text-sm font-black uppercase text-gray-900 tracking-widest mb-6">Newsletter</h4>
                    <p class="text-gray-500 text-sm mb-6">Get notified about the latest additions to our fleet and exclusive discounts.</p>
                    <form action="#" method="POST" class="flex gap-2" data-newsletter-form="true">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('public-landing'), ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="email" placeholder="email@address.com" class="flex-grow p-3 bg-gray-50 border border-gray-100 rounded-xl outline-none focus:border-yellow-400 text-sm">
                        <button type="submit" class="bg-[#1b4b4b] text-white px-5 py-3 rounded-xl font-bold text-sm hover:bg-gray-800 transition">Join</button>
                    </form>
                </div>
            </div>

            <div class="mt-20 pt-8 border-t border-gray-100 flex flex-col md:flex-row justify-between items-center gap-4 text-xs font-bold text-gray-400 uppercase tracking-widest">
                <p>&copy; 2026 Smart Rental. All rights reserved.</p>
                <p>Designed with Trust in mind</p>
            </div>
        </div>
    </footer>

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

</body>


