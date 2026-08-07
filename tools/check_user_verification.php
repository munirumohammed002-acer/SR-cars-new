<?php
// Usage: php tools/check_user_verification.php <user_id>
if (PHP_SAPI !== 'cli') {
    echo "This script must be run from the command line.\n";
    exit(1);
}
if ($argc < 2) {
    echo "Usage: php tools/check_user_verification.php <user_id>\n";
    exit(1);
}
$userId = (int) $argv[1];
if ($userId <= 0) {
    fwrite(STDERR, "Invalid user_id provided.\n");
    exit(2);
}
require_once __DIR__ . '/../db.php';
try {
    $out = [];

    $stmt = $pdo->prepare('SELECT * FROM Identity_Verifications WHERE user_id = :user_id');
    $stmt->execute(['user_id' => $userId]);
    $out['identity_verifications'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare('SELECT user_id, email, account_status, email_verified_at FROM Users WHERE user_id = :user_id');
    $stmt->execute(['user_id' => $userId]);
    $out['user'] = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    $stmt = $pdo->prepare('SELECT business_settings FROM User_Profiles WHERE user_id = :user_id');
    $stmt->execute(['user_id' => $userId]);
    $profileRow = $stmt->fetch(PDO::FETCH_ASSOC);
    $out['user_profile'] = $profileRow ?: null;
    if ($profileRow && is_string($profileRow['business_settings'])) {
        $decoded = json_decode($profileRow['business_settings'], true);
        $out['user_profile_decoded'] = $decoded ?: new stdClass();
    } else {
        $out['user_profile_decoded'] = new stdClass();
    }

    echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
} catch (PDOException $e) {
    fwrite(STDERR, "Database error: " . $e->getMessage() . "\n");
    exit(3);
}
