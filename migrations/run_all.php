<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'Run migrations from the command line only.';
    exit(1);
}

$migrationFiles = [
    __DIR__ . '/add_booking_inspections.php',
    __DIR__ . '/add_claims_table.php',
    __DIR__ . '/add_gps_telemetry_columns.php',
    __DIR__ . '/add_password_reset_columns.php',
    __DIR__ . '/add_missing_tables.php',
    __DIR__ . '/add_owner_earnings_balance.php',
    __DIR__ . '/add_owner_withdrawals_table.php',
    __DIR__ . '/add_operational_tables.php',
    __DIR__ . '/add_booking_messaging.php',
    __DIR__ . '/add_seasonal_pricing.php',
];

echo "Smart Rental — running database migrations\n";
echo str_repeat('-', 44) . "\n";

foreach ($migrationFiles as $file) {
    if (!is_file($file)) {
        echo "Skipped missing file: {$file}\n";
        continue;
    }

    echo "\n>>> " . basename($file) . "\n";
    require $file;
}

echo "\n" . str_repeat('-', 44) . "\n";
echo "All migrations finished.\n";
