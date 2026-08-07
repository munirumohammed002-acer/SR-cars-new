<?php
session_start();
require_once '../db.php';
require_once __DIR__ . '/../includes/asset-helper.php';
require_once __DIR__ . '/../includes/security.php';

// Security Route Guard: Kick unauthenticated guests back to login
if (empty($_SESSION['user_id']) || empty($_SESSION['logged_in'])) {
    header("Location: login.php");
    exit();
}

if (isset($_SESSION['user_role']) && $_SESSION['user_role'] !== 'Customer') {
    header("Location: login.php");
    exit();
}

$statusStmt = $pdo->prepare('SELECT account_status FROM Users WHERE user_id = :user_id LIMIT 1');
$statusStmt->execute(['user_id' => $_SESSION['user_id']]);
$accountStatus = $statusStmt->fetchColumn();
// Ensure account is active and identity is verified before allowing payments
if ($accountStatus !== 'Active') {
    header('Location: verify-email.php');
    exit();
}

$userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$identityVerified = isCustomerIdentityVerified($pdo, $userId);
if (!$identityVerified) {
    $_SESSION['payment_error'] = 'Your identity must be verified before you can proceed to payment. Please complete verification.';
    header('Location: complete-profile.php');
    exit();
}

// Live booking/cart checkout data for the current user
$cartItemId = filter_input(INPUT_GET, 'cart_item_id', FILTER_VALIDATE_INT) ?: filter_input(INPUT_POST, 'cart_item_id', FILTER_VALIDATE_INT);
if (!$cartItemId) {
    header("Location: browse.php");
    exit();
}

$serviceFee = 45.00;
$insuranceDaily = 80.00;

$sql = "SELECT ci.cart_id, ci.chauffeur_selected, ci.temp_start_date, ci.temp_end_date,
               v.vehicle_id, v.make, v.model, v.base_rate, v.transmission, v.fuel_type, v.owner_id
        FROM Cart_Items ci
        JOIN Vehicles v ON ci.vehicle_id = v.vehicle_id
        WHERE ci.cart_id = :id AND ci.customer_id = :user_id
        LIMIT 1";
$stmt = $pdo->prepare($sql);
$stmt->execute(['id' => $cartItemId, 'user_id' => $_SESSION['user_id']]);
$cartItem = $stmt->fetch();

if (!$cartItem) {
    header("Location: browse.php");
    exit();
}

function calculateDays(string $start, string $end): int
{
    $startDate = new DateTime($start);
    $endDate = new DateTime($end);
    $interval = $startDate->diff($endDate);
    return max(1, (int) $interval->days);
}

$totalDays = calculateDays($cartItem['temp_start_date'], $cartItem['temp_end_date']);
$baseCost = (float) $cartItem['base_rate'] * $totalDays;
$chauffeurCost = $cartItem['chauffeur_selected'] ? 150.00 * $totalDays : 0.00;
$insuranceFees = $insuranceDaily * $totalDays;
$grandTotal = $baseCost + $chauffeurCost + $insuranceFees + $serviceFee;
$recordType = 'cart_item';
$recordId = (int) $cartItem['cart_id'];
$cartVehicleImage = srVehiclePhotoFromDatabase(
    $pdo,
    (int) $cartItem['vehicle_id'],
    (string) $cartItem['make'],
    (string) $cartItem['model']
);

