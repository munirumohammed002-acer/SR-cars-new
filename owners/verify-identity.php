<?php
/**
 * Owner Identity Verification Page
 * 
 * Initiates Didit identity verification workflow for business owner validation.
 * Requires: Email verification completed, user logged in
 * Redirects: To dashboard upon successful verification
 */

session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/maintenance-check.php';
require_once __DIR__ . '/../includes/security.php';

try {
    enforceMaintenanceMode($pdo);
} catch (Throwable $e) {
    require_once __DIR__ . '/../maintenance.php';
    exit;
}

// Require owner to be logged in
if (empty($_SESSION['owner_logged_in']) || $_SESSION['owner_logged_in'] !== true || empty($_SESSION['owner_id'])) {
    $_SESSION['owner_error'] = 'Please log in to verify your identity.';
    header('Location: login.php');
    exit;
}

// Require email verification
if (empty($_SESSION['owner_id'])) {
    $_SESSION['owner_error'] = 'Session error. Please log in again.';
    header('Location: login.php');
    exit;
}

$ownerId = (int) $_SESSION['owner_id'];
$ownerName = $_SESSION['owner_name'] ?? '';
$ownerEmail = $_SESSION['owner_email'] ?? '';
$profileError = $_SESSION['owner_error'] ?? '';
$profileSuccess = $_SESSION['owner_success'] ?? '';
unset($_SESSION['owner_error'], $_SESSION['owner_success']);

// Validate CSRF on POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-auth')) {
    $_SESSION['owner_error'] = 'Security check failed. Please try again.';
    header('Location: verify-identity.php');
    exit;
}

// Load Didit configuration
$config = require __DIR__ . '/../config/app.php';
$diditConfig = $config['didit'] ?? [];
$diditSecretKey = (string) ($diditConfig['secret_key'] ?? '');
$diditBaseUrl = (string) ($diditConfig['base_url'] ?? '');
$diditWorkflowId = (string) ($diditConfig['workflow_id'] ?? '1dfcf358-5e3a-4939-b349-79fa1c1368eb');

// Initialize verification state
$profileState = 'unverified';
$verificationStatus = 'Unverified';
$documentType = '';
$licenseNumber = '';
$profileSettings = [];

/**
 * Start Didit verification session
 * Creates a session with Didit and returns redirect URL
 * 
 * @param int $userId Owner's user ID
 * @return array Success status with redirect URL or error message
 */
