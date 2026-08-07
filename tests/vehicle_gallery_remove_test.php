<?php
require __DIR__ . '/../includes/asset-helper.php';

$gallery = [
    'uploads/cars/2/1/one.jpg',
    'uploads/cars/2/1/two.jpg',
    'uploads/cars/2/1/three.jpg',
];

$remaining = srRemoveVehicleGalleryPath($gallery, 'uploads/cars/2/1/two.jpg');
$expected = ['uploads/cars/2/1/one.jpg', 'uploads/cars/2/1/three.jpg'];

if ($remaining !== $expected) {
    fwrite(STDERR, 'Unexpected gallery after removal: ' . json_encode($remaining) . PHP_EOL);
    exit(1);
}

echo "vehicle-gallery-remove-test: PASS\n";
