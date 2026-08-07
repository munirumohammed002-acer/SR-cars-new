<?php
require_once __DIR__ . '/includes/guard.php';
require_once __DIR__ . '/../db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/security.php';

$ownerId = (int) ($_SESSION['owner_id'] ?? 0);
$owner_error = $_SESSION['owner_error'] ?? '';
$owner_success = $_SESSION['owner_success'] ?? '';
unset($_SESSION['owner_error'], $_SESSION['owner_success']);

$statusFilter = isset($_GET['status']) && in_array($_GET['status'], ['Open', 'Under_Review', 'Owner_Responded', 'Resolved', 'Rejected'], true) ? $_GET['status'] : '';

// Handle owner response to a claim
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_claim_response'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-disputes')) {
        $_SESSION['owner_error'] = 'Security check failed. Please try again.';
        header('Location: disputes.php' . ($statusFilter ? '?status=' . $statusFilter : ''));
        exit;
    }
    $claimId = (int) ($_POST['claim_id'] ?? 0);
    $ownerResponse = trim($_POST['owner_response'] ?? '');

    if ($ownerId > 0 && $claimId > 0 && $ownerResponse !== '') {
        try {
            $claimCheck = $pdo->prepare(
                'SELECT c.claim_id FROM Claims c WHERE c.claim_id = :claim_id AND c.owner_id = :owner_id LIMIT 1'
            );
            $claimCheck->execute(['claim_id' => $claimId, 'owner_id' => $ownerId]);

            if ($claimCheck->fetch()) {
                $updateStmt = $pdo->prepare(
                    'UPDATE Claims SET owner_response = :owner_response, claim_status = :status WHERE claim_id = :claim_id'
                );
                $updateStmt->execute([
                    'owner_response' => $ownerResponse,
                    'status' => 'Owner_Responded',
                    'claim_id' => $claimId,
                ]);
                $_SESSION['owner_success'] = 'Your response to the claim has been submitted.';
            } else {
                $_SESSION['owner_error'] = 'That claim does not belong to your account.';
            }
        } catch (PDOException $e) {
            error_log('Claim response submission failed: ' . $e->getMessage());
            $_SESSION['owner_error'] = 'We could not submit your response right now.';
        }
    } else {
        $_SESSION['owner_error'] = 'Please provide a response to the claim.';
    }

    header('Location: disputes.php' . ($statusFilter ? '?status=' . $statusFilter : ''));
    exit;
}

$claims = [];
$stats = ['total_open' => 0, 'total_responded' => 0, 'total_resolved' => 0, 'at_risk_amount' => 0];

