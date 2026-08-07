<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Site Maintenance | Smart Rental</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            background: #0f172a;
            color: #e2e8f0;
        }
    </style>
</head>
<body class="min-h-screen bg-slate-950 text-white antialiased">
    <div class="min-h-screen flex items-center justify-center px-6 py-12">
        <div class="w-full max-w-3xl rounded-[2rem] border border-slate-800 bg-slate-900/95 p-10 shadow-2xl shadow-slate-950/40">
            <div class="text-center">
                <p class="text-sm font-semibold uppercase tracking-[0.3em] text-emerald-300 mb-4">Scheduled Maintenance</p>
                <h1 class="text-4xl md:text-5xl font-black tracking-tight text-white mb-6">Smart Rental is currently offline for improvements.</h1>
                <p class="mx-auto max-w-2xl text-sm leading-7 text-slate-300">We are performing an important update to improve system reliability and security. Please check back shortly. If you need urgent assistance, contact support.</p>
            </div>

            <div class="mt-10 grid gap-4 sm:grid-cols-2">
                <a href="customer-landing.php" class="inline-flex items-center justify-center rounded-3xl bg-emerald-500 px-6 py-4 text-sm font-black uppercase tracking-[0.2em] text-slate-950 transition hover:bg-emerald-400">Return to homepage</a>
                <a href="mailto:support@smartrental.com" class="inline-flex items-center justify-center rounded-3xl border border-slate-700 px-6 py-4 text-sm font-black uppercase tracking-[0.2em] text-slate-100 transition hover:border-slate-500">Contact support</a>
            </div>

            <p class="mt-10 text-center text-xs uppercase tracking-[0.3em] text-slate-500">Maintenance mode is managed by Smart Rental administrators.</p>
        </div>
    </div>
</body>
</html>
