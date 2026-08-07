<?php
if (!isset($sidebarActive) || $sidebarActive === '') {
    $currentPage = basename($_SERVER['PHP_SELF'] ?? 'dashboard.php');
    $sidebarActive = match ($currentPage) {
        'dashboard.php' => 'dashboard',
        'vehiclemgm.php', 'add-vehicle.php' => 'vehicles',
        'request.php' => 'requests',
        'disputes.php' => 'disputes',
        'notifications.php' => 'messages',
        'reviews.php' => 'reviews',
        'report&analytics.php' => 'analytics',
        'payrev.php' => 'payments',
        'support&faq.php' => 'support',
        'profile.php' => 'profile',
        default => '',
    };
}

$sidebarCardLabel = $sidebarCardLabel ?? 'Available Balance';
$sidebarCardValue = $sidebarCardValue ?? (
    isset($stats['available_balance'])
        ? 'GHS ' . number_format((float) $stats['available_balance'], 2)
        : 'Ready for payouts'
);
$sidebarCardActionLabel = $sidebarCardActionLabel ?? 'Withdraw Revenue';
$sidebarCardActionHref = $sidebarCardActionHref ?? 'payrev.php#withdrawal-form';
?>

<aside class="w-64 bg-[#1b4b4b] text-white flex flex-col fixed h-full hidden lg:flex shrink-0 z-50 border-r border-teal-950/30 shadow-md justify-between">
    <div>
        <div class="p-6 h-20 flex flex-col justify-center border-b border-white/5">
            <h1 class="text-xl font-extrabold uppercase tracking-tight">Smart<span class="text-[#facd05]">Rental</span></h1>
            <p class="text-[9px] font-bold opacity-60 tracking-wider mt-0.5">OWNER OPERATIONS HUB</p>
        </div>

        <nav class="px-4 space-y-1.5 mt-6">
            <a href="dashboard.php" class="flex items-center gap-3 px-4 py-3 rounded-xl font-bold text-xs uppercase tracking-wider transition <?= $sidebarActive === 'dashboard' ? 'bg-white/10 text-white border-l-4 border-[#facd05] shadow-sm' : 'hover:bg-white/5 text-slate-300 hover:text-white' ?>" <?= $sidebarActive === 'dashboard' ? 'aria-current="page"' : '' ?>>
                <svg class="w-4 h-4 <?= $sidebarActive === 'dashboard' ? 'text-[#facd05]' : 'opacity-70' ?>" fill="none" stroke="currentColor" stroke-width="<?= $sidebarActive === 'dashboard' ? '2.5' : '2' ?>" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v4a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v4a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v4a2 2 0 01-2 2H6a2 2 0 01-2-2V16zM14 16a2 2 0 012-2h2a2 2 0 012 2v4a2 2 0 01-2 2h-2a2 2 0 01-2-2V16z"/></svg>
                Dashboard
            </a>
            <a href="vehiclemgm.php" class="flex items-center gap-3 px-4 py-3 rounded-xl font-bold text-xs uppercase tracking-wider transition <?= $sidebarActive === 'vehicles' ? 'bg-white/10 text-white border-l-4 border-[#facd05] shadow-sm' : 'hover:bg-white/5 text-slate-300 hover:text-white' ?>" <?= $sidebarActive === 'vehicles' ? 'aria-current="page"' : '' ?>>
                <svg class="w-4 h-4 <?= $sidebarActive === 'vehicles' ? 'text-[#facd05]' : 'opacity-70' ?>" fill="none" stroke="currentColor" stroke-width="<?= $sidebarActive === 'vehicles' ? '2.5' : '2' ?>" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                My Vehicles
            </a>
            <a href="request.php" class="flex items-center gap-3 px-4 py-3 rounded-xl font-bold text-xs uppercase tracking-wider transition <?= $sidebarActive === 'requests' ? 'bg-white/10 text-white border-l-4 border-[#facd05] shadow-sm' : 'hover:bg-white/5 text-slate-300 hover:text-white' ?>" <?= $sidebarActive === 'requests' ? 'aria-current="page"' : '' ?>>
                <svg class="w-4 h-4 <?= $sidebarActive === 'requests' ? 'text-[#facd05]' : 'opacity-70' ?>" fill="none" stroke="currentColor" stroke-width="<?= $sidebarActive === 'requests' ? '2.5' : '2' ?>" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                Requests
            </a>
            <a href="disputes.php" class="flex items-center gap-3 px-4 py-3 rounded-xl font-bold text-xs uppercase tracking-wider transition <?= $sidebarActive === 'disputes' ? 'bg-white/10 text-white border-l-4 border-[#facd05] shadow-sm' : 'hover:bg-white/5 text-slate-300 hover:text-white' ?>" <?= $sidebarActive === 'disputes' ? 'aria-current="page"' : '' ?>>
                <svg class="w-4 h-4 <?= $sidebarActive === 'disputes' ? 'text-[#facd05]' : 'opacity-70' ?>" fill="none" stroke="currentColor" stroke-width="<?= $sidebarActive === 'disputes' ? '2.5' : '2' ?>" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4v.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Disputes
            </a>
            <a href="notifications.php" class="flex items-center gap-3 px-4 py-3 rounded-xl font-bold text-xs uppercase tracking-wider transition <?= $sidebarActive === 'messages' ? 'bg-white/10 text-white border-l-4 border-[#facd05] shadow-sm' : 'hover:bg-white/5 text-slate-300 hover:text-white' ?>" <?= $sidebarActive === 'messages' ? 'aria-current="page"' : '' ?>>
                <svg class="w-4 h-4 <?= $sidebarActive === 'messages' ? 'text-[#facd05]' : 'opacity-70' ?>" fill="none" stroke="currentColor" stroke-width="<?= $sidebarActive === 'messages' ? '2.5' : '2' ?>" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                Messages
            </a>
            <a href="reviews.php" class="flex items-center gap-3 px-4 py-3 rounded-xl font-bold text-xs uppercase tracking-wider transition <?= $sidebarActive === 'reviews' ? 'bg-white/10 text-white border-l-4 border-[#facd05] shadow-sm' : 'hover:bg-white/5 text-slate-300 hover:text-white' ?>" <?= $sidebarActive === 'reviews' ? 'aria-current="page"' : '' ?>>
                <svg class="w-4 h-4 <?= $sidebarActive === 'reviews' ? 'text-[#facd05]' : 'opacity-70' ?>" fill="<?= $sidebarActive === 'reviews' ? 'currentColor' : 'none' ?>" stroke="currentColor" stroke-width="<?= $sidebarActive === 'reviews' ? '0' : '2' ?>" viewBox="0 0 24 24"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                Reviews
            </a>
            <a href="report&analytics.php" class="flex items-center gap-3 px-4 py-3 rounded-xl font-bold text-xs uppercase tracking-wider transition <?= $sidebarActive === 'analytics' ? 'bg-white/10 text-white border-l-4 border-[#facd05] shadow-sm' : 'hover:bg-white/5 text-slate-300 hover:text-white' ?>" <?= $sidebarActive === 'analytics' ? 'aria-current="page"' : '' ?>>
                <svg class="w-4 h-4 <?= $sidebarActive === 'analytics' ? 'text-[#facd05]' : 'opacity-70' ?>" fill="none" stroke="currentColor" stroke-width="<?= $sidebarActive === 'analytics' ? '2.5' : '2' ?>" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6m3 6v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Analytics & Reports
            </a>
            <a href="payrev.php" class="flex items-center gap-3 px-4 py-3 rounded-xl font-bold text-xs uppercase tracking-wider transition <?= $sidebarActive === 'payments' ? 'bg-white/10 text-white border-l-4 border-[#facd05] shadow-sm' : 'hover:bg-white/5 text-slate-300 hover:text-white' ?>" <?= $sidebarActive === 'payments' ? 'aria-current="page"' : '' ?>>
                <svg class="w-4 h-4 <?= $sidebarActive === 'payments' ? 'text-[#facd05]' : 'opacity-70' ?>" fill="none" stroke="currentColor" stroke-width="<?= $sidebarActive === 'payments' ? '2.5' : '2' ?>" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Payments & Payouts
            </a>
            <a href="support&faq.php" class="flex items-center gap-3 px-4 py-3 rounded-xl font-bold text-xs uppercase tracking-wider transition <?= $sidebarActive === 'support' ? 'bg-white/10 text-white border-l-4 border-[#facd05] shadow-sm' : 'hover:bg-white/5 text-slate-300 hover:text-white' ?>" <?= $sidebarActive === 'support' ? 'aria-current="page"' : '' ?>>
                <svg class="w-4 h-4 <?= $sidebarActive === 'support' ? 'text-[#facd05]' : 'opacity-70' ?>" fill="none" stroke="currentColor" stroke-width="<?= $sidebarActive === 'support' ? '2.5' : '2' ?>" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M18.364 5.636l-3.536 3.536m0 5.656l3.536 3.536M9.172 9.172L5.636 5.636m3.536 9.192l-3.536 3.536M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-5 0a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                Support & FAQ
            </a>
            <a href="profile.php" class="flex items-center gap-3 px-4 py-3 rounded-xl font-bold text-xs uppercase tracking-wider transition <?= $sidebarActive === 'profile' ? 'bg-white/10 text-white border-l-4 border-[#facd05] shadow-sm' : 'hover:bg-white/5 text-slate-300 hover:text-white' ?>" <?= $sidebarActive === 'profile' ? 'aria-current="page"' : '' ?>>
                <svg class="w-4 h-4 <?= $sidebarActive === 'profile' ? 'text-[#facd05]' : 'opacity-70' ?>" fill="none" stroke="currentColor" stroke-width="<?= $sidebarActive === 'profile' ? '2.5' : '2' ?>" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                Profile
            </a>
        </nav>
    </div>

    <div class="p-4 space-y-4">
        <div class="bg-white/5 border border-white/10 rounded-xl p-4">
            <p class="text-[9px] font-bold uppercase tracking-wider text-[#facd05]"><?= htmlspecialchars($sidebarCardLabel, ENT_QUOTES, 'UTF-8') ?></p>
            <p class="text-sm font-semibold mt-1 text-slate-100"><?= htmlspecialchars($sidebarCardValue, ENT_QUOTES, 'UTF-8') ?></p>
            <a href="<?= htmlspecialchars($sidebarCardActionHref, ENT_QUOTES, 'UTF-8') ?>" class="block text-center w-full mt-3 bg-amber-400 hover:bg-amber-500 text-slate-950 font-bold text-[10px] uppercase tracking-wider py-2 rounded-lg transition shadow-sm"><?= htmlspecialchars($sidebarCardActionLabel, ENT_QUOTES, 'UTF-8') ?></a>
        </div>
        <div class="pt-2 border-t border-white/5">
            <a href="includes/logout.php" class="flex items-center gap-3 px-4 py-2.5 text-xs font-bold uppercase text-red-400 hover:text-red-500 transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                Sign Out Terminal
            </a>
        </div>
    </div>
</aside>