if ($ownerId > 0) {
    try {
        // Get claims statistics
        $statsStmt = $pdo->prepare(
            'SELECT 
                SUM(CASE WHEN claim_status IN ("Open", "Under_Review") THEN 1 ELSE 0 END) as total_open,
                SUM(CASE WHEN claim_status = "Owner_Responded" THEN 1 ELSE 0 END) as total_responded,
                SUM(CASE WHEN claim_status IN ("Resolved", "Rejected") THEN 1 ELSE 0 END) as total_resolved,
                COALESCE(SUM(CASE WHEN claim_status IN ("Open", "Under_Review") THEN claim_amount ELSE 0 END), 0) as at_risk_amount
             FROM Claims WHERE owner_id = :owner_id'
        );
        $statsStmt->execute(['owner_id' => $ownerId]);
        $statsRow = $statsStmt->fetch();
        if ($statsRow) {
            $stats = [
                'total_open' => (int) ($statsRow['total_open'] ?? 0),
                'total_responded' => (int) ($statsRow['total_responded'] ?? 0),
                'total_resolved' => (int) ($statsRow['total_resolved'] ?? 0),
                'at_risk_amount' => (float) ($statsRow['at_risk_amount'] ?? 0),
            ];
        }

        // Get claims with optional status filter
        $query = 'SELECT c.claim_id, c.booking_id, c.claim_type, c.claim_amount, c.claim_description, c.owner_response, c.claim_status, c.created_at, c.resolved_at, b.start_date, b.end_date, v.make, v.model, v.vin, cu.email AS customer_email, up.full_name AS customer_name FROM Claims c JOIN Bookings b ON b.booking_id = c.booking_id JOIN Vehicles v ON v.vehicle_id = b.vehicle_id JOIN Users cu ON cu.user_id = c.customer_id LEFT JOIN User_Profiles up ON up.user_id = cu.user_id WHERE c.owner_id = :owner_id';
        
        $params = ['owner_id' => $ownerId];
        
        if ($statusFilter !== '') {
            $query .= ' AND c.claim_status = :status';
            $params['status'] = $statusFilter;
        }
        
        $query .= ' ORDER BY c.created_at DESC';
        
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        $claims = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Claims fetching failed: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Disputes & Claims | Smart Rental Partner</title>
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

    <?php $sidebarActive = 'disputes'; require_once __DIR__ . '/includes/owner-sidebar.php'; ?>

    <!-- Content Workspace -->
    <div class="flex-grow lg:ml-64 min-h-screen flex flex-col justify-between">
        
        <div>
            <!-- Desktop Header -->
            <header class="bg-white border-b border-slate-200 h-20 px-6 lg:px-12 flex items-center justify-between sticky top-0 z-40 shadow-sm">
                <div>
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Disputes & Claims Management</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Respond to damage claims and track dispute resolution</p>
                </div>
                <div class="flex items-center gap-6">
                    <div class="flex items-center gap-2 text-[10px] font-bold uppercase text-emerald-600 bg-emerald-50 border border-emerald-100 px-3 py-1 rounded-full">
                        <span class="w-1.5 h-1.5 bg-emerald-500 rounded-full animate-pulse"></span>
                        Channel Online
                    </div>
                </div>
            </header>

            <!-- Mobile Header -->
            <header class="flex lg:hidden items-center justify-between p-4 bg-white border-b border-slate-200 sticky top-0 z-40 shadow-sm">
                <div>
                    <h1 class="text-lg font-extrabold uppercase tracking-tight text-[#1b4b4b]">Smart<span class="text-[#facd05]">Rental</span></h1>
                    <p class="text-[8px] font-bold opacity-60 tracking-wider">DISPUTES & CLAIMS</p>
                </div>
                <div class="flex items-center gap-3">
                    <a href="logout.php" class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition" title="Sign Out">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                    </a>
                </div>
            </header>

            <main class="p-6 lg:p-12">
                
                <!-- Notifications -->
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

                <!-- Title -->
                <header class="mb-10">
                    <h2 class="text-2xl font-extrabold text-slate-900 uppercase tracking-tight">Disputes & Claims</h2>
                    <p class="text-slate-500 text-sm font-medium mt-1">Respond to customer damage claims and manage dispute resolution.</p>
                </header>

                <!-- Stats Cards -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-10">
                    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
                        <p class="text-[10px] font-bold uppercase text-slate-400 tracking-wider mb-2">Open Claims</p>
                        <p class="text-3xl font-extrabold text-rose-600"><?= $stats['total_open'] ?></p>
                        <p class="text-xs text-slate-500 mt-2">Awaiting response</p>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
                        <p class="text-[10px] font-bold uppercase text-slate-400 tracking-wider mb-2">At-Risk Amount</p>
                        <p class="text-3xl font-extrabold text-[#1b4b4b]">GHS <?= number_format($stats['at_risk_amount'], 0) ?></p>
                        <p class="text-xs text-slate-500 mt-2">Pending resolution</p>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
                        <p class="text-[10px] font-bold uppercase text-slate-400 tracking-wider mb-2">Your Responses</p>
                        <p class="text-3xl font-extrabold text-blue-600"><?= $stats['total_responded'] ?></p>
                        <p class="text-xs text-slate-500 mt-2">Claims responded to</p>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
                        <p class="text-[10px] font-bold uppercase text-slate-400 tracking-wider mb-2">Resolved</p>
                        <p class="text-3xl font-extrabold text-emerald-600"><?= $stats['total_resolved'] ?></p>
                        <p class="text-xs text-slate-500 mt-2">Closed claims</p>
                    </div>
                </div>

                <!-- Filters -->
                <div class="mb-8 flex gap-2 flex-wrap">
                    <a href="disputes.php" class="px-4 py-2 rounded-lg font-bold text-xs uppercase tracking-wider transition <?= $statusFilter === '' ? 'bg-[#1b4b4b] text-white' : 'bg-white border border-slate-200 text-slate-700 hover:border-slate-300' ?>">All Claims</a>
                    <a href="disputes.php?status=Open" class="px-4 py-2 rounded-lg font-bold text-xs uppercase tracking-wider transition <?= $statusFilter === 'Open' ? 'bg-rose-600 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:border-slate-300' ?>">Open</a>
                    <a href="disputes.php?status=Under_Review" class="px-4 py-2 rounded-lg font-bold text-xs uppercase tracking-wider transition <?= $statusFilter === 'Under_Review' ? 'bg-amber-600 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:border-slate-300' ?>">Under Review</a>
                    <a href="disputes.php?status=Owner_Responded" class="px-4 py-2 rounded-lg font-bold text-xs uppercase tracking-wider transition <?= $statusFilter === 'Owner_Responded' ? 'bg-blue-600 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:border-slate-300' ?>">Responded</a>
                    <a href="disputes.php?status=Resolved" class="px-4 py-2 rounded-lg font-bold text-xs uppercase tracking-wider transition <?= $statusFilter === 'Resolved' ? 'bg-emerald-600 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:border-slate-300' ?>">Resolved</a>
                </div>

                <!-- Claims List -->
                <div class="space-y-6">
                    <?php if (!empty($claims)): ?>
                        <?php foreach ($claims as $claim): ?>
                            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                                <!-- Claim Header -->
                                <div class="bg-gradient-to-r from-slate-50 to-white p-6 border-b border-slate-200">
                                    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-4">
                                        <div>
                                            <h3 class="text-sm font-bold text-slate-900 uppercase">Booking #<?= (int)$claim['booking_id'] ?> - <?= htmlspecialchars($claim['make'] . ' ' . $claim['model'], ENT_QUOTES, 'UTF-8') ?></h3>
                                            <p class="text-[11px] text-slate-500 mt-1">Customer: <?= htmlspecialchars($claim['customer_name'] ?? 'Customer', ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars(date('M d, Y', strtotime($claim['created_at'])), ENT_QUOTES, 'UTF-8') ?></p>
                                        </div>
                                        <?php 
                                            $statusColor = 'bg-slate-50 text-slate-600 border-slate-100';
                                            if ($claim['claim_status'] === 'Open') $statusColor = 'bg-rose-50 text-rose-600 border-rose-100';
                                            if ($claim['claim_status'] === 'Under_Review') $statusColor = 'bg-amber-50 text-amber-600 border-amber-100';
                                            if ($claim['claim_status'] === 'Owner_Responded') $statusColor = 'bg-blue-50 text-blue-600 border-blue-100';
                                            if ($claim['claim_status'] === 'Resolved') $statusColor = 'bg-emerald-50 text-emerald-600 border-emerald-100';
                                        ?>
                                        <span class="text-[10px] font-bold px-3 py-1.5 rounded-full border <?= $statusColor ?> uppercase tracking-wider"><?= str_replace('_', ' ', htmlspecialchars($claim['claim_status'], ENT_QUOTES, 'UTF-8')) ?></span>
                                    </div>
                                    <div class="flex gap-6 text-[10px] font-semibold text-slate-600">
                                        <div>Rental: <?= htmlspecialchars(date('M d', strtotime($claim['start_date'])) . ' - ' . date('M d, Y', strtotime($claim['end_date'])), ENT_QUOTES, 'UTF-8') ?></div>
                                        <div>VIN: <?= htmlspecialchars($claim['vin'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="font-bold text-[#1b4b4b]">Claim Amount: GHS <?= number_format((float)$claim['claim_amount'], 2) ?></div>
                                    </div>
                                </div>

                                <!-- Claim Details -->
                                <div class="p-6 space-y-6">
                                    <!-- Claim Description -->
                                    <div>
                                        <p class="text-[10px] font-bold uppercase text-slate-400 tracking-wider mb-2">Claim Type: <span class="text-slate-900"><?= htmlspecialchars($claim['claim_type'], ENT_QUOTES, 'UTF-8') ?></span></p>
                                        <div class="bg-slate-50 rounded-lg p-4 border border-slate-100">
                                            <p class="text-sm text-slate-700"><?= htmlspecialchars($claim['claim_description'], ENT_QUOTES, 'UTF-8') ?></p>
                                        </div>
                                    </div>

                                    <!-- Owner Response Form (if status allows) -->
                                    <?php if (in_array($claim['claim_status'], ['Open', 'Under_Review'])): ?>
                                        <div class="bg-blue-50 border border-blue-200 rounded-lg p-6">
                                            <h4 class="text-sm font-bold text-slate-900 mb-4 uppercase">Respond to This Claim</h4>
                                            <form method="POST" enctype="multipart/form-data" class="space-y-4">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('owner-disputes'), ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="claim_id" value="<?= (int)$claim['claim_id'] ?>">
                                                
                                                <div>
                                                    <label class="block text-xs font-bold uppercase text-slate-700 mb-2">Your Response</label>
                                                    <textarea name="owner_response" placeholder="Explain your position, provide evidence, or refute the claim..." rows="4" class="w-full px-4 py-3 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-[#1b4b4b]" required></textarea>
                                                </div>

                                                <div>
                                                    <label class="block text-xs font-bold uppercase text-slate-700 mb-3">📸 Supporting Evidence Photos (Optional)</label>
                                                    <div class="relative border-2 border-dashed border-slate-300 rounded-lg p-4 text-center hover:border-blue-400 transition cursor-pointer" onclick="document.getElementById('evidencePhotos_<?= (int)$claim['claim_id'] ?>').click()">
                                                        <input type="file" id="evidencePhotos_<?= (int)$claim['claim_id'] ?>" name="evidence_photos[]" multiple accept="image/jpeg,image/png,image/webp" class="hidden" onchange="updateEvidenceCount(this, <?= (int)$claim['claim_id'] ?>)">
                                                        <svg class="w-6 h-6 mx-auto text-slate-400 mb-2" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                                        <p class="text-xs font-bold text-slate-600">Click to upload photos</p>
                                                        <p id="evidenceCount_<?= (int)$claim['claim_id'] ?>" class="text-[10px] text-slate-400 mt-1"></p>
                                                    </div>
                                                </div>

                                                <button type="submit" name="submit_claim_response" class="w-full px-4 py-3 bg-[#1b4b4b] text-white rounded-lg font-bold text-xs uppercase tracking-wider hover:bg-slate-800 transition shadow-sm">Submit Response</button>
                                            </form>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Owner Response Display -->
                                    <?php if (!empty($claim['owner_response'])): ?>
                                        <div class="bg-emerald-50 border border-emerald-200 rounded-lg p-4">
                                            <p class="text-[10px] font-bold uppercase text-emerald-700 tracking-wider mb-2">Your Response</p>
                                            <p class="text-sm text-slate-700"><?= htmlspecialchars($claim['owner_response'], ENT_QUOTES, 'UTF-8') ?></p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="bg-white rounded-xl border border-dashed border-slate-200 p-12 text-center">
                            <div class="text-5xl mb-4">✓</div>
                            <h3 class="text-lg font-bold text-slate-800 mb-2">No claims found</h3>
                            <p class="text-slate-500">Great news! You don't have any disputes or damage claims <?= $statusFilter ? 'with this status' : 'at this time' ?>.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </main>
        </div>

        <!-- Footer -->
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

    <script src="js/owner-app.js"></script>
    <script src="js/owner-ui.js"></script>
    <script>
        function updateEvidenceCount(input, claimId) {
            const count = input.files.length;
            const countEl = document.getElementById(`evidenceCount_${claimId}`);
            if (count > 0) {
                countEl.textContent = `✓ ${count} photo${count !== 1 ? 's' : ''} selected`;
                countEl.className = `text-[10px] text-emerald-600 mt-1 font-semibold`;
            } else {
                countEl.textContent = '';
            }
        }
    </script>
</body>
</html>
