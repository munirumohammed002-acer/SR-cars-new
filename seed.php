<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'Run seed.php from the command line only.';
    exit(1);
}

require_once __DIR__ . '/db.php';

$setDevPasswords = in_array('--set-dev-passwords', $argv, true);

function seedLine(string $message): void
{
    echo $message . PHP_EOL;
}

function defaultAdminSettings(): array
{
    return [
        'role' => 'Admin',
        'platform_commission' => 15,
        'momo_fee' => 45.00,
        'escrow_holding_hours' => 24,
        'insurance_premium' => 2.5,
        'booking_buffer_hours' => 2,
        'two_factor_enabled' => false,
        'verification_bypass' => false,
        'maintenance_mode' => false,
    ];
}

try {
    seedLine('Smart Rental — seeding environment data');
    seedLine(str_repeat('-', 44));

    $adminStmt = $pdo->query(
        "SELECT user_id, email FROM users WHERE user_role = 'Admin' ORDER BY user_id ASC LIMIT 1"
    );
    $admin = $adminStmt->fetch(PDO::FETCH_ASSOC);

    if (!$admin) {
        $passwordHash = password_hash('Admin123!', PASSWORD_DEFAULT);

        $insertAdmin = $pdo->prepare(
            "INSERT INTO users (email, phone_number, password_hash, user_role, account_status, email_verified_at)
             VALUES (:email, :phone, :password_hash, 'Admin', 'Active', NOW())"
        );
        $insertAdmin->execute([
            'email' => 'admin@smartrental.com',
            'phone' => '+233200000001',
            'password_hash' => $passwordHash,
        ]);

        $adminId = (int) $pdo->lastInsertId();

        $insertProfile = $pdo->prepare(
            'INSERT INTO user_profiles (user_id, full_name, business_settings) VALUES (:user_id, :full_name, :settings)'
        );
        $insertProfile->execute([
            'user_id' => $adminId,
            'full_name' => 'System Administrator',
            'settings' => json_encode(defaultAdminSettings(), JSON_UNESCAPED_SLASHES),
        ]);

        seedLine('Created admin account: admin@smartrental.com / Admin123!');
        $admin = ['user_id' => $adminId, 'email' => 'admin@smartrental.com'];
    } else {
        $settingsJson = json_encode(defaultAdminSettings(), JSON_UNESCAPED_SLASHES);
        $profileCheck = $pdo->prepare('SELECT profile_id FROM user_profiles WHERE user_id = :user_id LIMIT 1');
        $profileCheck->execute(['user_id' => (int) $admin['user_id']]);
        $profileRow = $profileCheck->fetch(PDO::FETCH_ASSOC);

        if ($profileRow) {
            $updateProfile = $pdo->prepare(
                'UPDATE user_profiles SET business_settings = :settings WHERE user_id = :user_id'
            );
            $updateProfile->execute([
                'settings' => $settingsJson,
                'user_id' => (int) $admin['user_id'],
            ]);
        } else {
            $insertProfile = $pdo->prepare(
                'INSERT INTO user_profiles (user_id, full_name, business_settings) VALUES (:user_id, :full_name, :settings)'
            );
            $insertProfile->execute([
                'user_id' => (int) $admin['user_id'],
                'full_name' => 'System Administrator',
                'settings' => $settingsJson,
            ]);
        }

        seedLine('Admin account present: ' . $admin['email']);
    }

    if ($setDevPasswords) {
        $devAccounts = [
            'admin@smartrental.com' => 'Admin123!',
            'demo.customer@smartrental.com' => 'Customer123!',
            'demo.owner@smartrental.com' => 'Owner123!',
        ];

        $passwordUpdate = $pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE email = :email');
        foreach ($devAccounts as $email => $plainPassword) {
            $passwordUpdate->execute([
                'password_hash' => password_hash($plainPassword, PASSWORD_DEFAULT),
                'email' => $email,
            ]);
        }

        seedLine('Dev passwords applied for admin and demo accounts (--set-dev-passwords).');
    }

    $ownerStmt = $pdo->query(
        "SELECT user_id, email FROM users WHERE user_role = 'Owner' ORDER BY user_id ASC LIMIT 1"
    );
    $owner = $ownerStmt->fetch(PDO::FETCH_ASSOC);

    if (!$owner) {
        $ownerPasswordHash = password_hash('Owner123!', PASSWORD_DEFAULT);
        $insertOwner = $pdo->prepare(
            "INSERT INTO users (email, phone_number, password_hash, user_role, account_status, email_verified_at)
             VALUES (:email, :phone, :password_hash, 'Owner', 'Active', NOW())"
        );
        $insertOwner->execute([
            'email' => 'demo.owner@smartrental.com',
            'phone' => '+233240000001',
            'password_hash' => $ownerPasswordHash,
        ]);

        $ownerId = (int) $pdo->lastInsertId();
        $insertOwnerProfile = $pdo->prepare(
            'INSERT INTO user_profiles (user_id, full_name, business_settings) VALUES (:user_id, :full_name, :settings)'
        );
        $insertOwnerProfile->execute([
            'user_id' => $ownerId,
            'full_name' => 'Demo Fleet Owner',
            'settings' => json_encode([
                'company_name' => 'Demo Fleet Ghana Ltd',
                'business_type' => 'company',
                'phone_number' => '+233240000001',
            ], JSON_UNESCAPED_SLASHES),
        ]);

        seedLine('Created owner account: demo.owner@smartrental.com / Owner123!');
        $owner = ['user_id' => $ownerId, 'email' => 'demo.owner@smartrental.com'];
    } else {
        seedLine('Owner account present: ' . $owner['email']);
    }

    $customerCheck = $pdo->prepare('SELECT user_id FROM users WHERE email = :email LIMIT 1');
    $customerCheck->execute(['email' => 'demo.customer@smartrental.com']);
    if (!$customerCheck->fetch()) {
        $customerPasswordHash = password_hash('Customer123!', PASSWORD_DEFAULT);
        $insertCustomer = $pdo->prepare(
            "INSERT INTO users (email, phone_number, password_hash, user_role, account_status, email_verified_at)
             VALUES (:email, :phone, :password_hash, 'Customer', 'Active', NOW())"
        );
        $insertCustomer->execute([
            'email' => 'demo.customer@smartrental.com',
            'phone' => '+233550000001',
            'password_hash' => $customerPasswordHash,
        ]);

        $customerId = (int) $pdo->lastInsertId();
        $insertCustomerProfile = $pdo->prepare(
            'INSERT INTO user_profiles (user_id, full_name) VALUES (:user_id, :full_name)'
        );
        $insertCustomerProfile->execute([
            'user_id' => $customerId,
            'full_name' => 'Demo Customer',
        ]);

        seedLine('Created customer account: demo.customer@smartrental.com / Customer123!');
    } else {
        seedLine('Demo customer account already exists.');
    }

    $ownerId = (int) $owner['user_id'];

    $activateVerified = $pdo->prepare(
        "UPDATE vehicles v
         INNER JOIN vehicle_verifications vv ON vv.vehicle_id = v.vehicle_id
         SET v.status = 'Active'
         WHERE vv.verification_status = 'Verified' AND v.status <> 'Active'"
    );
    $activateVerified->execute();
    seedLine('Activated verified vehicles for customer browse listing.');

    $demoVehicles = [
        [
            'vin' => 'SR-DEMO-FORD-2024',
            'make' => 'Ford',
            'model' => 'Explorer XLT',
            'year' => 2024,
            'transmission' => 'Automatic',
            'fuel_type' => 'Petrol',
            'base_rate' => 1800.00,
            'metadata' => [
                'plate_number' => 'GR 1234-24',
                'insurance_tier' => 'Premium',
                'gps_tracking' => 'Enabled',
                'chauffeur_option' => '1',
            ],
        ],
        [
            'vin' => 'SR-DEMO-KIA-2023',
            'make' => 'Kia',
            'model' => 'K5 GT-Line',
            'year' => 2023,
            'transmission' => 'Automatic',
            'fuel_type' => 'Petrol',
            'base_rate' => 1200.00,
            'metadata' => [
                'plate_number' => 'GR 5678-23',
                'insurance_tier' => 'Standard',
                'gps_tracking' => 'Enabled',
                'chauffeur_option' => '0',
            ],
        ],
        [
            'vin' => 'SR-DEMO-TOYOTA-2022',
            'make' => 'Toyota',
            'model' => 'Highlander',
            'year' => 2022,
            'transmission' => 'Automatic',
            'fuel_type' => 'Hybrid',
            'base_rate' => 1650.00,
            'metadata' => [
                'plate_number' => 'GR 9012-22',
                'insurance_tier' => 'Comprehensive',
                'gps_tracking' => 'Enabled',
                'chauffeur_option' => '1',
            ],
        ],
    ];

    $vinCheck = $pdo->prepare('SELECT vehicle_id FROM vehicles WHERE vin = :vin LIMIT 1');
    $insertVehicle = $pdo->prepare(
        "INSERT INTO vehicles (owner_id, vin, make, model, year, transmission, fuel_type, base_rate, status, instant_book_enabled, physical_inspection_status)
         VALUES (:owner_id, :vin, :make, :model, :year, :transmission, :fuel_type, :base_rate, 'Active', 1, 1)"
    );
    $insertVerification = $pdo->prepare(
        "INSERT INTO vehicle_verifications (vehicle_id, ownership_doc_url, maintenance_history_log, validation_photos_url, verification_status)
         VALUES (:vehicle_id, :ownership_doc_url, :maintenance_history_log, :validation_photos_url, 'Verified')"
    );

    $vehiclesAdded = 0;
    foreach ($demoVehicles as $vehicle) {
        $vinCheck->execute(['vin' => $vehicle['vin']]);
        if ($vinCheck->fetch()) {
            continue;
        }

        $insertVehicle->execute([
            'owner_id' => $ownerId,
            'vin' => $vehicle['vin'],
            'make' => $vehicle['make'],
            'model' => $vehicle['model'],
            'year' => $vehicle['year'],
            'transmission' => $vehicle['transmission'],
            'fuel_type' => $vehicle['fuel_type'],
            'base_rate' => $vehicle['base_rate'],
        ]);

        $vehicleId = (int) $pdo->lastInsertId();
        $insertVerification->execute([
            'vehicle_id' => $vehicleId,
            'ownership_doc_url' => 'uploads/seed/ownership-placeholder.pdf',
            'maintenance_history_log' => json_encode($vehicle['metadata'], JSON_UNESCAPED_SLASHES),
            'validation_photos_url' => 'uploads/seed/vehicle-placeholder.jpg',
        ]);

        $vehiclesAdded++;
    }

    seedLine("Demo vehicles added: {$vehiclesAdded}");

    $chauffeurCount = (int) $pdo->query('SELECT COUNT(*) FROM chauffeurs')->fetchColumn();
    if ($chauffeurCount === 0) {
        $insertChauffeur = $pdo->prepare(
            "INSERT INTO chauffeurs (full_name, license_number, hourly_rate, availability_status)
             VALUES (:full_name, :license_number, :hourly_rate, 1)"
        );
        $chauffeurs = [
            ['full_name' => 'Kwame Mensah', 'license_number' => 'GH-DL-2024-001', 'hourly_rate' => 150.00],
            ['full_name' => 'Akosua Boateng', 'license_number' => 'GH-DL-2024-002', 'hourly_rate' => 165.00],
            ['full_name' => 'Yaw Asante', 'license_number' => 'GH-DL-2024-003', 'hourly_rate' => 170.00],
            ['full_name' => 'Nana Ama Osei', 'license_number' => 'GH-DL-2024-004', 'hourly_rate' => 155.00],
        ];

        foreach ($chauffeurs as $chauffeur) {
            $insertChauffeur->execute($chauffeur);
        }

        seedLine('Seeded 4 chauffeur records for booking availability.');
    } else {
        seedLine('Chauffeur records already present.');
    }

    $activeVehicleCount = (int) $pdo->query("SELECT COUNT(*) FROM vehicles WHERE status = 'Active'")->fetchColumn();
    $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

    seedLine(str_repeat('-', 44));
    seedLine('Seed complete.');
    seedLine("Users: {$userCount}");
    seedLine("Active vehicles: {$activeVehicleCount}");
    seedLine('');
    seedLine('Portal URLs:');
    seedLine('  Customer: http://localhost/SR-cars-new/customer-landing.php');
    seedLine('  Owner:    http://localhost/SR-cars-new/owners/login.php');
    seedLine('  Admin:    http://localhost/SR-cars-new/admin/login.php');
    seedLine('');
    seedLine('Optional: php seed.php --set-dev-passwords');
    seedLine('  Resets passwords for admin@smartrental.com and demo accounts.');
} catch (Throwable $e) {
    error_log('Seed failed: ' . $e->getMessage());
    seedLine('Seed failed: ' . $e->getMessage());
    exit(1);
}
