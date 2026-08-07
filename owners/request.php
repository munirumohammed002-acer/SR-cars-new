<?php
require_once __DIR__ . '/includes/guard.php';
require_once __DIR__ . '/../db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/file-upload.php';
require_once __DIR__ . '/../includes/operational-logic.php';

function ensureBookingInspectionsTable(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS Booking_Inspections (
            inspection_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            booking_id BIGINT UNSIGNED NOT NULL,
            inspection_type ENUM('pre_rental', 'post_rental') NOT NULL,
            mileage INT UNSIGNED,
            fuel_level VARCHAR(50),
            exterior_condition TEXT,
            interior_condition TEXT,
            inspection_notes LONGTEXT,
            photos_json JSON,
            conducted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            owner_id BIGINT UNSIGNED,
            CONSTRAINT fk_booking_inspection FOREIGN KEY (booking_id) REFERENCES Bookings(booking_id) ON DELETE CASCADE,
            CONSTRAINT fk_inspection_owner FOREIGN KEY (owner_id) REFERENCES Users(user_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

function saveInspectionUploads(array $files, int $ownerId, int $bookingId): array
{
    $savedPaths = [];
    $errors = [];
    $uploadRoot = dirname(__DIR__) . '/uploads/inspections/' . $ownerId . '/' . $bookingId . '/';

    if (!is_dir($uploadRoot)) {
        mkdir($uploadRoot, 0755, true);
    }

    $uploadFile = $files['inspection_photos'] ?? null;
    if (!is_array($uploadFile)) {
        return ['saved_paths' => $savedPaths, 'errors' => $errors];
    }

    $fileItems = [];
    if (isset($uploadFile['tmp_name']) && is_array($uploadFile['tmp_name'])) {
        $count = max(
            count($uploadFile['tmp_name'] ?? []),
            count($uploadFile['name'] ?? []),
            count($uploadFile['error'] ?? []),
            count($uploadFile['size'] ?? [])
        );

        for ($index = 0; $index < $count; $index++) {
            $fileItems[] = [
                'name' => $uploadFile['name'][$index] ?? '',
                'tmp_name' => $uploadFile['tmp_name'][$index] ?? '',
                'error' => $uploadFile['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                'size' => $uploadFile['size'][$index] ?? 0,
            ];
        }
    } else {
        $fileItems[] = [
            'name' => $uploadFile['name'] ?? '',
            'tmp_name' => $uploadFile['tmp_name'] ?? '',
            'error' => $uploadFile['error'] ?? UPLOAD_ERR_NO_FILE,
            'size' => $uploadFile['size'] ?? 0,
        ];
    }

    foreach ($fileItems as $fileItem) {
        if (!is_array($fileItem)) {
            continue;
        }

        $uploadedFile = secureUploadFile($fileItem, [
            'destination_dir' => $uploadRoot,
            'prefix' => 'inspection_' . $bookingId,
            'allowed_extensions' => ['jpg', 'jpeg', 'png', 'webp'],
            'allowed_mime_types' => ['image/jpeg', 'image/png', 'image/webp'],
            'max_size' => 5 * 1024 * 1024,
            'process_image' => true,
            'project_root' => dirname(__DIR__),
            'return_errors' => true,
        ]);

        if (is_array($uploadedFile) && isset($uploadedFile['stored_path'])) {
            $savedPaths[] = $uploadedFile['stored_path'];
        } elseif (is_array($uploadedFile) && !empty($uploadedFile['error'])) {
            $errors[] = $uploadedFile['error'];
        }
    }

    return ['saved_paths' => array_values(array_unique($savedPaths)), 'errors' => array_values(array_unique($errors))];
}

$ownerId = (int) ($_SESSION['owner_id'] ?? 0);
$owner_error = $_SESSION['owner_error'] ?? '';
$owner_success = $_SESSION['owner_success'] ?? '';
unset($_SESSION['owner_error'], $_SESSION['owner_success']);

if (isset($_GET['export_ledger']) && $_GET['export_ledger'] === '1' && $ownerId > 0) {
    try {
        $exportStmt = $pdo->prepare(
            'SELECT b.booking_id, b.booking_status, b.start_date, b.end_date, b.chauffeur_toggle, v.make, v.model, v.year, v.vin, up.full_name AS customer_name
             FROM Bookings b
             JOIN Vehicles v ON v.vehicle_id = b.vehicle_id
             JOIN Users cu ON cu.user_id = b.customer_id
             LEFT JOIN User_Profiles up ON up.user_id = cu.user_id
             WHERE v.owner_id = :owner_id
             ORDER BY b.start_date ASC'
        );
        $exportStmt->execute(['owner_id' => $ownerId]);
        $exportRows = $exportStmt->fetchAll();

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="owner-booking-ledger-' . date('Ymd') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Booking Ledger', 'Generated At', date('Y-m-d H:i:s')]);
        fputcsv($out, []);
        fputcsv($out, ['Booking ID', 'Vehicle', 'Customer', 'Start Date', 'End Date', 'Status', 'Chauffeur']);
        foreach ($exportRows as $row) {
            fputcsv($out, [
                (int) $row['booking_id'],
                trim(($row['make'] ?? '') . ' ' . ($row['model'] ?? '')),
                $row['customer_name'] ?? 'Verified Renter',
                $row['start_date'] ?? '',
                $row['end_date'] ?? '',
                $row['booking_status'] ?? 'Pending',
                !empty($row['chauffeur_toggle']) ? 'Yes' : 'No',
            ]);
        }
        fclose($out);
        exit;
    } catch (PDOException $e) {
        error_log('Owner booking export failed: ' . $e->getMessage());
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['booking_action'], $_POST['booking_id'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-booking-action')) {
        $_SESSION['owner_error'] = 'Security check failed. Please try again.';
        header('Location: request.php');
        exit;
    }
    $bookingId = (int) ($_POST['booking_id'] ?? 0);
    $bookingAction = $_POST['booking_action'] ?? '';

    if ($ownerId > 0 && $bookingId > 0) {
        try {
            $bookingCheck = $pdo->prepare(
                'SELECT b.booking_id, b.booking_status, b.chauffeur_toggle FROM Bookings b JOIN Vehicles v ON v.vehicle_id = b.vehicle_id WHERE b.booking_id = :booking_id AND v.owner_id = :owner_id LIMIT 1'
            );
            $bookingCheck->execute(['booking_id' => $bookingId, 'owner_id' => $ownerId]);
            $bookingRow = $bookingCheck->fetch();

            if (!$bookingRow) {
                $_SESSION['owner_error'] = 'That booking does not belong to your fleet.';
            } else {
                $currentStatus = (string) ($bookingRow['booking_status'] ?? '');
                $transition = determineOwnerBookingTransition($bookingAction, $currentStatus);
                $newStatus = $transition['new_status'] ?? null;
                $successMessage = $transition['success_message'] ?? 'Booking request updated successfully.';

                if (($transition['allowed'] ?? false) === false) {
                    $_SESSION['owner_error'] = $transition['error_message'] ?? 'Unsupported booking action.';
                }

                if ($newStatus !== null && empty($_SESSION['owner_error'])) {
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
                        $_SESSION['owner_success'] = $successMessage;
                    } else {
                        $pdo->rollBack();
                        $_SESSION['owner_error'] = 'We could not update that booking request.';
                    }
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Owner booking action failed: ' . $e->getMessage());
            $_SESSION['owner_error'] = 'We could not update that booking request at the moment.';
        }
    }

    header('Location: request.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_issue_report'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-submit-issue')) {
        $_SESSION['owner_error'] = 'Security check failed. Please try again.';
        header('Location: request.php');
        exit;
    }
    $bookingId = (int) ($_POST['booking_id'] ?? 0);
    $issueType = trim($_POST['issue_type'] ?? 'Vehicle Damage');
    $issueDescription = trim($_POST['issue_description'] ?? '');

    if ($ownerId > 0 && $bookingId > 0 && $issueDescription !== '') {
        try {
            $bookingCheck = $pdo->prepare(
                'SELECT b.booking_id FROM Bookings b JOIN Vehicles v ON v.vehicle_id = b.vehicle_id WHERE b.booking_id = :booking_id AND v.owner_id = :owner_id LIMIT 1'
            );
            $bookingCheck->execute(['booking_id' => $bookingId, 'owner_id' => $ownerId]);

            if ($bookingCheck->fetch()) {
                $pdo->prepare('INSERT INTO Support_Tickets (user_id, subject, description, status) VALUES (:user_id, :subject, :description, :status)')->execute([
                    'user_id' => $ownerId,
                    'subject' => 'Booking Issue: ' . $issueType,
                    'description' => 'Booking #' . $bookingId . ' - ' . $issueDescription,
                    'status' => 'Open',
                ]);
                $_SESSION['owner_success'] = 'Issue report submitted to support.';
            } else {
                $_SESSION['owner_error'] = 'That booking does not belong to your fleet.';
            }
        } catch (PDOException $e) {
            error_log('Owner issue report submission failed: ' . $e->getMessage());
            $_SESSION['owner_error'] = 'We could not submit that issue report right now.';
        }
    } else {
        $_SESSION['owner_error'] = 'Please describe the issue before submitting.';
    }

    header('Location: request.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_inspection'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-submit-inspection')) {
        $_SESSION['owner_error'] = 'Security check failed. Please try again.';
        header('Location: request.php');
        exit;
    }
    $bookingId = (int) ($_POST['booking_id'] ?? 0);
    $inspectionType = trim($_POST['inspection_type'] ?? 'pre_rental');
    $mileage = (int) ($_POST['mileage'] ?? 0);
    $fuelLevel = trim($_POST['fuel_level'] ?? '');
    $exteriorCondition = trim($_POST['exterior_condition'] ?? '');
    $interiorCondition = trim($_POST['interior_condition'] ?? '');
    $inspectionNotes = trim($_POST['inspection_notes'] ?? '');

    if ($ownerId > 0 && $bookingId > 0) {
        try {
            $bookingCheck = $pdo->prepare(
                'SELECT b.booking_id FROM Bookings b JOIN Vehicles v ON v.vehicle_id = b.vehicle_id WHERE b.booking_id = :booking_id AND v.owner_id = :owner_id LIMIT 1'
            );
            $bookingCheck->execute(['booking_id' => $bookingId, 'owner_id' => $ownerId]);

            if ($bookingCheck->fetch()) {
                ensureBookingInspectionsTable($pdo);
                $inspectionResult = saveInspectionUploads($_FILES, $ownerId, $bookingId);
                $savedInspectionPhotos = $inspectionResult['saved_paths'] ?? [];
                $photosJson = json_encode($savedInspectionPhotos, JSON_UNESCAPED_SLASHES);
                $pdo->prepare('INSERT INTO Booking_Inspections (booking_id, inspection_type, mileage, fuel_level, exterior_condition, interior_condition, inspection_notes, photos_json, owner_id) VALUES (:booking_id, :inspection_type, :mileage, :fuel_level, :exterior_condition, :interior_condition, :inspection_notes, :photos_json, :owner_id)')->execute([
                    'booking_id' => $bookingId,
                    'inspection_type' => $inspectionType,
                    'mileage' => $mileage ?: null,
                    'fuel_level' => $fuelLevel ?: null,
                    'exterior_condition' => $exteriorCondition ?: null,
                    'interior_condition' => $interiorCondition ?: null,
                    'inspection_notes' => $inspectionNotes ?: null,
                    'photos_json' => $photosJson,
                    'owner_id' => $ownerId,
                ]);
                $_SESSION['owner_success'] = ucfirst(str_replace('_', ' ', $inspectionType)) . ' inspection recorded successfully.';
                if (!empty($inspectionResult['errors'])) {
                    $_SESSION['owner_success'] .= ' Some inspection photos could not be uploaded: ' . implode(' ', $inspectionResult['errors']);
                }
            } else {
                $_SESSION['owner_error'] = 'That booking does not belong to your fleet.';
            }
        } catch (PDOException $e) {
            error_log('Owner inspection submission failed: ' . $e->getMessage());
            $_SESSION['owner_error'] = 'We could not submit that inspection right now.';
        }
    } else {
        $_SESSION['owner_error'] = 'Required inspection data is missing.';
    }

    header('Location: request.php');
    exit;
}

$bookings = [];
if ($ownerId > 0) {
    try {
        $stmt = $pdo->prepare(
            'SELECT b.booking_id, b.booking_status, b.start_date, b.end_date, b.chauffeur_toggle, v.make, v.model, v.year, v.vin, cu.user_id AS customer_id, up.full_name AS customer_name FROM Bookings b JOIN Vehicles v ON v.vehicle_id = b.vehicle_id JOIN Users cu ON cu.user_id = b.customer_id LEFT JOIN User_Profiles up ON up.user_id = cu.user_id WHERE v.owner_id = :owner_id ORDER BY b.start_date ASC'
        );
        $stmt->execute(['owner_id' => $ownerId]);
        $bookings = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Bookings fetching operations failed: " . $e->getMessage());
    }
}

$pendingBookings = array_values(array_filter($bookings, static function ($booking) {
    return (string) $booking['booking_status'] === 'Pending';
}));

$activeBookings = array_values(array_filter($bookings, static function ($booking) {
    return in_array((string) $booking['booking_status'], ['Confirmed', 'Active'], true);
}));

$completedBookings = array_values(array_filter($bookings, static function ($booking) {
    return in_array((string) $booking['booking_status'], ['Completed', 'Cancelled'], true);
}));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking Management | Smart Rental Partner</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        :root {
            --brand-primary: #1b4b4b;
            --brand-accent: #facd05;
        }
    </style>
</head>
<body class="bg-[#f8fafc] text-slate-900 antialiased min-h-screen flex">

    <?php $sidebarActive = 'requests'; require_once __DIR__ . '/includes/owner-sidebar.php'; ?>

    <!-- Content Workspace Box Wrapper Structure -->
    <div class="flex-grow lg:ml-64 min-h-screen flex flex-col justify-between">
        
        <div>
            <!-- Desktop Layout Integrated Header Component -->
            <header class="bg-white border-b border-slate-200 h-20 px-6 lg:px-12 flex items-center justify-between sticky top-0 z-40 shadow-sm">
                <div>
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Order & Reservation Desk</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Renter tracking, confirmation controls, and escrow status</p>
                </div>
                <div class="flex items-center gap-6">
                    <div class="flex items-center gap-2 text-[10px] font-bold uppercase text-emerald-600 bg-emerald-50 border border-emerald-100 px-3 py-1 rounded-full">
                        <span class="w-1.5 h-1.5 bg-emerald-500 rounded-full animate-pulse"></span>
                        Channel Online
                    </div>
                </div>
            </header>

            <!-- Responsive Mobile Dashboard Header Header component overlay wrapper -->
            <header class="flex lg:hidden items-center justify-between p-4 bg-white border-b border-slate-200 sticky top-0 z-40 shadow-sm">
                <div>
                    <h1 class="text-lg font-extrabold uppercase tracking-tight text-[#1b4b4b]">Smart<span class="text-[#facd05]">Rental</span></h1>
                    <p class="text-[8px] font-bold opacity-60 tracking-wider">OPERATIONS NODE</p>
                </div>
                <div class="flex items-center gap-3">
                    <a href="logout.php" class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition" title="Sign Out">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                    </a>
                </div>
            </header>

            <main class="p-6 lg:p-12">
                
                <!-- Notification Injections -->
                <?php if ($owner_error !== ''): ?>
                    <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-100 text-rose-800 text-xs font-semibold flex items-center gap-3 shadow-sm">
                        <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0"></span>
                        <?= htmlspecialchars($owner_error, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>
                <?php if ($owner_success !== ''): ?>
                    <div class="mb-6 p-4 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-800 text-xs font-semibold flex items-center gap-3 shadow-sm">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span>
                        <?= htmlspecialchars($owner_success, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <!-- Booking Title Banner section layout -->
                <header class="mb-10 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-6">
                    <div>
                        <h2 class="text-2xl font-extrabold text-slate-900 uppercase tracking-tight">Booking Management</h2>
                        <p class="text-slate-500 text-sm font-medium">Coordinate client handovers, review active schedules, and complete return loops.</p>
                    </div>
                    <div class="flex gap-2 w-full sm:w-auto">
                        <a href="#completed-bookings" class="flex-1 sm:flex-none px-4 py-2.5 bg-white border border-slate-200 text-xs font-bold rounded-xl text-slate-700 hover:bg-slate-50 transition shadow-sm text-center">History Logs</a>
                        <form method="GET" class="flex-1 sm:flex-none">
                            <input type="hidden" name="export_ledger" value="1">
                            <button type="submit" class="w-full px-4 py-2.5 bg-[#1b4b4b] text-white text-xs font-bold rounded-xl hover:bg-slate-800 transition shadow-sm uppercase tracking-wider">Export Ledger</button>
                        </form>
                    </div>
                </header>

                <!-- Navigation Tabs Panel Core segment -->
                <div class="flex gap-6 border-b border-slate-200 mb-8 overflow-x-auto text-xs font-bold uppercase tracking-wider">
                    <button class="pb-4 border-b-2 border-[#1b4b4b] text-slate-900">Active & Requests (<?php echo count($pendingBookings) + count($activeBookings); ?>)</button>
                    <button class="pb-4 text-slate-400 hover:text-[#1b4b4b] transition">Upcoming (<?php echo count($pendingBookings); ?>)</button>
                    <button class="pb-4 text-slate-400 hover:text-[#1b4b4b] transition">Completed (<?php echo count($completedBookings); ?>)</button>
                </div>

                <div class="space-y-10">
                    
                    <!-- PENDING APPROVAL TRACK SECTION -->
                    <div>
                        <h3 class="text-[10px] font-extrabold uppercase text-rose-500 tracking-widest mb-4 flex items-center gap-2">
                            <span class="w-2 h-2 bg-rose-500 rounded-full animate-pulse"></span>
                            Awaiting Host Decision Tree
                        </h3>
                        
                        <div class="space-y-4">
                            <?php if (!empty($pendingBookings)): ?>
                                <?php foreach ($pendingBookings as $booking): ?>
                                    <div data-owner-request-card class="bg-white rounded-2xl border border-slate-200/60 shadow-sm overflow-hidden flex flex-col xl:flex-row hover:border-slate-300 transition">
                                        <div class="p-6 flex-grow">
                                            <div class="flex flex-wrap items-center justify-between gap-4 mb-4">
                                                <div class="flex items-center gap-4">
                                                    <div class="w-12 h-12 bg-slate-50 border border-slate-100 rounded-xl flex items-center justify-center text-slate-400">
                                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.129-.504 1.129-1.125V11.25c0-.446-.13-.863-.353-1.214l-1.35-2.026a1.125 1.125 0 00-.936-.51H9.075a1.125 1.125 0 00-.936.51l-1.35 2.026c-.223.351-.353.768-.353 1.214v1.575m4.125 5.4h5.625c.621 0 1.125-.504 1.125-1.125v-1.575M8.25 14.25h11.25m-11.25 0V11.25c0-.621.504-1.125 1.125-1.125h8.25c.621 0 1.125.504 1.125 1.125v3M5.25 14.25h3m11.25 0h-3"/></svg>
                                                    </div>
                                                    <div>
                                                        <h4 class="text-sm font-bold text-slate-800 uppercase"><?= htmlspecialchars($booking['make'] . ' ' . $booking['model'], ENT_QUOTES, 'UTF-8') ?></h4>
                                                        <p class="text-[11px] font-medium text-slate-400 mt-0.5 uppercase tracking-wide">Timeline: <?= htmlspecialchars(date('M d, Y', strtotime($booking['start_date'])) . ' - ' . date('M d, Y', strtotime($booking['end_date'])), ENT_QUOTES, 'UTF-8') ?></p>
                                                    </div>
                                                </div>
                                                <span data-owner-status-badge class="text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-100 px-3 py-1 rounded-full uppercase tracking-wide">Pending</span>
                                            </div>

                                            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 p-4 bg-slate-50/50 border border-slate-100 rounded-xl">
                                                <div>
                                                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Renter Profile</p>
                                                    <div class="flex items-center gap-2.5">
                                                        <div class="w-8 h-8 bg-[#1b4b4b] rounded-lg flex items-center justify-center text-[#facd05] font-bold text-xs"><?= htmlspecialchars(substr($booking['customer_name'] ?? 'RN', 0, 2), ENT_QUOTES, 'UTF-8') ?></div>
                                                        <div>
                                                            <p class="text-xs font-bold text-slate-800 truncate"><?= htmlspecialchars($booking['customer_name'] ?? 'Verified Renter', ENT_QUOTES, 'UTF-8') ?></p>
                                                            <p class="text-[10px] text-emerald-600 font-semibold uppercase tracking-wide mt-0.5">KYC Clear</p>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div>
                                                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Asset Inventory Identifier</p>
                                                    <p class="text-xs font-mono font-semibold text-slate-700"><?= htmlspecialchars($booking['vin'], ENT_QUOTES, 'UTF-8') ?></p>
                                                    <p class="text-[10px] text-slate-400 font-medium mt-1">Chauffeur: <?= $booking['chauffeur_toggle'] ? 'Active Requirement' : 'Self-Drive Node' ?></p>
                                                </div>
                                                <div>
                                                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Escrow State</p>
                                                    <div class="flex items-center gap-1.5 text-[11px] text-slate-600 font-medium">
                                                        <span class="w-1.5 h-1.5 bg-emerald-500 rounded-full animate-ping"></span>
                                                        <p>Funds Verified in Holding</p>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Booking Messaging Thread -->
                                            <div data-booking-messages="<?= (int) $booking['booking_id'] ?>" class="mt-5 bg-blue-50/30 border border-blue-100 rounded-xl overflow-hidden">
                                                <div class="px-4 py-3 border-b border-blue-100 bg-blue-50">
                                                    <h5 class="text-xs font-bold text-slate-700 uppercase tracking-wider">Conversation Thread</h5>
                                                </div>
                                                <div data-booking-messages-list class="h-40 overflow-y-auto p-4 bg-white space-y-3 flex flex-col"></div>
                                                <form data-booking-message-form class="p-4 border-t border-blue-100 bg-blue-50/50">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('owner-booking-message'), ENT_QUOTES, 'UTF-8'); ?>">
                                                    <div class="flex gap-2">
                                                        <textarea name="message_text" placeholder="Type message to renter..." class="flex-1 px-3 py-2 border border-blue-200 rounded-lg text-xs resize-none focus:outline-none focus:ring-2 focus:ring-blue-400" rows="2"></textarea>
                                                        <button type="submit" class="px-4 py-2 bg-[#1b4b4b] text-white rounded-lg font-bold text-xs uppercase hover:bg-slate-800 transition shadow-sm">Send</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                        
                                        <div class="bg-slate-50/30 px-6 py-5 flex flex-row xl:flex-col justify-center gap-2.5 border-t xl:border-t-0 xl:border-l border-slate-200/60 shrink-0 xl:w-52">
                                            <form class="contents">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('owner-booking-action'), ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="booking_id" value="<?= (int) $booking['booking_id'] ?>">
                                                <button type="button" value="accept" data-owner-booking-action class="flex-1 xl:flex-none px-4 py-2.5 bg-[#1b4b4b] text-white rounded-xl font-bold text-xs uppercase tracking-wider hover:bg-slate-800 transition shadow-sm">Accept Request</button>
                                                <button type="button" value="decline" data-owner-booking-action class="flex-1 xl:flex-none px-4 py-2.5 bg-white border border-slate-200 text-slate-400 hover:text-rose-600 hover:border-rose-200 rounded-xl font-bold text-xs uppercase tracking-wider transition shadow-sm">Decline</button>
                                            </form>
                                            <a href="notifications.php" class="hidden xl:block text-center text-[10px] font-bold uppercase text-[#1b4b4b] underline mt-1.5">Message Client</a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="bg-white rounded-xl border border-dashed border-slate-200 p-6 text-center text-xs font-medium text-slate-400 tracking-wide">No pending rental applications registered.</div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- IN PROGRESS / ACTIVE SECTION -->
                    <div>
                        <h3 class="text-[10px] font-extrabold uppercase text-slate-400 tracking-widest mb-4 flex items-center gap-2">
                            Deployment Pipeline Operations
                        </h3>
                        
                        <div class="space-y-4">
                            <?php if (!empty($activeBookings)): ?>
                                <?php foreach ($activeBookings as $booking): ?>
                                    <?php $isConfirmed = (string) $booking['booking_status'] === 'Confirmed'; ?>
                                    <div class="bg-white rounded-2xl border border-slate-200/60 shadow-sm overflow-hidden flex flex-col xl:flex-row hover:border-slate-300 transition">
                                        <div class="p-6 flex-grow">
                                            <div class="flex flex-wrap items-center justify-between gap-4 mb-5">
                                                <div class="flex items-center gap-4">
                                                    <div class="w-12 h-12 bg-slate-50 border border-slate-100 rounded-xl flex items-center justify-center text-slate-400">
                                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                                                    </div>
                                                    <div>
                                                        <h4 class="text-sm font-bold text-slate-800 uppercase"><?= htmlspecialchars($booking['make'] . ' ' . $booking['model'], ENT_QUOTES, 'UTF-8') ?></h4>
                                                        <p class="text-[11px] font-medium text-slate-400 mt-0.5 uppercase tracking-wide"><?= $isConfirmed ? 'Start Date: ' : 'Settle Deadline: ' ?><?= htmlspecialchars(date('M d, Y', strtotime($isConfirmed ? $booking['start_date'] : $booking['end_date'])), ENT_QUOTES, 'UTF-8') ?></p>
                                                    </div>
                                                </div>
                                                <span class="text-[10px] font-bold <?= $isConfirmed ? 'bg-yellow-50 text-yellow-700 border-yellow-100' : 'bg-blue-50 text-blue-700 border-blue-100' ?> border px-3 py-1 rounded-full uppercase tracking-wide"><?= $isConfirmed ? 'Awaiting Handoff' : 'Asset In Service' ?></span>
                                            </div>
                                            <div class="flex gap-4 items-center bg-slate-50/40 p-3 rounded-xl border border-slate-100">
                                                <div class="w-full bg-slate-100 h-2 rounded-full overflow-hidden">
                                                    <div class="<?= $isConfirmed ? 'bg-yellow-500' : 'bg-[#1b4b4b]' ?> h-full w-[100%] rounded-full"></div>
                                                </div>
                                                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wide shrink-0"><?= $isConfirmed ? 'Pre-Rental' : 'In Rental Cycle' ?></span>
                                            </div>
                                        </div>
                                        
                                        <div class="bg-slate-50/30 px-6 py-5 flex flex-row xl:flex-col justify-center gap-2.5 border-t xl:border-t-0 xl:border-l border-slate-200/60 shrink-0 xl:w-auto">
                                            <?php if ($isConfirmed): ?>
                                                <button type="button" onclick="openDeliveryModal(<?= (int) $booking['booking_id'] ?>)" class="flex-1 px-4 py-2.5 bg-[#1b4b4b] text-white rounded-xl font-bold text-xs uppercase tracking-wider hover:bg-slate-800 transition shadow-sm">Confirm Delivery</button>
                                                <button type="button" onclick="showInspectionForm(<?= (int) $booking['booking_id'] ?>, 'pre_rental')" class="flex-1 px-4 py-2.5 bg-white border border-slate-200 text-slate-600 hover:text-blue-700 hover:border-blue-300 text-xs font-bold rounded-xl transition shadow-sm uppercase tracking-wider">Pre-Rental Check</button>
                                                <a href="notifications.php" class="flex-1 px-4 py-2.5 bg-white border border-slate-200 text-slate-600 hover:text-blue-700 text-xs font-bold rounded-xl transition shadow-sm uppercase tracking-wider text-center">Message Client</a>
                                            <?php else: ?>
                                                <form method="POST" class="contents">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('owner-booking-action'), ENT_QUOTES, 'UTF-8'); ?>">
                                                    <input type="hidden" name="booking_id" value="<?= (int) $booking['booking_id'] ?>">
                                                    <button type="submit" name="booking_action" value="confirm_return" class="flex-1 px-4 py-2.5 bg-[#facd05] text-[#1b4b4b] rounded-xl font-bold text-xs uppercase tracking-wider hover:scale-[1.02] transition shadow-sm">Confirm Return</button>
                                                </form>
                                                <button type="button" onclick="showInspectionForm(<?= (int) $booking['booking_id'] ?>, 'post_rental')" class="flex-1 px-4 py-2.5 bg-white border border-slate-200 text-slate-600 hover:text-blue-700 hover:border-blue-300 text-xs font-bold rounded-xl transition shadow-sm uppercase tracking-wider">Return Inspection</button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="empty-state mx-4 py-6">
                                    <div class="es-icon">🗂️</div>
                                    <p class="text-xs font-bold text-slate-700">No active deployment workflows</p>
                                    <p class="text-[11px] mt-1 text-slate-500">Active workflows will appear here when bookings require action.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div id="completed-bookings" class="space-y-4">
                        <h3 class="text-[10px] font-extrabold uppercase text-slate-400 tracking-widest mb-4 flex items-center gap-2">
                            <span class="w-2 h-2 bg-slate-400 rounded-full"></span>
                            Completed & Cancelled History
                        </h3>

                        <div class="space-y-4">
                            <?php if (!empty($completedBookings)): ?>
                                <?php foreach ($completedBookings as $booking): ?>
                                    <?php $historyBadge = 'bg-emerald-50 text-emerald-700 border-emerald-100'; if ((string) $booking['booking_status'] === 'Cancelled') { $historyBadge = 'bg-rose-50 text-rose-700 border-rose-100'; } ?>
                                    <div class="bg-white rounded-2xl border border-slate-200/60 shadow-sm p-6 flex flex-col lg:flex-row justify-between gap-4">
                                        <div>
                                            <div class="flex flex-wrap items-center gap-3 mb-3">
                                                <h4 class="text-sm font-bold text-slate-800 uppercase"><?= htmlspecialchars($booking['make'] . ' ' . $booking['model'], ENT_QUOTES, 'UTF-8') ?></h4>
                                                <span class="text-[10px] font-bold px-3 py-1 rounded-full border uppercase tracking-wide <?= $historyBadge ?>"><?= htmlspecialchars($booking['booking_status'], ENT_QUOTES, 'UTF-8') ?></span>
                                            </div>
                                            <p class="text-[11px] font-medium text-slate-400 uppercase tracking-wide">Renter: <?= htmlspecialchars($booking['customer_name'] ?? 'Verified Renter', ENT_QUOTES, 'UTF-8') ?></p>
                                            <p class="text-[11px] font-medium text-slate-500 mt-1"><?= htmlspecialchars(date('M d, Y', strtotime($booking['start_date'])) . ' - ' . date('M d, Y', strtotime($booking['end_date'])), ENT_QUOTES, 'UTF-8') ?></p>
                                        </div>
                                        <div class="text-[11px] font-semibold text-slate-500 uppercase tracking-wide lg:text-right">
                                            <p>VIN: <?= htmlspecialchars($booking['vin'], ENT_QUOTES, 'UTF-8') ?></p>
                                            <p class="mt-1">Chauffeur: <?= !empty($booking['chauffeur_toggle']) ? 'Required' : 'Self-drive' ?></p>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="empty-state mx-4 py-6">
                                    <div class="es-icon">📁</div>
                                    <p class="text-xs font-bold text-slate-700">No completed or cancelled rentals yet</p>
                                    <p class="text-[11px] mt-1 text-slate-500">Completed or cancelled bookings will appear here once available.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- REVENUE COMPLIANCE NOTICE PANEL -->
                    <div class="bg-amber-400 p-6 rounded-2xl border border-amber-500/10 flex flex-col sm:flex-row items-center justify-between gap-4 text-[#1b4b4b] shadow-sm">
                        <div class="flex items-center gap-4">
                            <div class="w-10 h-10 bg-[#1b4b4b] text-[#facd05] rounded-full flex items-center justify-center text-sm font-extrabold shrink-0">!</div>
                            <div>
                                <h5 class="text-xs font-bold uppercase tracking-wider">Damage Reporting Protocol Window</h5>
                                <p class="text-[11px] font-medium opacity-90 uppercase tracking-wide mt-0.5">Partners possess a restrictive 24-hour post-return window to file systemic condition arbitration claims. Funds default to liquidation release sequences upon settlement validation closure.</p>
                            </div>
                        </div>
                        <form method="POST" class="w-full sm:w-auto shrink-0 flex flex-col sm:flex-row gap-2">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('owner-submit-issue'), ENT_QUOTES, 'UTF-8'); ?>">
                            <select name="booking_id" class="px-3 py-2.5 rounded-xl border border-[#1b4b4b]/20 bg-white text-[10px] font-bold uppercase tracking-wider text-[#1b4b4b]">
                                <option value="">Select booking</option>
                                <?php foreach ($bookings as $bookingOption): ?>
                                    <option value="<?= (int) $bookingOption['booking_id'] ?>">#SR-<?= (int) $bookingOption['booking_id'] ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select name="issue_type" class="px-3 py-2.5 rounded-xl border border-[#1b4b4b]/20 bg-white text-[10px] font-bold uppercase tracking-wider text-[#1b4b4b]">
                                <option>Vehicle Damage</option>
                                <option>Renter Dispute</option>
                                <option>Maintenance Concern</option>
                                <option>Late Return</option>
                            </select>
                            <input type="text" name="issue_description" placeholder="Describe issue" class="px-3 py-2.5 rounded-xl border border-[#1b4b4b]/20 bg-white text-[10px] font-medium text-[#1b4b4b] min-w-[220px]" required>
                            <button type="submit" name="submit_issue_report" class="px-5 py-2.5 bg-[#1b4b4b] text-white font-bold text-[10px] uppercase tracking-wider rounded-xl hover:bg-slate-800 transition shadow-sm">Log Issue</button>
                        </form>
                    </div>
                </div>
            </main>
        </div>

        <!-- Global Dashboard Unified Sticky Footer Layout component -->
        <footer class="bg-white border-t border-slate-200 h-16 flex items-center px-6 lg:px-12">
            <div class="w-full flex flex-col md:flex-row justify-between items-center gap-2 text-center md:text-left">
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">&copy; 2026 Smart Rental Trust Network • Institutional Governance Node</p>
                <div class="flex gap-4 text-[10px] font-bold text-slate-400 uppercase tracking-wide">
                    <a href="#" class="hover:text-[#1b4b4b] transition">Terms</a>
                    <a href="#" class="hover:text-[#1b4b4b] transition">Insurance Core</a>
                </div>
            </div>
        </footer>
    </div>

    <!-- Delivery Confirmation Modal -->
    <div id="deliveryModal" class="hidden fixed inset-0 bg-black/50 z-[60] flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-2xl max-w-xl w-full p-6">
            <div class="flex justify-between items-center mb-4">
                <div>
                    <h3 class="text-lg font-bold text-slate-900">Confirm Delivery</h3>
                    <p id="deliveryModalSubtitle" class="text-sm text-slate-500 mt-1">Scan the customer’s pickup QR code to confirm handover.</p>
                </div>
                <button type="button" onclick="closeDeliveryModal()" class="text-slate-400 hover:text-slate-600 text-2xl">&times;</button>
            </div>

            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                <p id="deliveryStatus" class="text-sm text-slate-600">Camera access is optional. You can scan a QR code or confirm manually.</p>
                <video id="deliveryVideo" class="hidden w-full rounded-xl bg-slate-900 mt-4"></video>
                <canvas id="deliveryCanvas" class="hidden"></canvas>
                <div class="mt-4 flex flex-wrap gap-3">
                    <button type="button" id="deliveryStartCameraBtn" onclick="startDeliveryCamera()" class="px-4 py-2 bg-[#1b4b4b] text-white rounded-lg font-bold text-xs uppercase tracking-wider hover:bg-slate-800 transition">Start Camera</button>
                    <label class="px-4 py-2 bg-white border border-slate-200 text-slate-600 rounded-lg font-bold text-xs uppercase tracking-wider hover:border-blue-300 cursor-pointer">
                        Upload QR Image
                        <input type="file" id="deliveryImageInput" accept="image/jpeg,image/png,image/webp" class="hidden" onchange="handleDeliveryImageUpload(this)">
                    </label>
                    <button type="button" onclick="confirmDeliveryManually()" class="px-4 py-2 bg-[#facd05] text-[#1b4b4b] rounded-lg font-bold text-xs uppercase tracking-wider hover:brightness-95 transition">Confirm Manually</button>
                </div>
            </div>

            <input type="hidden" id="deliveryBookingId" value="">
            <input type="hidden" id="deliveryCsrfToken" value="<?= htmlspecialchars(csrfToken('owner-booking-action'), ENT_QUOTES, 'UTF-8'); ?>">

            <div class="flex justify-end gap-3 mt-6">
                <button type="button" onclick="closeDeliveryModal()" class="px-4 py-2 bg-white border border-slate-200 text-slate-700 rounded-lg font-bold text-xs uppercase hover:bg-slate-50 transition">Cancel</button>
            </div>
        </div>
    </div>

    <!-- Inspection Modal -->
    <div id="inspectionModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-2xl max-w-lg w-full max-h-[90vh] overflow-y-auto">
            <div class="sticky top-0 bg-white border-b border-slate-200 px-6 py-4 flex justify-between items-center">
                <h3 id="inspectionTitle" class="text-lg font-bold text-slate-900">Vehicle Inspection</h3>
                <button type="button" onclick="closeInspectionForm()" class="text-slate-400 hover:text-slate-600 text-2xl">&times;</button>
            </div>
            <form method="POST" enctype="multipart/form-data" class="p-6 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('owner-submit-inspection'), ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="booking_id" id="inspectionBookingId" value="">
                <input type="hidden" name="inspection_type" id="inspectionType" value="">
                <input type="hidden" name="submit_inspection" value="1">

                <div>
                    <label class="block text-xs font-bold uppercase text-slate-700 mb-2">Current Mileage</label>
                    <input type="number" name="mileage" placeholder="e.g., 45230" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-[#1b4b4b]">
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-slate-700 mb-2">Fuel Level</label>
                    <select name="fuel_level" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-[#1b4b4b]">
                        <option value="">Select fuel level</option>
                        <option value="Empty">Empty (0%)</option>
                        <option value="Low">Low (1-25%)</option>
                        <option value="Quarter">Quarter Tank (25-50%)</option>
                        <option value="Half">Half Tank (50%)</option>
                        <option value="Three-Quarter">Three-Quarter (75%)</option>
                        <option value="Full">Full Tank (100%)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-slate-700 mb-2">Exterior Condition</label>
                    <textarea name="exterior_condition" placeholder="e.g., No visible damage, minor dust, scratches on left door..." rows="2" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-[#1b4b4b]"></textarea>
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-slate-700 mb-2">Interior Condition</label>
                    <textarea name="interior_condition" placeholder="e.g., Clean, seats intact, floor mats clean..." rows="2" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-[#1b4b4b]"></textarea>
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-slate-700 mb-2">Additional Notes</label>
                    <textarea name="inspection_notes" placeholder="Any issues, concerns, or observations..." rows="2" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-[#1b4b4b]"></textarea>
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-slate-700 mb-3">📸 Inspection Photos (Optional)</label>
                    <div class="relative border-2 border-dashed border-slate-300 rounded-lg p-4 text-center hover:border-blue-400 transition cursor-pointer" onclick="document.getElementById('inspectionPhotos').click()">
                        <input type="file" id="inspectionPhotos" name="inspection_photos[]" multiple accept="image/jpeg,image/png,image/webp" class="hidden" onchange="updatePhotoCount(this)">
                        <svg class="w-6 h-6 mx-auto text-slate-400 mb-2" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        <p class="text-xs font-bold text-slate-600">Click to upload photos</p>
                        <p id="photoCount" class="text-[10px] text-slate-400 mt-1"></p>
                    </div>
                </div>

                <div class="flex gap-3 pt-4">
                    <button type="button" onclick="closeInspectionForm()" class="flex-1 px-4 py-2 bg-white border border-slate-200 text-slate-700 rounded-lg font-bold text-xs uppercase hover:bg-slate-50 transition">Cancel</button>
                    <button type="submit" class="flex-1 px-4 py-2 bg-[#1b4b4b] text-white rounded-lg font-bold text-xs uppercase hover:bg-slate-800 transition">Submit Inspection</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        let deliveryStream = null;
        let deliveryScanActive = false;

        function openDeliveryModal(bookingId) {
            const modal = document.getElementById('deliveryModal');
            const bookingInput = document.getElementById('deliveryBookingId');
            const video = document.getElementById('deliveryVideo');
            const status = document.getElementById('deliveryStatus');
            if (!modal || !bookingInput || !video || !status) {
                return;
            }

            bookingInput.value = bookingId;
            modal.classList.remove('hidden');
            video.classList.add('hidden');
            status.textContent = 'Camera access is optional. You can scan a QR code or confirm manually.';
            if (deliveryStream) {
                deliveryStream.getTracks().forEach(function (track) {
                    track.stop();
                });
                deliveryStream = null;
            }
            deliveryScanActive = false;
        }

        function closeDeliveryModal() {
            const modal = document.getElementById('deliveryModal');
            const video = document.getElementById('deliveryVideo');
            if (deliveryStream) {
                deliveryStream.getTracks().forEach(function (track) {
                    track.stop();
                });
                deliveryStream = null;
            }
            deliveryScanActive = false;
            if (video) {
                video.pause();
                video.srcObject = null;
                video.classList.add('hidden');
            }
            if (modal) {
                modal.classList.add('hidden');
            }
        }

        async function startDeliveryCamera() {
            const video = document.getElementById('deliveryVideo');
            const status = document.getElementById('deliveryStatus');
            if (!video || !status) {
                return;
            }

            if (!('BarcodeDetector' in window) || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                status.textContent = 'Camera scanning is not supported in this browser. You can still confirm manually.';
                return;
            }

            try {
                const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
                deliveryStream = stream;
                video.srcObject = stream;
                video.classList.remove('hidden');
                await video.play();
                status.textContent = 'Scanning for the customer QR code...';
                deliveryScanActive = true;

                const detector = new window.BarcodeDetector({ formats: ['qr_code'] });
                const scanFrame = async function () {
                    if (!deliveryScanActive || !video.videoWidth || !video.videoHeight) {
                        if (deliveryScanActive) {
                            requestAnimationFrame(scanFrame);
                        }
                        return;
                    }

                    const canvas = document.getElementById('deliveryCanvas');
                    if (!canvas) {
                        return;
                    }
                    const context = canvas.getContext('2d');
                    canvas.width = video.videoWidth;
                    canvas.height = video.videoHeight;
                    context.drawImage(video, 0, 0, canvas.width, canvas.height);

                    try {
                        const barcodes = await detector.detect(canvas);
                        if (barcodes && barcodes.length > 0) {
                            const payload = (barcodes[0].rawValue || '').trim();
                            deliveryScanActive = false;
                            await finalizeDelivery(payload);
                            return;
                        }
                    } catch (error) {
                        status.textContent = 'The camera is active but no QR code was detected yet.';
                    }

                    if (deliveryScanActive) {
                        requestAnimationFrame(scanFrame);
                    }
                };

                requestAnimationFrame(scanFrame);
            } catch (error) {
                status.textContent = 'Camera access was denied or unavailable. You can still confirm manually.';
            }
        }

        async function handleDeliveryImageUpload(input) {
            const file = input && input.files ? input.files[0] : null;
            if (!file) {
                return;
            }

            const status = document.getElementById('deliveryStatus');
            if (!status) {
                return;
            }

            if (!('BarcodeDetector' in window)) {
                status.textContent = 'QR image scanning is not supported in this browser. Please use manual confirmation.';
                return;
            }

            const imageUrl = URL.createObjectURL(file);
            const image = new Image();
            image.onload = async function () {
                const canvas = document.getElementById('deliveryCanvas');
                if (!canvas) {
                    URL.revokeObjectURL(imageUrl);
                    return;
                }
                const context = canvas.getContext('2d');
                canvas.width = image.width;
                canvas.height = image.height;
                context.drawImage(image, 0, 0, canvas.width, canvas.height);

                try {
                    const detector = new window.BarcodeDetector({ formats: ['qr_code'] });
                    const barcodes = await detector.detect(canvas);
                    if (barcodes && barcodes.length > 0) {
                        await finalizeDelivery((barcodes[0].rawValue || '').trim());
                    } else {
                        status.textContent = 'No QR code was detected in the uploaded image.';
                    }
                } catch (error) {
                    status.textContent = 'The uploaded image could not be processed.';
                }

                URL.revokeObjectURL(imageUrl);
            };
            image.src = imageUrl;
        }

        async function finalizeDelivery(payload) {
            const status = document.getElementById('deliveryStatus');
            const csrfToken = document.getElementById('deliveryCsrfToken');
            const bookingId = document.getElementById('deliveryBookingId');
            if (!status || !csrfToken || !bookingId) {
                return;
            }

            const rawPayload = (payload || '').trim();
            if (rawPayload !== '') {
                try {
                    const parsed = JSON.parse(rawPayload);
                    if (parsed && parsed.booking_id && String(parsed.booking_id) !== String(bookingId.value)) {
                        status.textContent = 'The scanned QR code does not match this booking.';
                        return;
                    }
                } catch (error) {
                    status.textContent = 'The scanned QR code could not be parsed. Please try again.';
                    return;
                }
            }

            const formData = new FormData();
            formData.append('booking_id', bookingId.value || '');
            formData.append('booking_action', 'confirm_delivery');
            formData.append('csrf_token', csrfToken.value || '');

            status.textContent = 'Submitting handover confirmation...';
            try {
                const response = await fetch('booking-action.php', {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json'
                    }
                });
                const result = await response.json();
                if (!result || !result.success) {
                    throw new Error(result && result.message ? result.message : 'Unable to confirm delivery.');
                }
                status.textContent = result.message || 'Delivery confirmed.';
                setTimeout(function () {
                    window.location.reload();
                }, 800);
            } catch (error) {
                status.textContent = error.message || 'Unable to confirm delivery.';
            }
        }

        function confirmDeliveryManually() {
            finalizeDelivery('');
        }

        function showInspectionForm(bookingId, inspectionType) {
            document.getElementById('inspectionBookingId').value = bookingId;
            document.getElementById('inspectionType').value = inspectionType;
            const title = inspectionType === 'pre_rental' ? 'Pre-Rental Vehicle Check' : 'Post-Rental Return Inspection';
            document.getElementById('inspectionTitle').textContent = title;
            document.getElementById('inspectionModal').classList.remove('hidden');
            document.getElementById('photoCount').textContent = '';
            document.getElementById('inspectionPhotos').value = '';
        }

        function closeInspectionForm() {
            document.getElementById('inspectionModal').classList.add('hidden');
        }

        function updatePhotoCount(input) {
            const count = input.files.length;
            const photoCountEl = document.getElementById('photoCount');
            if (count > 0) {
                photoCountEl.textContent = `✓ ${count} photo${count !== 1 ? 's' : ''} selected`;
                photoCountEl.className = 'text-[10px] text-emerald-600 mt-1 font-semibold';
            } else {
                photoCountEl.textContent = '';
            }
        }

        // Close modal when clicking outside
        document.getElementById('inspectionModal')?.addEventListener('click', function(e) {
            if (e.target === this) closeInspectionForm();
        });
    </script>

    <script src="js/owner-app.js"></script>
    <script src="js/owner-ui.js"></script>
    <script>
        document.addEventListener('smart-rental:owner-ui-ready', function() {
            if (window.SmartRentalOwnerUI && window.SmartRentalOwnerUI.initMessaging) {
                window.SmartRentalOwnerUI.initMessaging();
            }
        });
    </script>
</body>
</html>