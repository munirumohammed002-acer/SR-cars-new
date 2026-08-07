<?php
require_once __DIR__ . '/includes/maintenance-check.php';
require_once __DIR__ . '/includes/security.php';
enforceMaintenanceMode($pdo);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Terms of Service | Smart Rental</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        html { scroll-behavior: smooth; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
    </style>
</head>
<body class="bg-[#f8faf8] text-slate-700 antialiased">
    <header class="bg-white border-b border-slate-200/80 sticky top-0 z-40">
        <div class="mx-auto flex max-w-7xl items-center justify-between px-6 py-4 lg:px-8">
            <a href="index.php" class="text-2xl font-black uppercase tracking-tight text-[#1b4b4b]">
                Smart<span class="text-[#facd05]">Rental</span>
            </a>
            <nav class="hidden gap-6 text-sm font-semibold text-slate-600 md:flex">
                <a href="index.php" class="hover:text-[#1b4b4b]">Home</a>
                <a href="aboutus.php" class="hover:text-[#1b4b4b]">About</a>
                <a href="privacy.php" class="hover:text-[#1b4b4b]">Privacy</a>
                <a href="terms.php" class="text-[#1b4b4b]">Terms</a>
            </nav>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-6 py-16 lg:px-8">
        <div class="rounded-[2rem] border border-slate-200 bg-white p-8 shadow-sm sm:p-12">
            <p class="text-sm font-semibold uppercase tracking-[0.35em] text-[#facd05]">Terms of Service</p>
            <h1 class="mt-4 text-4xl font-black leading-tight text-slate-900 sm:text-5xl">Booking, liability, and usage rules for every reservation.</h1>
            <p class="mt-6 text-lg leading-8 text-slate-600">By using Smart Rental, you agree to follow these terms governing account use, booking commitments, payment handling, escrow arrangements, and safe vehicle use.</p>

            <div class="mt-10 space-y-8 text-base leading-8 text-slate-600">
                <section>
                    <h2 class="text-xl font-black text-slate-900">1. Eligibility and account responsibility</h2>
                    <p class="mt-3">You must provide accurate account information, maintain secure credentials, and ensure that any booking made under your account is authorized by you. Smart Rental may suspend or restrict access when policies are violated.</p>
                </section>
                <section>
                    <h2 class="text-xl font-black text-slate-900">2. Booking and payment terms</h2>
                    <p class="mt-3">Reservations are subject to vehicle availability and verification. Payments may be held in escrow or processed through approved channels, and all approved bookings should be confirmed before pickup.</p>
                </section>
                <section>
                    <h2 class="text-xl font-black text-slate-900">3. Liability and use of vehicles</h2>
                    <p class="mt-3">Customers are responsible for lawful and safe use of rented vehicles during the booking period. Damage, misuse, traffic violations, or failure to follow pickup and return instructions may result in fees, claims, or account restrictions.</p>
                </section>
                <section>
                    <h2 class="text-xl font-black text-slate-900">4. Escrow and disputes</h2>
                    <p class="mt-3">Where escrow or payout mechanisms are available, funds are processed according to the platform’s workflow and any dispute resolution process. Smart Rental may pause settlement pending review of claims or supporting evidence.</p>
                </section>
                <section>
                    <h2 class="text-xl font-black text-slate-900">5. Acceptable use</h2>
                    <p class="mt-3">You agree not to misuse the platform, attempt unauthorized access, upload harmful content, or interfere with the security, integrity, or performance of the service.</p>
                </section>
            </div>
        </div>
    </main>

    <footer class="border-t border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl flex-col gap-3 px-6 py-8 text-sm text-slate-500 sm:flex-row sm:items-center sm:justify-between lg:px-8">
            <p>© 2026 Smart Rental. All rights reserved.</p>
            <div class="flex gap-4">
                <a href="aboutus.php" class="hover:text-[#1b4b4b]">About</a>
                <a href="privacy.php" class="hover:text-[#1b4b4b]">Privacy</a>
                <a href="customer/Support&FAQ.php" class="hover:text-[#1b4b4b]">Support</a>
            </div>
        </div>
    </footer>
</body>
</html>
