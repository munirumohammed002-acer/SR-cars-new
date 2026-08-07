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
    <title>About Smart Rental | Trusted vehicle rental in Ghana</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        html { scroll-behavior: smooth; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
    </style>
</head>
<body class="bg-[#f5f7f6] text-slate-700 antialiased">
    <header class="bg-white border-b border-slate-200/80 sticky top-0 z-40">
        <div class="mx-auto flex max-w-7xl items-center justify-between px-6 py-4 lg:px-8">
            <a href="index.php" class="text-2xl font-black uppercase tracking-tight text-[#1b4b4b]">
                Smart<span class="text-[#facd05]">Rental</span>
            </a>
            <nav class="hidden gap-6 text-sm font-semibold text-slate-600 md:flex">
                <a href="index.php" class="hover:text-[#1b4b4b]">Home</a>
                <a href="aboutus.php" class="text-[#1b4b4b]">About</a>
                <a href="privacy.php" class="hover:text-[#1b4b4b]">Privacy</a>
                <a href="terms.php" class="hover:text-[#1b4b4b]">Terms</a>
                <a href="customer/login.php" class="rounded-full bg-[#1b4b4b] px-5 py-2.5 text-white transition hover:bg-[#143a3a]">Log in</a>
            </nav>
        </div>
    </header>

    <main>
        <section class="bg-gradient-to-br from-[#1b4b4b] via-[#214f4f] to-[#0f2f2f] py-20 text-white">
            <div class="mx-auto grid max-w-7xl gap-10 px-6 lg:grid-cols-[1.2fr_0.8fr] lg:px-8">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.35em] text-[#facd05]">About Smart Rental</p>
                    <h1 class="mt-4 text-4xl font-black leading-tight sm:text-5xl">A trusted vehicle rental experience built for Ghanaian mobility.</h1>
                    <p class="mt-6 max-w-2xl text-lg leading-8 text-slate-200">Smart Rental brings together owners, renters, and operators through a transparent platform that prioritizes verified vehicles, secure bookings, and dependable support.</p>
                    <div class="mt-8 flex flex-wrap gap-3">
                        <a href="customer/register.php" class="rounded-full bg-[#facd05] px-6 py-3 text-sm font-black uppercase tracking-[0.2em] text-[#1b4b4b] transition hover:bg-yellow-400">Create Account</a>
                        <a href="customer/browse.php" class="rounded-full border border-white/40 px-6 py-3 text-sm font-black uppercase tracking-[0.2em] text-white transition hover:bg-white/10">Browse Cars</a>
                    </div>
                </div>
                <div class="rounded-[2rem] border border-white/10 bg-white/10 p-8 backdrop-blur">
                    <div class="flex items-center gap-3">
                        <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-[#facd05] text-[#1b4b4b]">
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M10 2.5a1 1 0 0 1 1 1V4h2v-.5a1 1 0 1 1 2 0V4h1.5A2.5 2.5 0 0 1 19 6.5v10A2.5 2.5 0 0 1 16.5 19H7.5A2.5 2.5 0 0 1 5 16.5v-10A2.5 2.5 0 0 1 7.5 4H9v-.5a1 1 0 0 1 1-1Zm5 6H9a1 1 0 0 0 0 2h6a1 1 0 1 0 0-2Zm0 4H9a1 1 0 1 0 0 2h6a1 1 0 1 0 0-2Z"/>
                            </svg>
                        </div>
                        <div>
                            <p class="text-sm font-semibold uppercase tracking-[0.3em] text-[#facd05]">What we do</p>
                            <h2 class="text-xl font-bold text-white">From airport transfers to weekend getaways</h2>
                        </div>
                    </div>
                    <ul class="mt-6 space-y-4 text-sm leading-7 text-slate-200">
                        <li>• Verified fleet listings with owner transparency and booking history.</li>
                        <li>• Flexible rental terms tailored for business travel, family trips, and logistics.</li>
                        <li>• Fast support, secure payments, and clear communication from booking to return.</li>
                    </ul>
                </div>
            </div>
        </section>

        <section class="mx-auto max-w-7xl px-6 py-20 lg:px-8">
            <div class="grid gap-8 lg:grid-cols-3">
                <article class="rounded-[2rem] border border-slate-200 bg-white p-8 shadow-sm">
                    <p class="text-sm font-semibold uppercase tracking-[0.3em] text-[#1b4b4b]">Mission</p>
                    <h3 class="mt-3 text-2xl font-black text-slate-900">Make travel easier and safer.</h3>
                    <p class="mt-4 text-base leading-8 text-slate-600">We exist to make short and long-term vehicle access simple, transparent, and dependable for every customer across Ghana.</p>
                </article>
                <article class="rounded-[2rem] border border-slate-200 bg-white p-8 shadow-sm">
                    <p class="text-sm font-semibold uppercase tracking-[0.3em] text-[#1b4b4b]">Value</p>
                    <h3 class="mt-3 text-2xl font-black text-slate-900">Built for modern journeys.</h3>
                    <p class="mt-4 text-base leading-8 text-slate-600">Our platform supports premium service standards, smooth dispute handling, and dependable maintenance communication for every reservation.</p>
                </article>
                <article class="rounded-[2rem] border border-slate-200 bg-white p-8 shadow-sm">
                    <p class="text-sm font-semibold uppercase tracking-[0.3em] text-[#1b4b4b]">Community</p>
                    <h3 class="mt-3 text-2xl font-black text-slate-900">Connecting owners and drivers.</h3>
                    <p class="mt-4 text-base leading-8 text-slate-600">We give local vehicle owners a trusted avenue to earn, while providing renters with convenience and confidence.</p>
                </article>
            </div>
        </section>

        <section class="bg-white py-20">
            <div class="mx-auto grid max-w-7xl gap-12 px-6 lg:grid-cols-[0.95fr_1.05fr] lg:px-8">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.35em] text-[#facd05]">Why customers choose us</p>
                    <h2 class="mt-3 text-3xl font-black text-slate-900 sm:text-4xl">Reliable service, transparent support, and locally relevant coverage.</h2>
                    <p class="mt-6 text-lg leading-8 text-slate-600">Smart Rental addresses the needs of urban professionals, families, tourists, and business operators with clear policies and dependable vehicle readiness.</p>
                </div>
                <div class="space-y-5 rounded-[2rem] border border-slate-200 bg-slate-50 p-8">
                    <div class="rounded-2xl bg-white p-5 shadow-sm">
                        <h3 class="text-lg font-black text-slate-900">Protection-first booking</h3>
                        <p class="mt-2 text-sm leading-7 text-slate-600">Every booking is backed by verified account checks, escrow-ready payment handling, and a responsive support team.</p>
                    </div>
                    <div class="rounded-2xl bg-white p-5 shadow-sm">
                        <h3 class="text-lg font-black text-slate-900">Flexible fleet options</h3>
                        <p class="mt-2 text-sm leading-7 text-slate-600">Choose from economical sedans, spacious SUVs, and executive vehicles with clear availability and transparent rates.</p>
                    </div>
                    <div class="rounded-2xl bg-white p-5 shadow-sm">
                        <h3 class="text-lg font-black text-slate-900">Clear ownership and liability rules</h3>
                        <p class="mt-2 text-sm leading-7 text-slate-600">Rental responsibilities, maintenance expectations, and customer obligations are outlined before pickup.</p>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <footer class="border-t border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl flex-col gap-3 px-6 py-8 text-sm text-slate-500 sm:flex-row sm:items-center sm:justify-between lg:px-8">
            <p>© 2026 Smart Rental. All rights reserved.</p>
            <div class="flex gap-4">
                <a href="privacy.php" class="hover:text-[#1b4b4b]">Privacy</a>
                <a href="terms.php" class="hover:text-[#1b4b4b]">Terms</a>
                <a href="customer/Support&FAQ.php" class="hover:text-[#1b4b4b]">Support</a>
            </div>
        </div>
    </footer>
</body>
</html>
