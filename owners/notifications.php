<?php
require_once __DIR__ . '/includes/guard.php';
require_once __DIR__ . '/../db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$ownerId = (int) ($_SESSION['owner_id'] ?? 0);
$ownerName = $_SESSION['owner_name'] ?? 'Owner';
$owner_error = $_SESSION['owner_error'] ?? '';
$owner_success = $_SESSION['owner_success'] ?? '';
unset($_SESSION['owner_error'], $_SESSION['owner_success']);

require_once __DIR__ . '/../includes/security.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_owner_message'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-notifications')) {
        $_SESSION['owner_error'] = 'Security check failed. Please try again.';
        header('Location: notifications.php');
        exit;
    }
    $message = trim($_POST['owner_message'] ?? '');

    if ($ownerId > 0 && $message !== '') {
        try {
            $stmt = $pdo->prepare('INSERT INTO Support_Tickets (user_id, subject, description, status) VALUES (:user_id, :subject, :description, :status)');
            $stmt->execute([
                'user_id' => $ownerId,
                'subject' => 'Owner Portal Message',
                'description' => $message,
                'status' => 'Open',
            ]);
            $_SESSION['owner_success'] = 'Your message was sent to support.';
        } catch (PDOException $e) {
            $_SESSION['owner_error'] = 'We could not send your message right now.';
        }
    } else {
        $_SESSION['owner_error'] = 'Please enter a message before sending.';
    }

    header('Location: notifications.php');
    exit;
}

$latestBooking = null;
$supportTickets = [];
$latestTransaction = null;

if ($ownerId > 0) {
    try {
        $latestBookingStmt = $pdo->prepare(
            'SELECT b.booking_id, b.booking_status, b.start_date, b.end_date, v.make, v.model, up.full_name AS customer_name
             FROM Bookings b
             JOIN Vehicles v ON v.vehicle_id = b.vehicle_id
             LEFT JOIN Users cu ON cu.user_id = b.customer_id
             LEFT JOIN User_Profiles up ON up.user_id = cu.user_id
             WHERE v.owner_id = :owner_id
             ORDER BY b.booking_id DESC
             LIMIT 1'
        );
        $latestBookingStmt->execute(['owner_id' => $ownerId]);
        $latestBooking = $latestBookingStmt->fetch();

        $supportStmt = $pdo->prepare(
            'SELECT ticket_id, subject, description, status FROM Support_Tickets WHERE user_id = :owner_id ORDER BY ticket_id DESC LIMIT 3'
        );
        $supportStmt->execute(['owner_id' => $ownerId]);
        $supportTickets = $supportStmt->fetchAll();

        $transactionStmt = $pdo->prepare(
            'SELECT t.transaction_id, t.total_price, t.payment_status, t.momo_transaction_ref, b.booking_id
             FROM Transactions t
             JOIN Bookings b ON b.booking_id = t.booking_id
             JOIN Vehicles v ON v.vehicle_id = b.vehicle_id
             WHERE v.owner_id = :owner_id
             ORDER BY t.transaction_id DESC
             LIMIT 1'
        );
        $transactionStmt->execute(['owner_id' => $ownerId]);
        $latestTransaction = $transactionStmt->fetch();
    } catch (PDOException $e) {
        error_log("Notification matrix processing error: " . $e->getMessage());
    }
}

$bookingVehicle = $latestBooking ? trim(($latestBooking['make'] ?? '') . ' ' . ($latestBooking['model'] ?? '')) : 'your vehicles';
$bookingStatus = $latestBooking ? $latestBooking['booking_status'] : 'No booking';
$bookingDateLabel = $latestBooking ? date('M d', strtotime($latestBooking['start_date'])) . ' - ' . date('M d, Y', strtotime($latestBooking['end_date'])) : 'No upcoming rental';
$customerName = $latestBooking['customer_name'] ?? 'Renter';

$sidebarItems = [];
if ($latestBooking) {
    $sidebarItems[] = [
        'title' => $customerName,
        'heading' => 'Booking #' . $latestBooking['booking_id'],
        'body' => 'Latest booking is ' . $bookingStatus . ' for ' . $bookingVehicle . '.',
        'time' => 'Now',
    ];
}
if (!empty($supportTickets)) {
    $latestTicket = $supportTickets[0];
    $sidebarItems[] = [
        'title' => 'Support Team',
        'heading' => $latestTicket['subject'],
        'body' => 'Ticket #' . $latestTicket['ticket_id'] . ' is ' . $latestTicket['status'] . '.',
        'time' => 'Recent',
    ];
}
if ($latestTransaction) {
    $sidebarItems[] = [
        'title' => 'Escrow Update',
        'heading' => 'Payment ' . ($latestTransaction['payment_status'] ?? 'Pending'),
        'body' => 'Latest payout status for booking #' . $latestTransaction['booking_id'] . '.',
        'time' => 'Payment',
    ];
}

if (empty($sidebarItems)) {
    $sidebarItems[] = [
        'title' => 'System Control',
        'heading' => 'No active alerts',
        'body' => 'Bookings and support activity vectors appear here upon ledger initialization.',
        'time' => 'Now',
    ];
}

