<?php
require_once __DIR__ . '/includes/guard.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/notification-dispatch.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/security.php';

$owner_error = $_SESSION['owner_error'] ?? '';
$owner_success = $_SESSION['owner_success'] ?? '';
unset($_SESSION['owner_error'], $_SESSION['owner_success']);

$ownerId = (int) ($_SESSION['owner_id'] ?? 0);
$ownerName = $_SESSION['owner_name'] ?? 'Owner';
$stats = [
    'total_earnings' => 0.0,
    'pending_settlement' => 0.0,
    'released_payouts' => 0.0,
    'available_balance' => 0.0,
    'completed_rentals' => 0,
];
$paymentRows = [];
$withdrawalRows = [];
$payoutMethod = 'MOMO';
$payoutAccount = '';

function getOwnerRevenueSummary(PDO $pdo, int $ownerId): array
{
    $summaryStmt = $pdo->prepare(
        'SELECT
            COALESCE(SUM(CASE WHEN t.payment_status = "Paid" THEN t.total_price ELSE 0 END), 0) AS released_payouts,
            COALESCE(SUM(CASE WHEN t.payment_status = "Escrow" THEN t.total_price ELSE 0 END), 0) AS pending_settlement,
            COALESCE(SUM(CASE WHEN t.payment_status IN ("Paid", "Escrow") THEN t.total_price ELSE 0 END), 0) AS total_earnings,
            COUNT(DISTINCT CASE WHEN b.booking_status = "Completed" THEN b.booking_id END) AS completed_rentals
         FROM Transactions t
         JOIN Bookings b ON b.booking_id = t.booking_id
         JOIN Vehicles v ON v.vehicle_id = b.vehicle_id
         WHERE v.owner_id = :owner_id'
    );
    $summaryStmt->execute(['owner_id' => $ownerId]);
    $summary = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $withdrawalStmt = $pdo->prepare(
        'SELECT COALESCE(SUM(amount), 0) AS withdrawal_total
         FROM Owner_Withdrawals
         WHERE owner_id = :owner_id AND status IN ("Pending", "Completed")'
    );
    $withdrawalStmt->execute(['owner_id' => $ownerId]);
    $withdrawalRow = $withdrawalStmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $releasedPayouts = (float) ($summary['released_payouts'] ?? 0);
    $withdrawalTotal = (float) ($withdrawalRow['withdrawal_total'] ?? 0);

    return [
        'released_payouts' => $releasedPayouts,
        'pending_settlement' => (float) ($summary['pending_settlement'] ?? 0),
        'total_earnings' => (float) ($summary['total_earnings'] ?? 0),
        'completed_rentals' => (int) ($summary['completed_rentals'] ?? 0),
        'available_balance' => max(0.0, $releasedPayouts - $withdrawalTotal),
    ];
}

