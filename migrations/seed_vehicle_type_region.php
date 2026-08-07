<?php
declare(strict_types=1);

require_once __DIR__ . '/../db.php';

// Seed vehicle_type and region for existing vehicles using simple heuristics.
try {
    $stmt = $pdo->query('SELECT vehicle_id, make, model, base_rate, vehicle_type, region FROM Vehicles');
    $vehicles = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $update = $pdo->prepare('UPDATE Vehicles SET vehicle_type = :vehicle_type, region = :region WHERE vehicle_id = :vehicle_id');
    $count = 0;
    foreach ($vehicles as $v) {
        $vt = trim((string) ($v['vehicle_type'] ?? ''));
        $rg = trim((string) ($v['region'] ?? ''));

        if ($vt === '') {
            $label = strtolower(($v['make'] ?? '') . ' ' . ($v['model'] ?? ''));
            if (strpos($label, 'suv') !== false || strpos($label, 'sport') !== false) {
                $vt = 'SUV';
            } elseif (strpos($label, 'truck') !== false || strpos($label, 'pickup') !== false) {
                $vt = 'Truck';
            } elseif ((float) ($v['base_rate'] ?? 0) > 2500) {
                $vt = 'Luxury';
            } else {
                $vt = 'Sedan';
            }
        }

        if ($rg === '') {
            // default region fallback
            $rg = 'Greater Accra';
        }

        $update->execute(['vehicle_type' => $vt, 'region' => $rg, 'vehicle_id' => $v['vehicle_id']]);
        $count++;
    }

    echo "Seeded vehicle_type/region for {$count} vehicles\n";
} catch (PDOException $e) {
    error_log('Seeding vehicle types failed: ' . $e->getMessage());
    echo 'Seeding error: ' . $e->getMessage() . "\n";
}