function startOwnerDiditSession(int $userId): array
{
    global $diditConfig, $diditWorkflowId;

    // Build Didit session payload
    $diditPayload = [
        'workflow_id' => $diditWorkflowId,
        'vendor_data' => (string) $userId,
        'callback' => buildOwnerVerificationCallbackUrl(),
    ];

    // Verify cURL is available
    if (!function_exists('curl_init')) {
        return ['success' => false, 'error' => 'cURL is not available on this server.'];
    }

    $diditApiKey = $diditSecretKey;
    if ($diditApiKey === '') {
        return ['success' => false, 'error' => 'Didit API credentials are not configured.'];
    }

    // Call Didit API to create session
    $diditCh = curl_init('https://verification.didit.me/v3/session/');
    curl_setopt($diditCh, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($diditCh, CURLOPT_POST, true);
    curl_setopt($diditCh, CURLOPT_POSTFIELDS, json_encode($diditPayload));
    curl_setopt($diditCh, CURLOPT_HTTPHEADER, [
        'x-api-key: ' . $diditApiKey,
        'Accept: application/json',
        'Content-Type: application/json',
    ]);
    curl_setopt($diditCh, CURLOPT_TIMEOUT, 20);
    curl_setopt($diditCh, CURLOPT_CONNECTTIMEOUT, 10);

    $diditResponse = curl_exec($diditCh);
    $diditHttpCode = curl_getinfo($diditCh, CURLINFO_HTTP_CODE);
    $diditCurlError = curl_error($diditCh);
    curl_close($diditCh);

    // Handle successful response
    if ($diditResponse !== false && $diditHttpCode >= 200 && $diditHttpCode < 300) {
        $diditData = json_decode($diditResponse, true);
        $targetUrl = is_array($diditData) ? ($diditData['url'] ?? $diditData['session_url'] ?? '') : '';

        if (is_string($targetUrl) && $targetUrl !== '') {
            return ['success' => true, 'redirect_url' => $targetUrl];
        }

        return ['success' => false, 'error' => 'Didit session created but no redirect URL returned.'];
    }

    // Handle errors
    $responseBody = trim((string) $diditResponse);
    $message = $diditCurlError !== ''
        ? 'Unable to start verification: ' . $diditCurlError
        : 'Unable to start verification. HTTP ' . $diditHttpCode . '. Please try again.';

    if ($diditHttpCode === 403 && $responseBody !== '') {
        $message = 'Unable to start verification. Didit rejected the request. Please confirm the Didit API key and workflow configuration.';
    }

    error_log('Didit session creation failed for owner ' . $userId . ': ' . $message . ' Response: ' . $responseBody);
    return ['success' => false, 'error' => $message];
}

/**
 * Build callback URL for Didit to return to after verification
 * 
 * @return string Full callback URL
 */
function buildOwnerVerificationCallbackUrl(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . '/SR-cars-new/owners/dashboard.php';
}

// Load owner's current verification status
try {
    // Load profile data
    $profileStmt = $pdo->prepare(
        'SELECT full_name, business_settings 
         FROM User_Profiles 
         WHERE user_id = :user_id 
         LIMIT 1'
    );
    $profileStmt->execute(['user_id' => $ownerId]);
    $existingProfile = $profileStmt->fetch(PDO::FETCH_ASSOC);

    if ($existingProfile) {
        $ownerName = $existingProfile['full_name'] ?: $ownerName;
        $profileSettings = json_decode($existingProfile['business_settings'] ?? '{}', true) ?: [];
    }

    // Load identity verification status
    $verificationStmt = $pdo->prepare(
        'SELECT id_type, verification_status 
         FROM Identity_Verifications 
         WHERE user_id = :user_id 
         LIMIT 1'
    );
    $verificationStmt->execute(['user_id' => $ownerId]);
    $existingVerification = $verificationStmt->fetch(PDO::FETCH_ASSOC);

    if ($existingVerification) {
        $verificationStatus = $existingVerification['verification_status'] ?? $verificationStatus;
        $documentType = $existingVerification['id_type'] ?? $documentType;
    }

    // Fallback to profile settings if not in verification table
    $documentType = $documentType ?: ($profileSettings['kyc_document_type'] ?? $profileSettings['document_type'] ?? '');
    $licenseNumber = $profileSettings['license_number'] ?? $profileSettings['drivers_license'] ?? '';

    // Determine profile state
    if (strtolower((string) $verificationStatus) === 'verified') {
        $isDriverLicense = preg_match('/driver|licence|license/i', (string) $documentType) === 1;
        $profileState = $isDriverLicense ? 'fully_verified' : 'verified';
    }

} catch (Throwable $e) {
    error_log('Failed to load owner verification status: ' . $e->getMessage());
}

// Handle Didit session start request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['start_didit_session'])) {
    $diditResult = startOwnerDiditSession($ownerId);

    if ($diditResult['success'] ?? false) {
        header('Location: ' . $diditResult['redirect_url']);
        exit;
    }

    $profileError = $diditResult['error'] ?? 'Unable to start verification. Please try again.';
}

// Generate CSRF token
$csrfToken = csrfToken('owner-auth');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Identity Verification | Smart Rental Owner Portal</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        :root {
            --color-teal-500: #1b4b4b;
            --color-teal-600: #143a3a;
            --color-yellow-400: #facd05;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: linear-gradient(135deg, #f9f9f8 0%, #f0f9fa 100%);
            min-height: 100vh;
            color: #1b4b4b;
        }
        .logo { font-size: 20px; font-weight: 900; text-transform: uppercase; letter-spacing: -1px; }
        .logo span { color: var(--color-yellow-400); }
    </style>
