<?php
session_start();
require_once '../db.php';
require_once __DIR__ . '/../includes/security.php';
$supportCustomerName = $_SESSION['user_name'] ?? '';
$supportUserId = $_SESSION['user_id'] ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Support & Help Center | Smart Rental</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800&display=swap');
        body { font-family: 'Inter', sans-serif; }
        .logo h1 {
            font-size: 24px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: -1px;
            color: #1b4b4b;
            margin: 0;
        }
        .logo span { color: #facd05; }
        .faq-card:hover { border-color: #1b4b4b; }
        details summary::-webkit-details-marker { display: none; }
    </style>
</head>
<body class="bg-[#f9f9f8] text-[#1b4b4b]">
    <?php require_once 'includes/header.php'; ?>

    <section class="bg-[#1b4b4b] py-20 relative overflow-hidden">
        <div class="absolute inset-0 opacity-10 bg-[url('https://www.transparenttextures.com/patterns/carbon-fibre.png')]"></div>
        <div class="max-w-4xl mx-auto px-6 relative z-10 text-center">
            <h1 class="text-4xl md:text-5xl font-black text-white mb-6 uppercase tracking-tight">How can we <span class="text-yellow-400">secure</span> your journey?</h1>
            <div class="relative max-w-2xl mx-auto">
                <input type="text" placeholder="Search for verification, insurance, or legal help..." class="w-full px-8 py-5 rounded-[2rem] bg-white shadow-2xl text-sm outline-none pr-16 font-medium">
                <button class="absolute right-4 top-1/2 -translate-y-1/2 bg-[#1b4b4b] p-3 rounded-full text-yellow-400">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                </button>
            </div>
        </div>
    </section>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-8 mb-20">
            <div class="bg-white p-8 rounded-[2.5rem] border border-gray-100 shadow-sm faq-card transition-all">
                <div class="w-12 h-12 bg-blue-100 text-blue-600 rounded-2xl flex items-center justify-center mb-6">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                </div>
                <h3 class="font-black uppercase text-sm tracking-widest mb-4">Verification Help</h3>
                <p class="text-xs text-gray-500 leading-relaxed mb-6">Troubleshoot biometric matching, driver's license uploads, and profile verification status.</p>
                <a href="#" class="text-xs font-black text-blue-600 uppercase tracking-widest hover:underline italic">Resolve ID Issues →</a>
            </div>

            <div class="bg-white p-8 rounded-[2.5rem] border border-gray-100 shadow-sm faq-card transition-all">
                <div class="w-12 h-12 bg-green-100 text-green-600 rounded-2xl flex items-center justify-center mb-6">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-10V4m0 10V4m-4 6h4"></path></svg>
                </div>
                <h3 class="font-black uppercase text-sm tracking-widest mb-4">Insurance & Legal</h3>
                <p class="text-xs text-gray-500 leading-relaxed mb-6">Understanding your rental contract, liability limits, and the claims process for verified trips.</p>
                <a href="#" class="text-xs font-black text-green-600 uppercase tracking-widest hover:underline italic">Policy Overview →</a>
            </div>

            <div class="bg-white p-8 rounded-[2.5rem] border border-gray-100 shadow-sm faq-card transition-all">
                <div class="w-12 h-12 bg-yellow-100 text-yellow-600 rounded-2xl flex items-center justify-center mb-6">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 005.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                </div>
                <h3 class="font-black uppercase text-sm tracking-widest mb-4">Reviews & Dispute</h3>
                <p class="text-xs text-gray-500 leading-relaxed mb-6">Contest a rating, report an unverified interaction, or seek mediation with an owner.</p>
                <a href="#" class="text-xs font-black text-yellow-600 uppercase tracking-widest hover:underline italic">Mediation Portal →</a>
            </div>
        </div>

        <div class="max-w-3xl mx-auto">
            <h2 class="text-2xl font-black uppercase tracking-tight text-center mb-12">Security & Trust FAQs</h2>
            <div class="space-y-4">
                <details class="group bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                    <summary class="flex justify-between items-center p-6 cursor-pointer list-none">
                        <span class="text-sm font-bold uppercase tracking-tight">What happens if a vehicle is unverified?</span>
                        <span class="bg-gray-100 p-2 rounded-full group-open:rotate-180 transition-transform">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        </span>
                    </summary>
                    <div class="px-6 pb-6 text-xs text-gray-500 leading-relaxed">
                        Smart Rental strictly prohibits the listing of unverified vehicles. Every car must pass our 50-point inspection. If a vehicle's status expires, it is automatically hidden from the Garage.
                    </div>
                </details>

                <details class="group bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                    <summary class="flex justify-between items-center p-6 cursor-pointer list-none">
                        <span class="text-sm font-bold uppercase tracking-tight">How is my biometric data secured?</span>
                        <span class="bg-gray-100 p-2 rounded-full group-open:rotate-180 transition-transform">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        </span>
                    </summary>
                    <div class="px-6 pb-6 text-xs text-gray-500 leading-relaxed">
                        We utilize AES-256 bank-level encryption. Your structural trust data is hashed and never stored as raw imagery on our primary servers.
                    </div>
                </details>

                <details class="group bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                    <summary class="flex justify-between items-center p-6 cursor-pointer list-none">
                        <span class="text-sm font-bold uppercase tracking-tight">Who pays for insurance in case of a mishap?</span>
                        <span class="bg-gray-100 p-2 rounded-full group-open:rotate-180 transition-transform">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        </span>
                    </summary>
                    <div class="px-6 pb-6 text-xs text-gray-500 leading-relaxed">
                        Our Institutional Insurance covers both parties. The renter is responsible for a fixed deductible, while the rest is handled directly between Smart Rental and our partner insurers in Ghana.
                    </div>
                </details>
            </div>
        </div>

        <div class="mt-20 bg-white rounded-[3rem] p-12 border border-gray-100 shadow-xl flex flex-col md:flex-row items-center gap-12">
            <div class="md:w-1/2">
                <h2 class="text-3xl font-black uppercase tracking-tighter mb-4">Still need <span class="text-yellow-500">claraification?</span></h2>
                <p class="text-gray-500 text-sm leading-relaxed mb-8">Our specialized Trust Officers are available 24/7 to assist with legal, structural, or social trust concerns.</p>
                <div class="space-y-4">
                    <div class="flex items-center gap-4">
                        <div class="w-10 h-10 bg-[#1b4b4b] rounded-full flex items-center justify-center text-yellow-400">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                        </div>
                        <span class="text-sm font-bold uppercase">support@smartrent.com</span>
                    </div>
                    <div class="flex items-center gap-4">
                        <div class="w-10 h-10 bg-[#1b4b4b] rounded-full flex items-center justify-center text-yellow-400">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M17 8h2a2 2 0 012 2v6a2 2 0 01-2 2h-2v4l-4-4H9a1.994 1.994 0 01-1.414-.586m0 0L11 14h4a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2v4l.586-.586z"></path></svg>
                        </div>
                        <span class="text-sm font-bold uppercase">Live Chat (Verified Users Only)</span>
                    </div>
                </div>
            </div>
            <div class="md:w-1/2 w-full">
                <?php if ($supportUserId): ?>
                <form class="space-y-4" action="submit-support.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken('customer-support'), ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="grid grid-cols-2 gap-4">
                        <input type="text" name="account_id" value="<?php echo htmlspecialchars((string) $supportUserId); ?>" readonly class="w-full px-6 py-4 rounded-2xl bg-gray-50 border-none text-xs outline-none focus:ring-2 focus:ring-[#1b4b4b] font-bold">
                        <select name="subject" class="w-full px-6 py-4 rounded-2xl bg-gray-50 border-none text-xs outline-none focus:ring-2 focus:ring-[#1b4b4b] font-bold">
                            <option>General</option>
                            <option>Verification</option>
                            <option>Legal</option>
                        </select>
                    </div>
                    <textarea rows="4" name="description" placeholder="Describe your trust concern..." class="w-full px-6 py-4 rounded-2xl bg-gray-50 border-none text-xs outline-none focus:ring-2 focus:ring-[#1b4b4b] font-bold"></textarea>
                    <button type="submit" class="w-full bg-[#1b4b4b] text-yellow-400 font-black py-5 rounded-2xl uppercase tracking-widest text-xs hover:bg-black transition-all">Submit Trust Query</button>
                </form>
                <?php else: ?>
                <div class="rounded-2xl border border-dashed border-gray-200 bg-gray-50 p-6 text-center text-sm text-gray-500">
                    Please <a class="font-black text-[#1b4b4b] underline" href="login.php">log in</a> to submit a support ticket.
                </div>
                <?php endif; ?>
            </div>
        </div>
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
                        <li><a href="dashboard.php" class="hover:text-yellow-600 transition">Dashboard</a></li>
                        <li><a href="aboutus.php" class="hover:text-yellow-600 transition">Our Story</a></li>
                        <li><a href="browse.php" class="hover:text-yellow-600 transition">Browse Vehicles</a></li>
                        <li><a href="Support&FAQ.php" class="hover:text-yellow-600 transition">Support</a></li>
                    </ul>
                </div>

                <div class="lg:col-span-2 md:col-span-4">
                    <h4 class="text-sm font-black uppercase text-gray-900 tracking-widest mb-6">Support</h4>
                    <ul class="space-y-4 text-gray-600 text-sm">
                        <li><a href="Support&FAQ.php" class="hover:text-yellow-600 transition">FAQs</a></li>
                        <li><a href="tel:+233200853940" class="hover:text-yellow-600 transition">Contact Us</a></li>
                        <li><a href="../privacy.php" class="hover:text-yellow-600 transition">Privacy Policy</a></li>
                        <li><a href="../terms.php" class="hover:text-yellow-600 transition">Terms of Service</a></li>
                    </ul>
                </div>

                <div class="lg:col-span-4 md:col-span-4">
                    <h4 class="text-sm font-black uppercase text-gray-900 tracking-widest mb-6">Newsletter</h4>
                    <p class="text-gray-500 text-sm mb-6">Get notified about the latest additions to our fleet and exclusive discounts.</p>
                    <form action="#" method="POST" class="flex gap-2" data-newsletter-form="true">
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
    <script src="./js/cust-ui.js"></script>
</body>
</html>


