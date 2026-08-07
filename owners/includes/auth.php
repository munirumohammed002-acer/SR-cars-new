<?php
session_start();

require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../includes/security.php';
require_once __DIR__ . '/send-verification-email.php';

/**
 * Sanitize text input
 * 
 * @param string $value Raw input value
 * @return string Trimmed value
 */
function sanitizeText(string $value): string
{
    return trim($value);
}

function ownerColumnExists(PDO $pdo, string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;

    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) AS column_exists
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :table
               AND COLUMN_NAME = :column'
        );
        $stmt->execute(['table' => $table, 'column' => $column]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $exists = ((int) ($row['column_exists'] ?? 0)) === 1;
    } catch (PDOException $e) {
        error_log('Unable to check column existence for ' . $table . '.' . $column . ': ' . $e->getMessage());
        $exists = false;
    }

    $cache[$key] = $exists;
    return $exists;
}

/**
 * Redirect with session message
 * 
 * @param string $location Redirect target
 * @param string $messageKey Session key for message
 * @param string $messageValue Message content
 * @return void
 */
function redirectWithMessage(string $location, string $messageKey, string $messageValue): void
{
    $_SESSION[$messageKey] = $messageValue;
    header('Location: ' . $location);
    exit;
}

// Handle POST requests only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../login.php');
    exit;
}

// Verify CSRF token
if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-auth')) {
    redirectWithMessage('../login.php', 'owner_error', 'Security check failed. Please try again.');
}

/**
 * OWNER REGISTRATION HANDLER
 * Enforces mandatory email verification before account activation
 */
if (isset($_POST['register_owner'])) {
    // Collect and validate input
    $fullName = sanitizeText($_POST['full_name'] ?? '');
    $email = filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL);
    $phone = sanitizeText($_POST['phone'] ?? '');
    $companyName = sanitizeText($_POST['business_name'] ?? '');
    $businessType = sanitizeText($_POST['business_type'] ?? 'individual');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    // Validate required fields
    if ($fullName === '' || $email === false || $phone === '' || $password === '' || $confirmPassword === '') {
        redirectWithMessage('../login.php', 'owner_error', 'Please fill in all required fields.');
    }

    // Validate password match
    if ($password !== $confirmPassword) {
        redirectWithMessage('../login.php', 'owner_error', 'Passwords do not match.');
    }

    // Validate password strength
    if (strlen($password) < 8) {
        redirectWithMessage('../login.php', 'owner_error', 'Password must be at least 8 characters long.');
    }

    try {
        // Check if email already exists
        $checkStmt = $pdo->prepare('SELECT user_id FROM Users WHERE email = :email LIMIT 1');
        $checkStmt->execute(['email' => $email]);

        if ($checkStmt->fetch()) {
            redirectWithMessage('../login.php', 'owner_error', 'An account with that email already exists.');
        }

        // Hash password securely
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        
        // Prepare business settings JSON
        $businessSettings = [
            'company_name' => $companyName,
            'business_type' => $businessType,
            'phone_number' => $phone,
        ];

        // Begin atomic transaction
        $pdo->beginTransaction();

        try {
            // Create user account with Pending status
            // Email will be marked verified only after email verification
            $insertUser = $pdo->prepare(
                'INSERT INTO Users 
                 (email, phone_number, password_hash, user_role, account_status) 
                 VALUES (:email, :phone_number, :password_hash, :user_role, :account_status)'
            );
            $insertUser->execute([
                'email' => $email,
                'phone_number' => $phone,
                'password_hash' => $passwordHash,
                'user_role' => 'Owner',
                'account_status' => 'Pending',
            ]);

            $ownerId = (int) $pdo->lastInsertId();

            // Create user profile
            $profileStmt = $pdo->prepare(
                'INSERT INTO User_Profiles 
                 (user_id, full_name, business_settings) 
                 VALUES (:user_id, :full_name, :business_settings)'
            );
            $profileStmt->execute([
                'user_id' => $ownerId,
                'full_name' => $fullName,
                'business_settings' => json_encode($businessSettings),
            ]);

            // Commit the account creation before sending the verification email.
            $pdo->commit();

            // Send verification code email after the account is persisted.
            $emailSent = sendOwnerVerificationEmail(
                $pdo,
                $ownerId,
                $email,
                $fullName
            );

            error_log('Owner verification email send result for ' . $email . ': ' . ($emailSent ? 'sent' : 'failed'));

            if (!$emailSent) {
                redirectWithMessage(
                    '../login.php',
                    'owner_error',
                    'Registration completed, but we could not send your verification email. Please try logging in and using the resend option.'
                );
            }

            // Regenerate session for security
            regenerateSessionId();

            // Redirect with success message
            redirectWithMessage(
                '../login.php?status=registered',
                'owner_success',
                'Registration successful! A verification code has been sent to ' . htmlspecialchars($email) . '. Please check your email and enter the code on the verification page.'
            );

        } catch (PDOException $e) {
            // Handle database errors
            $pdo->rollBack();
            error_log('Registration database error: ' . $e->getMessage());
            redirectWithMessage(
                '../login.php',
                'owner_error',
                'Registration failed. Please try again later.'
            );
        } catch (Exception $e) {
            // Handle email sending and other errors
            $pdo->rollBack();
            error_log('Registration error: ' . $e->getMessage());
            redirectWithMessage(
                '../login.php',
                'owner_error',
                $e->getMessage()
            );
        }

    } catch (PDOException $e) {
        // Handle unexpected database errors
        error_log('Registration check error: ' . $e->getMessage());
        redirectWithMessage(
            '../login.php',
            'owner_error',
            'An unexpected error occurred. Please try again later.'
        );
    }
}

