<?php
require_once __DIR__ . '/includes/guard.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/includes/asset-helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$ownerId = (int) ($_SESSION['owner_id'] ?? 0);
$stats = [
    'monthly_revenue' => 0.00,
    'available_balance' => 0.00,
    'active_rentals' => 0,
    'avg_rating' => 0.0,
    'pending_requests' => 0,
    'active_vehicles' => 0,
    'verification_pending' => 0,
];
$recentRequests = [];
$escrowTracking = [];

    $ownerVehicles = [];
    $ownerVehiclePhotoCache = [];
    $ownerKycDocuments = [];

    if ($ownerId > 0) {
        try {
            $vehicleStmt = $pdo->prepare('SELECT COUNT(*) AS count FROM Vehicles WHERE owner_id = :owner_id');
            $vehicleStmt->execute(['owner_id' => $ownerId]);
            $stats['active_vehicles'] = (int) $vehicleStmt->fetchColumn();

            $pendingVehicleStmt = $pdo->prepare('SELECT COUNT(*) AS count FROM Vehicles v LEFT JOIN Vehicle_Verifications vv ON vv.vehicle_id = v.vehicle_id WHERE v.owner_id = :owner_id AND (vv.verification_status IS NULL OR vv.verification_status = "Pending")');
            $pendingVehicleStmt->execute(['owner_id' => $ownerId]);
            $stats['verification_pending'] = (int) $pendingVehicleStmt->fetchColumn();

            $pendingRequestStmt = $pdo->prepare('SELECT COUNT(*) AS count FROM Bookings b JOIN Vehicles v ON v.vehicle_id = b.vehicle_id WHERE v.owner_id = :owner_id AND b.booking_status = "Pending"');
            $pendingRequestStmt->execute(['owner_id' => $ownerId]);
            $stats['pending_requests'] = (int) $pendingRequestStmt->fetchColumn();

            $activeRentalStmt = $pdo->prepare('SELECT COUNT(*) AS count FROM Bookings b JOIN Vehicles v ON v.vehicle_id = b.vehicle_id WHERE v.owner_id = :owner_id AND b.booking_status = "Active"');
            $activeRentalStmt->execute(['owner_id' => $ownerId]);
            $stats['active_rentals'] = (int) $activeRentalStmt->fetchColumn();

            $balanceStmt = $pdo->prepare('SELECT COALESCE(earnings_balance, 0) FROM Users WHERE user_id = :owner_id LIMIT 1');
            $balanceStmt->execute(['owner_id' => $ownerId]);
            $stats['available_balance'] = (float) $balanceStmt->fetchColumn();

            $revenueStmt = $pdo->prepare('SELECT COALESCE(SUM(t.total_price), 0) FROM Transactions t JOIN Bookings b ON b.booking_id = t.booking_id JOIN Vehicles v ON v.vehicle_id = b.vehicle_id WHERE v.owner_id = :owner_id AND t.payment_status = "Paid"');
            $revenueStmt->execute(['owner_id' => $ownerId]);
            $stats['monthly_revenue'] = (float) $revenueStmt->fetchColumn();

            $ratingStmt = $pdo->prepare('SELECT COALESCE(AVG(r.rating_score), 0) FROM Reviews r JOIN Bookings b ON b.booking_id = r.booking_id JOIN Vehicles v ON v.vehicle_id = b.vehicle_id WHERE v.owner_id = :owner_id');
            $ratingStmt->execute(['owner_id' => $ownerId]);
            $stats['avg_rating'] = (float) $ratingStmt->fetchColumn();

            $requestsStmt = $pdo->prepare('SELECT b.booking_id, v.vehicle_id, v.make, v.model, v.fuel_type, up.full_name AS customer_name, b.start_date, b.end_date, b.booking_status FROM Bookings b JOIN Vehicles v ON v.vehicle_id = b.vehicle_id JOIN Users cu ON cu.user_id = b.customer_id LEFT JOIN User_Profiles up ON up.user_id = cu.user_id WHERE v.owner_id = :owner_id ORDER BY b.booking_id DESC LIMIT 5');
            $requestsStmt->execute(['owner_id' => $ownerId]);
            $recentRequests = $requestsStmt->fetchAll();

            $escrowStmt = $pdo->prepare('SELECT t.total_price, b.booking_id, b.end_date, t.payment_status FROM Transactions t JOIN Bookings b ON b.booking_id = t.booking_id JOIN Vehicles v ON v.vehicle_id = b.vehicle_id WHERE v.owner_id = :owner_id AND t.payment_status = "Escrow" ORDER BY b.end_date ASC LIMIT 3');
            $escrowStmt->execute(['owner_id' => $ownerId]);
            $escrowTracking = $escrowStmt->fetchAll();

            $vehicleQueryStmt = $pdo->prepare('SELECT vehicle_id, make, model, year FROM Vehicles WHERE owner_id = :owner_id ORDER BY vehicle_id DESC');
            $vehicleQueryStmt->execute(['owner_id' => $ownerId]);
            $ownerVehicles = $vehicleQueryStmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($ownerVehicles as $ownerVehicle) {
                $ownerVehiclePhotoCache[(int) $ownerVehicle['vehicle_id']] = srVehiclePhotoFromDatabase(
                    $pdo,
                    (int) $ownerVehicle['vehicle_id'],
                    (string) ($ownerVehicle['make'] ?? ''),
                    (string) ($ownerVehicle['model'] ?? '')
                );
            }

            $kycStmt = $pdo->prepare('SELECT document_url, document_name, document_type FROM Owner_Verification_Documents WHERE owner_id = :owner_id ORDER BY created_at DESC');
            $kycStmt->execute(['owner_id' => $ownerId]);
            while ($kycRow = $kycStmt->fetch(PDO::FETCH_ASSOC)) {
                $ownerKycDocuments[] = [
                    'document_url' => (string) ($kycRow['document_url'] ?? ''),
                    'document_name' => (string) ($kycRow['document_name'] ?? ''),
                    'document_type' => (string) ($kycRow['document_type'] ?? 'document'),
                ];
            }
        } catch (PDOException $e) {
            error_log("Owner metrics operational extraction error: " . $e->getMessage());
        }
    }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Owner Dashboard | Smart Rental Partner</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        :root {
            --brand-primary: #1b4b4b;
            --brand-accent: #facd05;
        }
        #owner-dispatch-drawer {
            transition: max-height 400ms ease-in-out, opacity 300ms ease-in-out, padding 300ms ease-in-out;
            max-height: 0;
            opacity: 0;
            overflow: hidden;
            padding-top: 0;
            padding-bottom: 0;
        }
        #owner-dispatch-drawer.active {
            max-height: 2000px;
            opacity: 1;
            padding-top: 1.25rem;
            padding-bottom: 1.25rem;
        }
    </style>
