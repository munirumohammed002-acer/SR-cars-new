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
    <title>Privacy Policy | Smart Rental</title>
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
                <a href="privacy.php" class="text-[#1b4b4b]">Privacy</a>
                <a href="terms.php" class="hover:text-[#1b4b4b]">Terms</a>
            </nav>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-6 py-16 lg:px-8">
        <div class="rounded-[2rem] border border-slate-200 bg-white p-8 shadow-sm sm:p-12">
            <p class="text-sm font-semibold uppercase tracking-[0.35em] text-[#facd05]">Privacy Policy</p>
            <h1 class="mt-4 text-4xl font-black leading-tight text-slate-900 sm:text-5xl">Your data is handled with care, transparency, and robust safeguards.</h1>
            <p class="mt-6 text-lg leading-8 text-slate-600">Smart Rental processes personal data to support reservations, verify identities, protect payments, and offer customer support. This policy explains what information we collect, how we use it, and the choices available to you.</p>

            <div class="mt-10 space-y-8 text-base leading-8 text-slate-600">
                <section>
                    <h2 class="text-xl font-black text-slate-900">1. Information we collect</h2>
                    <p class="mt-3">We collect profile details such as your full name, email address, phone number, identification data, payment references, and booking history. We may also store vehicle inspection evidence or support communications needed to provide services safely.</p>
                </section>
                <section>
                    <h2 class="text-xl font-black text-slate-900">2. How we use your information</h2>
                    <p class="mt-3">Your information is used to create and manage your account, complete bookings, verify identity, coordinate vehicle handovers, deliver support, and improve platform security. We may contact you about important reservation updates or compliance matters.</p>
                </section>
                <section>
                    <h2 class="text-xl font-black text-slate-900">3. Security protection</h2>
                    <p class="mt-3">We use industry-standard protections, encrypted storage practices, and application-level safeguards to reduce unauthorized access. However, no delivery system is perfect, and users should also protect their login credentials and devices.</p>
                </section>
                <section>
                    <h2 class="text-xl font-black text-slate-900">4. Sharing and retention</h2>
                    <p class="mt-3">We may disclose information to service providers, payment processors, or legal authorities when required to fulfill bookings, prevent fraud, or comply with applicable law. Data is retained only for as long as required to meet operational, legal, or financial obligations.</p>
                </section>
                <section>
                    <h2 class="text-xl font-black text-slate-900">5. Your rights</h2>
                    <p class="mt-3">Depending on your location, you may request access to, correction of, or deletion of your personal data, and you may withdraw consent for certain communications. Please contact our support team to exercise these rights.</p>
                </section>
            </div>
        </div>
    </main>

    <footer class="border-t border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl flex-col gap-3 px-6 py-8 text-sm text-slate-500 sm:flex-row sm:items-center sm:justify-between lg:px-8">
            <p>© 2026 Smart Rental. All rights reserved.</p>
            <div class="flex gap-4">
                <a href="aboutus.php" class="hover:text-[#1b4b4b]">About</a>
                <a href="terms.php" class="hover:text-[#1b4b4b]">Terms</a>
                <a href="customer/Support&FAQ.php" class="hover:text-[#1b4b4b]">Support</a>
            </div>
        </div>
    </footer>
</body>
</html>
