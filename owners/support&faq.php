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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_support_ticket'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-support')) {
        $_SESSION['owner_error'] = 'Security check failed. Please try again.';
        header('Location: support&faq.php');
        exit;
    }
    $subject = trim($_POST['issue_type'] ?? 'Support Request');
    $description = trim($_POST['description'] ?? '');
    $urgent = !empty($_POST['urgent']) ? 1 : 0;

    if ($ownerId > 0 && $description !== '') {
        try {
            $stmt = $pdo->prepare('INSERT INTO Support_Tickets (user_id, subject, description, status) VALUES (:user_id, :subject, :description, :status)');
            $stmt->execute([
                'user_id' => $ownerId,
                'subject' => $subject,
                'description' => $description . ($urgent ? ' [Urgent]' : ''),
                'status' => 'Open',
            ]);
            $_SESSION['owner_success'] = 'Support ticket submitted successfully.';
        } catch (PDOException $e) {
            $_SESSION['owner_error'] = 'We could not submit your support request right now.';
        }
    } else {
        $_SESSION['owner_error'] = 'Please describe the issue before submitting.';
    }

    header('Location: support&faq.php');
    exit;
}

$activeTickets = [];
if ($ownerId > 0) {
    try {
        $ticketStmt = $pdo->prepare('SELECT ticket_id, subject, description, status FROM Support_Tickets WHERE user_id = :owner_id AND status IN ("Open", "In_Progress") ORDER BY ticket_id DESC');
        $ticketStmt->execute(['owner_id' => $ownerId]);
        $activeTickets = $ticketStmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Active support ticket retrieval failed: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Owner Support & Help Center | Smart Rental</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        :root {
            --brand-primary: #1b4b4b;
            --brand-accent: #facd05;
        }
        details summary::-webkit-details-marker { display: none; }
        details[open] summary svg { transform: rotate(180deg); }
    </style>
</head>
<body class="bg-[#f8fafc] text-slate-900 antialiased min-h-screen flex">

    <?php $sidebarActive = 'support'; require_once __DIR__ . '/includes/owner-sidebar.php'; ?>

    <!-- Content Workspace Box Wrapper Structure -->
    <div class="flex-grow lg:ml-64 min-h-screen flex flex-col justify-between">
        
        <div>
            <!-- Desktop Layout Integrated Header Component -->
            <header class="bg-white border-b border-slate-200 h-20 px-6 lg:px-12 flex items-center justify-between sticky top-0 z-40 shadow-sm">
                <div>
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Mediation & Support Infrastructure</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Partner technical assistance logs and documentation guidelines</p>
                </div>
                <div class="flex items-center gap-6">
                    <div class="flex items-center gap-2 text-[10px] font-bold uppercase text-emerald-600 bg-emerald-50 border border-emerald-100 px-3 py-1 rounded-full">
                        <span class="w-1.5 h-1.5 bg-emerald-500 rounded-full animate-pulse"></span>
                        Channel Online
                    </div>
                </div>
            </header>

            <!-- Responsive Mobile Dashboard Header component overlay wrapper -->
            <header class="flex lg:hidden items-center justify-between p-4 bg-white border-b border-slate-200 sticky top-0 z-40 shadow-sm shrink-0">
                <div>
                    <h1 class="text-lg font-extrabold uppercase tracking-tight text-[#1b4b4b]">Smart<span class="text-[#facd05]">Rental</span></h1>
                    <p class="text-[8px] font-bold opacity-60 tracking-wider">SUPPORT GATEWAY</p>
                </div>
                <div class="flex items-center gap-3">
                    <a href="logout.php" class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition" title="Sign Out">
                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path fill-rule="evenodd" d="M3 3a1 1 0 00-1 1v12a1 1 0 102 0V5h12a1 1 0 100-2H3zm11.586 7H7a1 1 0 100 2h7.586l-1.293 1.293a1 1 0 101.414 1.414l3-3a1 1 0 000-1.414l-3-3a1 1 0 10-1.414 1.414L14.586 10z" clip-rule="evenodd"/></svg>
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

                <!-- Title Banner Header section -->
                <header class="mb-10">
                    <h2 class="text-2xl font-extrabold text-slate-900 uppercase tracking-tight">Partner Support Desk</h2>
                    <p class="text-slate-500 text-sm font-medium">Access diagnostic documentation or escalate active deployment constraints directly to administration logs.</p>
                </header>

                <div class="grid grid-cols-1 xl:grid-cols-12 gap-10">
                    
                    <div class="xl:col-span-7 space-y-8">
                        <div>
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-6 flex items-center gap-2">
                                <svg class="w-4 h-4 text-[#facd05]" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9 5h.01"/></svg>
                                Frequently Asked Questions
                            </h3>
                            
                            <div class="space-y-3">
                                <details class="group bg-white rounded-xl border border-slate-200/60 shadow-sm overflow-hidden transition hover:border-slate-300">
                                    <summary class="flex justify-between items-center p-5 cursor-pointer list-none select-none">
                                        <span class="text-xs font-bold uppercase text-slate-800 tracking-wide">When will I receive my MOMO payout?</span>
                                        <svg class="w-4 h-4 text-slate-400 transition-transform duration-300 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                    </summary>
                                    <div class="px-5 pb-5 text-xs text-slate-500 leading-relaxed border-t border-slate-50 pt-3">
                                        Payout distributions are automatically committed 24 hours after a rental return concludes, provided no operational condition arbitrations are filed. Liquidated settlements generally hit your corporate MoMo node within 1-2 hours of clearing escrow.
                                    </div>
                                </details>

                                <details class="group bg-white rounded-xl border border-slate-200/60 shadow-sm overflow-hidden transition hover:border-slate-300">
                                    <summary class="flex justify-between items-center p-5 cursor-pointer list-none select-none">
                                        <span class="text-xs font-bold uppercase text-slate-800 tracking-wide">How does vehicle insurance coverage function?</span>
                                        <svg class="w-4 h-4 text-slate-400 transition-transform duration-300 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                    </summary>
                                    <div class="px-5 pb-5 text-xs text-slate-500 leading-relaxed border-t border-slate-50 pt-3">
                                        All verified platform allocations carry comprehensive structural backing. This covers third-party liabilities alongside loss matrices. Partners are strictly required to log comprehensive inspection check photos inside the dispatch queue during handover for claims parameters to retain validity.
                                    </div>
                                </details>

                                <details class="group bg-white rounded-xl border border-slate-200/60 shadow-sm overflow-hidden transition hover:border-slate-300">
                                    <summary class="flex justify-between items-center p-5 cursor-pointer list-none select-none">
                                        <span class="text-xs font-bold uppercase text-slate-800 tracking-wide">What protocol should I deploy if a renter damages an asset?</span>
                                        <svg class="w-4 h-4 text-slate-400 transition-transform duration-300 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                    </summary>
                                    <div class="px-5 pb-5 text-xs text-slate-500 leading-relaxed border-t border-slate-50 pt-3">
                                        Trigger the "Log Compliance Issue" protocol index inside your active booking matrix bounds within 24 hours of vehicle return. Upload comprehensive photographic evidence. The platform mediation team will lock the escrow row and manage compliance settlements directly.
                                    </div>
                                </details>
                            </div>
                        </div>

                        <!-- Dynamic Active Tickets Section -->
                        <div>
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-4 flex items-center gap-2">
                                <svg class="w-4 h-4 text-[#facd05]" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                                Active Mediation Tickets
                            </h3>
                            
                            <div class="space-y-3">
                                <?php if (!empty($activeTickets)): ?>
                                    <?php foreach ($activeTickets as $ticket): ?>
                                        <?php 
                                            $badgeStyle = 'bg-amber-50 text-amber-600 border-amber-100';
                                            if ($ticket['status'] === 'Resolved') $badgeStyle = 'bg-emerald-50 text-emerald-700 border-emerald-100';
                                        ?>
                                        <div class="bg-white p-5 rounded-xl border border-slate-200/60 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                            <div class="min-w-0">
                                                <div class="flex items-center gap-2 mb-1.5 flex-wrap">
                                                    <span class="text-[10px] font-mono font-bold text-slate-400 uppercase tracking-wide">ID: #ST-<?= (int)$ticket['ticket_id'] ?></span>
                                                    <span class="text-[9px] font-bold px-2 py-0.5 rounded border uppercase tracking-wide <?= $badgeStyle ?>"><?= htmlspecialchars(str_replace('_', ' ', $ticket['status']), ENT_QUOTES, 'UTF-8') ?></span>
                                                </div>
                                                <h4 class="text-xs font-bold text-slate-800 uppercase truncate mb-1"><?= htmlspecialchars($ticket['subject'], ENT_QUOTES, 'UTF-8') ?></h4>
                                                <p class="text-xs text-slate-500 line-clamp-2 leading-relaxed"><?= htmlspecialchars($ticket['description'], ENT_QUOTES, 'UTF-8') ?></p>
                                            </div>
                                            <a href="notifications.php" class="text-center px-4 py-2 border border-slate-200 hover:border-[#1b4b4b] text-xs font-bold text-slate-600 hover:text-[#1b4b4b] rounded-xl transition bg-white shadow-sm uppercase tracking-wider shrink-0 whitespace-nowrap self-start sm:self-center">Open Chat</a>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="bg-white rounded-xl border border-slate-200/60 shadow-sm p-6 text-center text-xs font-medium text-slate-400 italic bg-slate-50/20">
                                        No active support allocations registered. Systems operational compliance clear.
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column: Escalation Submission Node Form -->
                    <div class="xl:col-span-5">
                        <div class="bg-[#1b4b4b] rounded-2xl p-6 lg:p-8 text-white border border-teal-950/40 shadow-xl relative overflow-hidden">
                            <div class="absolute top-0 right-0 w-32 h-32 bg-white/5 rounded-full -mr-16 -mt-16 pointer-events-none select-none"></div>
                            
                            <h3 class="text-xl font-extrabold uppercase tracking-tight mb-1">Instantiate Escalation</h3>
                            <p class="text-[10px] text-[#facd05] font-bold uppercase tracking-wider mb-6">Direct Admin Node Communication Pipeline</p>
                            
                            <form action="support&faq.php" method="POST" class="space-y-4 text-xs font-semibold text-teal-100">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('owner-support'), ENT_QUOTES, 'UTF-8'); ?>">
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-teal-200/70 tracking-wide mb-1.5">Operational Target Category</label>
                                    <select name="issue_type" class="w-full p-3 bg-white/10 border border-white/10 rounded-xl outline-none focus:border-[#facd05] transition text-white font-medium">
                                        <option class="text-slate-900">General Inquiry</option>
                                        <option class="text-slate-900">Payment & Payouts</option>
                                        <option class="text-slate-900">Vehicle Damage / Accident</option>
                                        <option class="text-slate-900">Renter Dispute</option>
                                        <option class="text-slate-900">Account & Verification</option>
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-teal-200/70 tracking-wide mb-1.5">Detailed Descriptive Specification</label>
                                    <textarea name="description" rows="4" required class="w-full p-3 bg-white/10 border border-white/10 rounded-xl outline-none focus:border-[#facd05] placeholder-teal-200/40 text-white font-medium transition text-xs leading-relaxed" placeholder="Map out structural log parameters here..."></textarea>
                                </div>

                                <div class="flex items-center justify-between p-3.5 bg-white/5 border border-dashed border-white/10 rounded-xl">
                                    <span class="text-[10px] opacity-70 tracking-wide">Attach Compliance Evidence</span>
                                    <button type="button" class="text-[10px] font-bold uppercase text-[#facd05] hover:underline">Choose File</button>
                                    <input type="file" class="hidden">
                                </div>

                                <div class="bg-black/10 p-3.5 rounded-xl border border-white/5 flex items-center">
                                    <label class="flex items-center gap-3 cursor-pointer select-none">
                                        <input type="checkbox" name="urgent" class="w-4 h-4 accent-[#facd05] rounded border-none">
                                        <span class="text-[10px] font-bold uppercase text-[#facd05] tracking-wider">Escalate Priority Matrix (Active Rental Flight)</span>
                                    </label>
                                </div>

                                <button type="submit" name="submit_support_ticket" class="w-full py-3.5 bg-[#facd05] text-[#1b4b4b] hover:bg-yellow-400 rounded-xl font-bold text-xs uppercase tracking-wider transition shadow-md">
                                    Dispatch Support Request
</button>
                            </form>
                        </div>

                        <!-- Emergency Emergency Line Panel -->
                        <div class="mt-6 p-5 bg-white rounded-2xl border border-slate-200/60 shadow-sm flex items-center gap-4">
                            <div class="w-10 h-10 bg-slate-50 border border-slate-100 rounded-xl flex items-center justify-center text-slate-500 shrink-0">
                                <svg class="w-5 h-5 text-[#1b4b4b]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.94.725l.548 2.2a1 1 0 01-.321.988l-1.305.98a10.582 10.582 0 004.872 4.872l.98-1.305a1 1 0 01.988-.321l2.2.548a1 1 0 01.725.94V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                            </div>
                            <div>
                                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Critical Hotline</p>
                                <p class="text-sm font-extrabold text-slate-800 font-mono tracking-tight">+233 20 085 3940</p>
                                <p class="text-[11px] text-slate-500 font-medium">Restricted to immediate on-trip emergency situations only.</p>
                            </div>
                        </div>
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
    <script src="js/owner-ui.js"></script>
</body>
</html>