<?php
/**
 * Didit Webhook Receiver for Owner Identity Verification
 * 
 * Processes identity verification results from Didit and updates owner profile.
 * Validates webhook signature using HMAC-SHA256.
 */

declare(strict_types=1);

$config = require __DIR__ . '/../../config/app.php';
$diditConfig = $config['didit'];
$diditWebhookSecret = $diditConfig['secret_key'];

// Get raw request body
$rawBody = file_get_contents('php://input');
if ($rawBody === false || trim($rawBody) === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Empty request body.']);
    exit;
}

// Validate webhook signature
// Accept multiple header variants for signature and timestamp
$headers = function_exists('getallheaders') ? getallheaders() : [];
$signature = '';
$timestamp = '';
if (!empty($headers) && is_array($headers)) {
    foreach ($headers as $k => $v) {
        $lk = strtolower($k);
        if ($lk === 'x-signature-v2' || $lk === 'x-signature') {
            $signature = (string) $v;
        }
        if ($lk === 'x-timestamp' || $lk === 'x-time') {
            $timestamp = (string) $v;
        }
    }
}

// Fallback to $_SERVER vars if headers not available
if ($signature === '') {
    $signature = (string) ($_SERVER['HTTP_X_SIGNATURE_V2'] ?? $_SERVER['HTTP_X_SIGNATURE'] ?? '');
}
if ($timestamp === '') {
    $timestamp = (string) ($_SERVER['HTTP_X_TIMESTAMP'] ?? $_SERVER['HTTP_X_TIME'] ?? '');
}

if ($signature === '' || $timestamp === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing Didit signature headers.']);
    exit;
}

$expectedSignature = hash_hmac('sha256', $timestamp . '.' . $rawBody, $diditWebhookSecret);
if (!hash_equals($expectedSignature, $signature)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Invalid webhook signature.']);
    exit;
}

// Parse payload
$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid JSON payload.']);
    exit;
}

// Extract verification status
$statusText = is_string($payload['status'] ?? null) ? trim($payload['status']) : '';
$verificationData = [];
if (is_array($payload['id_verification'] ?? null)) {
    $verificationData = $payload['id_verification'];
} elseif (is_array($payload['extracted_data'] ?? null)) {
    $verificationData = $payload['extracted_data'];
}

if ($statusText === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing status in payload.']);
    exit;
}


// Normalize status and map to local values
$statusNormalized = strtoupper(trim($statusText));

// Map Didit statuses to local verification/account states
$verificationStatusValue = 'Pending';
$accountStatus = null; // if set, we'll update Users.account_status
switch ($statusNormalized) {
    case 'APPROVED':
    case 'VERIFIED':
    case 'APPROVE':
        $verificationStatusValue = 'Verified';
        $accountStatus = 'Active';
        break;
    case 'IN_REVIEW':
    case 'REVIEW':
    case 'PENDING':
    case 'INREVIEW':
        $verificationStatusValue = 'Pending';
        $accountStatus = 'Pending';
        break;
    case 'SUSPENDED':
    case 'REJECTED':
    case 'DECLINED':
        $verificationStatusValue = 'Rejected';
        $accountStatus = 'Suspended';
        break;
    default:
        // unknown statuses are treated as Pending for now
        $verificationStatusValue = 'Pending';
        $accountStatus = 'Pending';
}

// Extract identity data from verification
$documentType = (string) ($verificationData['document_type'] ?? '');
$docNumber = (string) ($verificationData['document_number'] ?? '');
$firstName = (string) ($verificationData['first_name'] ?? '');
$lastName = (string) ($verificationData['last_name'] ?? '');
$fullName = trim($firstName . ' ' . $lastName);
$userId = isset($payload['vendor_data']) ? (int) $payload['vendor_data'] : 0;

// Log original document type for debugging
error_log('[didit-webhook] Received document_type: ' . (string) ($verificationData['document_type'] ?? '<none>'));

// Normalize document type to a small set of canonical values
function normalizeDocumentType(string $raw): string
{
    $r = trim(strtolower($raw));
    if ($r === '') {
        return '';
    }

    // common mappings
    $mappings = [
        'driver' => 'Driver License',
        'driver license' => 'Driver License',
        'driving licence' => 'Driver License',
        'driver\'s license' => 'Driver License',
        'passport' => 'Passport',
        'national id' => 'National ID',
        'national identity' => 'National ID',
        'national identification' => 'National ID',
        'national identity card' => 'National ID',
        'nin' => 'National ID',
        'voter id' => 'Voter ID',
        'voters id' => 'Voter ID',
        'identity card' => 'National ID',
    ];

    // try exact matches
    if (isset($mappings[$r])) {
        return $mappings[$r];
    }

    // try fuzzy contains
    foreach ($mappings as $k => $v) {
        if (str_contains($r, $k)) {
            return $v;
        }
    }

    // fallback: title case the raw string
    return ucwords($raw);
}

// Use normalized value
$documentType = normalizeDocumentType($documentType);

if ($userId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing user reference (vendor_data).']);
    exit;
}

// Determine document type verification
if ($documentType === 'Driving Licence' || $documentType === 'Driver License') {
    $drivingLicenseVerified = 1;
} else {
    $drivingLicenseVerified = 0;
}