/**
 * OWNER LOGIN HANDLER
 * Validates credentials and enforces email verification requirement
 */
if (isset($_POST['login_owner'])) {
    // Collect and validate input
    $email = filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL);
    $password = $_POST['password'] ?? '';

    if ($email === false || $password === '') {
        redirectWithMessage('../login.php', 'owner_error', 'Please enter a valid email and password.');
    }

    try {
        // Load user with verification status
        $stmt = $pdo->prepare(
            'SELECT user_id, email, password_hash, user_role, 
                    email_verified_at, account_status
             FROM Users 
             WHERE email = :email 
             LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        // Verify user exists and is an owner
        if (!$user || $user['user_role'] !== 'Owner') {
            redirectWithMessage('../login.php', 'owner_error', 'No owner account found for that email.');
        }

        // Verify password
        if (!password_verify($password, $user['password_hash'])) {
            redirectWithMessage('../login.php', 'owner_error', 'Incorrect password. Please try again.');
        }

        $hasVerificationColumns = ownerColumnExists($pdo, 'Users', 'email_verification_code') && ownerColumnExists($pdo, 'Users', 'email_verification_expires');

        // Check if email is verified
        if ($user['email_verified_at'] === null && $hasVerificationColumns) {
            // Email not verified - redirect to verification notice page
            regenerateSessionId();
            $_SESSION['owner_pending_verification_email'] = $email;
            $_SESSION['owner_pending_verification_name'] = '';
            
            // Load full name if available
            $profileStmt = $pdo->prepare(
                'SELECT full_name FROM User_Profiles WHERE user_id = :user_id LIMIT 1'
            );
            $profileStmt->execute(['user_id' => $user['user_id']]);
            $profile = $profileStmt->fetch();
            if ($profile && !empty($profile['full_name'])) {
                $_SESSION['owner_pending_verification_name'] = $profile['full_name'];
            }

            redirectWithMessage(
                '../verify-notice.php',
                'owner_info',
                'Please verify your email using the code we sent to your inbox.'
            );
        }

        // Email verified - complete login process
        regenerateSessionId();
        $_SESSION['owner_id'] = $user['user_id'];
        $_SESSION['owner_email'] = $user['email'];
        $_SESSION['owner_role'] = $user['user_role'];
        $_SESSION['owner_logged_in'] = true;
        $_SESSION['owner_name'] = '';

        // Load and cache owner's full name
        $nameStmt = $pdo->prepare(
            'SELECT full_name FROM User_Profiles WHERE user_id = :user_id LIMIT 1'
        );
        $nameStmt->execute(['user_id' => $user['user_id']]);
        $profile = $nameStmt->fetch();
        if ($profile && !empty($profile['full_name'])) {
            $_SESSION['owner_name'] = $profile['full_name'];
        }

        // Check if identity is verified
        $identityStmt = $pdo->prepare(
            'SELECT verification_status FROM Identity_Verifications 
             WHERE user_id = :user_id LIMIT 1'
        );
        $identityStmt->execute(['user_id' => $user['user_id']]);
        $identityResult = $identityStmt->fetch();
        // Primary check: Identity_Verifications table
        $isIdentityVerified = ($identityResult && strtolower((string) ($identityResult['verification_status'] ?? '')) === 'verified');

        // Fallback: some webhook handlers update User_Profiles.business_settings with Didit fields
        // (e.g. didit_verification_status or didit_verified_at) — treat those as verified as well.
        if (!$isIdentityVerified) {
            try {
                $profileCheck = $pdo->prepare('SELECT business_settings FROM User_Profiles WHERE user_id = :user_id LIMIT 1');
                $profileCheck->execute(['user_id' => $user['user_id']]);
                $profileRow = $profileCheck->fetch(PDO::FETCH_ASSOC);
                if ($profileRow && is_string($profileRow['business_settings']) && $profileRow['business_settings'] !== '') {
                    $bs = json_decode($profileRow['business_settings'], true) ?: [];
                    $diditStatus = strtolower((string) ($bs['didit_verification_status'] ?? $bs['didit_verification'] ?? ''));
                    if ($diditStatus === 'approved' || $diditStatus === 'approved' || $diditStatus === 'verified' || $diditStatus === 'approved') {
                        $isIdentityVerified = true;
                    }
                    // Also accept presence of a verified timestamp
                    if (!$isIdentityVerified && !empty($bs['didit_verified_at'])) {
                        $isIdentityVerified = true;
                    }
                }
            } catch (PDOException $e) {
                error_log('Fallback identity verification check failed: ' . $e->getMessage());
            }
        }

        if (!$isIdentityVerified) {
            // Redirect to identity verification page
            header('Location: ../verify-identity.php');
            exit;
        }

        // Redirect to dashboard
        header('Location: ../dashboard.php');
        exit;

    } catch (PDOException $e) {
        error_log('Owner login error: ' . $e->getMessage());
        redirectWithMessage(
            '../login.php',
            'owner_error',
            'Login failed. Please try again later.'
        );
    }
}

// Invalid request - redirect to login
header('Location: ../login.php');
exit;