</head>
<body class="antialiased">
    <div class="max-w-xl mx-auto px-4 py-12">
        <!-- Header -->
        <div class="mb-8">
            <div class="logo">Smart<span>Rental</span></div>
            <p style="color: #94a3b8; font-size: 12px; text-transform: uppercase; letter-spacing: 1px; margin-top: 4px;">Owner Portal</p>
        </div>

        <!-- Main Card -->
        <div class="bg-white rounded-2xl border border-gray-100 shadow-lg overflow-hidden">
            
            <?php if ($profileState === 'fully_verified'): ?>
                <!-- VERIFIED STATE -->
                <div class="p-8 text-center">
                    <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-emerald-50 text-emerald-600 mb-6">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                        </svg>
                    </div>
                    <h1 class="text-2xl font-bold mb-3">Identity Verified</h1>
                    <p class="text-gray-500 mb-8">Your business identity has been successfully verified and approved.</p>
                    
                    <div class="bg-gray-50 rounded-xl border border-gray-100 p-6 mb-8 text-left space-y-4">
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-gray-500 font-medium">Verified Name</span>
                            <span class="font-semibold text-gray-900"><?php echo htmlspecialchars($ownerName); ?></span>
                        </div>
                        <div class="border-t border-dashed border-gray-200"></div>
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-gray-500 font-medium">Document Type</span>
                            <span class="text-xs font-mono bg-white border border-gray-200 px-3 py-1 rounded text-gray-700"><?php echo htmlspecialchars($documentType ?: 'Verified'); ?></span>
                        </div>
                        <div class="border-t border-dashed border-gray-200"></div>
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-gray-500 font-medium">Status</span>
                            <span class="text-xs font-semibold text-emerald-600 bg-emerald-50 px-3 py-1 rounded-full">Active & Verified</span>
                        </div>
                    </div>

                    <a href="dashboard.php" class="block w-full bg-var(--color-teal-500) hover:bg-var(--color-teal-600) text-white py-3 rounded-lg font-semibold transition duration-200" style="background-color: var(--color-teal-500); color: white; text-decoration: none;">
                        Go to Dashboard
                    </a>
                </div>

            <?php else: ?>
                <!-- UNVERIFIED STATE -->
                <div class="p-8">
                    <?php if ($profileError): ?>
                        <div class="mb-6 p-4 rounded-lg bg-red-50 border border-red-100 text-sm text-red-700 flex gap-3 items-center">
                            <span>⚠️</span>
                            <span><?php echo htmlspecialchars($profileError); ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if ($profileSuccess): ?>
                        <div class="mb-6 p-4 rounded-lg bg-emerald-50 border border-emerald-100 text-sm text-emerald-700 flex gap-3 items-center">
                            <span>✓</span>
                            <span><?php echo htmlspecialchars($profileSuccess); ?></span>
                        </div>
                    <?php endif; ?>

                    <!-- Icon -->
                    <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-blue-50 text-blue-600 mb-6">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H5a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-5m-4 0V5a2 2 0 10-4 0v5m0 0H5"/>
                        </svg>
                    </div>

                    <h1 class="text-2xl font-bold mb-2">Verify Your Identity</h1>
                    <p class="text-gray-500 mb-8">To complete your owner account setup and unlock full dashboard access, we need to verify your business identity.</p>

                    <!-- What's Needed -->
                    <div class="bg-blue-50 rounded-lg border border-blue-100 p-6 mb-8">
                        <h3 class="font-semibold text-blue-900 mb-4">What You'll Need</h3>
                        <ul class="space-y-3 text-sm text-blue-800">
                            <li class="flex gap-3">
                                <span>✓</span>
                                <span>Valid government-issued ID (Passport, National ID, Driver's License)</span>
                            </li>
                            <li class="flex gap-3">
                                <span>✓</span>
                                <span>Clear photo of your face for matching</span>
                            </li>
                            <li class="flex gap-3">
                                <span>✓</span>
                                <span>Business registration documents (optional but recommended)</span>
                            </li>
                            <li class="flex gap-3">
                                <span>✓</span>
                                <span>5-10 minutes to complete the process</span>
                            </li>
                        </ul>
                    </div>

                    <!-- Security Notice -->
                    <div class="bg-gray-50 rounded-lg border border-gray-200 p-6 mb-8">
                        <h3 class="font-semibold text-gray-900 mb-2 flex gap-2 items-center">
                            <span>🔒</span> Security & Privacy
                        </h3>
                        <p class="text-sm text-gray-600">
                            Your identity information is processed securely through <strong>Didit</strong>, an industry-leading identity verification provider. We never store your documents—only verification results.
                        </p>
                    </div>

                    <!-- Start Verification Form -->
                    <form method="POST" action="verify-identity.php" class="space-y-4">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                        <button type="submit" name="start_didit_session" class="w-full py-3 px-4 rounded-lg font-semibold text-white transition duration-200 flex items-center justify-center gap-2" style="background-color: var(--color-teal-500); color: white; text-decoration: none;">
                            <span>Start Identity Verification</span>
                            <span>→</span>
                        </button>
                    </form>

                    <p class="text-center text-xs text-gray-500 mt-6">
                        Already verified? <a href="dashboard.php" class="font-semibold" style="color: var(--color-teal-500); text-decoration: none;">Go to Dashboard</a>
                    </p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Footer -->
        <div class="mt-8 text-center text-xs text-gray-500">
            <p>Smart Rental Owner Portal • Identity Verification powered by Didit</p>
            <p class="mt-2">Need help? <a href="support.php" style="color: var(--color-teal-500); text-decoration: none;">Contact Support</a></p>
        </div>
    </div>
</body>
</html>