$licenseNumber = $docNumber;

require_once __DIR__ . '/../../db.php';

try {
    $pdo->beginTransaction();

    // Update user account status if mapping provided
    if ($accountStatus !== null) {
        $usersStmt = $pdo->prepare(
            'UPDATE Users 
             SET account_status = :account_status 
             WHERE user_id = :user_id 
             AND user_role = "Owner"'
        );
        $usersStmt->execute([
            'account_status' => $accountStatus,
            'user_id' => $userId,
        ]);
    }

    // Load existing profile settings
    $profileRowStmt = $pdo->prepare(
        'SELECT business_settings 
         FROM User_Profiles 
         WHERE user_id = :user_id 
         LIMIT 1'
    );
    $profileRowStmt->execute(['user_id' => $userId]);
    $profileRow = $profileRowStmt->fetch(PDO::FETCH_ASSOC);

    $profileSettings = [];
    if (is_string($profileRow['business_settings'] ?? null) && $profileRow['business_settings'] !== '') {
        $decodedSettings = json_decode($profileRow['business_settings'], true);
        if (is_array($decodedSettings)) {
            $profileSettings = $decodedSettings;
        }
    }

    // Add Didit verification data to profile
    $profileSettings['kyc_document_type'] = $documentType;
    $profileSettings['license_number'] = $licenseNumber;
    $profileSettings['driving_license_verified'] = $drivingLicenseVerified;
    $profileSettings['didit_verification_status'] = $statusText;
    // only set didit_verified_at when approved/verified
    if ($verificationStatusValue === 'Verified') {
        $profileSettings['didit_verified_at'] = date('c');
    } else {
        // keep existing timestamp if present; otherwise null
        if (!empty($profileSettings['didit_verified_at']) && $profileSettings['didit_verified_at'] !== '') {
            // keep existing
        } else {
            $profileSettings['didit_verified_at'] = null;
        }
    }

    // Update or insert User_Profiles
    $existingProfileStmt = $pdo->prepare(
        'SELECT profile_id 
         FROM User_Profiles 
         WHERE user_id = :user_id 
         LIMIT 1'
    );
    $existingProfileStmt->execute(['user_id' => $userId]);
    $existingProfile = $existingProfileStmt->fetch(PDO::FETCH_ASSOC);

    if ($existingProfile) {
        $profileStmt = $pdo->prepare(
            'UPDATE User_Profiles 
             SET full_name = :full_name, business_settings = :business_settings 
             WHERE user_id = :user_id'
        );
        $profileStmt->execute([
            'full_name' => $fullName,
            'business_settings' => json_encode($profileSettings),
            'user_id' => $userId,
        ]);
    } else {
        $profileStmt = $pdo->prepare(
            'INSERT INTO User_Profiles (user_id, full_name, business_settings) 
             VALUES (:user_id, :full_name, :business_settings)'
        );
        $profileStmt->execute([
            'user_id' => $userId,
            'full_name' => $fullName,
            'business_settings' => json_encode($profileSettings),
        ]);
    }

    // Update or insert Identity_Verifications
    $verificationStmt = $pdo->prepare(
        'SELECT verification_id 
         FROM Identity_Verifications 
         WHERE user_id = :user_id 
         LIMIT 1'
    );
    $verificationStmt->execute(['user_id' => $userId]);
    $existingVerification = $verificationStmt->fetch(PDO::FETCH_ASSOC);

    if ($existingVerification) {
        $updateVerification = $pdo->prepare(
            'UPDATE Identity_Verifications 
             SET id_type = :id_type, verification_status = :verification_status, id_document_url = :id_document_url, biometric_match_status = :biometric_match_status, age_validated = :age_validated
             WHERE user_id = :user_id'
        );
        $updateVerification->execute([
            'id_type' => $documentType,
            'verification_status' => $verificationStatusValue,
            'id_document_url' => $verificationData['document_url'] ?? null,
            'biometric_match_status' => !empty($verificationData['biometric_match']) ? 1 : 0,
            'age_validated' => !empty($verificationData['age_validated']) ? 1 : 0,
            'user_id' => $userId,
        ]);
    } else {
        $insertVerification = $pdo->prepare(
            'INSERT INTO Identity_Verifications (user_id, id_type, id_document_url, biometric_match_status, age_validated, verification_status) 
             VALUES (:user_id, :id_type, :id_document_url, :biometric_match_status, :age_validated, :verification_status)'
        );
        $insertVerification->execute([
            'user_id' => $userId,
            'id_type' => $documentType,
            'id_document_url' => $verificationData['document_url'] ?? null,
            'biometric_match_status' => !empty($verificationData['biometric_match']) ? 1 : 0,
            'age_validated' => !empty($verificationData['age_validated']) ? 1 : 0,
            'verification_status' => $verificationStatusValue,
        ]);
    }

    $pdo->commit();

    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'Owner identity verification processed successfully.',
        'status' => $statusText,
        'user_id' => $userId,
        'document_type' => $documentType,
        'license_verified' => $drivingLicenseVerified,
    ]);

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Owner Didit webhook database update failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database update failed.']);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Owner Didit webhook processing failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Webhook processing failed.']);
}
