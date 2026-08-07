<?php
require __DIR__ . '/../includes/asset-helper.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE Vehicle_Verifications (vehicle_v_id INTEGER PRIMARY KEY, vehicle_id INTEGER, validation_photos_url TEXT, maintenance_history_log TEXT)');
$pdo->exec("INSERT INTO Vehicle_Verifications (vehicle_id, validation_photos_url, maintenance_history_log) VALUES (1, 'uploads/seed/vehicle-placeholder.jpg', '{\"main_photo_url\":\"uploads/cars/2/1/main_new.jpg\",\"inspection_photo_url\":\"uploads/cars/2/1/main_new.jpg\"}')");

$result = srVehiclePhotoFromDatabase($pdo, 1, 'Ford', 'Explorer');

if ($result !== 'uploads/cars/2/1/main_new.jpg') {
    fwrite(STDERR, "Expected metadata photo, got: $result\n");
    exit(1);
}

echo "vehicle-photo-resolution-test: PASS\n";
