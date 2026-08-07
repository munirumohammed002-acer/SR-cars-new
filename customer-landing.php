<?php
require_once __DIR__ . '/includes/maintenance-check.php';
require_once __DIR__ . '/includes/security.php';
enforceMaintenanceMode($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'public-landing')) {
        // Invalid CSRF token for public landing forms - ignore submission
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Rental | Trust-Based Vehicle Rental Platform</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        /* Smooth scrolling for anchor links */
        html { scroll-behavior: smooth; }
        .hero-gradient { background: linear-gradient(to bottom, rgba(0,0,0,0.7) 0%, rgba(0,0,0,0.3) 50%, rgba(0,0,0,0.1) 100%); }
    </style>
</head>
<body class="font-sans antialiased text-gray-900">

    <header class="bg-white sticky top-0 z-50 shadow-sm">
        <div class="container max-w-7xl mx-auto px-6 py-4 flex items-center justify-between">
            <div class="logo text-2xl font-extrabold text-[#1b4b4b] leading-tight">
                SMART<br/><span class="text-yellow-500">RENTAL</span>
            </div>
            <nav class="hidden md:flex items-center gap-8 text-sm font-medium">
                <a href="#hero" class="text-gray-700 hover:text-[#1b4b4b] transition">Home</a>
                <a href="aboutus.php" class="text-gray-700 hover:text-[#1b4b4b] transition">About</a>
                <a href="#whyus" class="text-gray-700 hover:text-[#1b4b4b] transition">Why Us</a>
                <a href="#cotm" class="text-gray-700 hover:text-[#1b4b4b] transition">Special Offers</a>
                <a href="tel:+233200853940" class="text-gray-700 hover:text-[#1b4b4b] transition">Contact</a>
                <a href="./customer/login.php" class="px-5 py-2.5 rounded-lg bg-yellow-400 text-[#1b4b4b] font-bold shadow-sm hover:bg-yellow-500 transition">Log in</a>
            </nav>
        </div>
    </header>

    <main>
        <section id="hero" class="relative h-[85vh] flex items-center overflow-hidden">
            <div class="absolute inset-0 bg-cover bg-center transition-transform duration-1000 hover:scale-105" 
                 style="background-image: url('./assets/images/dextar-vision-4JztXiioPHI-unsplash.jpg');"></div>
            <div class="absolute inset-0 hero-gradient"></div>
            
            <div class="container relative z-10 max-w-7xl mx-auto px-6">
                <div class="max-w-2xl">
                    <h1 class="text-5xl md:text-7xl font-black uppercase text-yellow-400 leading-none">
                        SMART RENTAL
                    </h1>
                    <p class="mt-4 text-xl md:text-2xl text-gray-100 font-light italic">
                        - Comfortable driving everywhere
                    </p>
                    <p class="mt-6 text-gray-200 text-lg hidden md:block leading-relaxed">
                        Reliable vehicles, exceptional service, and transparent pricing. 
                        Building trust in every mile since 2014.
                    </p>
                    <div class="mt-10 flex flex-wrap gap-4">
                        <a href="./customer/browse.php" class="bg-yellow-400 text-[#1b4b4b] px-8 py-4 rounded-full font-bold text-lg hover:bg-yellow-500 shadow-lg transform hover:-translate-y-1 transition">
                            START RENTING TODAY
                        </a>
                        <a href="./owners/index.php" class="border-2 border-white text-white px-8 py-4 rounded-full font-bold text-lg hover:bg-white hover:text-[#1b4b4b] transition">
                            JOIN AS AN OWNER
                        </a>
                    </div>
                </div>
            </div>
        </section>

        <section class="py-20 bg-gray-50">
            <div class="max-w-7xl mx-auto px-6">
                <div class="text-center mb-12">
                    <span class="text-sm text-yellow-600 font-bold tracking-widest uppercase">Categories</span>
                    <h2 class="text-4xl font-black text-gray-900 mt-2">Explore Our Fleet</h2>
                    <div class="w-20 h-1.5 bg-yellow-400 mx-auto mt-4 rounded-full"></div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-8">
                    <div class="bg-white rounded-2xl overflow-hidden shadow-md hover:shadow-2xl transition-all duration-300 group">
                        <div class="relative overflow-hidden">
                            <img src="./assets/images/homepage1.jpg" alt="SUVs" class="w-full h-56 object-cover group-hover:scale-110 transition-transform duration-500">
                            <div class="absolute top-4 right-4 bg-yellow-400 text-[#1b4b4b] text-xs font-bold px-3 py-1 rounded-full uppercase">Popular</div>
                        </div>
                        <div class="p-6">
                            <h3 class="text-xl font-bold text-gray-800">SUVs</h3>
                            <p class="text-sm text-gray-600 mt-2 line-clamp-2">Space, power, and adventure. Built for every Ghanian terrain.</p>
                            <a href="customer/details.php?id=1" class="mt-6 w-full text-center block border-2 border-[#1b4b4b] text-[#1b4b4b] px-4 py-2.5 rounded-lg font-bold hover:bg-[#1b4b4b] hover:text-white transition">VIEW SELECTION</a>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl overflow-hidden shadow-md hover:shadow-2xl transition-all duration-300 group">
                        <div class="relative overflow-hidden">
                            <img src="./assets/images/homepage2.jpg" alt="Sedans" class="w-full h-56 object-cover group-hover:scale-110 transition-transform duration-500">
                        </div>
                        <div class="p-6">
                            <h3 class="text-xl font-bold text-gray-800">Sedans</h3>
                            <p class="text-sm text-gray-600 mt-2 line-clamp-2">Comfort and style for your everyday city drives and business meetings.</p>
                            <a href="customer/details.php?id=2" class="mt-6 w-full text-center block border-2 border-[#1b4b4b] text-[#1b4b4b] px-4 py-2.5 rounded-lg font-bold hover:bg-[#1b4b4b] hover:text-white transition">VIEW SELECTION</a>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl overflow-hidden shadow-md hover:shadow-2xl transition-all duration-300 group">
                        <div class="relative overflow-hidden">
                            <img src="./assets/images/homepage4.jpg" alt="Luxury" class="w-full h-56 object-cover group-hover:scale-110 transition-transform duration-500">
                        </div>
                        <div class="p-6">
                            <h3 class="text-xl font-bold text-gray-800">Luxury</h3>
                            <p class="text-sm text-gray-600 mt-2 line-clamp-2">Drive premium. Arrive unforgettable with our high-end executive fleet.</p>
                            <a href="customer/details.php?id=3" class="mt-6 w-full text-center block border-2 border-[#1b4b4b] text-[#1b4b4b] px-4 py-2.5 rounded-lg font-bold hover:bg-[#1b4b4b] hover:text-white transition">VIEW SELECTION</a>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl overflow-hidden shadow-md hover:shadow-2xl transition-all duration-300 group">
                        <div class="relative overflow-hidden">
                            <img src="./assets/images/homepage3.jpg" alt="Trucks" class="w-full h-56 object-cover group-hover:scale-110 transition-transform duration-500">
                        </div>
                        <div class="p-6">
                            <h3 class="text-xl font-bold text-gray-800">Trucks</h3>
                            <p class="text-sm text-gray-600 mt-2 line-clamp-2">Heavy-duty power and reliability for your toughest logistical tasks.</p>
                            <a href="customer/details.php?id=4" class="mt-6 w-full text-center block border-2 border-[#1b4b4b] text-[#1b4b4b] px-4 py-2.5 rounded-lg font-bold hover:bg-[#1b4b4b] hover:text-white transition">VIEW SELECTION</a>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section id="whyus" class="py-24 bg-white">
            <div class="max-w-7xl mx-auto px-6 grid grid-cols-1 lg:grid-cols-2 gap-16 items-center">
                <div class="order-2 lg:order-1">
                    <span class="text-yellow-600 font-bold tracking-widest uppercase">— OUR MISSION</span>
                    <h2 class="text-5xl font-black text-gray-900 mt-4 leading-tight">15 Years of Excellence in Vehicle Rental</h2>
                    <p class="text-xl font-medium text-gray-600 mt-6 leading-relaxed italic">
                        "We do everything for you to drive with maximum comfort and total peace of mind."
                    </p>
                    <p class="text-gray-600 mt-6 leading-relaxed">
                        Since our inception, SMART RENTAL has focused on bridging the gap between vehicle owners and renters through a robust trust framework. Whether it's a quick business trip or a cross-country adventure, our fleet is maintained to the highest safety standards.
                    </p>
                    <div class="mt-10 flex flex-wrap gap-4">
                        <a href="tel:+233200853940" class="bg-[#1b4b4b] text-white px-8 py-4 rounded-xl font-bold hover:bg-[#143a3a] transition shadow-lg">
                            TALK TO AN AGENT
                        </a>
                        <a href="#whyus" class="border-2 border-gray-200 text-gray-800 px-8 py-4 rounded-xl font-bold hover:border-[#1b4b4b] transition">
                            LEARN MORE
                        </a>
                    </div>
                </div>
                <div class="order-1 lg:order-2 relative">
                    <div class="absolute -top-4 -left-4 w-24 h-24 bg-yellow-400 rounded-2xl -z-10"></div>
                    <div class="rounded-3xl overflow-hidden shadow-2xl h-[500px]">
                        <img src="./assets/images/about.jpg" alt="Fleet quality" class="w-full h-full object-cover">
                    </div>
                    <div class="absolute -bottom-6 -right-6 bg-white p-6 rounded-2xl shadow-xl border border-gray-100 hidden md:block">
                        <p class="text-3xl font-black text-[#1b4b4b]">100%</p>
                        <p class="text-sm font-bold text-gray-500 uppercase">Verified Fleet</p>
                    </div>
                </div>
            </div>
        </section>

        <section id="cotm" class="py-20 bg-gray-900 text-white">
            <div class="max-w-7xl mx-auto px-6">
                <div class="flex flex-col md:flex-row justify-between items-end mb-12 gap-4">
                    <div class="text-left">
                        <span class="text-yellow-400 font-bold uppercase tracking-widest">Best Offers</span>
                        <h2 class="text-4xl font-black mt-2">Cars of the Month</h2>
                    </div>
                    <p class="text-gray-400 max-w-md">Exclusive monthly rates on our most requested vehicles. Limited time availability.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-8">
                    <div class="bg-white/5 backdrop-blur-md rounded-2xl overflow-hidden border border-white/10 hover:border-yellow-400/50 transition">
                        <div class="h-52 relative">
                            <img src="./assets/images/cotm1.jpg" alt="Ford Explorer" class="w-full h-full object-cover">
                            <div class="absolute top-4 left-4 bg-red-600 text-white text-[10px] font-black px-2 py-1 rounded uppercase">10% OFF</div>
                        </div>
                        <div class="p-6">
                            <h4 class="text-xl font-bold text-white">Ford Explorer</h4>
                            <p class="text-sm text-gray-400 mt-2">Perfect for family road trips. 7-seater with premium safety features.</p>
                            <div class="mt-6 flex justify-between items-center">
                                <div>
                                    <p class="text-2xl font-black text-yellow-400">GHS 770<span class="text-xs text-gray-400 font-normal">/day</span></p>
                                </div>
                                <a href="#request" class="bg-white text-black px-4 py-2 rounded-lg font-bold text-sm hover:bg-yellow-400 transition">RESERVE</a>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white/5 backdrop-blur-md rounded-2xl overflow-hidden border border-white/10 hover:border-yellow-400/50 transition">
                        <div class="h-52 relative">
                            <img src="./assets/images/cotm2.jpg" alt="Honda Accord" class="w-full h-full object-cover">
                            <div class="absolute top-4 left-4 bg-red-600 text-white text-[10px] font-black px-2 py-1 rounded uppercase">8% OFF</div>
                        </div>
                        <div class="p-6">
                            <h4 class="text-xl font-bold text-white">Honda Accord</h4>
                            <p class="text-sm text-gray-400 mt-2">Sleek, fuel-efficient, and professional. Ideal for city executives.</p>
                            <div class="mt-6 flex justify-between items-center">
                                <div>
                                    <p class="text-2xl font-black text-yellow-400">GHS 850<span class="text-xs text-gray-400 font-normal">/day</span></p>
                                </div>
                                <a href="#request" class="bg-white text-black px-4 py-2 rounded-lg font-bold text-sm hover:bg-yellow-400 transition">RESERVE</a>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white/5 backdrop-blur-md rounded-2xl overflow-hidden border border-white/10 hover:border-yellow-400/50 transition">
                        <div class="h-52 relative">
                            <img src="./assets/images/cotm3.jpg" alt="Mercedes C-Class" class="w-full h-full object-cover">
                            <div class="absolute top-4 left-4 bg-red-600 text-white text-[10px] font-black px-2 py-1 rounded uppercase">12% OFF</div>
                        </div>
                        <div class="p-6">
                            <h4 class="text-xl font-bold text-white">Mercedes C-Class</h4>
                            <p class="text-sm text-gray-400 mt-2">The ultimate statement in luxury and performance for special events.</p>
                            <div class="mt-6 flex justify-between items-center">
                                <div>
                                    <p class="text-2xl font-black text-yellow-400">GHS 1,290<span class="text-xs text-gray-400 font-normal">/day</span></p>
                                </div>
                                <a href="#request" class="bg-white text-black px-4 py-2 rounded-lg font-bold text-sm hover:bg-yellow-400 transition">RESERVE</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section id="request" class="py-24 bg-cover bg-fixed bg-center relative" style="background-image: url('./assets/images/request-bg.jpg');">
            <div class="absolute inset-0 bg-[#1b4b4b]/80 backdrop-blur-sm"></div>
            <div class="max-w-4xl mx-auto px-6 relative z-10">
                <div class="bg-white rounded-3xl p-8 md:p-12 shadow-2xl">
                    <div class="text-center mb-10">
                        <h3 class="text-3xl font-black text-gray-900">Request a Tailored Quote</h3>
                        <p class="text-gray-600 mt-3">Provide your details and we'll craft a rental package that fits your specific needs.</p>
                    </div>

                    <form action="#" method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('public-landing'), ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="flex flex-col gap-1">
                            <label class="text-xs font-bold text-gray-500 uppercase ml-1">Full Name</label>
                            <input name="name" type="text" placeholder="John Doe" class="w-full p-4 border border-gray-200 rounded-xl focus:border-yellow-400 focus:ring-0 outline-none transition" required>
                        </div>
                        <div class="flex flex-col gap-1">
                            <label class="text-xs font-bold text-gray-500 uppercase ml-1">Email Address</label>
                            <input name="email" type="email" placeholder="john@example.com" class="w-full p-4 border border-gray-200 rounded-xl focus:border-yellow-400 focus:ring-0 outline-none transition" required>
                        </div>
                        <div class="flex flex-col gap-1">
                            <label class="text-xs font-bold text-gray-500 uppercase ml-1">Phone Number</label>
                            <input name="phone" type="tel" placeholder="+233..." class="w-full p-4 border border-gray-200 rounded-xl focus:border-yellow-400 focus:ring-0 outline-none transition" required>
                        </div>
                        <div class="flex flex-col gap-1">
                            <label class="text-xs font-bold text-gray-500 uppercase ml-1">Vehicle Type</label>
                            <select name="vehicle" class="w-full p-4 border border-gray-200 rounded-xl focus:border-yellow-400 outline-none transition bg-white cursor-pointer">
                                <option>Any available vehicle</option>
                                <option>SUV</option>
                                <option>Sedan</option>
                                <option>Luxury</option>
                                <option>Truck</option>
                            </select>
                        </div>
                        <div class="flex flex-col gap-1 md:col-span-2">
                            <label class="text-xs font-bold text-gray-500 uppercase ml-1">Requirements / Notes</label>
                            <textarea name="notes" placeholder="Tell us about your trip dates, chauffeur needs, or specific preferences..." class="w-full p-4 border border-gray-200 rounded-xl focus:border-yellow-400 outline-none transition" rows="4"></textarea>
                        </div>
                        <button type="submit" class="md:col-span-2 bg-yellow-400 text-[#1b4b4b] py-5 rounded-xl font-black text-lg uppercase tracking-wider hover:bg-yellow-500 shadow-lg transform active:scale-95 transition">
                            Send My Request
                        </button>
                    </form>
                </div>
            </div>
        </section>

        <section id="pricing" class="py-24 bg-white">
            <div class="max-w-7xl mx-auto px-6">
                <div class="text-center mb-16">
                    <h2 class="text-4xl font-black text-gray-900">Simple, Clear Pricing</h2>
                    <p class="text-gray-600 mt-4 text-lg">No hidden fees. No surprises. Just reliable transportation.</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-8 max-w-6xl mx-auto">
                    <div class="bg-gray-50 p-10 rounded-3xl border border-gray-100 hover:border-yellow-400 transition-all flex flex-col">
                        <h3 class="text-xl font-bold text-gray-800">Economy</h3>
                        <p class="mt-6 text-5xl font-black text-[#1b4b4b]">GHS 929<span class="text-sm text-gray-500 font-bold uppercase tracking-tighter">/day</span></p>
                        <ul class="mt-8 space-y-4 flex-grow">
                            <li class="flex items-center gap-3 text-gray-600">
                                <span class="w-2 h-2 bg-yellow-400 rounded-full"></span> Compact & Hatchbacks
                            </li>
                            <li class="flex items-center gap-3 text-gray-600">
                                <span class="w-2 h-2 bg-yellow-400 rounded-full"></span> Basic Insurance
                            </li>
                            <li class="flex items-center gap-3 text-gray-600">
                                <span class="w-2 h-2 bg-yellow-400 rounded-full"></span> 24/7 Roadside Support
                            </li>
                        </ul>
                        <a href="#request" class="mt-10 block w-full text-center bg-white border-2 border-gray-200 py-3 rounded-xl font-bold hover:border-yellow-400 transition">Get Started</a>
                    </div>

                    <div class="bg-white p-10 rounded-3xl border-4 border-[#1b4b4b] shadow-2xl relative transform md:-translate-y-4">
                        <div class="absolute -top-4 left-1/2 -translate-x-1/2 bg-[#1b4b4b] text-yellow-400 px-6 py-1 rounded-full text-xs font-black uppercase tracking-widest">Recommended</div>
                        <h3 class="text-xl font-bold text-gray-800">Standard</h3>
                        <p class="mt-6 text-5xl font-black text-[#1b4b4b]">GHS 1,549<span class="text-sm text-gray-500 font-bold uppercase tracking-tighter">/day</span></p>
                        <ul class="mt-8 space-y-4">
                            <li class="flex items-center gap-3 text-gray-700 font-medium">
                                <span class="w-2 h-2 bg-yellow-400 rounded-full"></span> Sedans & Midsize SUVs
                            </li>
                            <li class="flex items-center gap-3 text-gray-700 font-medium">
                                <span class="w-2 h-2 bg-yellow-400 rounded-full"></span> Comprehensive Insurance
                            </li>
                            <li class="flex items-center gap-3 text-gray-700 font-medium">
                                <span class="w-2 h-2 bg-yellow-400 rounded-full"></span> Flexible Pickup/Dropoff
                            </li>
                            <li class="flex items-center gap-3 text-gray-700 font-medium">
                                <span class="w-2 h-2 bg-yellow-400 rounded-full"></span> GPS Included
                            </li>
                        </ul>
                        <a href="#request" class="mt-10 block w-full text-center bg-[#1b4b4b] text-yellow-400 py-4 rounded-xl font-black shadow-lg hover:bg-gray-800 transition">Select Plan</a>
                    </div>

                    <div class="bg-gray-50 p-10 rounded-3xl border border-gray-100 hover:border-yellow-400 transition-all flex flex-col">
                        <h3 class="text-xl font-bold text-gray-800">Premium</h3>
                        <p class="mt-6 text-5xl font-black text-[#1b4b4b]">GHS 1,999<span class="text-sm text-gray-500 font-bold uppercase tracking-tighter">/day</span></p>
                        <ul class="mt-8 space-y-4 flex-grow">
                            <li class="flex items-center gap-3 text-gray-600">
                                <span class="w-2 h-2 bg-yellow-400 rounded-full"></span> High-End Luxury Fleet
                            </li>
                            <li class="flex items-center gap-3 text-gray-600">
                                <span class="w-2 h-2 bg-yellow-400 rounded-full"></span> Priority Concierge
                            </li>
                            <li class="flex items-center gap-3 text-gray-600">
                                <span class="w-2 h-2 bg-yellow-400 rounded-full"></span> Zero-Liability Insurance
                            </li>
                        </ul>
                        <a href="#request" class="mt-10 block w-full text-center bg-white border-2 border-gray-200 py-3 rounded-xl font-bold hover:border-yellow-400 transition">Get Started</a>
                    </div>
                </div>
            </div>
        </section>

        <section id="testimonials" class="py-24 bg-gray-50">
            <div class="max-w-7xl mx-auto px-6">
                <div class="text-center mb-16">
                    <h2 class="text-4xl font-black text-gray-900 italic">"Trust in Every Mile"</h2>
                    <p class="text-gray-500 mt-4">Hear from our community of verified renters.</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-8 max-w-6xl mx-auto">
                    <div class="bg-white p-8 rounded-3xl shadow-sm border border-gray-100 flex flex-col">
                        <div class="text-yellow-400 flex gap-1 mb-4">
                            <span>★</span><span>★</span><span>★</span><span>★</span><span>★</span>
                        </div>
                        <p class="text-gray-700 italic flex-grow">"Smooth booking, clean car and great support — highly recommended for anyone visiting Accra!"</p>
                        <div class="mt-6 flex items-center gap-4">
                            <div class="w-12 h-12 bg-gray-200 rounded-full overflow-hidden">
                                <img src="./assets/images/cotm1.jpg" alt="Ama" class="w-full h-full object-cover">
                            </div>
                            <div>
                                <p class="font-bold text-gray-900">Ama Boateng</p>
                                <p class="text-xs text-gray-500 uppercase font-bold">Jan 2026</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-white p-8 rounded-3xl shadow-sm border border-gray-100 flex flex-col">
                        <div class="text-yellow-400 flex gap-1 mb-4">
                            <span>★</span><span>★</span><span>★</span><span>★</span><span>★</span>
                        </div>
                        <p class="text-gray-700 italic flex-grow">"Reliable cars and friendly staff. The vehicle was delivered exactly on time at the airport."</p>
                        <div class="mt-6 flex items-center gap-4">
                            <div class="w-12 h-12 bg-gray-200 rounded-full overflow-hidden">
                                <img src="./assets/images/cotm2.jpg" alt="Kofi" class="w-full h-full object-cover">
                            </div>
                            <div>
                                <p class="font-bold text-gray-900">Kofi Mensah</p>
                                <p class="text-xs text-gray-500 uppercase font-bold">Feb 2026</p>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white p-8 rounded-3xl shadow-sm border border-gray-100 flex flex-col">
                        <div class="text-yellow-400 flex gap-1 mb-4">
                            <span>★</span><span>★</span><span>★</span><span>★</span><span>★</span>
                        </div>
                        <p class="text-gray-700 italic flex-grow">"Great value and flexible options. The roadside assistance saved us when we had a flat tire!"</p>
                        <div class="mt-6 flex items-center gap-4">
                            <div class="w-12 h-12 bg-gray-200 rounded-full overflow-hidden">
                                <img src="./assets/images/cotm3.jpg" alt="Efua" class="w-full h-full object-cover">
                            </div>
                            <div>
                                <p class="font-bold text-gray-900">Efua Owusu</p>
                                <p class="text-xs text-gray-500 uppercase font-bold">Mar 2026</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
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
                        <a href="facebook.com/smarentals" class="w-10 h-10 bg-gray-50 rounded-full flex items-center justify-center hover:bg-yellow-400 transition"><span class="text-sm font-bold">FB</span></a>
                        <a href="instagram.com/smartcars" class="w-10 h-10 bg-gray-50 rounded-full flex items-center justify-center hover:bg-yellow-400 transition"><span class="text-sm font-bold">IG</span></a>
                        <a href="x.com/sr_cars" class="w-10 h-10 bg-gray-50 rounded-full flex items-center justify-center hover:bg-yellow-400 transition"><span class="text-sm font-bold">X</span></a>
                    </div>
                </div>

                <div class="lg:col-span-2 md:col-span-4">
                    <h4 class="text-sm font-black uppercase text-gray-900 tracking-widest mb-6">Quick Links</h4>
                    <ul class="space-y-4 text-gray-600 text-sm">
                        <li><a href="#hero" class="hover:text-yellow-600 transition">Home</a></li>
                        <li><a href="aboutus.php" class="hover:text-yellow-600 transition">Our Story</a></li>
                        <li><a href="#cotm" class="hover:text-yellow-600 transition">Special Offers</a></li>
                        <li><a href="#pricing" class="hover:text-yellow-600 transition">Pricing Plans</a></li>
                    </ul>
                </div>

                <div class="lg:col-span-2 md:col-span-4">
                    <h4 class="text-sm font-black uppercase text-gray-900 tracking-widest mb-6">Support</h4>
                    <ul class="space-y-4 text-gray-600 text-sm">
                        <li><a href="#faq" class="hover:text-yellow-600 transition">FAQs</a></li>
                        <li><a href="tel:+233200853940" class="hover:text-yellow-600 transition">Contact Us</a></li>
                        <li><a href="privacy.php" class="hover:text-yellow-600 transition">Privacy Policy</a></li>
                        <li><a href="terms.php" class="hover:text-yellow-600 transition">Terms of Service</a></li>
                    </ul>
                </div>

                <div class="lg:col-span-4 md:col-span-4">
                    <h4 class="text-sm font-black uppercase text-gray-900 tracking-widest mb-6">Newsletter</h4>
                    <p class="text-gray-500 text-sm mb-6">Get notified about the latest additions to our fleet and exclusive discounts.</p>
                    <form action="#" method="POST" class="flex gap-2">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('public-landing'), ENT_QUOTES, 'UTF-8'); ?>">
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
