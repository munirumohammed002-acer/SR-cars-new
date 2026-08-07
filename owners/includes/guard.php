<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Detect JSON/AJAX requests early
$isJsonRequest = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || (isset($_SERVER['HTTP_ACCEPT']) && stripos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

require_once __DIR__ . '/../../includes/maintenance-check.php';
require_once __DIR__ . '/../../includes/security.php';

try {
    enforceMaintenanceMode($pdo);
} catch (Throwable $e) {
    if ($isJsonRequest) {
        http_response_code(503);
        echo json_encode(['success' => false, 'message' => 'System maintenance in progress.']);
    } else {
        require_once __DIR__ . '/../../maintenance.php';
    }
    exit;
}

// Check if owner is logged in
if (empty($_SESSION['owner_logged_in']) || $_SESSION['owner_logged_in'] !== true || empty($_SESSION['owner_id'])) {
    if ($isJsonRequest) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Please sign in to continue.']);
    } else {
        $_SESSION['owner_error'] = 'Please sign in to access the owner portal.';
        header('Location: login.php');
    }
    exit;
}

/**
 * MANDATORY EMAIL VERIFICATION GATE
 * 
 * All portal pages (except profile.php and verify-identity.php) require email verification.
 * Unverified owners are redirected to verify-notice.php with instructions.
 */
try {
    $verificationCheckStmt = $pdo->prepare(
        'SELECT u.email_verified_at, u.email, p.full_name
         FROM Users u
         LEFT JOIN User_Profiles p ON p.user_id = u.user_id
         WHERE u.user_id = :user_id 
         LIMIT 1'
    );
    $verificationCheckStmt->execute(['user_id' => (int) $_SESSION['owner_id']]);
    $verificationData = $verificationCheckStmt->fetch(PDO::FETCH_ASSOC);

    if (!$verificationData || $verificationData['email_verified_at'] === null) {
        // Email not verified - block portal access
        
        // Store pending verification info for verify-notice.php
        $_SESSION['owner_pending_verification_email'] = $verificationData['email'] ?? $_SESSION['owner_email'] ?? '';
        $_SESSION['owner_pending_verification_name'] = $verificationData['full_name'] ?? $_SESSION['owner_name'] ?? '';

        if ($isJsonRequest) {
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'message' => 'Please verify your email to unlock your dashboard.',
                'redirect' => 'verify-notice.php'
            ]);
        } else {
            header('Location: verify-notice.php');
        }
        exit;
    }
} catch (PDOException $e) {
    error_log('Email verification check failed: ' . $e->getMessage());
    if ($isJsonRequest) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Unable to verify your account status.']);
    } else {
        $_SESSION['owner_error'] = 'Unable to verify your account. Please try again.';
        header('Location: login.php');
    }
    exit;
}

/**
 * MANDATORY IDENTITY VERIFICATION GATE
 * 
 * Dashboard access requires both email AND identity verification.
 * Pages exempt from identity check: profile.php, verify-identity.php, logout.php
 */
$currentPage = basename($_SERVER['PHP_SELF']);
$identityExemptPages = ['profile.php', 'verify-identity.php', 'logout.php'];

if (!in_array($currentPage, $identityExemptPages, true)) {
    try {
        $identityCheckStmt = $pdo->prepare(
            'SELECT iv.verification_status 
             FROM Identity_Verifications iv
             WHERE iv.user_id = :user_id 
             LIMIT 1'
        );
        $identityCheckStmt->execute(['user_id' => (int) $_SESSION['owner_id']]);
        $identityData = $identityCheckStmt->fetch(PDO::FETCH_ASSOC);

        $isIdentityVerified = ($identityData && strtolower((string) ($identityData['verification_status'] ?? '')) === 'verified');

        if (!$isIdentityVerified) {
            // Identity not verified - redirect to verification page
            if ($isJsonRequest) {
                http_response_code(403);
                echo json_encode([
                    'success' => false,
                    'message' => 'Please complete identity verification to access the dashboard.',
                    'redirect' => 'verify-identity.php'
                ]);
            } else {
                header('Location: verify-identity.php');
            }
            exit;
        }
    } catch (PDOException $e) {
        error_log('Identity verification check failed: ' . $e->getMessage());
        if ($isJsonRequest) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Unable to verify your identity status.']);
        } else {
            $_SESSION['owner_error'] = 'Unable to verify your identity. Please try again.';
            header('Location: login.php');
        }
        exit;
    }
}

// Profile completion enforcement (except on profile.php itself)
if (basename($_SERVER['PHP_SELF']) !== 'profile.php') {
    enforceOwnerProfileCompletion($pdo, (int) $_SESSION['owner_id'], 'profile.php');
}

