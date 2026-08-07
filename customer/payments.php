<?php
session_start();
require_once '../db.php';
require_once __DIR__ . '/../includes/security.php';

if (empty($_SESSION['user_id']) || empty($_SESSION['logged_in'])) {
    header('Location: login.php');
    exit();
}

$userId = (int) $_SESSION['user_id'];

$paymentsStmt = $pdo->prepare(
    'SELECT t.transaction_id, t.booking_id, t.total_price, t.payment_method, t.payment_status,
            b.start_date, b.end_date, b.booking_status, v.make, v.model
     FROM Transactions t
     LEFT JOIN Bookings b ON b.booking_id = t.booking_id
     LEFT JOIN Vehicles v ON v.vehicle_id = b.vehicle_id
     WHERE b.customer_id = :customer_id
     ORDER BY t.transaction_id DESC'
);
$paymentsStmt->execute(['customer_id' => $userId]);
$payments = $paymentsStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Payments | Smart Rental</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-[#f9f9f8] text-[#1b4b4b] min-h-screen">
    <?php require_once 'includes/header.php'; ?>

    <main class="max-w-7xl mx-auto px-6 py-10">
        <div class="mb-8 flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
            <div>
                <p class="text-[10px] font-black uppercase tracking-[0.25em] text-gray-400">Account Center</p>
                <h1 class="text-3xl font-black uppercase tracking-tight">My Payments</h1>
                <p class="text-sm text-gray-500 mt-2">Review your payment history, booking references, and current escrow status.</p>
            </div>
            <a href="dashboard.php" class="inline-flex items-center justify-center rounded-xl border border-gray-200 bg-white px-4 py-2 text-[11px] font-black uppercase tracking-widest text-[#1b4b4b] hover:bg-gray-50">Back to Dashboard</a>
        </div>

        <?php if (empty($payments)): ?>
            <div class="rounded-[2rem] border border-dashed border-gray-200 bg-white p-10 text-center">
                <p class="text-lg font-black uppercase">No payments yet</p>
                <p class="mt-2 text-sm text-gray-500">Your completed payments and escrow activity will appear here once you make a booking.</p>
            </div>
        <?php else: ?>
            <div class="overflow-hidden rounded-[2rem] border border-gray-100 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="bg-gray-50 text-[10px] font-black uppercase tracking-[0.2em] text-gray-400">
                            <tr>
                                <th class="px-6 py-4">Date</th>
                                <th class="px-6 py-4">Booking</th>
                                <th class="px-6 py-4">Vehicle</th>
                                <th class="px-6 py-4">Method</th>
                                <th class="px-6 py-4">Amount</th>
                                <th class="px-6 py-4">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $payment): ?>
                                <tr class="border-t border-gray-100">
                                    <td class="px-6 py-4 text-gray-600"><?php echo htmlspecialchars((string) ($payment['start_date'] ?? '—')); ?></td>
                                    <td class="px-6 py-4 font-semibold text-[#1b4b4b]">#<?php echo (int) ($payment['booking_id'] ?? 0); ?></td>
                                    <td class="px-6 py-4 text-gray-600"><?php echo htmlspecialchars(trim((string) ($payment['make'] ?? '') . ' ' . (string) ($payment['model'] ?? '')) ?: 'Vehicle'); ?></td>
                                    <td class="px-6 py-4 text-gray-600"><?php echo htmlspecialchars((string) ($payment['payment_method'] ?? '—')); ?></td>
                                    <td class="px-6 py-4 font-black text-[#1b4b4b]">GHS <?php echo number_format((float) ($payment['total_price'] ?? 0), 2); ?></td>
                                    <td class="px-6 py-4">
                                        <span class="rounded-full bg-emerald-50 px-3 py-1 text-[10px] font-black uppercase tracking-wider text-emerald-700">
                                            <?php echo htmlspecialchars((string) ($payment['payment_status'] ?? 'Pending')); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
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
                    <li><a href="../index.php" class="hover:text-yellow-600 transition">Home</a></li>
                    <li><a href="../aboutus.php" class="hover:text-yellow-600 transition">Our Story</a></li>
                    <li><a href="../customer/Support&FAQ.php" class="hover:text-yellow-600 transition">FAQs</a></li>
                    <li><a href="../terms.php" class="hover:text-yellow-600 transition">Terms of Service</a></li>
                </ul>
            </div>

            <div class="lg:col-span-2 md:col-span-4">
                <h4 class="text-sm font-black uppercase text-gray-900 tracking-widest mb-6">Support</h4>
                <ul class="space-y-4 text-gray-600 text-sm">
                    <li><a href="../customer/Support&FAQ.php" class="hover:text-yellow-600 transition">FAQs</a></li>
                    <li><a href="tel:+233200853940" class="hover:text-yellow-600 transition">Contact Us</a></li>
                    <li><a href="../privacy.php" class="hover:text-yellow-600 transition">Privacy Policy</a></li>
                    <li><a href="../terms.php" class="hover:text-yellow-600 transition">Terms of Service</a></li>
                </ul>
            </div>

            <div class="lg:col-span-4 md:col-span-4">
                <h4 class="text-sm font-black uppercase text-gray-900 tracking-widest mb-6">Newsletter</h4>
                <p class="text-gray-500 text-sm mb-6">Get notified about the latest additions to our fleet and exclusive discounts.</p>
                <form action="#" method="POST" class="flex gap-2">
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

</body>
</html>