$paymentNotice = $_SESSION['payment_error'] ?? '';
$paymentSuccess = $_SESSION['booking_success'] ?? '';
if ($paymentNotice !== '') {
    unset($_SESSION['payment_error']);
}
if ($paymentSuccess !== '') {
    unset($_SESSION['booking_success']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Secure Payment | Smart Rental</title>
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
        .momo-glow { box-shadow: 0 0 20px rgba(250, 205, 5, 0.2); }
    </style>
</head>
<body class="font-['Segoe_UI',Tahoma,Geneva,Verdana,sans-serif] bg-[#f9f9f8] text-[#1b4b4b] antialiased min-h-screen flex flex-col">

    <?php require_once 'includes/header.php'; ?>
    <div class="bg-white border-b border-gray-100 px-6 py-4 shrink-0">
        <div class="max-w-7xl mx-auto flex items-center justify-between">
            <a href="cart.php" class="flex items-center gap-2 text-xs font-black uppercase text-gray-400 hover:text-[#1b4b4b] transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path></svg>
                Back to Review
            </a>
        </div>
    </div>

    <main class="flex-grow flex items-center justify-center p-6">
        <div class="max-w-4xl w-full grid grid-cols-1 lg:grid-cols-2 gap-12 items-start">
            <?php if ($paymentNotice !== ''): ?>
                <div class="lg:col-span-2 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">
                    <?php echo htmlspecialchars($paymentNotice, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>
            <?php if ($paymentSuccess !== ''): ?>
                <div class="lg:col-span-2 rounded-2xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-semibold text-green-700">
                    <?php echo htmlspecialchars($paymentSuccess, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <div class="space-y-6 lg:top-12">
                <div class="bg-white p-8 rounded-[2rem] shadow-sm border border-gray-100">
                    <h2 class="text-sm font-black uppercase tracking-widest text-gray-400 mb-6">Payment Summary</h2>
                    
                    <div class="flex items-center gap-4 mb-8">
                        <div class="w-16 h-16 bg-gray-100 rounded-2xl overflow-hidden shrink-0">
                            <img src="<?php echo htmlspecialchars(srVehicleImageUrl((string) $cartItem['make'], (string) $cartItem['model']), ENT_QUOTES, 'UTF-8'); ?>" class="w-full h-full object-cover">
                        </div>
                        <div>
                            <p class="text-sm font-black uppercase"><?php echo htmlspecialchars($cartItem['make'] . ' ' . $cartItem['model']); ?></p>
                            <p class="text-[10px] font-bold text-gray-400 uppercase"><?php echo htmlspecialchars($totalDays . ' Day' . ($totalDays === 1 ? '' : 's') . ' Rental'); ?></p>
                        </div>
                    </div>

                    <div class="space-y-3 border-t border-gray-50 pt-6">
                        <div class="flex justify-between text-xs font-bold">
                            <span class="text-gray-400 uppercase">Base Rental</span>
                            <span>GHS <?php echo number_format($baseCost, 2); ?></span>
                        </div>
                        <div class="flex justify-between text-xs font-bold">
                            <span class="text-gray-400 uppercase">Chauffeur Fee</span>
                            <span>GHS <?php echo number_format($chauffeurCost, 2); ?></span>
                        </div>
                        <div class="flex justify-between text-xs font-bold">
                            <span class="text-gray-400 uppercase">Insurance</span>
                            <span>GHS <?php echo number_format($insuranceFees, 2); ?></span>
                        </div>
                        <div class="flex justify-between text-xs font-bold">
                            <span class="text-gray-400 uppercase">Service Fee</span>
                            <span>GHS <?php echo number_format($serviceFee, 2); ?></span>
                        </div>
                        <div class="flex justify-between items-center pt-4 mt-4 border-t-2 border-dashed border-gray-100">
                            <span class="text-lg font-black uppercase">To Pay Now</span>
                            <span class="text-3xl font-black text-[#1b4b4b]">GHS <?php echo number_format($grandTotal, 2); ?></span>
                        </div>
                    </div>
                </div>

                <div class="flex items-center gap-3 px-8 text-[10px] font-bold text-gray-400 uppercase tracking-widest">
                    <svg class="w-4 h-4 text-green-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M2.166 4.999A11.954 11.954 0 0010 1.944 11.954 11.954 0 0017.834 5c.11.65.166 1.32.166 2.001 0 4.908-3.333 9.277-8 10.125a11.954 11.954 0 01-8-10.124c0-.681.056-1.35.166-2.002zM10 11.75a1.5 1.5 0 100-3 1.5 1.5 0 000 3z" clip-rule="evenodd"></path></svg>
                    256-Bit SSL Secured Payment
                </div>
            </div>

            <div class="bg-white p-8 md:p-12 rounded-[2rem] shadow-xl border border-gray-100 relative momo-glow">
                <div class="mb-6">
                    <h3 class="text-2xl font-black uppercase tracking-tight mb-2">Payment</h3>
                    <p class="text-xs text-gray-400 font-bold uppercase tracking-wide">Choose a payment method to continue</p>
                </div>

                <!-- Payment method selector -->
                <div class="mb-6">
                    <fieldset class="flex gap-3 items-center" aria-label="Payment Method">
                        <label class="cursor-pointer">
                            <input type="radio" name="payment_method" value="MOMO" class="hidden pm-radio" checked>
                            <div class="px-4 py-2 border-2 rounded-xl text-sm font-black uppercase text-gray-600 peer-checked:border-[#facd05] peer-checked:bg-yellow-50 transition">
                                Mobile Money
                            </div>
                        </label>
                        <label class="cursor-pointer">
                            <input type="radio" name="payment_method" value="CARD" class="hidden pm-radio">
                            <div class="px-4 py-2 border-2 rounded-xl text-sm font-black uppercase text-gray-600 transition">
                                Card Payment
                            </div>
                        </label>
                    </fieldset>
                </div>

                <form id="paymentForm" action="submit-payment.php" method="POST" class="space-y-6" novalidate>
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken('customer-payment'), ENT_QUOTES, 'UTF-8'); ?>">

                    <!-- Mobile Money fields (default visible) -->
                    <div id="momoFields" class="space-y-4">
                        <div class="flex flex-col gap-2">
                            <label class="text-[10px] font-black uppercase text-gray-400 ml-1">Select Provider</label>
                            <div class="grid grid-cols-3 gap-3">
                                <label class="cursor-pointer">
                                    <input type="radio" name="provider" value="mtn" class="hidden peer" checked>
                                    <div class="p-3 border-2 rounded-xl text-center peer-checked:border-[#facd05] peer-checked:bg-yellow-50 transition">
                                        <p class="text-[9px] font-black uppercase">MTN</p>
                                    </div>
                                </label>
                                <label class="cursor-pointer">
                                    <input type="radio" name="provider" value="telecel" class="hidden peer">
                                    <div class="p-3 border-2 rounded-xl text-center peer-checked:border-red-500 peer-checked:bg-red-50 transition">
                                        <p class="text-[9px] font-black uppercase">Telecel</p>
                                    </div>
                                </label>
                                <label class="cursor-pointer">
                                    <input type="radio" name="provider" value="at" class="hidden peer">
                                    <div class="p-3 border-2 rounded-xl text-center peer-checked:border-blue-500 peer-checked:bg-blue-50 transition">
                                        <p class="text-[9px] font-black uppercase">AirtelTigo</p>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <div class="flex flex-col gap-2">
                            <label for="momo_number" class="text-[10px] font-black uppercase text-gray-400 ml-1">MOMO Phone Number</label>
                            <div class="relative">
                                <span class="absolute left-4 top-1/2 -translate-y-1/2 font-bold text-gray-400">+233</span>
                                <input type="tel" id="momo_number" name="momo_number" placeholder="240 000 000" pattern="[0-9\s+]{9,15}" class="w-full pl-16 pr-4 py-4 bg-gray-50 border border-gray-100 rounded-2xl outline-none focus:border-[#1b4b4b] transition font-bold tracking-widest" required>
                            </div>
                        </div>

                        <div class="flex flex-col gap-2">
                            <label for="momo_name" class="text-[10px] font-black uppercase text-gray-400 ml-1">Account Holder Name</label>
                            <input type="text" id="momo_name" name="momo_name" class="w-full py-4 px-4 bg-gray-50 border border-gray-100 rounded-2xl outline-none focus:border-[#1b4b4b] transition font-bold" placeholder="Full name as on account">
                        </div>
                    </div>

                    <!-- Card fields (hidden by default) -->
                    <div id="cardFields" class="hidden space-y-4" aria-hidden="true">
                        <div class="flex flex-col gap-2">
                            <label for="cardholder_name" class="text-[10px] font-black uppercase text-gray-400 ml-1">Cardholder Name</label>
                            <input type="text" id="cardholder_name" name="cardholder_name" class="w-full py-4 px-4 bg-gray-50 border border-gray-100 rounded-2xl outline-none focus:border-[#1b4b4b] transition font-bold" placeholder="Full name on card">
                        </div>

                        <div class="flex flex-col gap-2">
                            <label for="card_number" class="text-[10px] font-black uppercase text-gray-400 ml-1">Card Number</label>
                            <div class="relative">
                                <input type="text" id="card_number" name="card_number" inputmode="numeric" pattern="[0-9\s]{12,19}" maxlength="23" placeholder="4242 4242 4242 4242" class="w-full py-4 px-4 bg-gray-50 border border-gray-100 rounded-2xl outline-none focus:border-[#1b4b4b] transition font-bold">
                                <div id="cardBrand" class="absolute right-3 top-1/2 -translate-y-1/2 flex items-center gap-2 text-sm text-gray-500">
                                    <svg id="cardBrandIcon" class="w-6 h-4 opacity-60" viewBox="0 0 24 16" fill="none" xmlns="http://www.w3.org/2000/svg"><rect width="24" height="16" rx="2" fill="#E5E7EB"></rect></svg>
                                    <span id="cardBrandText" class="text-xs font-black uppercase tracking-widest">Card</span>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-3">
                            <div class="flex flex-col gap-2">
                                <label for="expiry" class="text-[10px] font-black uppercase text-gray-400 ml-1">Expiry</label>
                                <input type="text" id="expiry" name="expiry" placeholder="MM/YY" maxlength="5" class="py-3 px-4 bg-gray-50 border border-gray-100 rounded-2xl outline-none focus:border-[#1b4b4b] transition font-bold">
                            </div>
                            <div class="flex flex-col gap-2 col-span-2">
                                <label for="cvv" class="text-[10px] font-black uppercase text-gray-400 ml-1">CVV</label>
                                <input type="password" id="cvv" name="cvv" placeholder="123" maxlength="4" inputmode="numeric" class="py-3 px-4 bg-gray-50 border border-gray-100 rounded-2xl outline-none focus:border-[#1b4b4b] transition font-bold">
                            </div>
                        </div>
                    </div>

                    <div class="p-4 bg-[#f9f9f8] rounded-2xl">
                        <ul class="space-y-2">
                            <li class="flex gap-2 items-start text-[10px] text-gray-500 font-medium">
                                <span class="text-[#facd05]">●</span> A USSD prompt will be sent to your phone when using MoMo.
                            </li>
                            <li class="flex gap-2 items-start text-[10px] text-gray-500 font-medium">
                                <span class="text-[#facd05]">●</span> Card details are tokenized client-side by the gateway (not implemented yet).
                            </li>
                            <li class="flex gap-2 items-start text-[10px] text-gray-500 font-medium">
                                <span class="text-[#facd05]">●</span> Funds will be held in Smart Rental Escrow.
                            </li>
                        </ul>
                    </div>

                    <button id="payButton" type="submit" class="w-full bg-[#1b4b4b] text-[#facd05] py-5 rounded-2xl font-black text-lg uppercase tracking-widest hover:bg-gray-800 shadow-lg transform active:scale-95 transition">
                        Pay GHS <?php echo number_format($grandTotal, 2); ?>
                    </button>
                    <input type="hidden" name="record_id" value="<?php echo htmlspecialchars($cartItem['cart_id']); ?>">
                    <input type="hidden" id="base_cost" name="base_cost" value="<?php echo htmlspecialchars(number_format($baseCost, 2, '.', '')); ?>">
                    <input type="hidden" id="chauffeur_cost" name="chauffeur_cost" value="<?php echo htmlspecialchars(number_format($chauffeurCost, 2, '.', '')); ?>">
                    <input type="hidden" id="insurance_fees" name="insurance_fees" value="<?php echo htmlspecialchars(number_format($insuranceFees, 2, '.', '')); ?>">
                    <input type="hidden" id="total_amount" name="total_amount" value="<?php echo htmlspecialchars(number_format($grandTotal, 2, '.', '')); ?>">
                    <input type="hidden" name="booking_id" value="">
                    <input type="hidden" name="cart_item_id" value="<?php echo htmlspecialchars($cartItemId); ?>">
                    <input type="hidden" name="record_type" value="<?php echo htmlspecialchars($recordType); ?>">
                    <input type="hidden" id="processingFee" name="processing_fee" value="<?php echo htmlspecialchars(number_format($serviceFee, 2, '.', '')); ?>">
                    <input type="hidden" id="grandTotal" name="grand_total" value="<?php echo htmlspecialchars(number_format($grandTotal, 2, '.', '')); ?>">
                </form>

                <div class="mt-8 pt-8 border-t border-gray-50 flex items-center justify-center gap-6">
                    <img src="./assets/icons/mtn-momo.png" alt="MTN MOMO" class="h-6 opacity-30 grayscale hover:grayscale-0 transition">
                    <img src="./assets/icons/visa-mastercard.png" alt="Cards" class="h-4 opacity-30 grayscale hover:grayscale-0 transition">
                </div>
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

    <div class="fixed inset-0 bg-[#1b4b4b]/95 backdrop-blur-sm z-[100] flex items-center justify-center text-white p-6 hidden">
        <div class="text-center">
            <div class="w-20 h-20 border-4 border-[#facd05] border-t-transparent rounded-full animate-spin mx-auto mb-8"></div>
            <h4 class="text-2xl font-black uppercase mb-2">Awaiting USSD Authorization</h4>
            <p class="text-sm opacity-70">Please check your phone for the MOMO prompt and enter your PIN.</p>
        </div>
    </div>

    <script src="https://js.paystack.co/v1/inline.js"></script>
    <script src="./js/cust-ui.js"></script>
    <script>
(function(){
    // Existing UI Elements
    const pmRadios = document.querySelectorAll('input[name="payment_method"]');
    const momoFields = document.getElementById('momoFields');
    const cardFields = document.getElementById('cardFields');
    const paymentForm = document.getElementById('paymentForm');

    // Keep your existing channel toggle helper logic intact below
    function show(el){ if(!el) return; el.classList.remove('hidden'); el.classList.remove('opacity-0'); el.style.visibility = 'visible'; el.querySelectorAll('input, select, textarea').forEach(i=>{ i.disabled = false; if (i.hasAttribute('data-required-when-visible')) i.required = true; }); }
    function hide(el){ if(!el) return; el.classList.add('hidden'); el.classList.add('opacity-0'); el.style.visibility = 'hidden'; el.querySelectorAll('input, select, textarea').forEach(i=>{ i.disabled = true; i.required = false; }); }

    function applyPaymentToggle(radio) {
        if (!radio) return;
        if (radio.value === 'MOMO'){
            show(momoFields);
            hide(cardFields);
        } else {
            show(cardFields);
            hide(momoFields);
        }
    }

    const payButton = document.getElementById('payButton');
    const payButtonOriginalHtml = payButton ? payButton.innerHTML : '';

    paymentForm && paymentForm.addEventListener('submit', function(e){
        e.preventDefault(); // Stop the form from submitting immediately

        // Run your existing validation rules first
        if(!paymentForm.checkValidity()){
            paymentForm.reportValidity();
            return;
        }

        if (payButton) {
            payButton.disabled = true;
            payButton.innerHTML = '<span class="inline-flex h-5 w-5 animate-spin rounded-full border-2 border-current border-t-transparent mr-2"></span> Processing...';
        }

        // 1. Gather payment details from your PHP/HTML variables
        // Paystack handles amounts in pesewas/kobo (Multiply GHS by 100)
        const totalAmountGHS = parseFloat(document.getElementById('grandTotal').value);
        const amountInPesewas = Math.round(totalAmountGHS * 100); 
        
        // Grab the user email from your session (Make sure you pass this or use a default fallback for testing)
        const customerEmail = "<?php echo $_SESSION['user_email'] ?? 'customer@smartrental.com'; ?>";
        const customerName = "<?php echo $_SESSION['user_name'] ?? 'Customer'; ?>";

        const resetPayButton = function() {
            if (!payButton) return;
            payButton.disabled = false;
            payButton.innerHTML = payButtonOriginalHtml;
        };

        // Generate a random unique reference code so Paystack doesn't reject duplicate requests
        const randomRef = 'SR-' + Math.floor((Math.random() * 1000000000) + 1);

        // 2. Initialize the Paystack Popup Engine
        let handler = PaystackPop.setup({
            key: 'pk_test_bee20a789a21498e40711fb092adf30794e14def', // <-- PASTE YOUR pk_test_ KEY HERE
            email: customerEmail,
            amount: amountInPesewas,
            currency: 'GHS',
            ref: randomRef,
            metadata: {
                custom_fields: [
                    {
                        display_name: "Customer Name",
                        variable_name: "customer_name",
                        value: customerName
                    },
                    {
                        display_name: "Record Type",
                        variable_name: "record_type",
                        value: "<?php echo $recordType; ?>"
                    },
                    {
                        display_name: "Record ID",
                        variable_name: "record_id",
                        value: "<?php echo $recordId; ?>"
                    }
                ]
            },
            callback: function(response){
                const paystackInput = document.createElement('input');
                paystackInput.type = 'hidden';
                paystackInput.name = 'paystack_reference';
                paystackInput.value = response.reference;
                paymentForm.appendChild(paystackInput);

                document.querySelector('.fixed.inset-0')?.classList.remove('hidden');

                setTimeout(() => {
                    paymentForm.submit();
                }, 2000);
            },
            onClose: function(){
                resetPayButton();
                if (window.CustUI && typeof window.CustUI.showToast === 'function') {
                    window.CustUI.showToast('warning', 'Transaction cancelled. Your vehicle is still reserved in your cart.');
                } else {
                    var fb = document.createElement('div');
                    fb.textContent = 'Transaction cancelled. Your vehicle is still reserved in your cart.';
                    fb.style.position = 'fixed';
                    fb.style.right = '16px';
                    fb.style.top = '16px';
                    fb.style.background = '#f59e0b';
                    fb.style.color = '#000';
                    fb.style.padding = '10px 14px';
                    fb.style.borderRadius = '8px';
                    fb.style.boxShadow = '0 8px 24px rgba(0,0,0,0.12)';
                    document.body.appendChild(fb);
                    setTimeout(function () { fb.remove(); }, 4200);
                }
            }
        });

        handler.openIframe();
    });

    const momoNumber = document.getElementById('momo_number');
    if (momoNumber) {
        momoNumber.addEventListener('input', function() {
            const pattern = /^[0-9\s+]{9,15}$/;
            if (this.value && !pattern.test(this.value)) {
                this.classList.add('border-red-500');
                this.classList.remove('border-gray-100');
            } else {
                this.classList.remove('border-red-500');
                this.classList.add('border-gray-100');
            }
        });
    }

    pmRadios.forEach(r => r.addEventListener('change', function() {
        applyPaymentToggle(this);
    }));

    if (pmRadios.length) {
        const checked = Array.from(pmRadios).find(r => r.checked) || pmRadios[0];
        applyPaymentToggle(checked);
    }
})();
</script>


</body>   
</html>


