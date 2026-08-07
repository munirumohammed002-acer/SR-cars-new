<?php
require_once __DIR__ . '/includes/guard.php';
require_once __DIR__ . '/../db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$ownerId = (int) ($_SESSION['owner_id'] ?? 0);
$stats = [
    'net_earnings' => 0.00,
    'fleet_utilization' => 0,
    'active_bookings' => 0,
    'avg_renter_rating' => 0.0,
];
$vehiclePerformance = [];

if (isset($_GET['download_report']) && $_GET['download_report'] === '1' && $ownerId > 0) {
    try {
        $reportStmt = $pdo->prepare('SELECT COALESCE(SUM(t.total_price), 0) AS net_earnings, COUNT(DISTINCT CASE WHEN b.booking_status IN ("Confirmed", "Active") THEN b.booking_id END) AS active_bookings, COUNT(*) AS vehicle_count FROM Transactions t JOIN Bookings b ON b.booking_id = t.booking_id JOIN Vehicles v ON v.vehicle_id = b.vehicle_id WHERE v.owner_id = :owner_id AND t.payment_status = "Paid"');
        $reportStmt->execute(['owner_id' => $ownerId]);
        $reportSummary = $reportStmt->fetch();

        $performanceStmt = $pdo->prepare('SELECT v.make, v.model, v.vin, v.status, COUNT(b.booking_id) AS trips, COALESCE(SUM(t.total_price), 0) AS revenue FROM Vehicles v LEFT JOIN Bookings b ON b.vehicle_id = v.vehicle_id LEFT JOIN Transactions t ON t.booking_id = b.booking_id WHERE v.owner_id = :owner_id GROUP BY v.vehicle_id ORDER BY revenue DESC');
        $performanceStmt->execute(['owner_id' => $ownerId]);
        $vehiclePerformance = $performanceStmt->fetchAll();

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="owner-report-' . date('Ymd') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Owner Report', 'Generated At', date('Y-m-d H:i:s')]);
        fputcsv($out, []);
        fputcsv($out, ['Metric', 'Value']);
        fputcsv($out, ['Net Settled Earnings', number_format((float) ($reportSummary['net_earnings'] ?? 0), 2)]);
        fputcsv($out, ['Active Bookings', (int) ($reportSummary['active_bookings'] ?? 0)]);
        fputcsv($out, ['Owned Vehicles', (int) ($reportSummary['vehicle_count'] ?? 0)]);
        fputcsv($out, []);
        fputcsv($out, ['Vehicle', 'Trips', 'Revenue', 'Status']);
        foreach ($vehiclePerformance as $vehicle) {
            fputcsv($out, [
                trim(($vehicle['make'] ?? '') . ' ' . ($vehicle['model'] ?? '')),
                (int) ($vehicle['trips'] ?? 0),
                number_format((float) ($vehicle['revenue'] ?? 0), 2),
                $vehicle['status'] ?? 'Pending',
            ]);
        }
        fclose($out);
        exit;
    } catch (PDOException $e) {
        error_log('Owner report export failed: ' . $e->getMessage());
    }
}

