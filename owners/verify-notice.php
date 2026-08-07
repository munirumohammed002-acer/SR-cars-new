<?php
session_start();

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/maintenance-check.php';
require_once __DIR__ . '/includes/send-verification-email.php';

try {
    enforceMaintenanceMode($pdo);
} catch (Throwable $e) {
    require_once __DIR__ . '/../maintenance.php';
    exit;
}

// Verify owner has pending verification session
if (empty($_SESSION['owner_pending_verification_email'])) {
    header('Location: login.php');
    exit;
}

$ownerEmail = $_SESSION['owner_pending_verification_email'] ?? '';
$ownerName = $_SESSION['owner_pending_verification_name'] ?? 'Owner';
$infoMessage = $_SESSION['owner_info'] ?? '';

unset($_SESSION['owner_info']);

// Handle resend verification email
$resendMessage = '';
$resendError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-auth')) {
        $resendError = 'Security check failed. Please try again.';
    } elseif (isset($_POST['resend_verification'])) {
        try {
            // Load user by email
            $userStmt = $pdo->prepare(
                'SELECT u.user_id, u.email, u.email_verified_at, p.full_name
                 FROM Users u
                 LEFT JOIN User_Profiles p ON p.user_id = u.user_id
                 WHERE u.email = :email 
                 AND u.user_role = "Owner"
                 AND u.email_verified_at IS NULL
                 LIMIT 1'
            );
            $userStmt->execute(['email' => $ownerEmail]);
            $userData = $userStmt->fetch(PDO::FETCH_ASSOC);

            if (!$userData) {
                $resendError = 'Could not find pending verification account for this email.';
            } else {
                $emailSent = sendOwnerVerificationEmail(
                    $pdo,
                    $userData['user_id'],
                    $ownerEmail,
                    $userData['full_name'] ?? $ownerName
                );

                if ($emailSent) {
                    $resendMessage = 'Verification code resent successfully! Check your inbox and spam folder.';
                } else {
                    $resendError = 'Failed to send verification email. Please try again later.';
                }
            }
        } catch (PDOException $e) {
            error_log('Resend verification error: ' . $e->getMessage());
            $resendError = 'An error occurred. Please try again later.';
        }
    }
}

// Build CSRF token
$csrfToken = csrfToken('owner-auth');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Your Email | Smart Rental Owner Portal</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        :root {
            --color-white: rgba(255, 255, 255, 1);
            --color-cream-50: rgba(252, 252, 249, 1);
            --color-gray-200: rgba(245, 245, 245, 1);
            --color-gray-300: rgba(167, 169, 169, 1);
            --color-slate-500: rgba(98, 108, 113, 1);
            --color-slate-900: rgba(19, 52, 59, 1);
            --color-teal-500: #1b4b4b;
            --color-teal-600: rgba(29, 116, 128, 1);
            --color-yellow-400: #facd05;
            --color-red-500: #ef4444;
            --color-green-500: #10b981;
            --font-family-base: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            --radius-base: 8px;
            --radius-lg: 12px;
            --space-8: 8px;
            --space-12: 12px;
            --space-16: 16px;
            --space-24: 24px;
            --space-32: 32px;
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: var(--font-family-base);
            color: var(--color-slate-900);
            background: linear-gradient(135deg, var(--color-cream-50) 0%, #f0f9fa 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: var(--space-16);
        }

        .verify-container {
            max-width: 500px;
            width: 100%;
        }

        .verify-card {
            background: var(--color-white);
            border-radius: var(--radius-lg);
            padding: var(--space-32);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.08);
            border: 1px solid rgba(229, 231, 235, 0.5);
        }

        .logo-section {
            text-align: center;
            margin-bottom: var(--space-32);
        }

        .logo {
            font-size: 24px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: -1px;
            color: var(--color-teal-500);
            margin-bottom: var(--space-8);
        }

        .logo span { color: var(--color-yellow-400); }

        .icon-container {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 80px;
            height: 80px;
            background: #e0f2fe;
            border-radius: 50%;
            margin: var(--space-24) auto;
        }

        .icon-container svg {
            width: 40px;
            height: 40px;
            stroke: var(--color-teal-500);
        }

        .heading {
            font-size: 24px;
            font-weight: 800;
            margin-bottom: var(--space-12);
            text-align: center;
            color: var(--color-slate-900);
        }

        .description {
            font-size: 15px;
            line-height: 1.6;
            color: var(--color-slate-500);
            margin-bottom: var(--space-24);
            text-align: center;
        }

        .email-display {
            background: var(--color-gray-200);
            padding: var(--space-12) var(--space-16);
            border-radius: var(--radius-base);
            margin-bottom: var(--space-24);
            text-align: center;
            font-weight: 600;
            color: var(--color-slate-900);
            word-break: break-all;
        }

        .alert {
            padding: var(--space-12) var(--space-16);
            border-radius: var(--radius-base);
            margin-bottom: var(--space-24);
            font-size: 14px;
            line-height: 1.5;
        }

        .alert-success {
            background: rgba(16, 185, 129, 0.1);
            color: #047857;
            border: 1px solid #6ee7b7;
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.1);
            color: #991b1b;
            border: 1px solid #fca5a5;
        }

        .alert-info {
            background: rgba(59, 130, 246, 0.1);
            color: #1e40af;
            border: 1px solid #93c5fd;
        }

        .steps-container {
            background: var(--color-gray-200);
            padding: var(--space-20);
            border-radius: var(--radius-base);
            margin-bottom: var(--space-24);
        }

        .steps-title {
            font-weight: 700;
            margin-bottom: var(--space-12);
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--color-slate-500);
        }

        .step {
            display: flex;
            margin-bottom: var(--space-12);
            font-size: 14px;
            line-height: 1.5;
        }

        .step:last-child { margin-bottom: 0; }

        .step-number {
            min-width: 28px;
            width: 28px;
            height: 28px;
            background: var(--color-teal-500);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 13px;
            margin-right: var(--space-12);
            flex-shrink: 0;
        }

        .step-text { color: var(--color-slate-900); }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: var(--space-8);
            margin-bottom: var(--space-24);
        }

        .form-label {
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
            color: var(--color-slate-500);
            letter-spacing: 0.5px;
        }

        .btn {
            padding: 14px var(--space-24);
            border-radius: var(--radius-base);
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            border: none;
            transition: all 0.2s ease;
            width: 100%;
            text-align: center;
        }

        .btn-primary {
            background: var(--color-teal-500);
            color: white;
        }

        .btn-primary:hover {
            background: var(--color-teal-600);
            box-shadow: 0 8px 16px rgba(27, 75, 75, 0.2);
        }

        .btn-secondary {
            background: var(--color-yellow-400);
            color: var(--color-slate-900);
            margin-bottom: var(--space-12);
        }

        .btn-secondary:hover {
            background: #f4b91b;
        }

        .btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .links {
            text-align: center;
            margin-top: var(--space-24);
            font-size: 14px;
        }

        .links a {
            color: var(--color-teal-500);
            text-decoration: none;
            font-weight: 600;
            transition: color 0.2s;
        }

        .links a:hover { color: var(--color-teal-600); }

        .divider {
            text-align: center;
            margin: var(--space-24) 0;
            color: var(--color-gray-300);
            font-size: 14px;
        }
    </style>
