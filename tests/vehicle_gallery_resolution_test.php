<?php
require __DIR__ . '/../includes/asset-helper.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE Vehicle_Verifications (vehicle_v_id INTEGER PRIMARY KEY, vehicle_id INTEGER, validation_photos_url TEXT, maintenance_history_log TEXT)');
$pdo->exec("INSERT INTO Vehicle_Verifications (vehicle_id, validation_photos_url, maintenance_history_log) VALUES (1, 'uploads/seed/vehicle-placeholder.jpg', '{\"gallery_images\":[\"uploads/cars/2/1/one.jpg\",\"uploads/cars/2/1/two.jpg\"],\"main_photo_url\":\"uploads/cars/2/1/one.jpg\"}')");

$gallery = srVehicleGalleryFromDatabase($pdo, 1, 'Ford', 'Explorer');

$expected = ['uploads/cars/2/1/one.jpg', 'uploads/cars/2/1/two.jpg'];
$normalizedGallery = array_map(static function (string $item): string {
    return ltrim($item, './');
}, $gallery);
if ($normalizedGallery !== $expected) {
    fwrite(STDERR, 'Unexpected gallery: ' . json_encode($normalizedGallery) . PHP_EOL);
    exit(1);
}

echo "vehicle-gallery-resolution-test: PASS\n";