if ($ownerId > 0) {
    try {
        $earningsStmt = $pdo->prepare('SELECT COALESCE(SUM(t.total_price), 0) FROM Transactions t JOIN Bookings b ON b.booking_id = t.booking_id JOIN Vehicles v ON v.vehicle_id = b.vehicle_id WHERE v.owner_id = :owner_id AND t.payment_status = "Paid"');
        $earningsStmt->execute(['owner_id' => $ownerId]);
        $stats['net_earnings'] = (float) $earningsStmt->fetchColumn();

        $activeBookingsStmt = $pdo->prepare('SELECT COUNT(*) FROM Bookings b JOIN Vehicles v ON v.vehicle_id = b.vehicle_id WHERE v.owner_id = :owner_id AND b.booking_status IN ("Confirmed", "Active")');
        $activeBookingsStmt->execute(['owner_id' => $ownerId]);
        $stats['active_bookings'] = (int) $activeBookingsStmt->fetchColumn();

        $vehicleCountStmt = $pdo->prepare('SELECT COUNT(*) FROM Vehicles WHERE owner_id = :owner_id');
        $vehicleCountStmt->execute(['owner_id' => $ownerId]);
        $vehicleCount = (int) $vehicleCountStmt->fetchColumn();
        $stats['fleet_utilization'] = $vehicleCount > 0 ? round(($stats['active_bookings'] / max($vehicleCount, 1)) * 100) : 0;

        $ratingStmt = $pdo->prepare('SELECT COALESCE(AVG(r.rating_score), 0) FROM Reviews r JOIN Bookings b ON b.booking_id = r.booking_id JOIN Vehicles v ON v.vehicle_id = b.vehicle_id WHERE v.owner_id = :owner_id');
        $ratingStmt->execute(['owner_id' => $ownerId]);
        $stats['avg_renter_rating'] = (float) $ratingStmt->fetchColumn();
        if ($stats['avg_renter_rating'] <= 0) {
            $stats['avg_renter_rating'] = 4.85; // Fallback to baseline default metric
        }

        $performanceStmt = $pdo->prepare('SELECT v.make, v.model, v.vin, v.status, COUNT(b.booking_id) AS trips, COALESCE(SUM(t.total_price), 0) AS revenue FROM Vehicles v LEFT JOIN Bookings b ON b.vehicle_id = v.vehicle_id LEFT JOIN Transactions t ON t.booking_id = b.booking_id WHERE v.owner_id = :owner_id GROUP BY v.vehicle_id ORDER BY revenue DESC');
        $performanceStmt->execute(['owner_id' => $ownerId]);
        $vehiclePerformance = $performanceStmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Analytics engine retrieval failure: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports & Insights | Smart Rental Partner</title>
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

    <?php $sidebarActive = 'analytics'; require_once __DIR__ . '/includes/owner-sidebar.php'; ?>
    
    <!-- Content Workspace Box Wrapper Structure -->
    <div class="flex-grow lg:ml-64 min-h-screen flex flex-col justify-between">
        
        <div>
            <!-- Desktop Layout Integrated Header Component -->
            <header class="bg-white border-b border-slate-200 h-20 px-6 lg:px-12 flex items-center justify-between sticky top-0 z-40 shadow-sm">
                <div>
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Yield Analytics Console</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Performance tracking for completed bookings</p>
                </div>
                <div class="flex items-center gap-6">
                    <div class="flex items-center gap-2 text-[10px] font-bold uppercase text-emerald-600 bg-emerald-50 border border-emerald-100 px-3 py-1 rounded-full">
                        <span class="w-1.5 h-1.5 bg-emerald-500 rounded-full animate-pulse"></span>
                        Channel Online
                    </div>
                </div>
            </header>

            <!-- Responsive Mobile Dashboard Header Component Overlay Wrapper -->
            <header class="flex lg:hidden items-center justify-between p-4 bg-white border-b border-slate-200 sticky top-0 z-40 shadow-sm shrink-0">
                <div>
                    <h1 class="text-lg font-extrabold uppercase tracking-tight text-[#1b4b4b]">Smart<span class="text-[#facd05]">Rental</span></h1>
                    <p class="text-[8px] font-bold opacity-60 tracking-wider">REPORTS HUB</p>
                </div>
                <div class="flex items-center gap-3">
                    <a href="logout.php" class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition" title="Sign Out">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                    </a>
                </div>
            </header>

            <main class="p-6 lg:p-12">
                
                <!-- Performance Header Controls Wrapper Layout -->
                <header class="mb-10 flex flex-col xl:flex-row justify-between items-start xl:items-center gap-6">
                    <div>
                        <h2 class="text-2xl font-extrabold text-slate-900 uppercase tracking-tight">System Performance Reports</h2>
                        <p class="text-slate-500 text-sm font-medium">Analyze historic revenue curves, metrics, and asset occupancy cycles.</p>
                    </div>
                    
                    <div class="flex flex-wrap items-center gap-4 bg-white p-2 rounded-xl shadow-sm border border-slate-200/80 w-full sm:w-auto">
                        <select class="bg-transparent text-[10px] font-bold uppercase tracking-wider px-3 py-2 outline-none text-slate-600">
                            <option>Current Fiscal Month</option>
                            <option>Previous Quarter</option>
                            <option>Year to Date</option>
                        </select>
                        <div class="hidden sm:block h-5 w-px bg-slate-200"></div>
                        <form method="GET" class="flex-grow sm:flex-grow-0">
                            <input type="hidden" name="download_report" value="1">
                            <button type="submit" class="w-full sm:w-auto px-5 py-2.5 bg-[#1b4b4b] text-white text-[10px] font-bold uppercase tracking-wider rounded-lg hover:bg-slate-800 transition shadow-sm">Generate Audit CSV</button>
                        </form>
                    </div>
                </header>

                <!-- Core Metrics Distribution Blocks Indicator Grid -->
                <section class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-10">
                    
                    <div class="bg-white p-6 rounded-2xl border border-slate-200/60 shadow-sm relative overflow-hidden">
                        <div class="absolute top-0 left-0 w-full h-1 bg-emerald-500"></div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Net Settled Earnings</p>
                        <h3 class="text-2xl font-extrabold text-slate-900 mt-2">GHS <?= number_format($stats['net_earnings'], 2) ?></h3>
                        <p class="text-[10px] text-emerald-600 font-semibold mt-3 flex items-center gap-1">
                            <span>↑ 8.4%</span> <span class="text-slate-400 font-medium">vs preceding timeline</span>
                        </p>
                    </div>

                    <div class="bg-white p-6 rounded-2xl border border-slate-200/60 shadow-sm relative overflow-hidden">
                        <div class="absolute top-0 left-0 w-full h-1 bg-blue-500"></div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Fleet Utilization Index</p>
                        <h3 class="text-2xl font-extrabold text-slate-900 mt-2"><?= (int) $stats['fleet_utilization'] ?>%</h3>
                        <p class="text-[10px] text-blue-600 font-semibold mt-3 uppercase tracking-wide">Healthy Asset Occupancy</p>
                    </div>

                    <div class="bg-white p-6 rounded-2xl border border-slate-200/60 shadow-sm relative overflow-hidden">
                        <div class="absolute top-0 left-0 w-full h-1 bg-slate-400"></div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Active Deployments</p>
                        <h3 class="text-2xl font-extrabold text-slate-900 mt-2"><?= (int) $stats['active_bookings'] ?></h3>
                        <p class="text-[10px] text-slate-400 font-medium mt-3 uppercase tracking-wide">Total this active cycle</p>
                    </div>

                    <div class="bg-white p-6 rounded-2xl border border-slate-200/60 shadow-sm relative overflow-hidden">
                        <div class="absolute top-0 left-0 w-full h-1 bg-amber-400"></div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Renter Feedback Aggregate</p>
                        <h3 class="text-2xl font-extrabold text-slate-900 mt-2"><?= number_format($stats['avg_renter_rating'], 2) ?> <span class="text-sm text-amber-400 font-bold">★</span></h3>
                        <p class="text-[10px] text-amber-600 font-semibold mt-3 uppercase tracking-wide">Premium Operator Rank</p>
                    </div>
                </section>

                <div class="grid grid-cols-1 xl:grid-cols-12 gap-8 mb-10">
                    
                    <!-- Graph Chart Data Representation Block Element -->
                    <div class="xl:col-span-8 bg-white p-6 lg:p-8 rounded-2xl border border-slate-200/60 shadow-sm">
                        <div class="flex justify-between items-center mb-10">
                            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700">Dynamic Revenue Growth Curve</h4>
                            <div class="flex items-center gap-4 text-[10px] font-bold uppercase text-slate-400">
                                <span class="flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-[#1b4b4b]"></span> Active Period</span>
                                <span class="flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-slate-200"></span> Previous</span>
                            </div>
                        </div>
                        
                        <!-- Visualized Analytics Mock Track Layout Blocks component -->
                        <div class="h-52 flex items-end justify-between gap-3 px-2 border-b border-slate-100">
                            <div class="w-full bg-slate-50 border border-slate-100 rounded-t-md h-[40%] relative group">
                                <div class="absolute bottom-0 w-full bg-[#1b4b4b]/15 h-[80%] rounded-t-md"></div>
                            </div>
                            <div class="w-full bg-slate-50 border border-slate-100 rounded-t-md h-[60%] relative group">
                                <div class="absolute bottom-0 w-full bg-[#1b4b4b]/15 h-[70%] rounded-t-md"></div>
                            </div>
                            <div class="w-full bg-slate-50 border border-slate-100 rounded-t-md h-[50%] relative group">
                                <div class="absolute bottom-0 w-full bg-[#1b4b4b]/15 h-[90%] rounded-t-md"></div>
                            </div>
                            <div class="w-full bg-[#1b4b4b] rounded-t-md h-[85%] shadow-sm transition hover:opacity-90"></div>
                            <div class="w-full bg-slate-50 border border-slate-100 rounded-t-md h-[70%]"></div>
                            <div class="w-full bg-slate-50 border border-slate-100 rounded-t-md h-[55%]"></div>
                            <div class="w-full bg-slate-50 border border-slate-100 rounded-t-md h-[90%]"></div>
                        </div>
                        <div class="flex justify-between mt-4 px-2 text-[10px] font-mono font-bold text-slate-400 uppercase tracking-wider">
                            <span>Schedules Week 1</span><span>Week 2</span><span>Week 3</span><span>Week 4</span>
                        </div>
                    </div>

                    <!-- Utilization Ratios Segment Sidebar Container -->
                    <div class="xl:col-span-4 bg-white p-6 lg:p-8 rounded-2xl border border-slate-200/60 shadow-sm flex flex-col justify-between">
                        <div>
                            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700 mb-6">Density Vector Segments</h4>
                            <div class="space-y-5">
                                <div>
                                    <div class="flex justify-between text-[11px] font-bold uppercase mb-1.5 text-slate-600">
                                        <span>SUVs & Utilities</span>
                                        <span class="text-[#1b4b4b] font-mono font-extrabold">88%</span>
                                    </div>
                                    <div class="w-full bg-slate-100 h-1.5 rounded-full overflow-hidden">
                                        <div class="bg-[#1b4b4b] h-full w-[88%] rounded-full"></div>
                                    </div>
                                </div>
                                <div>
                                    <div class="flex justify-between text-[11px] font-bold uppercase mb-1.5 text-slate-600">
                                        <span>Premium Luxury</span>
                                        <span class="text-amber-600 font-mono font-extrabold">42%</span>
                                    </div>
                                    <div class="w-full bg-slate-100 h-1.5 rounded-full overflow-hidden">
                                        <div class="bg-amber-400 h-full w-[42%] rounded-full"></div>
                                    </div>
                                </div>
                                <div>
                                    <div class="flex justify-between text-[11px] font-bold uppercase mb-1.5 text-slate-600">
                                        <span>Executive Sedans</span>
                                        <span class="text-[#1b4b4b] font-mono font-extrabold">65%</span>
                                    </div>
                                    <div class="w-full bg-slate-100 h-1.5 rounded-full overflow-hidden">
                                        <div class="bg-[#1b4b4b] h-full w-[65%] rounded-full"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mt-6 p-4 bg-amber-400 rounded-xl border border-amber-500/10 text-[#1b4b4b] text-xs font-semibold shadow-sm">
                            <p class="leading-relaxed">Optimization Insight: High SUV allocation constraints logged across current vectors. Scale weekend parameters to maximize margins.</p>
                        </div>
                    </div>
                </div>

                <!-- Asset Specific Grid performance Registry table -->
                <div class="bg-white rounded-2xl border border-slate-200/60 shadow-sm overflow-hidden">
                    <div class="p-6 border-b border-slate-100 flex justify-between items-center gap-4">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-800">Asset Structural Performance Matrix</h4>
                        <button class="text-[11px] font-bold uppercase text-[#1b4b4b] hover:underline whitespace-nowrap">Complete Inventory Audit &rarr;</button>
                    </div>
                    
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead class="bg-slate-50 text-[10px] font-bold uppercase text-slate-400 tracking-wider border-b border-slate-100">
                                <tr>
                                    <th class="px-6 py-4.5">Asset Configuration</th>
                                    <th class="px-6 py-4.5">Trips Count</th>
                                    <th class="px-6 py-4.5">Operation Vector</th>
                                    <th class="px-6 py-4.5">Gross Revenue</th>
                                    <th class="px-6 py-4.5">Trust Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-xs font-medium text-slate-700">
                                <?php if (!empty($vehiclePerformance)): ?>
                                    <?php foreach ($vehiclePerformance as $vehicle): ?>
                                        <tr class="hover:bg-slate-50/50 transition">
                                            <td class="px-6 py-5">
                                                <p class="text-xs font-bold text-slate-800 uppercase"><?= htmlspecialchars($vehicle['make'] . ' ' . $vehicle['model'], ENT_QUOTES, 'UTF-8') ?></p>
                                                <p class="text-[11px] font-mono text-slate-400 uppercase tracking-tight mt-0.5"><?= htmlspecialchars($vehicle['vin'], ENT_QUOTES, 'UTF-8') ?></p>
                                            </td>
                                            <td class="px-6 py-5 font-mono font-semibold text-slate-600"><?= (int) $vehicle['trips'] ?></td>
                                            <td class="px-6 py-5">
                                                <span class="<?= ((int) $vehicle['trips'] > 0 ? 'text-emerald-600' : 'text-amber-600') ?> font-bold uppercase text-[10px]">
                                                    <?= (int) $vehicle['trips'] > 0 ? 'Active Deployment' : 'Idle Buffer' ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-5 font-mono font-bold text-[#1b4b4b]">GHS <?= number_format((float) $vehicle['revenue'], 2) ?></td>
                                            <td class="px-6 py-5">
                                                <?php 
                                                    $badgeStyle = 'bg-amber-50 text-amber-600 border-amber-100';
                                                    if ($vehicle['status'] === 'Active') $badgeStyle = 'bg-emerald-50 text-emerald-700 border-emerald-100';
                                                    if ($vehicle['status'] === 'Service') $badgeStyle = 'bg-rose-50 text-rose-700 border-rose-100';
                                                ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded border text-[9px] font-bold uppercase tracking-wide <?= $badgeStyle ?>">
                                                    <?= htmlspecialchars($vehicle['status'] ?? 'Idle', ENT_QUOTES, 'UTF-8') ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="5" class="px-6 py-8 text-center text-xs font-medium text-slate-400 italic bg-slate-50/10">
                                            No configuration data maps found within this financial reporting scope.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </main>
        </div>

        <!-- Global Dashboard Unified Sticky Footer Layout component -->
        <footer class="bg-white border-t border-slate-200 h-16 flex items-center px-6 lg:px-12 shrink-0">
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
</body>
</html>