</head>
<body class="bg-[#f8fafc] text-slate-900 antialiased min-h-screen flex">

    <?php $sidebarActive = 'dashboard'; require_once __DIR__ . '/includes/owner-sidebar.php'; ?>

    <div class="flex-1 lg:ml-64 flex flex-col justify-between min-h-screen">
        
        <div>
            <header class="bg-white border-b border-slate-200 h-20 px-6 lg:px-10 flex items-center justify-between sticky top-0 z-40">
                <div>
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Partner Control Station</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Asset operation overview metrics</p>
                </div>
                
                <div class="flex items-center gap-4">
                    <div class="flex items-center gap-2 text-[10px] font-bold uppercase text-emerald-600 bg-emerald-50 border border-emerald-100 px-3 py-1 rounded-full">
                        <span class="w-1.5 h-1.5 bg-emerald-500 rounded-full animate-pulse"></span>
                        Channel Online
                    </div>
                </div>
            </header>

            <main class="p-6 lg:p-10">
                
                <!-- GPS Fleet Tracking Section -->
                <section class="mb-8">
                    <div class="bg-white rounded-2xl border border-slate-200/60 shadow-sm p-6">
                        <div class="flex items-center justify-between mb-4">
                            <div>
                                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">Live Fleet Telemetry</h3>
                                <p class="text-xs text-slate-500 mt-0.5">Real-time GPS positioning and geofence status</p>
                            </div>
                            <span class="flex items-center gap-2 text-[10px] font-bold uppercase text-emerald-600 bg-emerald-50 border border-emerald-100 px-3 py-1 rounded-full">
                                <span class="w-1.5 h-1.5 bg-emerald-500 rounded-full animate-pulse"></span>
                                GPS Active
                            </span>
                        </div>
                        <div id="gps-fleet-grid" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                            <?php
                            // Fetch GPS telemetry for owner's vehicles
                            $gpsVehicles = [];
                            if ($ownerId > 0 && !empty($ownerVehicles)) {
                                foreach ($ownerVehicles as $ov) {
                                    $gpsStmt = $pdo->prepare('SELECT current_latitude, current_longitude, geofence_violation, route_history FROM GPS_Telemetry WHERE vehicle_id = :vehicle_id LIMIT 1');
                                    $gpsStmt->execute(['vehicle_id' => $ov['vehicle_id']]);
                                    $gpsData = $gpsStmt->fetch(PDO::FETCH_ASSOC);
                                    if ($gpsData) {
                                        $gpsData['make'] = $ov['make'];
                                        $gpsData['model'] = $ov['model'];
                                        $gpsData['vehicle_id'] = $ov['vehicle_id'];
                                        $gpsVehicles[] = $gpsData;
                                    }
                                }
                            }
                            if (!empty($gpsVehicles)):
                                foreach ($gpsVehicles as $gps):
                                    $lat = $gps['current_latitude'] ?? null;
                                    $lng = $gps['current_longitude'] ?? null;
                                    $hasLocation = $lat !== null && $lng !== null;
                                    $violation = (int)($gps['geofence_violation'] ?? 0);
                            ?>
                            <div class="border border-slate-200 rounded-xl p-4 bg-slate-50/50 hover:border-slate-300 transition">
                                <div class="flex items-center justify-between mb-2">
                                    <p class="text-xs font-bold text-slate-800 uppercase"><?= htmlspecialchars($gps['make'] . ' ' . $gps['model'], ENT_QUOTES, 'UTF-8') ?></p>
                                    <span class="text-[9px] font-bold px-2 py-0.5 rounded border <?= $violation ? 'bg-rose-50 text-rose-600 border-rose-100' : 'bg-emerald-50 text-emerald-600 border-emerald-100' ?>">
                                        <?= $violation ? 'Geofence Alert' : 'Within Zone' ?>
                                    </span>
                                </div>
                                <div class="text-[11px] font-mono text-slate-600 space-y-1">
                                    <p>Lat: <span class="font-semibold"><?= $hasLocation ? number_format((float)$lat, 6) : '—' ?></span></p>
                                    <p>Lng: <span class="font-semibold"><?= $hasLocation ? number_format((float)$lng, 6) : '—' ?></span></p>
                                </div>
                                <?php if ($hasLocation): ?>
                                <a href="https://maps.google.com/?q=<?= urlencode($lat . ',' . $lng) ?>" target="_blank" class="block mt-2 text-center text-[10px] font-bold text-[#1b4b4b] border border-slate-200 rounded-lg py-1.5 hover:bg-slate-50 transition">
                                    Open in Maps
                                </a>
                                <?php endif; ?>
                            </div>
                            <?php
                                endforeach;
                            else:
                            ?>
                            <div class="col-span-full text-center py-6 text-xs text-slate-400 italic">
                                No GPS telemetry data available. Ensure vehicles have GPS hardware enabled.
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>

                <section class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-10">
                    
                    <div class="bg-white p-6 rounded-2xl border border-slate-200/60 shadow-sm relative overflow-hidden">
                        <div class="absolute top-0 left-0 w-full h-1 bg-emerald-500"></div>
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Settled Revenue</p>
                                <h3 class="text-2xl font-extrabold text-slate-900 mt-2">GHS <?= number_format($stats['monthly_revenue'], 2) ?></h3>
                            </div>
                            <div class="p-2.5 rounded-xl bg-emerald-50 text-emerald-600">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                        </div>
                        <p class="text-[10px] text-slate-400 font-medium mt-3 uppercase tracking-wide">Net platform disbursements</p>
                    </div>

                    <div class="bg-white p-6 rounded-2xl border border-slate-200/60 shadow-sm relative overflow-hidden">
                        <div class="absolute top-0 left-0 w-full h-1 bg-blue-500"></div>
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Active Rentals</p>
                                <h3 class="text-2xl font-extrabold text-slate-900 mt-2"><?= (int) $stats['active_rentals'] ?></h3>
                            </div>
                            <div class="p-2.5 rounded-xl bg-blue-50 text-blue-600">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                            </div>
                        </div>
                        <p class="text-[10px] text-slate-400 font-medium mt-3 uppercase tracking-wide">Deployed across <?= (int) $stats['active_vehicles'] ?> vehicles</p>
                    </div>

                    <a href="reviews.php" class="bg-white p-6 rounded-2xl border border-slate-200/60 shadow-sm relative overflow-hidden hover:shadow-lg hover:border-amber-200 transition cursor-pointer">
                        <div class="absolute top-0 left-0 w-full h-1 bg-amber-400"></div>
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Average Rating</p>
                                <h3 class="text-2xl font-extrabold text-slate-900 mt-2"><?= number_format($stats['avg_rating'], 1) ?> <span class="text-xs text-amber-400 font-bold">★</span></h3>
                            </div>
                            <div class="p-2.5 rounded-xl bg-amber-50 text-amber-600">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.907c.961 0 1.36 1.254.588 1.81l-3.97 2.883a1 1 0 00-.364 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.971-2.883a1 1 0 00-1.175 0l-3.97 2.883c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.364-1.118l-3.97-2.883c-.772-.556-.373-1.81.588-1.81h4.906a1 1 0 00.95-.69l1.519-4.674z"/></svg>
                            </div>
                        </div>
                        <p class="text-[10px] text-amber-600 font-semibold mt-3 uppercase tracking-wide">Elite Partner Status Secured</p>
                    </a>

                    <div class="bg-white p-6 rounded-2xl border border-slate-200/60 shadow-sm relative overflow-hidden">
                        <div class="absolute top-0 left-0 w-full h-1 bg-rose-500"></div>
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Pending Orders</p>
                                <h3 id="owner-pending-count" class="text-2xl font-extrabold text-rose-600 mt-2"><?= (int) $stats['pending_requests'] ?></h3>
                            </div>
                            <div class="p-2.5 rounded-xl bg-rose-50 text-rose-600">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            </div>
                        </div>
                        <p class="text-[10px] text-slate-400 font-medium mt-3 uppercase tracking-wide italic">Awaiting decision handler</p>
                    </div>
                </section>

                <div class="grid grid-cols-1 xl:grid-cols-12 gap-8">
                    <div id="owner-dispatch-drawer" class="hidden xl:col-span-12 mb-6 rounded-2xl border border-slate-200/70 bg-white p-5 shadow-sm">
                        <div class="flex items-center justify-between gap-3 mb-4">
                            <div>
                                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Dispatch Queue Explorer</h3>
                                <p class="text-sm text-slate-500 mt-1">Active handovers and scheduled transfers appear here without leaving the dashboard.</p>
                            </div>
                            <button type="button" data-owner-dispatch-trigger class="text-xs font-bold text-[#1b4b4b] hover:underline">Close</button>
                        </div>
                        <div id="owner-dispatch-list" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3"></div>
                    </div>
                    
                    <div class="xl:col-span-8 space-y-8">
                        <div>
                            <div class="flex items-center justify-between mb-4">
                                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500">Recent Booking Schedules</h2>
                                <a href="#" data-owner-dispatch-trigger class="text-xs font-bold text-[#1b4b4b] hover:underline">View Dispatch Queue &rarr;</a>
                            </div>

                            <div class="space-y-4">
                                <?php if (!empty($recentRequests)): ?>
                                    <?php foreach ($recentRequests as $request): ?>
                                        <?php
                                            $requestVehicleId = (int) ($request['vehicle_id'] ?? 0);
                                            $requestVehiclePhoto = $ownerVehiclePhotoCache[$requestVehicleId] ?? srAsset('images/Cars/SUVs/ford-explorer.jpg');
                                        ?>
                                        <div data-owner-request-card class="bg-white p-5 rounded-xl border border-slate-200/60 shadow-sm flex flex-col sm:flex-row items-center gap-5 hover:border-slate-300 transition">
                                            <div class="w-16 h-16 bg-slate-50 border border-slate-100 rounded-xl overflow-hidden shrink-0 flex items-center justify-center text-slate-400">
                                                <img src="<?= htmlspecialchars($requestVehiclePhoto, ENT_QUOTES, 'UTF-8'); ?>" alt="Vehicle" class="w-full h-full object-cover" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                                <svg class="w-8 h-8 hidden" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.129-.504 1.129-1.125V11.25c0-.446-.13-.863-.353-1.214l-1.35-2.026a1.125 1.125 0 00-.936-.51H9.075a1.125 1.125 0 00-.936.51l-1.35 2.026c-.223.351-.353.768-.353 1.214v1.575m4.125 5.4h5.625c.621 0 1.125-.504 1.125-1.125v-1.575M8.25 14.25h11.25m-11.25 0V11.25c0-.621.504-1.125 1.125-1.125h8.25c.621 0 1.125.504 1.125 1.125v3M5.25 14.25h3m11.25 0h-3"/></svg>
                                            </div>
                                            <div class="flex-grow min-w-0 w-full">
                                                <div class="flex justify-between items-start gap-2">
                                                    <h4 class="text-sm font-bold text-slate-800 truncate uppercase"><?= htmlspecialchars($request['make'] . ' ' . $request['model'], ENT_QUOTES, 'UTF-8') ?></h4>
                                                    <?php 
                                                        $statusStyle = 'bg-slate-50 text-slate-600 border-slate-200';
                                                        if($request['booking_status'] === 'Pending') $statusStyle = 'bg-rose-50 text-rose-600 border-rose-100';
                                                        if($request['booking_status'] === 'Active') $statusStyle = 'bg-blue-50 text-blue-600 border-blue-100';
                                                        if($request['booking_status'] === 'Confirmed') $statusStyle = 'bg-emerald-50 text-emerald-600 border-emerald-100';
                                                    ?>
                                                    <span data-owner-status-badge class="text-[10px] font-bold px-2.5 py-0.5 rounded-full border <?= $statusStyle ?>"><?= htmlspecialchars($request['booking_status'], ENT_QUOTES, 'UTF-8') ?></span>
                                                </div>
                                                <p class="text-[11px] font-medium text-slate-400 uppercase tracking-wide mt-0.5">Renter: <?= htmlspecialchars($request['customer_name'] ?? 'Verified Client', ENT_QUOTES, 'UTF-8') ?></p>
                                                
                                                <div class="flex items-center gap-4 mt-2.5 text-xs text-slate-600 font-medium">
                                                    <div class="flex items-center gap-1">
                                                        <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                                        <span><?= htmlspecialchars(date('M d, Y', strtotime($request['start_date'])) . ' - ' . date('M d, Y', strtotime($request['end_date'])), ENT_QUOTES, 'UTF-8') ?></span>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="shrink-0 w-full sm:w-auto mt-2 sm:mt-0 flex flex-col gap-2">
                                                <a href="request.php" class="block text-center px-4 py-2 border border-slate-200 hover:border-[#1b4b4b] text-xs font-bold text-slate-600 hover:text-[#1b4b4b] rounded-xl transition bg-white shadow-sm">Manage</a>
                                                <?php if ((string) $request['booking_status'] === 'Pending'): ?>
                                                    <form class="contents" method="POST">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('owner-booking-action'), ENT_QUOTES, 'UTF-8'); ?>">
                                                        <input type="hidden" name="booking_id" value="<?= (int) $request['booking_id'] ?>">
                                                        <button type="button" value="accept" data-owner-booking-action class="block text-center px-4 py-2 bg-[#1b4b4b] text-white text-xs font-bold rounded-xl hover:bg-slate-800 transition shadow-sm w-full">Approve Now</button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="bg-white p-8 rounded-xl border border-dashed border-slate-200 text-center text-xs font-medium text-slate-400 tracking-wide">
                                        No recent booking activities registered on this partner node.
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div>
                            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-4">Fleet Allocation Ratios</h2>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div class="bg-white p-5 rounded-xl border border-slate-200/60 shadow-sm flex items-center gap-4">
                                    <div class="w-10 h-10 bg-emerald-50 text-emerald-600 rounded-xl flex items-center justify-center text-sm font-extrabold border border-emerald-100">
                                        <?= sprintf("%02d", $stats['active_vehicles']) ?>
                                    </div>
                                    <div>
                                        <p class="text-xs font-bold text-slate-800 uppercase">Operational Inventory</p>
                                        <p class="text-[11px] text-slate-400 mt-0.5">Active inside vehicle listing streams</p>
                                    </div>
                                </div>
                                <div class="bg-white p-5 rounded-xl border border-slate-200/60 shadow-sm flex items-center gap-4">
                                    <div class="w-10 h-10 bg-amber-50 text-amber-600 rounded-xl flex items-center justify-center text-sm font-extrabold border border-amber-100">
                                        <?= sprintf("%02d", $stats['verification_pending']) ?>
                                    </div>
                                    <div>
                                        <p class="text-xs font-bold text-slate-800 uppercase">Verification Queue</p>
                                        <p class="text-[11px] text-slate-400 mt-0.5">Awaiting regulatory clearance checks</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="xl:col-span-4 space-y-8">
                        
                        <div class="bg-white p-6 rounded-2xl border border-slate-200/60 shadow-sm">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-4">Escrow Protection Ledger</h3>
                            <div class="space-y-4">
                                <?php if (!empty($escrowTracking)): ?>
                                    <?php foreach ($escrowTracking as $escrow): ?>
                                        <div class="flex justify-between items-center pb-3 border-b border-slate-100 last:border-none last:pb-0">
                                            <div>
                                                <p class="text-xs font-bold text-slate-800">GHS <?= number_format($escrow['total_price'], 2) ?></p>
                                                <p class="text-[9px] text-slate-400 font-bold uppercase tracking-wide mt-0.5">Order Ref #SR-<?= (int)$escrow['booking_id'] ?></p>
                                            </div>
                                            <span class="text-[9px] font-bold px-2 py-0.5 rounded-md bg-amber-50 text-amber-600 border border-amber-100 uppercase">Escrow Hold</span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p class="text-xs font-medium text-slate-400 italic py-2">No dynamic funds locked in escrow.</p>
                                <?php endif; ?>
                            </div>
                            <a href="payrev.php" class="block w-full mt-4 pt-3 border-t border-slate-100 text-[10px] font-bold text-slate-400 uppercase hover:text-[#1b4b4b] text-center transition">Open Accounting Center</a>
                        </div>

                        <div class="bg-[#1b4b4b] rounded-2xl p-6 text-white border border-teal-950/40 shadow-sm relative overflow-hidden">
                            <div class="absolute right-0 bottom-0 translate-x-4 translate-y-4 text-white/5 font-black text-7xl select-none pointer-events-none">24/7</div>
                            <h4 class="text-xs font-extrabold uppercase tracking-wider text-[#facd05] mb-2">Partner Compliance Vault</h4>
                            <p class="text-xs text-teal-100/80 mb-5 leading-relaxed">Encountering complications with a vehicle handover or client settlement dispute? Access our support network instantly.</p>
                            <a href="support&faq.php" class="block w-full text-center bg-white/10 hover:bg-white/15 border border-white/10 py-2.5 rounded-xl font-bold text-xs uppercase tracking-wider transition">Initiate Mediation Ticket</a>
                        </div>

                        <?php if (!empty($ownerKycDocuments)): ?>
                        <div class="bg-white p-6 rounded-2xl border border-slate-200/60 shadow-sm">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-4">Identity Verification</h3>
                            <div class="space-y-2">
                                <?php foreach ($ownerKycDocuments as $kycDoc): ?>
                                    <?php
                                        $docUrl = !empty($kycDoc['document_url']) ? $kycDoc['document_url'] : $kycDoc['document_name'];
                                        $normalizedDocUrl = ltrim(str_replace('\\', '/', $docUrl), '/');
                                        if ($normalizedDocUrl === '') {
                                            $normalizedDocUrl = 'uploads/kyc/' . basename($docUrl);
                                        }
                                        $serveUrl = '../serve-document.php?file=' . urlencode($normalizedDocUrl);
                                    ?>
                                    <a href="<?= htmlspecialchars($serveUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="flex items-center gap-3 p-3 rounded-xl border border-slate-200 hover:border-[#1b4b4b] hover:bg-slate-50 transition">
                                        <div class="w-10 h-10 bg-amber-50 text-amber-600 rounded-lg flex items-center justify-center shrink-0">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h2.25c.621 0 1.125-.504 1.125-1.125V11.25a1.125 1.125 0 011.125-1.125H12m4.5 0h2.25c.621 0 1.125.504 1.125 1.125v2.25m0 0h-2.25m2.25 0v2.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125v-2.25"/></svg>
                                        </div>
                                        <div class="min-w-0 flex-grow">
                                            <p class="text-xs font-bold text-slate-800 truncate"><?= htmlspecialchars($kycDoc['document_type'] ?? 'Document', ENT_QUOTES, 'UTF-8'); ?></p>
                                            <p class="text-[10px] text-slate-400 truncate"><?= htmlspecialchars(basename($normalizedDocUrl), ENT_QUOTES, 'UTF-8'); ?></p>
                                        </div>
                                        <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/></svg>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>

                        <div class="bg-[#facd05] rounded-2xl p-6 text-[#1b4b4b] border border-amber-400/40 shadow-sm relative overflow-hidden">
                            <p class="text-[10px] font-bold uppercase tracking-wider opacity-60">System Growth Optimization</p>
                            <p class="text-xs font-bold leading-relaxed italic mt-2">"High mobility density detected across commercial hubs. Expanding listings for mid-size fuel-efficient configurations yields maximal dynamic utilization targets."</p>
                        </div>

                    </div>
                </div>
            </main>
        </div>

        <footer class="bg-white border-t border-slate-200 h-16 flex items-center px-6 lg:px-10">
            <div class="w-full flex flex-col md:flex-row justify-between items-center gap-2 text-center md:text-left">
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">&copy; 2026 Smart Rental Trust Network • Institutional Governance Node</p>
                <div class="flex gap-4 text-[10px] font-bold text-slate-400 uppercase tracking-wide">
                    <a href="#" class="hover:text-[#1b4b4b] transition">Terms</a>
                    <a href="#" class="hover:text-[#1b4b4b] transition">Insurance Core</a>
                </div>
            </div>
        </footer>
    </div>
    
    <script src="js/owner-app.js"></script>
    <script src="js/owner-ui.js"></script>
</body>
</html>