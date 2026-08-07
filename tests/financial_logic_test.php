<?php
require_once __DIR__ . '/../includes/system-settings.php';

$settings = [
    'platform_commission' => 15,
    'insurance_premium' => 2.5,
    'momo_fee' => 45.00,
];

$summary = calculateBookingFinancials(1000.00, 250.00, $settings, 'MOMO');

if ($summary['gross_rental_value'] !== 1250.00) {
    fwrite(STDERR, "Expected gross rental value of 1250.00\n");
    exit(1);
}

if ($summary['platform_commission_amount'] !== 187.50) {
    fwrite(STDERR, "Expected platform commission amount of 187.50\n");
    exit(1);
}

if ($summary['insurance_premium_amount'] !== 31.25) {
    fwrite(STDERR, "Expected insurance premium amount of 31.25\n");
    exit(1);
}

if ($summary['service_fee_amount'] !== 45.00) {
    fwrite(STDERR, "Expected service fee amount of 45.00\n");
    exit(1);
}

if ($summary['customer_total'] !== 1513.75) {
    fwrite(STDERR, "Expected customer total of 1513.75\n");
    exit(1);
}

if ($summary['owner_payout_amount'] !== 1250.00) {
    fwrite(STDERR, "Expected owner payout amount of 1250.00\n");
    exit(1);
}

echo "Financial logic tests passed\n";
