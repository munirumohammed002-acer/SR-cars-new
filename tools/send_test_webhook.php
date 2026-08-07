<?php
// Usage: php tools/send_test_webhook.php <user_id> [status]
// Example: php tools/send_test_webhook.php 6 APPROVED

if (PHP_SAPI !== 'cli') {
    echo "This script must be run from the command line.\n";
    exit(1);
}
if ($argc < 2) {
    echo "Usage: php tools/send_test_webhook.php <user_id> [status]\n";
    exit(1);
}
$userId = (int)$argv[1];
$status = $argv[2] ?? 'APPROVED';
if ($userId <= 0) {
    fwrite(STDERR, "Invalid user_id.\n");
    exit(2);
}

// Load project environment (.env) so getenv() picks up DIDIT keys when run from CLI
require_once __DIR__ . '/../config/bootstrap.php';
$secret = getenv('DIDIT_SECRET_KEY');
if ($secret === false || trim($secret) === '') {
    fwrite(STDERR, "Environment variable DIDIT_SECRET_KEY is not set.\n");
    exit(3);
}

$payload = [
    'vendor_data' => $userId,
    'status' => $status,
    'id_verification' => [
        'document_type' => 'Passport',
        'document_number' => 'TEST12345',
        'document_url' => 'https://example.com/doc.jpg',
        'biometric_match' => true,
        'age_validated' => true
    ]
];
$json = json_encode($payload);
$timestamp = (string) time();
$signature = hash_hmac('sha256', $timestamp . '.' . $json, $secret);

// Adjust URL if your project is not at localhost/SR-cars-new
$webhookUrl = "http://localhost/SR-cars-new/owners/includes/didit-webhook.php";

$ch = curl_init($webhookUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'X-Signature-V2: ' . $signature,
    'X-Timestamp: ' . $timestamp,
]);

$result = curl_exec($ch);
$http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err = curl_error($ch);
curl_close($ch);

if ($result === false) {
    echo "Request failed: $err\n";
    exit(4);
}

echo "HTTP $http\n";
echo $result . "\n";
exit(0);
