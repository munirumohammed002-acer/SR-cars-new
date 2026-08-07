<?php
require __DIR__ . '/../includes/asset-helper.php';

$gallery = [
    'uploads/cars/2/1/one.jpg',
    'uploads/cars/2/1/two.jpg',
    'uploads/cars/2/1/three.jpg',
];

$reordered = srSetVehicleGalleryPrimaryPath($gallery, 'uploads/cars/2/1/two.jpg');
$expected = ['uploads/cars/2/1/two.jpg', 'uploads/cars/2/1/one.jpg', 'uploads/cars/2/1/three.jpg'];

if ($reordered !== $expected) {
    fwrite(STDERR, 'Unexpected gallery order: ' . json_encode($reordered) . PHP_EOL);
    exit(1);
}

echo "vehicle-gallery-primary-test: PASS\n";
