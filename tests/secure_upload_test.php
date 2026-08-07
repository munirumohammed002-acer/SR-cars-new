<?php
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/file-upload.php';

$testDir = sys_get_temp_dir() . '/sr-secure-upload-test';
if (!is_dir($testDir)) {
    mkdir($testDir, 0755, true);
}

$imagePath = $testDir . '/sample.jpg';
if (function_exists('imagecreatetruecolor')) {
    $image = imagecreatetruecolor(1600, 900);
    $bg = imagecolorallocate($image, 32, 64, 96);
    imagefill($image, 0, 0, $bg);
    imagejpeg($image, $imagePath, 90);
    imagedestroy($image);
} else {
    $jpegHeader = "\xFF\xD8\xFF";
    file_put_contents($imagePath, $jpegHeader . "dummy-image-data");
}

$result = secureUploadFile([
    'tmp_name' => $imagePath,
    'name' => 'sample.jpg',
    'size' => filesize($imagePath),
    'error' => UPLOAD_ERR_OK,
], [
    'destination_dir' => $testDir,
    'prefix' => 'test',
    'allowed_mime_types' => ['image/jpeg', 'image/png'],
    'max_size' => 5 * 1024 * 1024,
    'process_image' => true,
    'require_csrf' => false,
    'bypass_uploaded_check' => true,
]);

if ($result === null || !isset($result['stored_path'])) {
    fwrite(STDERR, "Upload helper failed to process test image\n");
    exit(1);
}

if (function_exists('imagewebp')) {
    $webpPath = $testDir . '/sample.webp';
    $image = imagecreatetruecolor(1600, 900);
    $bg = imagecolorallocate($image, 32, 64, 96);
    imagefill($image, 0, 0, $bg);
    imagewebp($image, $webpPath, 80);
    imagedestroy($image);

    $webpResult = secureUploadFile([
        'tmp_name' => $webpPath,
        'name' => 'sample.webp',
        'size' => filesize($webpPath),
        'error' => UPLOAD_ERR_OK,
    ], [
        'destination_dir' => $testDir,
        'prefix' => 'test-webp',
        'allowed_mime_types' => ['image/jpeg', 'image/png', 'image/webp'],
        'allowed_extensions' => ['jpg', 'jpeg', 'png', 'webp'],
        'max_size' => 5 * 1024 * 1024,
        'process_image' => true,
        'require_csrf' => false,
        'bypass_uploaded_check' => true,
    ]);

    if ($webpResult === null || !isset($webpResult['stored_path'])) {
        fwrite(STDERR, "Upload helper failed to process WEBP image\n");
        exit(1);
    }

    $storedWebpPath = $testDir . DIRECTORY_SEPARATOR . basename($webpResult['stored_path']);
    if (!is_file($storedWebpPath)) {
        fwrite(STDERR, "Saved WEBP file was not created\n");
        exit(1);
    }

    if (filesize($storedWebpPath) <= 0) {
        fwrite(STDERR, "Saved WEBP file is empty\n");
        exit(1);
    }
}

$badFile = $testDir . '/sample.exe';
file_put_contents($badFile, "MZ" . str_repeat("A", 128));
$unsupportedResult = secureUploadFile([
    'tmp_name' => $badFile,
    'name' => 'sample.exe',
    'size' => filesize($badFile),
    'error' => UPLOAD_ERR_OK,
], [
    'destination_dir' => $testDir,
    'prefix' => 'test-bad',
    'allowed_mime_types' => ['image/jpeg', 'image/png'],
    'allowed_extensions' => ['jpg', 'jpeg', 'png'],
    'max_size' => 5 * 1024 * 1024,
    'process_image' => true,
    'require_csrf' => false,
    'bypass_uploaded_check' => true,
    'return_errors' => true,
]);

if (!is_array($unsupportedResult) || empty($unsupportedResult['error'])) {
    fwrite(STDERR, "Upload helper did not return a detailed error for unsupported file types\n");
    exit(1);
}

if ($unsupportedResult['error'] === '') {
    fwrite(STDERR, "Upload helper returned an empty error message for unsupported file types\n");
    exit(1);
}

if ($result === null || !isset($result['stored_path'])) {
    fwrite(STDERR, "Upload helper failed to process test image\n");
    exit(1);
}

$storedPath = $testDir . DIRECTORY_SEPARATOR . basename($result['stored_path']);
if (!is_file($storedPath)) {
    fwrite(STDERR, "Saved image file was not created\n");
    exit(1);
}

if (filesize($storedPath) <= 0) {
    fwrite(STDERR, "Saved image file is empty\n");
    exit(1);
}

fwrite(STDOUT, "Secure upload test passed\n");
