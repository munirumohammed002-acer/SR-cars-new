<?php
// Usage: php tools/backfill_identity_from_profile.php <user_id>
if (PHP_SAPI !== 'cli') {
    echo "This script must be run from the command line.\n";
    exit(1);
}
if ($argc < 2) {
    echo "Usage: php tools/backfill_identity_from_profile.php <user_id>\n";
    exit(1);
}
$userId = (int)$argv[1];
if ($userId <= 0) {
    fwrite(STDERR, "Invalid user_id.\n");
    exit(2);
}
require_once __DIR__ . '/../db.php';
try {
    $stmt = $pdo->prepare('SELECT business_settings FROM User_Profiles WHERE user_id = :user_id LIMIT 1');
    $stmt->execute(['user_id' => $userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        echo "No profile found for user_id $userId\n";
        exit(0);
    }
    $bs = [];
    if (is_string($row['business_settings']) && $row['business_settings'] !== '') {
        $bs = json_decode($row['business_settings'], true) ?: [];
    }
    $docType = $bs['kyc_document_type'] ?? ($bs['document_type'] ?? null);
    $docNumber = $bs['license_number'] ?? ($bs['drivers_license'] ?? null);
    $diditStatus = $bs['didit_verification_status'] ?? null;

    if ($docType === null && $docNumber === null && $diditStatus === null) {
        echo "No Didit/profile verification data present for user_id $userId\n";
        exit(0);
    }

    // Normalize simple statuses
    $statusMap = [
        'APPROVED' => 'Verified',
        'VERIFIED' => 'Verified',
        'PENDING' => 'Pending',
        'IN_REVIEW' => 'Pending',
        'REJECTED' => 'Rejected',
    ];
    $verificationStatus = 'Pending';
    if ($diditStatus !== null) {
        $upper = strtoupper((string)$diditStatus);
        $verificationStatus = $statusMap[$upper] ?? 'Pending';
    }

    // Update or insert Identity_Verifications
    $check = $pdo->prepare('SELECT verification_id FROM Identity_Verifications WHERE user_id = :user_id LIMIT 1');
    $check->execute(['user_id' => $userId]);
    $existing = $check->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        $upd = $pdo->prepare('UPDATE Identity_Verifications SET id_type = :id_type, id_document_url = :id_document_url, verification_status = :verification_status WHERE user_id = :user_id');
        $upd->execute([
            'id_type' => $docType,
            'id_document_url' => null,
            'verification_status' => $verificationStatus,
            'user_id' => $userId,
        ]);
        echo "Updated Identity_Verifications for user_id $userId\n";
    } else {
        $ins = $pdo->prepare('INSERT INTO Identity_Verifications (user_id, id_type, id_document_url, verification_status) VALUES (:user_id, :id_type, :id_document_url, :verification_status)');
        $ins->execute([
            'user_id' => $userId,
            'id_type' => $docType,
            'id_document_url' => null,
            'verification_status' => $verificationStatus,
        ]);
        echo "Inserted Identity_Verifications for user_id $userId\n";
    }

    echo "Backfill complete for user_id $userId\n";
    exit(0);
} catch (PDOException $e) {
    fwrite(STDERR, "Database error: " . $e->getMessage() . "\n");
    exit(3);
}
