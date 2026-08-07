<?php
require_once __DIR__ . '/../includes/maintenance-check.php';
enforceMaintenanceMode($pdo);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Partner With Us | Smart Rental Car Owner</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;700&family=Segoe+UI:wght@400;700&display=swap');
        :root {
            --brand-primary: #1b4b4b;
            --brand-accent: #facd05;
        }
        .hero-overlay { background: linear-gradient(75deg, rgba(27,75,75,1) 30%, rgba(27,75,75,0.8) 100%); }
    </style>
</head>
<body class="font-['Segoe_UI',Tahoma,Geneva,Verdana,sans-serif] bg-white text-[#1b4b4b] antialiased">

    <header class="bg-white border-b border-gray-100 px-6 py-4 flex items-center justify-between sticky top-0 z-50">
        <div class="logo">
            <h1 class="text-xl font-black uppercase tracking-tighter text-[#1b4b4b]">Smart<span class="text-[#facd05]">Rental</span><span class="ml-2 text-[10px] bg-[#1b4b4b] text-white px-2 py-1 rounded">PARTNER</span></h1>
        </div>
        <nav class="hidden md:flex gap-8 text-[10px] font-black uppercase tracking-widest text-gray-500">
            <a href="../customer-landing.php" class="hover:text-[#1b4b4b]">Renter Site</a>
            <a href="#how-it-works" class="hover:text-[#1b4b4b]">Process</a>
            <a href="#protection" class="hover:text-[#1b4b4b]">Security</a>
            <a href="login.php" class="text-[#1b4b4b] border-b-2 border-[#facd05] pb-1">Owner Login</a>
        </nav>
    </header>

    <main>
        <section class="relative h-[80vh] flex items-center overflow-hidden bg-gray-900">
            <div class="absolute inset-0 z-0">
                <img src="../assets/images/history.jpg" alt="Fleet of cars" class="w-full h-full object-cover opacity-100">
            </div>
            <div class="absolute inset-0 hero-overlay z-10"></div>
            
            <div class="max-w-7xl mx-auto px-6 relative z-20 grid grid-cols-1 lg:grid-cols-2 gap-12 items-center">
                <div class="text-white">
                    <h2 class="text-5xl md:text-6xl font-black uppercase leading-tight mb-6">
                        Turn Your Car Into a <span class="text-[#facd05]">Revenue Engine</span>
                    </h2>
                    <p class="text-lg opacity-80 mb-10 max-w-lg leading-relaxed">
                        Join Ghana's most trusted vehicle rental network. List your vehicle, manage bookings effortlessly, and enjoy guaranteed secure payments.
                    </p>
                    <div class="flex flex-wrap gap-4">
                        <a href="register.php" class="bg-[#facd05] text-[#1b4b4b] px-10 py-4 rounded-2xl font-black text-sm uppercase tracking-widest hover:scale-105 transition shadow-xl">Start Listing Today</a>
                        <a href="#how-it-works" class="border-2 border-white/30 text-white px-10 py-4 rounded-2xl font-black text-sm uppercase tracking-widest hover:bg-white hover:text-[#1b4b4b] transition">How It Works</a>
                    </div>
                </div>
                
                <div class="hidden lg:block bg-white/10 backdrop-blur-md border border-white/20 p-8 rounded-[3rem] text-white">
                    <h3 class="text-xs font-black uppercase tracking-[0.3em] text-[#facd05] mb-8">Estimated Earnings</h3>
                    <div class="space-y-6">
                        <div class="flex justify-between items-center border-b border-white/10 pb-4">
                            <span class="text-sm font-bold">Standard Sedan</span>
                            <span class="text-lg font-black italic">GHS 8,000/mo</span>
                        </div>
                        <div class="flex justify-between items-center border-b border-white/10 pb-4">
                            <span class="text-sm font-bold">Luxury SUV</span>
                            <span class="text-lg font-black italic">GHS 15,000/mo</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-sm font-bold">Logistics Truck</span>
                            <span class="text-lg font-black italic">GHS 22,000/mo</span>
                        </div>
                    </div>
                    <p class="text-[9px] mt-8 opacity-50 uppercase font-bold text-center italic">*Based on 75% average monthly utilization</p>
                </div>
            </div>
        </section>

        <section id="protection" class="py-24 bg-white">
            <div class="max-w-7xl mx-auto px-6">
                <div class="text-center mb-16">
                    <h3 class="text-sm font-black uppercase tracking-[0.4em] text-gray-400 mb-4">The Smart Advantage</h3>
                    <h2 class="text-4xl font-black uppercase text-[#1b4b4b]">Safety First, Profit Second</h2>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-12">
                    <div class="p-8 bg-[#f9f9f8] rounded-[2.5rem] border border-gray-50 group hover:bg-[#1b4b4b] transition-all duration-500">
                        <div class="w-12 h-12 bg-[#facd05] rounded-2xl mb-6 flex items-center justify-center text-[#1b4b4b] font-black">1</div>
                        <h4 class="text-xl font-black uppercase mb-4 group-hover:text-white">Verified Renters</h4>
                        <p class="text-sm text-gray-500 group-hover:text-white/70 leading-relaxed">Every renter undergoes a rigorous identity and background check. We only allow trusted drivers onto your seats.</p>
                    </div>

                    <div class="p-8 bg-[#f9f9f8] rounded-[2.5rem] border border-gray-50 group hover:bg-[#1b4b4b] transition-all duration-500">
                        <div class="w-12 h-12 bg-[#facd05] rounded-2xl mb-6 flex items-center justify-center text-[#1b4b4b] font-black">2</div>
                        <h4 class="text-xl font-black uppercase mb-4 group-hover:text-white">Escrow Security</h4>
                        <p class="text-sm text-gray-500 group-hover:text-white/70 leading-relaxed">All payments are captured upfront and held in our secure escrow. Your revenue is guaranteed before the trip begins.</p>
                    </div>

                    <div class="p-8 bg-[#f9f9f8] rounded-[2.5rem] border border-gray-50 group hover:bg-[#1b4b4b] transition-all duration-500">
                        <div class="w-12 h-12 bg-[#facd05] rounded-2xl mb-6 flex items-center justify-center text-[#1b4b4b] font-black">3</div>
                        <h4 class="text-xl font-black uppercase mb-4 group-hover:text-white">Fleet Monitoring</h4>
                        <p class="text-sm text-gray-500 group-hover:text-white/70 leading-relaxed">Integrated GPS tracking and geofencing come standard. Monitor your asset's location and status in real-time from your dashboard.</p>
                    </div>
                </div>
            </div>
        </section>

        <section id="how-it-works" class="py-24 bg-[#1b4b4b] text-white">
            <div class="max-w-7xl mx-auto px-6 grid grid-cols-1 lg:grid-cols-2 gap-20 items-center">
                <div class="space-y-12">
                    <h3 class="text-4xl font-black uppercase italic tracking-tight">4 Simple Steps<br>to First Revenue</h3>
                    
                    <div class="space-y-8">
                        <div class="flex gap-6">
                            <div class="shrink-0 w-8 h-8 rounded-full border-2 border-[#facd05] flex items-center justify-center text-[10px] font-black">01</div>
                            <div>
                                <h5 class="text-sm font-black uppercase">Register Business Profile</h5>
                                <p class="text-xs opacity-60 mt-1">Upload your ID and business documentation for institutional verification.</p>
                            </div>
                        </div>
                        <div class="flex gap-6">
                            <div class="shrink-0 w-8 h-8 rounded-full border-2 border-[#facd05] flex items-center justify-center text-[10px] font-black">02</div>
                            <div>
                                <h5 class="text-sm font-black uppercase">List Your Asset</h5>
                                <p class="text-xs opacity-60 mt-1">Provide VIN, photos, and maintenance logs for our technical review.</p>
                            </div>
                        </div>
                        <div class="flex gap-6">
                            <div class="shrink-0 w-8 h-8 rounded-full border-2 border-[#facd05] flex items-center justify-center text-[10px] font-black">03</div>
                            <div>
                                <h5 class="text-sm font-black uppercase">Set Availability & Price</h5>
                                <p class="text-xs opacity-60 mt-1">Use our smart-pricing tool or set your own daily rates and calendar.</p>
                            </div>
                        </div>
                        <div class="flex gap-6">
                            <div class="shrink-0 w-8 h-8 rounded-full border-2 border-[#facd05] flex items-center justify-center text-[10px] font-black">04</div>
                            <div>
                                <h5 class="text-sm font-black uppercase">Accept Bookings</h5>
                                <p class="text-xs opacity-60 mt-1">Coordinate handovers via the app and watch your revenue grow.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="bg-white/5 rounded-[3rem] p-4 border border-white/10">
                    <img src="../assets/images/owner-dashboard-preview.jpg" alt="Dashboard Preview" class="rounded-[2.5rem] shadow-2xl">
                </div>
            </div>
        </section>
    </main>

    <footer class="py-20 bg-white">
        <div class="max-w-7xl mx-auto px-6 text-center">
            <h4 class="text-3xl font-black uppercase text-[#1b4b4b] mb-4">Ready to Partner?</h4>
            <p class="text-gray-400 mb-10 font-bold text-sm uppercase tracking-widest">Join 450+ verified owners across the region</p>
            <a href="register.php" class="inline-block bg-[#1b4b4b] text-white px-12 py-5 rounded-2xl font-black text-sm uppercase tracking-widest hover:bg-gray-800 transition shadow-xl">Register as Owner</a>
            
            <div class="mt-20 pt-8 border-t border-gray-50 flex flex-col md:flex-row justify-between items-center gap-4">
                <p class="text-[9px] font-black text-gray-400 uppercase tracking-widest">&copy; 2026 Smart Rental Trust Network. All rights reserved.</p>
                <div class="flex gap-6">
                    <a href="#" class="text-[9px] font-black text-gray-400 uppercase tracking-widest hover:text-[#1b4b4b]">Owner Terms</a>
                    <a href="#" class="text-[9px] font-black text-gray-400 uppercase tracking-widest hover:text-[#1b4b4b]">Insurance Policy</a>
                    <a href="#" class="text-[9px] font-black text-gray-400 uppercase tracking-widest hover:text-[#1b4b4b]">Partner Support</a>
                </div>
            </div>
        </div>
    </footer>

</body>
</html>