</head>
<body>
    <div class="verify-container">
        <div class="verify-card">
            <div class="logo-section">
                <div class="logo">Smart <span>Rental</span></div>
                <div style="color: var(--color-slate-500); font-size: 12px; text-transform: uppercase; letter-spacing: 1px;">Owner Portal</div>
            </div>

            <div class="icon-container">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" 
                          d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                </svg>
            </div>

            <h1 class="heading">Verify Your Email</h1>

            <p class="description">
                We've sent a 6-digit verification code to your email address. Please check your inbox and enter the code on the verification page.
            </p>

            <?php if ($infoMessage): ?>
                <div class="alert alert-info">
                    <?php echo htmlspecialchars($infoMessage, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <?php if ($resendMessage): ?>
                <div class="alert alert-success">
                    ✓ <?php echo htmlspecialchars($resendMessage, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <?php if ($resendError): ?>
                <div class="alert alert-error">
                    ✗ <?php echo htmlspecialchars($resendError, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <div class="email-display">
                <?php echo htmlspecialchars($ownerEmail, ENT_QUOTES, 'UTF-8'); ?>
            </div>

            <div class="steps-container">
                <div class="steps-title">What to do next:</div>
                <div class="step">
                    <div class="step-number">1</div>
                    <div class="step-text">Check your email inbox for "Smart Rental - Your Owner Verification Code"</div>
                </div>
                <div class="step">
                    <div class="step-number">2</div>
                    <div class="step-text">Open the email and copy the 6-digit code</div>
                </div>
                <div class="step">
                    <div class="step-number">3</div>
                    <div class="step-text">Click the button below to enter your verification code</div>
                </div>
                <div class="step">
                    <div class="step-number">4</div>
                    <div class="step-text">If you don't see the email, check your spam or junk folder</div>
                </div>
            </div>

            <form method="POST" action="verify-notice.php">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="resend_verification" value="1">
                <button type="submit" class="btn btn-secondary">
                    Resend Verification Email
                </button>
            </form>

            <div class="links">
                <a href="verify-email.php">Enter verification code</a>
            </div>
            <div class="links" style="margin-top: 12px;">
                <a href="login.php">← Back to Login</a>
            </div>

            <div class="divider">or</div>

            <div style="font-size: 13px; color: var(--color-slate-500); text-align: center; line-height: 1.6;">
                <p>Already verified? <a href="login.php" style="color: var(--color-teal-500); font-weight: 600;">Log in now</a></p>
            </div>
        </div>
    </div>
</body>
</html>
