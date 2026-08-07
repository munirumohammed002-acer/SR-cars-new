<?php
session_start();
require_once '../db.php';
require_once __DIR__ . '/../includes/security.php';

$userId = $_SESSION['user_id'] ?? null;
$customerName = $_SESSION['user_name'] ?? 'Customer';
$customerInitials = strtoupper(substr(trim($customerName), 0, 2));
$userBookings = [];
if ($userId) {
    $bookingStmt = $pdo->prepare(
        'SELECT b.booking_id, v.make, v.model, b.start_date, b.end_date
         FROM Bookings b
         JOIN Vehicles v ON b.vehicle_id = v.vehicle_id
         WHERE b.customer_id = :user_id
           AND b.booking_status = "Completed"
         ORDER BY b.start_date DESC'
    );
    $bookingStmt->execute(['user_id' => $userId]);
    $userBookings = $bookingStmt->fetchAll();
}

$reviewError = $_SESSION['review_error'] ?? '';
$reviewSuccess = $_SESSION['review_success'] ?? '';
unset($_SESSION['review_error'], $_SESSION['review_success']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Reviews & Experiences | Smart Rental</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;700&family=Segoe+UI:wght@400;700&display=swap');
        :root {
            --brand-primary: #1b4b4b;
            --brand-accent: #facd05;
        }
        .logo h1 {
            font-size: 24px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: -1px;
            color: #1b4b4b;
            margin: 0;
        }
        .logo span { color: #facd05; }
    </style>
</head>
<body class="font-['Segoe_UI',Tahoma,Geneva,Verdana,sans-serif] bg-[#f9f9f8] text-[#1b4b4b] antialiased min-h-screen flex flex-col">

    <?php require_once 'includes/header.php'; ?>

    <div class="bg-white border-b border-gray-100">
        <div class="max-w-7xl mx-auto px-6 py-4 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span class="text-[10px] font-black uppercase text-gray-400">Community Hub</span>
                <span class="text-gray-300">/</span>
                <span class="text-[10px] font-black uppercase text-[#1b4b4b]">Customer Reviews</span>
            </div>
        </div>
    </div>

    <main class="max-w-7xl w-full mx-auto px-6 py-12 flex-grow">
        
        <section class="mb-12">
            <div class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
                <div>
                    <p class="text-[10px] font-black uppercase text-gray-400 tracking-widest">Testimonials</p>
                    <h1 class="mt-2 text-3xl font-black uppercase tracking-tight text-[#1b4b4b]">Customer Reviews & Experiences</h1>
                </div>
                <div class="bg-yellow-50 rounded-3xl p-6 border border-yellow-100 max-w-sm">
                    <div class="flex items-center gap-3 mb-2">
                        <div class="w-6 h-6 bg-yellow-400 rounded-full flex items-center justify-center text-[#1b4b4b]">
                            <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 20 20"><path d="M9 2a1 1 0 000 2h2a1 1 0 100-2H9z"></path><path fill-rule="evenodd" d="M4 5a2 2 0 012-2 3 3 0 003 3h2a3 3 0 003-3 2 2 0 012 2v11a2 2 0 01-2 2H6a2 2 0 01-2-2V5zm3 4a1 1 0 000 2h.01a1 1 0 100-2H7zm3 0a1 1 0 000 2h3a1 1 0 100-2h-3zm-3 4a1 1 0 100 2h.01a1 1 0 100-2H7zm3 0a1 1 0 100 2h3a1 1 0 100-2h-3z" clip-rule="evenodd"></path></svg>
                        </div>
                        <h4 class="text-xs font-black uppercase tracking-tight text-yellow-800">Verified Platform Trust</h4>
                    </div>
                    <p class="text-[11px] text-yellow-700 font-medium leading-relaxed">
                        Trusted by thousands of happy renters. Explore real client experiences across our verified vehicle classes.
                    </p>
                </div>
            </div>
            <p class="mt-6 max-w-2xl text-sm text-gray-500 leading-relaxed">
                Explore real customer experiences and leave your own review once you’re logged in. Discover the best vehicles and rate your rental journey with confidence.
            </p>

            <?php if ($reviewError || $reviewSuccess): ?>
                <div class="mt-6 rounded-2xl border px-4 py-4 text-sm <?php echo $reviewError ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700'; ?>">
                    <?php echo htmlspecialchars($reviewError ?: $reviewSuccess); ?>
                </div>
            <?php endif; ?>
        </section>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-12 items-start">
            
            <div class="lg:col-span-2 space-y-8">
                
                <div class="bg-white rounded-3xl p-8 shadow-sm border border-gray-100">
                    <div class="flex items-start justify-between gap-4 border-b border-gray-50 pb-6 mb-6 flex-wrap">
                        <div>
                            <h2 class="text-xl font-black uppercase tracking-tight text-[#1b4b4b]">What our customers are saying</h2>
                            <p class="text-[10px] text-gray-400 italic mt-1">Updated in real-time based on verified trip conclusions.</p>
                        </div>
                        <div class="text-right">
                            <span class="text-2xl font-black text-[#1b4b4b]">4.9 <span class="text-xs text-gray-400">/ 5.0</span></span>
                            <p class="text-[9px] text-gray-400 font-black uppercase tracking-widest mt-0.5">Average Score</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <article class="p-5 rounded-2xl border border-gray-100 bg-gray-50/50 flex flex-col justify-between">
                            <div>
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 bg-[#1b4b4b] rounded-xl flex items-center justify-center text-white text-xs font-black">AN</div>
                                    <div>
                                        <p class="text-xs font-black text-gray-800">Angela N.</p>
                                        <p class="text-[9px] font-bold text-gray-400 uppercase tracking-widest">Customer since 2025</p>
                                    </div>
                                </div>
                                <div class="my-4 flex items-center gap-2 text-yellow-500 text-xs">
                                    <span>★★★★★</span>
                                    <span class="text-[10px] font-black text-gray-400 uppercase tracking-widest ml-1">Honda Accord 2025</span>
                                </div>
                                <p class="text-xs text-gray-600 leading-relaxed italic">"The pick-up was seamless and the Accord was spotless. The customer service team made my weekend trip effortless."</p>
                            </div>
                        </article>

                        <article class="p-5 rounded-2xl border border-gray-100 bg-gray-50/50 flex flex-col justify-between">
                            <div>
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 bg-yellow-400 rounded-xl flex items-center justify-center text-[#1b4b4b] text-xs font-black">ML</div>
                                    <div>
                                        <p class="text-xs font-black text-gray-800">Marcus L.</p>
                                        <p class="text-[9px] font-bold text-gray-400 uppercase tracking-widest">Verified Renter</p>
                                    </div>
                                </div>
                                <div class="my-4 flex items-center gap-2 text-yellow-500 text-xs">
                                    <span>★★★★★</span>
                                    <span class="text-[10px] font-black text-gray-400 uppercase tracking-widest ml-1">Toyota Camry 2024</span>
                                </div>
                                <p class="text-xs text-gray-600 leading-relaxed italic">"Great value and an intuitive app experience. I booked quickly and returned the vehicle without any hassle."</p>
                            </div>
                        </article>
                    </div>
                </div>

                <div class="bg-white rounded-3xl p-8 shadow-sm border border-gray-100">
                    <div class="mb-6">
                        <h3 class="text-sm font-black uppercase tracking-widest">More reviews from our community</h3>
                        <p class="text-[10px] text-gray-400 italic mt-0.5">Showing chronological recent rental check-ins.</p>
                    </div>

                    <div class="space-y-4">
                        <article class="p-5 rounded-2xl border border-gray-50 hover:border-gray-100 transition">
                            <div class="flex items-center justify-between gap-4">
                                <div>
                                    <p class="text-xs font-black">Nina K.</p>
                                    <p class="text-[9px] text-gray-400 font-bold uppercase tracking-widest">Skilled driver support</p>
                                </div>
                                <span class="text-yellow-500 text-xs">★★★★★</span>
                            </div>
                            <p class="text-xs text-gray-600 leading-relaxed mt-3">"The entire experience felt premium, from the car handover to the return process. Absolutely recommend."</p>
                        </article>

                        <article class="p-5 rounded-2xl border border-gray-50 hover:border-gray-100 transition">
                            <div class="flex items-center justify-between gap-4">
                                <div>
                                    <p class="text-xs font-black">Daniel P.</p>
                                    <p class="text-[9px] text-gray-400 font-bold uppercase tracking-widest">Smooth booking flow</p>
                                </div>
                                <span class="text-yellow-500 text-xs">★★★★★</span>
                            </div>
                            <p class="text-xs text-gray-600 leading-relaxed mt-3">"Excellent selection of vehicles and fast checkout. The review section helped me choose the perfect ride."</p>
                        </article>
                    </div>
                </div>
            </div>

            <div class="space-y-6">
                <div class="bg-white rounded-3xl p-8 shadow-sm border border-gray-100">
                    <h3 class="text-lg font-black uppercase tracking-tight mb-6">Leave a detailed review</h3>

                    <?php if (isset($_SESSION['user_id'])): ?>
                        <?php if (empty($userBookings)): ?>
                            <div class="rounded-2xl border border-dashed border-gray-200 bg-gray-50/50 p-6 text-center">
                                <p class="text-[10px] font-black uppercase tracking-widest text-[#1b4b4b]">No completed bookings found</p>
                                <h4 class="text-sm font-black uppercase tracking-tight mt-2 text-gray-800">You need a completed booking before submitting a review.</h4>
                                <p class="text-xs text-gray-500 mt-2 leading-relaxed">Once your rental completes, come back here to leave feedback on your ride.</p>
                                <a href="rentals.php" class="inline-flex mt-6 justify-center bg-[#1b4b4b] text-white py-3.5 px-6 rounded-xl font-black text-xs uppercase tracking-widest hover:bg-gray-800 transition">View Rentals</a>
                            </div>
                        <?php else: ?>
                            <form action="submit-review.php" method="POST" class="space-y-6">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken('customer-review'), ENT_QUOTES, 'UTF-8'); ?>">
                                <div class="flex flex-col gap-2">
                                    <label for="booking_id" class="text-[10px] font-black uppercase text-gray-400 ml-1">Select Booking</label>
                                    <select id="booking_id" name="booking_id" class="w-full p-4 bg-gray-50 border border-gray-100 rounded-2xl outline-none focus:border-[#1b4b4b] transition text-sm font-medium text-gray-700" required>
                                        <option value="">Select a booking</option>
                                        <?php foreach ($userBookings as $bookingOption): ?>
                                            <option value="<?php echo htmlspecialchars($bookingOption['booking_id']); ?>">
                                                <?php echo htmlspecialchars($bookingOption['make'] . ' ' . $bookingOption['model'] . ' - ' . (new DateTime($bookingOption['start_date']))->format('M d, Y')); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                            <div class="flex flex-col gap-2">
                                <label for="rating" class="text-[10px] font-black uppercase text-gray-400 ml-1">Rating</label>
                                <select id="rating" name="rating" class="w-full p-4 bg-gray-50 border border-gray-100 rounded-2xl outline-none focus:border-[#1b4b4b] transition text-sm font-medium text-gray-700" required>
                                    <option value="">Choose a rating</option>
                                    <option value="5">5 - Excellent</option>
                                    <option value="4">4 - Very Good</option>
                                    <option value="3">3 - Good</option>
                                    <option value="2">2 - Fair</option>
                                    <option value="1">1 - Poor</option>
                                </select>
                            </div>

                            <div class="flex flex-col gap-2">
                                <label for="cleanliness_score" class="text-[10px] font-black uppercase text-gray-400 ml-1">Cleanliness</label>
                                <select id="cleanliness_score" name="cleanliness_score" class="w-full p-4 bg-gray-50 border border-gray-100 rounded-2xl outline-none focus:border-[#1b4b4b] transition text-sm font-medium text-gray-700" required>
                                    <option value="">Choose a score</option>
                                    <option value="5">5 - Excellent</option>
                                    <option value="4">4 - Very Good</option>
                                    <option value="3">3 - Good</option>
                                    <option value="2">2 - Fair</option>
                                    <option value="1">1 - Poor</option>
                                </select>
                            </div>

                            <div class="flex flex-col gap-2">
                                <label for="communication_score" class="text-[10px] font-black uppercase text-gray-400 ml-1">Communication</label>
                                <select id="communication_score" name="communication_score" class="w-full p-4 bg-gray-50 border border-gray-100 rounded-2xl outline-none focus:border-[#1b4b4b] transition text-sm font-medium text-gray-700" required>
                                    <option value="">Choose a score</option>
                                    <option value="5">5 - Excellent</option>
                                    <option value="4">4 - Very Good</option>
                                    <option value="3">3 - Good</option>
                                    <option value="2">2 - Fair</option>
                                    <option value="1">1 - Poor</option>
                                </select>
                            </div>

                            <div class="flex flex-col gap-2">
                                <label for="reliability_score" class="text-[10px] font-black uppercase text-gray-400 ml-1">Reliability</label>
                                <select id="reliability_score" name="reliability_score" class="w-full p-4 bg-gray-50 border border-gray-100 rounded-2xl outline-none focus:border-[#1b4b4b] transition text-sm font-medium text-gray-700" required>
                                    <option value="">Choose a score</option>
                                    <option value="5">5 - Excellent</option>
                                    <option value="4">4 - Very Good</option>
                                    <option value="3">3 - Good</option>
                                    <option value="2">2 - Fair</option>
                                    <option value="1">1 - Poor</option>
                                </select>
                            </div>

                            <div class="flex flex-col gap-2">
                                <label for="location_score" class="text-[10px] font-black uppercase text-gray-400 ml-1">Location</label>
                                <select id="location_score" name="location_score" class="w-full p-4 bg-gray-50 border border-gray-100 rounded-2xl outline-none focus:border-[#1b4b4b] transition text-sm font-medium text-gray-700" required>
                                    <option value="">Choose a score</option>
                                    <option value="5">5 - Excellent</option>
                                    <option value="4">4 - Very Good</option>
                                    <option value="3">3 - Good</option>
                                    <option value="2">2 - Fair</option>
                                    <option value="1">1 - Poor</option>
                                </select>
                            </div>

                            <div class="flex flex-col gap-2">
                                <label for="value_score" class="text-[10px] font-black uppercase text-gray-400 ml-1">Value</label>
                                <select id="value_score" name="value_score" class="w-full p-4 bg-gray-50 border border-gray-100 rounded-2xl outline-none focus:border-[#1b4b4b] transition text-sm font-medium text-gray-700" required>
                                    <option value="">Choose a score</option>
                                    <option value="5">5 - Excellent</option>
                                    <option value="4">4 - Very Good</option>
                                    <option value="3">3 - Good</option>
                                    <option value="2">2 - Fair</option>
                                    <option value="1">1 - Poor</option>
                                </select>
                            </div>

                            <div class="flex flex-col gap-2">
                                <label for="review_message" class="text-[10px] font-black uppercase text-gray-400 ml-1">Review Message</label>
                                <textarea id="review_message" name="review_message" rows="5" class="w-full p-4 bg-gray-50 border border-gray-100 rounded-2xl outline-none focus:border-[#1b4b4b] transition text-sm resize-none" placeholder="Tell us what stood out about your rental experience." required></textarea>
                            </div>

                            <div class="pt-4">
                                <button type="submit" class="w-full bg-[#1b4b4b] text-white py-4 rounded-2xl font-black text-sm uppercase tracking-widest hover:bg-gray-800 shadow-xl transform active:scale-95 transition">
                                    Submit Review
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                    <?php else: ?>
                        <div class="rounded-2xl border border-dashed border-gray-200 bg-gray-50/50 p-6 text-center">
                            <p class="text-[10px] font-black uppercase tracking-widest text-[#1b4b4b]">Review Access Locked</p>
                            <h4 class="text-sm font-black uppercase tracking-tight mt-2 text-gray-800">Have you rented a vehicle?</h4>
                            <p class="text-xs text-gray-500 mt-2 leading-relaxed">
                                You must be securely authenticated to post scores. Please sign in to log your dynamic verification parameters.
                            </p>
                            <a href="login.php" class="w-full mt-6 inline-flex justify-center bg-[#1b4b4b] text-white py-3.5 rounded-xl font-black text-xs uppercase tracking-widest hover:bg-gray-800 transition">
                                Login to Review
                            </a>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="p-4 text-center">
                    <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest">Safe Handover Policy</p>
                    <p class="text-[10px] text-gray-400 mt-2">Always inspect the vehicle and document its condition in the app during pickup to ensure your security deposit is protected.</p>
                </div>
            </div>
        </div>
    </main>

    <footer class="bg-white border-t border-gray-100 mt-auto">
        <div class="max-w-7xl mx-auto px-6 pt-20 pb-10">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-12">
                <div class="lg:col-span-4">
                    <div class="text-3xl font-black text-[#1b4b4b] leading-tight">
                        SMART<br/><span class="text-yellow-500">RENTAL</span>
                    </div>
                    <p class="mt-6 text-gray-500 leading-relaxed max-w-sm text-sm">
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
                        <li><a href="index.php" class="hover:text-yellow-600 transition">Home</a></li>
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