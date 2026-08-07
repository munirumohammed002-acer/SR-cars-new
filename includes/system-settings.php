<?php

declare(strict_types=1);

function calculateBookingFinancials(float $grossRentalValue, float $additionalCharges = 0.0, array $settings = [], string $paymentMethod = 'MOMO'): array
{
    $grossValue = max(0.0, $grossRentalValue + $additionalCharges);
    $normalizedSettings = is_array($settings) ? $settings : [];
    $commissionRate = (float) ($normalizedSettings['platform_commission'] ?? 15);
    $insuranceRate = (float) ($normalizedSettings['insurance_premium'] ?? 2.5);
    $serviceFee = (float) ($normalizedSettings['momo_fee'] ?? 45.00);

    if (strtoupper($paymentMethod) !== 'MOMO') {
        $serviceFee = 0.0;
    }

    $platformCommissionAmount = $grossValue * ($commissionRate / 100);
    $insurancePremiumAmount = $grossValue * ($insuranceRate / 100);
    $customerTotal = $grossValue + $platformCommissionAmount + $insurancePremiumAmount + $serviceFee;

    return [
        'gross_rental_value' => round($grossValue, 2),
        'platform_commission_amount' => round($platformCommissionAmount, 2),
        'insurance_premium_amount' => round($insurancePremiumAmount, 2),
        'service_fee_amount' => round($serviceFee, 2),
        'customer_total' => round($customerTotal, 2),
        'owner_payout_amount' => round($grossValue, 2),
    ];
}

function getGlobalSystemSettings(PDO $pdo): array
{
    $defaults = [
        'platform_commission' => 15,
        'momo_fee' => 45.00,
        'escrow_holding_hours' => 24,
        'insurance_premium' => 2.5,
        'booking_buffer_hours' => 2,
        'two_factor_enabled' => true,
        'verification_bypass' => false,
        'maintenance_mode' => false,
    ];

    try {
        $stmt = $pdo->prepare(
            'SELECT up.business_settings
             FROM Users u
             JOIN User_Profiles up ON up.user_id = u.user_id
             WHERE u.user_role = :adminRole
             ORDER BY u.user_id ASC
             LIMIT 1'
        );
        $stmt->execute(['adminRole' => 'Admin']);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row && !empty($row['business_settings'])) {
            $settings = json_decode((string) $row['business_settings'], true);
            if (is_array($settings)) {
                return array_replace($defaults, $settings);
            }
        }
    } catch (PDOException $e) {
        error_log('Unable to load global system settings: ' . $e->getMessage());
    }

    return $defaults;
}

function isSystemMaintenanceModeEnabled(PDO $pdo): bool
{
    $settings = getGlobalSystemSettings($pdo);
    return !empty($settings['maintenance_mode']);
}

function isSystemVerificationBypassEnabled(PDO $pdo): bool
{
    $settings = getGlobalSystemSettings($pdo);
    return !empty($settings['verification_bypass']);
}