try {
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS Owner_Withdrawals (
            withdrawal_id INT AUTO_INCREMENT PRIMARY KEY,
            owner_id INT NOT NULL,
            amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            payment_method VARCHAR(50) NOT NULL DEFAULT "MOMO",
            payment_account VARCHAR(255) NOT NULL,
            status ENUM("Pending", "Completed", "Rejected") NOT NULL DEFAULT "Pending",
            requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            processed_at TIMESTAMP NULL,
            notes TEXT NULL,
            FOREIGN KEY (owner_id) REFERENCES Users(user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
} catch (PDOException $e) {
    error_log('Failed to ensure Owner_Withdrawals table exists: ' . $e->getMessage());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_withdrawal'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-withdrawal')) {
        $_SESSION['owner_error'] = 'Security check failed. Please try again.';
        header('Location: payrev.php#withdrawal-form');
        exit;
    }

    $withdrawalAmount = (float) ($_POST['withdrawal_amount'] ?? 0);
    $requestedMethod = trim($_POST['payout_method'] ?? 'MOMO');
    $requestedAccount = trim($_POST['payout_account'] ?? '');

    if ($ownerId <= 0) {
        $_SESSION['owner_error'] = 'Your owner session could not be verified.';
    } elseif ($withdrawalAmount <= 0) {
        $_SESSION['owner_error'] = 'Enter a valid withdrawal amount.';
    } elseif ($requestedAccount === '') {
        $_SESSION['owner_error'] = 'Set your payout account in your profile before requesting a withdrawal.';
    } else {
        try {
            $balanceSummary = getOwnerRevenueSummary($pdo, $ownerId);
            $currentBalance = (float) $balanceSummary['available_balance'];

            if ($withdrawalAmount > $currentBalance) {
                $_SESSION['owner_error'] = 'The requested amount exceeds your available balance.';
            } else {
                $pdo->beginTransaction();
                $reserveStmt = $pdo->prepare(
                    'UPDATE Users SET earnings_balance = COALESCE(earnings_balance, 0.00) - :amount WHERE user_id = :owner_id'
                );
                $reserveStmt->execute([
                    'amount' => $withdrawalAmount,
                    'owner_id' => $ownerId,
                ]);

                $insertStmt = $pdo->prepare(
                    'INSERT INTO Owner_Withdrawals (owner_id, amount, payment_method, payment_account, status) VALUES (:owner_id, :amount, :payment_method, :payment_account, "Pending")'
                );
                $insertStmt->execute([
                    'owner_id' => $ownerId,
                    'amount' => $withdrawalAmount,
                    'payment_method' => $requestedMethod,
                    'payment_account' => $requestedAccount,
                ]);

                $pdo->commit();

                $updatedBalance = max(0.0, $currentBalance - $withdrawalAmount);
                $syncBalanceStmt = $pdo->prepare('UPDATE Users SET earnings_balance = :balance WHERE user_id = :owner_id');
                $syncBalanceStmt->execute([
                    'balance' => $updatedBalance,
                    'owner_id' => $ownerId,
                ]);

                $notificationService = new NotificationDispatchService($pdo, []);
                $notificationService->dispatch([
                    'recipient_role' => 'Admin',
                    'title' => 'New withdrawal request',
                    'message' => 'Owner #' . $ownerId . ' requested a payout of GHS ' . number_format($withdrawalAmount, 2) . '.',
                    'notification_type' => 'Financials',
                    'channels' => ['in_app'],
                ]);

                $_SESSION['owner_success'] = 'Withdrawal request recorded successfully. It will be reviewed by an administrator before funds are released.';
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Owner withdrawal request failed: ' . $e->getMessage());
            $_SESSION['owner_error'] = 'We could not process that withdrawal request right now.';
        }
    }

    header('Location: payrev.php#withdrawal-form');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['release_payout'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-release-payout')) {
        $_SESSION['owner_error'] = 'Security check failed. Please try again.';
        header('Location: payrev.php');
        exit;
    }
    $bookingId = (int) ($_POST['booking_id'] ?? 0);
    $momoRef = trim($_POST['momo_reference'] ?? '');

    if ($ownerId > 0 && $bookingId > 0) {
        try {
            $bookingCheck = $pdo->prepare(
                'SELECT b.booking_id FROM Bookings b JOIN Vehicles v ON v.vehicle_id = b.vehicle_id WHERE b.booking_id = :booking_id AND v.owner_id = :owner_id LIMIT 1'
            );
            $bookingCheck->execute(['booking_id' => $bookingId, 'owner_id' => $ownerId]);

            if ($bookingCheck->fetch()) {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare(
                    'UPDATE Transactions SET payment_status = :payment_status, momo_transaction_ref = :momo_ref WHERE booking_id = :booking_id'
                );
                $stmt->execute([
                    'payment_status' => 'Paid',
                    'momo_ref' => $momoRef !== '' ? $momoRef : null,
                    'booking_id' => $bookingId,
                ]);
                $pdo->commit();
                $_SESSION['owner_success'] = 'Payout released successfully.';
            } else {
                $_SESSION['owner_error'] = 'That booking does not belong to your fleet.';
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Owner payout release failed: ' . $e->getMessage());
            $_SESSION['owner_error'] = 'We could not release that payout right now.';
        }
    }

    header('Location: payrev.php');
    exit;
}

if ($ownerId > 0) {
    try {
        $balanceSummary = getOwnerRevenueSummary($pdo, $ownerId);

        $stats['released_payouts'] = (float) $balanceSummary['released_payouts'];
        $stats['pending_settlement'] = (float) $balanceSummary['pending_settlement'];
        $stats['total_earnings'] = (float) $balanceSummary['total_earnings'];
        $stats['completed_rentals'] = (int) $balanceSummary['completed_rentals'];
        $stats['available_balance'] = (float) $balanceSummary['available_balance'];

        $syncBalanceStmt = $pdo->prepare('UPDATE Users SET earnings_balance = :balance WHERE user_id = :owner_id');
        $syncBalanceStmt->execute([
            'balance' => $stats['available_balance'],
            'owner_id' => $ownerId,
        ]);

        $profileStmt = $pdo->prepare('SELECT business_settings FROM User_Profiles WHERE user_id = :user_id LIMIT 1');
        $profileStmt->execute(['user_id' => $ownerId]);
        $profileRow = $profileStmt->fetch();
        $decodedSettings = [];
        if ($profileRow && is_string($profileRow['business_settings'] ?? null) && $profileRow['business_settings'] !== '') {
            $decodedSettings = json_decode($profileRow['business_settings'], true) ?: [];
        }
        $payoutMethod = $decodedSettings['payout_method'] ?? 'MOMO';
        $payoutAccount = $decodedSettings['payout_account'] ?? '';

        $withdrawalsStmt = $pdo->prepare(
            'SELECT withdrawal_id, amount, payment_method, payment_account, status, requested_at FROM Owner_Withdrawals WHERE owner_id = :owner_id ORDER BY requested_at DESC LIMIT 5'
        );
        $withdrawalsStmt->execute(['owner_id' => $ownerId]);
        $withdrawalRows = $withdrawalsStmt->fetchAll() ?: [];

        $rowsStmt = $pdo->prepare(
            'SELECT b.booking_id, b.booking_status, b.start_date, b.end_date, v.make, v.model, up.full_name AS customer_name, t.transaction_id, t.total_price, t.payment_status, t.payment_method, t.momo_transaction_ref
             FROM Transactions t
             JOIN Bookings b ON b.booking_id = t.booking_id
             JOIN Vehicles v ON v.vehicle_id = b.vehicle_id
             LEFT JOIN Users cu ON cu.user_id = b.customer_id
             LEFT JOIN User_Profiles up ON up.user_id = cu.user_id
             WHERE v.owner_id = :owner_id
             ORDER BY b.booking_id DESC'
        );
        $rowsStmt->execute(['owner_id' => $ownerId]);
        $paymentRows = $rowsStmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Revenue ledger extraction query failure: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payments & Payouts | Smart Rental Partner</title>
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

    <?php $sidebarActive = 'payments'; require_once __DIR__ . '/includes/owner-sidebar.php'; ?>

    <!-- Content Workspace Box Wrapper Structure -->
    <div class="flex-grow lg:ml-64 min-h-screen flex flex-col justify-between">
        
        <div>
            <!-- Desktop Layout Integrated Header Component -->
            <header class="bg-white border-b border-slate-200 h-20 px-6 lg:px-12 flex items-center justify-between sticky top-0 z-40 shadow-sm">
                <div>
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Financial Clearing Console</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Track escrow rows, net platform liquidity, and payout balances</p>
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
                    <p class="text-[8px] font-bold opacity-60 tracking-wider">REVENUE HUB</p>
                </div>
                <div class="flex items-center gap-3">
                    <a href="logout.php" class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition" title="Sign Out">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                    </a>
                </div>
            </header>

            <main class="p-6 lg:p-12">
                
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

                <header class="mb-10">
                    <h2 class="text-2xl font-extrabold text-slate-900 uppercase tracking-tight">Payments & Payouts</h2>
                    <p class="text-slate-500 text-sm font-medium">Track your completed settlements, rolling protection escrows, and MoMo transaction references.</p>
                </header>

                <!-- Financial Highlights Metrics Grid Section -->
                <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-6 mb-10">
                    <div class="bg-white p-6 rounded-2xl border border-slate-200/60 shadow-sm relative overflow-hidden">
                        <div class="absolute top-0 left-0 w-full h-1 bg-slate-400"></div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Aggregate Volume</p>
                        <h3 class="text-2xl font-extrabold text-slate-900">GHS <?= number_format($stats['total_earnings'], 2) ?></h3>
                        <p class="text-[10px] text-slate-400 font-medium mt-3">Gross accrued transaction volume</p>
                    </div>
                    <div class="bg-amber-50 border border-amber-200/60 p-6 rounded-2xl shadow-sm relative overflow-hidden text-[#1b4b4b]">
                        <div class="absolute top-0 left-0 w-full h-1 bg-amber-400"></div>
                        <p class="text-[10px] font-bold uppercase tracking-wider mb-2">Escrow Protected Liquidity</p>
                        <h3 class="text-2xl font-extrabold text-slate-900">GHS <?= number_format($stats['pending_settlement'], 2) ?></h3>
                        <p class="text-[10px] opacity-80 font-medium mt-3">Schedules running in safety hold states</p>
                    </div>
                    <div class="bg-amber-50 border border-amber-200/60 p-6 rounded-2xl shadow-sm relative overflow-hidden text-[#1b4b4b]">
                        <div class="absolute top-0 left-0 w-full h-1 bg-amber-400"></div>
                        <p class="text-[10px] font-bold uppercase tracking-wider mb-2">Available Balance</p>
                        <h3 class="text-2xl font-extrabold text-slate-900">GHS <?= number_format($stats['available_balance'], 2) ?></h3>
                        <p class="text-[10px] opacity-80 font-medium mt-3">Ready for payout once released by the platform</p>
                    </div>
                    <div class="bg-white p-6 rounded-2xl border border-slate-200/60 shadow-sm relative overflow-hidden">
                        <div class="absolute top-0 left-0 w-full h-1 bg-emerald-500"></div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Liquidated Payouts</p>
                        <h3 class="text-2xl font-extrabold text-emerald-600">GHS <?= number_format($stats['released_payouts'], 2) ?></h3>
                        <p class="text-[10px] text-slate-400 font-medium mt-3">Cleared into wallet across <?= (int) $stats['completed_rentals'] ?> cycles</p>
                    </div>
                </section>

                <section id="withdrawal-form" class="bg-white rounded-2xl border border-slate-200/60 shadow-sm overflow-hidden mb-8">
                    <div class="px-6 py-5 border-b border-slate-100 flex items-center justify-between">
                        <div>
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Request Withdrawal</h3>
                            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider mt-0.5">Transfer available balance to your saved payout destination</p>
                        </div>
                        <span class="inline-flex items-center gap-1.5 text-[10px] font-bold text-amber-600 uppercase tracking-wide bg-amber-50 border border-amber-100 px-2.5 py-0.5 rounded-full">
                            <span class="w-1 h-1 bg-amber-500 rounded-full"></span> Pending Review
                        </span>
                    </div>
                    <div class="p-6 grid grid-cols-1 lg:grid-cols-[1.1fr_0.9fr] gap-6">
                        <form method="POST" class="space-y-4">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('owner-withdrawal'), ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="request_withdrawal" value="1">
                            <input type="hidden" name="payout_method" value="<?= htmlspecialchars($payoutMethod, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="payout_account" value="<?= htmlspecialchars($payoutAccount, ENT_QUOTES, 'UTF-8'); ?>">
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">Amount (GHS)</label>
                                <input type="number" name="withdrawal_amount" step="0.01" min="0.01" max="<?= number_format($stats['available_balance'], 2, '.', '') ?>" class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition" placeholder="0.00" required>
                            </div>
                            <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 text-sm text-slate-600">
                                <p class="font-semibold text-slate-800">Destination</p>
                                <p class="mt-1"><?= htmlspecialchars($payoutAccount !== '' ? $payoutMethod . ' · ' . $payoutAccount : 'Set your payout account in profile first', ENT_QUOTES, 'UTF-8') ?></p>
                            </div>
                            <button type="submit" class="w-full md:w-auto bg-[#1b4b4b] text-white px-4 py-2.5 rounded-xl text-[10px] font-bold uppercase tracking-wider disabled:opacity-50 disabled:cursor-not-allowed" <?= $payoutAccount === '' ? 'disabled' : '' ?>>Request Withdrawal</button>
                        </form>
                        <div class="bg-slate-50 border border-slate-200 rounded-2xl p-5">
                            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-600">Recent Withdrawal Requests</h4>
                            <?php if (!empty($withdrawalRows)): ?>
                                <div class="mt-4 space-y-3">
                                    <?php foreach ($withdrawalRows as $withdrawal): ?>
                                        <div class="bg-white rounded-xl border border-slate-200 p-3">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="text-sm font-bold text-slate-800">GHS <?= number_format((float) ($withdrawal['amount'] ?? 0), 2) ?></span>
                                                <span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded-full border <?= ((string) ($withdrawal['status'] ?? 'Pending') === 'Completed') ? 'bg-emerald-50 text-emerald-700 border-emerald-100' : 'bg-amber-50 text-amber-700 border-amber-100' ?>"><?= htmlspecialchars($withdrawal['status'] ?? 'Pending', ENT_QUOTES, 'UTF-8') ?></span>
                                            </div>
                                            <p class="text-[11px] text-slate-500 mt-1"><?= htmlspecialchars(($withdrawal['payment_method'] ?? 'MOMO') . ' · ' . ($withdrawal['payment_account'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                                            <p class="text-[10px] text-slate-400 mt-1">Requested <?= htmlspecialchars(date('M d, Y H:i', strtotime($withdrawal['requested_at'] ?? 'now')), ENT_QUOTES, 'UTF-8') ?></p>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-sm text-slate-500 mt-4">No withdrawal requests yet.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>

                <!-- Main Activity Matrix Panel -->
                <section class="bg-white rounded-2xl border border-slate-200/60 shadow-sm overflow-hidden">
                    <div class="px-6 py-5 border-b border-slate-100 flex items-center justify-between">
                        <div>
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Dynamic Transaction Ledger</h3>
                            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider mt-0.5">Realtime execution references mapped to matching entities</p>
                        </div>
                        <span class="inline-flex items-center gap-1.5 text-[10px] font-bold text-emerald-600 uppercase tracking-wide bg-emerald-50 border border-emerald-100 px-2.5 py-0.5 rounded-full">
                            <span class="w-1 h-1 bg-emerald-500 rounded-full"></span> Ledger Synced
                        </span>
                    </div>
                    
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead class="bg-slate-50 text-[10px] font-bold uppercase text-slate-400 tracking-wider border-b border-slate-100">
                                <tr>
                                    <th class="px-6 py-4.5">Reservation Ref</th>
                                    <th class="px-6 py-4.5">Asset Mapped</th>
                                    <th class="px-6 py-4.5">Client Profile</th>
                                    <th class="px-6 py-4.5">Net Price</th>
                                    <th class="px-6 py-4.5">Clearing State</th>
                                    <th class="px-6 py-4.5">Trunk Method</th>
                                    <th class="px-6 py-4.5">Payout Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-xs font-medium text-slate-700">
                                <?php if (!empty($paymentRows)): ?>
                                    <?php foreach ($paymentRows as $row): ?>
                                        <tr class="hover:bg-slate-50/50 transition">
                                            <td class="px-6 py-5 font-mono font-bold text-slate-900">#SR-<?= (int) $row['booking_id'] ?></td>
                                            <td class="px-6 py-5 text-slate-800 uppercase font-semibold"><?= htmlspecialchars(trim(($row['make'] ?? '') . ' ' . ($row['model'] ?? '')), ENT_QUOTES, 'UTF-8') ?></td>
                                            <td class="px-6 py-5 text-slate-500"><?= htmlspecialchars($row['customer_name'] ?? 'Verified Client', ENT_QUOTES, 'UTF-8') ?></td>
                                            <td class="px-6 py-5 font-mono font-bold text-[#1b4b4b]">GHS <?= number_format((float) ($row['total_price'] ?? 0), 2) ?></td>
                                            <td class="px-6 py-5">
                                                <?php 
                                                    $badgeStyle = 'bg-amber-50 text-amber-600 border-amber-100';
                                                    if ((string)$row['payment_status'] === 'Paid') {
                                                        $badgeStyle = 'bg-emerald-50 text-emerald-700 border-emerald-100';
                                                    } elseif ((string)$row['payment_status'] === 'Refunded') {
                                                        $badgeStyle = 'bg-rose-50 text-rose-700 border-rose-100';
                                                    }
                                                ?>
                                                <span class="text-[10px] font-bold uppercase px-2.5 py-0.5 rounded border tracking-wide <?= $badgeStyle ?>">
                                                    <?= htmlspecialchars($row['payment_status'] ?? 'Escrow', ENT_QUOTES, 'UTF-8') ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-5 font-mono text-[11px] text-slate-400 uppercase tracking-tight"><?= htmlspecialchars($row['payment_method'] ?? 'MOMO', ENT_QUOTES, 'UTF-8') ?></td>
                                            <td class="px-6 py-5">
                                                <?php if ((string) ($row['payment_status'] ?? '') !== 'Paid'): ?>
                                                    <form method="POST" class="flex flex-col gap-2">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('owner-release-payout'), ENT_QUOTES, 'UTF-8'); ?>">
                                                        <input type="hidden" name="booking_id" value="<?= (int) $row['booking_id'] ?>">
                                                        <input type="text" name="momo_reference" placeholder="MoMo ref" class="w-full border border-slate-200 rounded-lg px-3 py-2 text-xs" />
                                                        <button type="submit" name="release_payout" class="bg-[#1b4b4b] text-white px-3 py-2 rounded-lg text-[10px] font-bold uppercase tracking-wider">Release Payout</button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="text-[10px] font-semibold text-emerald-600">Released</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="px-6 py-8 text-center text-xs font-medium text-slate-400 italic bg-slate-50/10">
                                            No billing interactions committed to this financial partition.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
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
    <script src="js/owner-ui.js"></script>
</body>
</html>