$threadLabel = $latestBooking ? 'Latest activity log for ' . $bookingVehicle : 'Partner network activity feed';
$threadMessages = [];
if ($latestBooking) {
    $threadMessages[] = [
        'from' => 'customer',
        'avatar' => strtoupper(substr($customerName, 0, 2)),
        'text' => 'Hello ' . $ownerName . '! I am following up on the configuration data details for the ' . $bookingVehicle . ' listing. Current route status state registers as: ' . $bookingStatus . '.',
        'time' => date('H:i', strtotime($latestBooking['start_date'])),
    ];
}
if (!empty($supportTickets)) {
    $latestTicket = $supportTickets[0];
    $threadMessages[] = [
        'from' => 'owner',
        'avatar' => 'SR',
        'text' => 'Administrative request logged: Ticket Ref #' . $latestTicket['ticket_id'] . ' (' . $latestTicket['status'] . ') - ' . $latestTicket['subject'] . '.',
        'time' => 'Support',
    ];
}
if ($latestTransaction) {
    $threadMessages[] = [
        'from' => 'system',
        'avatar' => 'TX',
        'text' => 'Escrow clearance updates registered for booking index #' . $latestTransaction['booking_id'] . ': State parameter flagged as ' . ($latestTransaction['payment_status'] ?? 'Pending') . '.',
        'time' => 'Escrow',
    ];
}
if (empty($threadMessages)) {
    $threadMessages[] = [
        'from' => 'system',
        'avatar' => 'SR',
        'text' => 'No live communication elements found. New asset bookings and mediation histories instantiate automatically here.',
        'time' => 'Now',
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Partner Messages & Alerts | Smart Rental</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        :root {
            --brand-primary: #1b4b4b;
            --brand-accent: #facd05;
        }
        .custom-scroll::-webkit-scrollbar { width: 4px; }
        .custom-scroll::-webkit-scrollbar-track { background: #f8fafc; }
        .custom-scroll::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
    </style>
</head>
<body class="bg-[#f8fafc] text-slate-900 antialiased min-h-screen flex overflow-hidden">

    <?php $sidebarActive = 'messages'; require_once __DIR__ . '/includes/owner-sidebar.php'; ?>

    <!-- Content Workspace Box Wrapper Structure -->
    <div class="flex-1 lg:ml-64 flex flex-col overflow-hidden pb-16">
        
        <!-- Responsive Mobile Dashboard Header component overlay wrapper -->
        <header class="flex lg:hidden items-center justify-between p-4 bg-white border-b border-slate-200 sticky top-0 z-40 shadow-sm shrink-0">
            <div>
                <h1 class="text-lg font-extrabold uppercase tracking-tight text-[#1b4b4b]">Smart<span class="text-[#facd05]">Rental</span></h1>
                <p class="text-[8px] font-bold opacity-60 tracking-wider">MESSAGES HUB</p>
            </div>
            <div class="flex items-center gap-3">
                <a href="logout.php" class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition" title="Sign Out">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                </a>
            </div>
        </header>
        
        <div class="flex flex-grow overflow-hidden h-[calc(100vh-80px)] lg:h-screen">
            
            <!-- Left Grid: Context Stream Feeds Selection -->
            <section class="w-full md:w-80 lg:w-96 bg-white border-r border-slate-200 flex flex-col shrink-0">
                <div class="p-5 border-b border-slate-100 flex items-center justify-between shrink-0">
                    <h2 class="text-sm font-bold uppercase tracking-wider text-slate-800">Communications</h2>
                    <span class="bg-amber-400 text-slate-950 text-[10px] font-extrabold px-2.5 py-0.5 rounded-full uppercase tracking-wide">Live Feed</span>
                </div>

                <div class="p-4 bg-slate-50 flex gap-2 overflow-x-auto border-b border-slate-100 shrink-0">
                    <button class="shrink-0 px-4 py-1.5 bg-[#1b4b4b] text-white rounded-lg text-[10px] font-bold uppercase tracking-wider shadow-sm">All Streams</button>
                    <button class="shrink-0 px-4 py-1.5 bg-white border border-slate-200 text-slate-500 rounded-lg text-[10px] font-bold uppercase tracking-wider hover:text-[#1b4b4b] transition">Tickets</button>
                </div>

                <!-- Error Messages Notification Container Banner -->
                <?php if ($owner_error !== ''): ?>
                    <div class="m-4 p-3 rounded-lg bg-rose-50 border border-rose-100 text-rose-800 text-[11px] font-medium"><?= htmlspecialchars($owner_error, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
                <?php if ($owner_success !== ''): ?>
                    <div class="m-4 p-3 rounded-lg bg-emerald-50 border border-emerald-100 text-emerald-800 text-[11px] font-medium"><?= htmlspecialchars($owner_success, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>

                <div class="flex-grow overflow-y-auto custom-scroll">
                    <?php if (!empty($sidebarItems)): ?>
                        <?php foreach ($sidebarItems as $index => $item): ?>
                            <div class="p-4 border-b border-slate-100 <?php echo $index === 0 ? 'bg-teal-50/50 border-l-4 border-[#1b4b4b]' : 'hover:bg-slate-50/70'; ?> cursor-pointer transition relative">
                                <div class="flex justify-between items-start mb-1">
                                    <h4 class="text-xs font-bold uppercase tracking-wide text-[#1b4b4b] truncate max-w-[70%]"><?php echo htmlspecialchars($item['title']); ?></h4>
                                    <time class="text-[9px] font-semibold text-slate-400 font-mono"><?php echo htmlspecialchars($item['time']); ?></time>
                                </div>
                                <p class="text-[11px] font-bold text-slate-800 mb-0.5 truncate"><?php echo htmlspecialchars($item['heading']); ?></p>
                                <p class="text-[11px] text-slate-500 line-clamp-1 leading-normal"><?php echo htmlspecialchars($item['body']); ?></p>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Right Grid: Primary Workspace Message Stream Frame -->
            <section class="hidden md:flex flex-grow flex-col bg-white">
                
                <header class="px-6 h-20 border-b border-slate-200 flex items-center justify-between shrink-0">
                    <div class="flex items-center gap-4 min-w-0">
                        <div class="w-10 h-10 bg-slate-100 border border-slate-200 rounded-xl flex items-center justify-center text-slate-400 shrink-0 shadow-sm">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <h3 class="text-sm font-bold text-slate-900 uppercase tracking-wide truncate"><?php echo htmlspecialchars($ownerName); ?></h3>
                                <span class="bg-emerald-50 text-emerald-700 border border-emerald-100 text-[9px] font-bold px-2 py-0.5 rounded-full uppercase tracking-wider shrink-0">Host Active</span>
                            </div>
                            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider mt-0.5 truncate">Context: <?php echo htmlspecialchars($bookingVehicle . ' • ' . $bookingDateLabel); ?></p>
                        </div>
                    </div>
                    <div class="flex gap-2 shrink-0">
                        <a href="request.php" class="px-4 py-2 border border-slate-200 hover:border-[#1b4b4b] rounded-xl text-xs font-bold text-slate-600 hover:text-[#1b4b4b] transition shadow-sm uppercase tracking-wide">Requests</a>
                        <a href="support&faq.php" class="px-4 py-2 bg-rose-50 border border-rose-100 hover:bg-rose-100 text-rose-700 rounded-xl text-xs font-bold transition shadow-sm uppercase tracking-wide">Support Desk</a>
                    </div>
                </header>

                <div class="flex-grow overflow-y-auto p-6 flex flex-col gap-4 bg-[#f8fafc] custom-scroll">
                    <div class="flex justify-center my-2 shrink-0">
                        <span class="bg-white border border-slate-200/60 px-4 py-1 rounded-full text-[10px] font-bold text-slate-400 uppercase tracking-wider shadow-sm">
                            <?php echo htmlspecialchars($threadLabel); ?>
                        </span>
                    </div>

                    <?php foreach ($threadMessages as $message): ?>
                        <?php $isOwnerMessage = $message['from'] === 'owner'; ?>
                        <div class="flex items-start gap-3 max-w-[75%]<?php echo $isOwnerMessage ? ' self-end flex-row-reverse' : ''; ?>">
                            <div class="w-8 h-8 rounded-lg shrink-0 flex items-center justify-center font-bold text-xs shadow-sm <?php echo $isOwnerMessage ? 'bg-[#facd05] text-[#1b4b4b]' : 'bg-slate-200 text-slate-700'; ?>">
                                <?php echo htmlspecialchars($message['avatar']); ?>
                            </div>
                            <div class="p-3.5 rounded-2xl shadow-sm border <?php echo $isOwnerMessage ? 'bg-[#1b4b4b] border-teal-950/20 text-white rounded-tr-none' : 'bg-white border-slate-200/80 text-slate-800 rounded-tl-none'; ?>">
                                <p class="text-xs leading-relaxed"><?php echo htmlspecialchars($message['text']); ?></p>
                                <p class="text-[8px] font-bold font-mono tracking-wider mt-2 uppercase <?php echo $isOwnerMessage ? 'text-teal-200/60 text-right' : 'text-slate-400'; ?>"><?php echo htmlspecialchars($message['time']); ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="p-4 bg-white border-t border-slate-200 shrink-0">
                    <form action="notifications.php" method="POST" class="flex gap-3 items-center">
                        <input type="text" name="owner_message" placeholder="Log instructions or dispatch updates for operational review..." class="flex-grow p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition text-xs font-medium" required>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('owner-notifications'), ENT_QUOTES, 'UTF-8'); ?>">
                        <button type="submit" name="send_owner_message" class="bg-[#1b4b4b] hover:bg-slate-800 text-white px-6 h-10 rounded-xl font-bold uppercase text-xs tracking-wider transition shadow-md shrink-0">Send Alert</button>
                    </form>
                </div>

            </section>
        </div>
    </div>
</body>
</html>