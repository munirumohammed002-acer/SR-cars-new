<?php
session_start();
require_once __DIR__ . '/../includes/maintenance-check.php';
enforceMaintenanceMode($pdo);
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/includes/send-otp.php';

function customerNormalizeVerificationToken(string $token): string
{
    return preg_replace('/\D+/', '', trim($token));
}

function customerRedirectWithMessage(string $location, string $message, string $messageType = 'error'): void
{
    if ($messageType === 'success') {
        $_SESSION['auth_success'] = $message;
    } else {
        $_SESSION['auth_error'] = $message;
    }

    header('Location: ' . $location);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCsrfToken($_POST['csrf_token'] ?? null, 'customer-auth')) {
    customerRedirectWithMessage('verify-email.php', 'Security check failed. Please try again.');
}

function customerLoadVerificationRowByUserId(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT u.user_id, u.email, u.account_status, u.email_verification_code, u.email_verification_expires, p.full_name
         FROM Users u
         LEFT JOIN User_Profiles p ON p.user_id = u.user_id
         WHERE u.user_id = :user_id
         LIMIT 1'
    );
    $stmt->execute(['user_id' => $userId]);

    $row = $stmt->fetch();
    return $row !== false ? $row : null;
}

function customerLoadVerificationRowByToken(PDO $pdo, string $token): ?array
{
    $stmt = $pdo->prepare(
        'SELECT u.user_id, u.email, u.account_status, u.email_verification_code, u.email_verification_expires, p.full_name
         FROM Users u
         LEFT JOIN User_Profiles p ON p.user_id = u.user_id
         WHERE u.email_verification_code = :token
         LIMIT 1'
    );
    $stmt->execute(['token' => $token]);

    $row = $stmt->fetch();
    return $row !== false ? $row : null;
}

function customerActivateAccount(PDO $pdo, int $userId): void
{
    $stmt = $pdo->prepare(
        'UPDATE Users
         SET account_status = "Active",
             email_verified_at = COALESCE(email_verified_at, NOW()),
             email_verification_code = NULL,
             email_verification_expires = NULL,
             email_verification_attempts = 0
         WHERE user_id = :user_id'
    );
    $stmt->execute(['user_id' => $userId]);
}

function customerResetVerificationFlags(): void
{
    unset($_SESSION['verification_pending'], $_SESSION['email_otp'], $_SESSION['otp_expires']);
}

function customerFinishVerification(array $userRow, string $message, string $redirectLocation, bool $regenerateSession = true): void
{
    if ($regenerateSession && session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }

    customerResetVerificationFlags();
    $_SESSION['auth_success'] = $message;
    header('Location: ' . $redirectLocation);
    exit();
}

function customerDeterminePostVerificationRedirect(array $userRow): string
{
    if (isset($_SESSION['user_id']) && (int) $_SESSION['user_id'] === (int) $userRow['user_id']) {
        return ($userRow['account_status'] === 'Active') ? 'dashboard.php' : 'complete-profile.php';
    }

    return 'login.php';
}

$token = customerNormalizeVerificationToken((string) ($_GET['token'] ?? ''));

if ($token !== '') {
    try {
        $tokenUserRow = customerLoadVerificationRowByToken($pdo, $token);

        if (! $tokenUserRow) {
            if (isset($_SESSION['user_id'])) {
                $sessionUserRow = customerLoadVerificationRowByUserId($pdo, (int) $_SESSION['user_id']);
                if ($sessionUserRow && $sessionUserRow['account_status'] === 'Active') {
                    customerFinishVerification($sessionUserRow, 'Your email is already verified. You can sign in now.', customerDeterminePostVerificationRedirect($sessionUserRow));
                }
            }

            customerRedirectWithMessage('login.php', 'The verification link is invalid or has already been used.');
        }

        if ($tokenUserRow['account_status'] === 'Active') {
            customerActivateAccount($pdo, (int) $tokenUserRow['user_id']);
            customerFinishVerification($tokenUserRow, 'Your email is already verified. You can sign in now.', customerDeterminePostVerificationRedirect($tokenUserRow), false);
        }

        $expiresAt = $tokenUserRow['email_verification_expires'] ?? '';
        if ($expiresAt === '' || strtotime((string) $expiresAt) < time()) {
            customerRedirectWithMessage('login.php', 'The verification link has expired. Please request a new code.');
        }

        customerActivateAccount($pdo, (int) $tokenUserRow['user_id']);
        customerFinishVerification($tokenUserRow, 'Email verified successfully. Complete your profile next.', customerDeterminePostVerificationRedirect($tokenUserRow));
    } catch (PDOException $e) {
        error_log('Email token verification failed: ' . $e->getMessage());
        customerRedirectWithMessage('login.php', 'Unable to verify your account right now. Please try again later.');
    }
}

if (! isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$userId = (int) $_SESSION['user_id'];

try {
    $userRow = customerLoadVerificationRowByUserId($pdo, $userId);
} catch (PDOException $e) {
    error_log('Failed to load customer verification state: ' . $e->getMessage());
    customerRedirectWithMessage('login.php', 'Unable to load your verification state right now. Please sign in again.');
}

if (! $userRow) {
    session_unset();
    session_destroy();
    header('Location: login.php');
    exit();
}

$userEmail = $_SESSION['user_email'] = $_SESSION['user_email'] ?? $userRow['email'];
$_SESSION['user_name'] = $_SESSION['user_name'] ?? $userRow['full_name'] ?? '';

if ($userRow['account_status'] === 'Active') {
    customerResetVerificationFlags();
    header('Location: dashboard.php');
    exit();
}

if (empty($_SESSION['verification_pending'])) {
    $_SESSION['verification_pending'] = true;
}

$verifyError = $_SESSION['auth_error'] ?? '';
$verifySuccess = $_SESSION['auth_success'] ?? '';
unset($_SESSION['auth_error'], $_SESSION['auth_success']);

if (isset($_GET['resend'])) {
    $resendEmail = $_SESSION['user_email'] ?? $userRow['email'] ?? '';
    $resendName = $_SESSION['user_name'] ?? $userRow['full_name'] ?? 'Customer';

    if ($resendEmail && sendCustomerVerificationOtp($resendEmail, $resendName, $userId)) {
        $_SESSION['auth_success'] = 'A new verification code has been sent to your inbox.';
        $_SESSION['user_email'] = $resendEmail;
        $_SESSION['user_name'] = $resendName;
        header('Location: verify-email.php');
        exit();
    }

    $_SESSION['auth_error'] = 'Unable to resend the verification code right now.';
    header('Location: verify-email.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCode = customerNormalizeVerificationToken((string) ($_POST['verification_code'] ?? ''));

    if ($submittedCode === '' || strlen($submittedCode) !== 6) {
        $_SESSION['auth_error'] = 'Enter the 6-digit verification code.';
        header('Location: verify-email.php');
        exit();
    }

    $sessionOtp = customerNormalizeVerificationToken((string) ($_SESSION['email_otp'] ?? ''));
    $sessionOtpExpires = (int) ($_SESSION['otp_expires'] ?? 0);
    $verifiedWithSession = $sessionOtp !== '' && $sessionOtpExpires >= time() && hash_equals($sessionOtp, $submittedCode);
    $verifiedWithDb = false;

    if (! $verifiedWithSession) {
        try {
            $userVerification = customerLoadVerificationRowByUserId($pdo, $userId);
        } catch (PDOException $e) {
            error_log('Email verification lookup failed: ' . $e->getMessage());
            $_SESSION['auth_error'] = 'Unable to verify your account right now. Please try again later.';
            header('Location: verify-email.php');
            exit();
        }

        if (! $userVerification) {
            $_SESSION['auth_error'] = 'No verification request was found for this account.';
            header('Location: verify-email.php');
            exit();
        }

        if ($userVerification['account_status'] === 'Active') {
            customerResetVerificationFlags();
            customerFinishVerification($userVerification, 'Your email is already verified. You can sign in now.', 'dashboard.php', false);
        }

        if (empty($userVerification['email_verification_code'])) {
            $_SESSION['auth_error'] = 'No verification request was found for this account.';
            header('Location: verify-email.php');
            exit();
        }

        if (empty($userVerification['email_verification_expires']) || strtotime((string) $userVerification['email_verification_expires']) < time()) {
            $_SESSION['auth_error'] = 'The verification code has expired. Please request a new one.';
            header('Location: verify-email.php');
            exit();
        }

        if (hash_equals((string) $userVerification['email_verification_code'], $submittedCode)) {
            $verifiedWithDb = true;
        }
    }

    if (! $verifiedWithSession && ! $verifiedWithDb) {
        $_SESSION['auth_error'] = 'The verification code is invalid or expired.';
        header('Location: verify-email.php');
        exit();
    }

    try {
        customerActivateAccount($pdo, $userId);
    } catch (PDOException $e) {
        error_log('Email activation failed: ' . $e->getMessage());
        $_SESSION['auth_error'] = 'Unable to complete email verification right now. Please try again later.';
        header('Location: verify-email.php');
        exit();
    }

    customerFinishVerification($userRow, 'Email verified successfully. Complete your profile next.', 'complete-profile.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Email Verification | Smart Rental</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');
        :root { 
            --brand-primary: #1b4b4b; 
            --brand-primary-hover: #123333;
            --brand-accent: #facd05; 
        }
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        input::-webkit-outer-spin-button,
        input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
        input[type=number] { -moz-appearance: textfield; }
    </style>
</head>
<body class="bg-[#fcfcfb] text-[#1b4b4b] antialiased min-h-screen flex flex-col">

    <header class="bg-white border-b border-gray-100 sticky top-0 z-50">
        <div class="max-w-5xl mx-auto px-6 py-4 flex items-center justify-between">
            <div class="text-xl font-extrabold tracking-tight text-[#1b4b4b]">
                Smart<span class="text-[#facd05]">Rental</span>
            </div>
            <nav class="hidden md:flex items-center gap-8 font-semibold text-sm">
                <a href="browse.php" class="hover:text-[#facd05] transition-colors">Browse</a>
                <a href="dashboard.php" class="hover:text-[#facd05] transition-colors">Dashboard</a>
                <a href="rentals.php" class="hover:text-[#facd05] transition-colors">My Rentals</a>
                <a href="notifications.php" class="hover:text-[#facd05] transition-colors">Messages</a>
                <a href="Support&FAQ.php" class="hover:text-[#facd05] transition-colors">Support</a>
            </nav>
        </div>
    </header>

    <main class="flex-grow flex items-center justify-center px-4 py-12">
        <div class="max-w-xl w-full bg-white rounded-3xl border border-gray-100 shadow-[0_8px_30px_rgb(0,0,0,0.02)] p-8 sm:p-12 text-center">
            
            <span class="inline-flex items-center rounded-full bg-gray-50 px-4 py-1.5 text-xs font-semibold tracking-wider text-gray-500 uppercase">
                Step 2 of 3
            </span>
            
            <div class="mx-auto my-6 w-16 h-16 bg-[#1b4b4b]/5 rounded-2xl flex items-center justify-center text-[#1b4b4b]">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-8 h-8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.333 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.249-8.25-3.286Zm0 3.036h.008v.008H12V5.75Z" />
                </svg>
            </div>

            <h1 class="text-3xl font-extrabold tracking-tight text-[#1b4b4b]">Enter security code</h1>
            <p class="mt-3 text-sm text-gray-500 leading-relaxed">
                We sent a 6-digit confirmation code to <span class="font-semibold text-[#1b4b4b]"><?php echo htmlspecialchars($userEmail); ?></span>. Enter it below to secure your identity.
            </p>

            <?php if ($verifyError || $verifySuccess): ?>
                <div class="mt-6 rounded-2xl border px-4 py-4 text-left <?php echo $verifyError ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700'; ?>">
                    <?php echo htmlspecialchars($verifyError ?: $verifySuccess); ?>
                </div>
            <?php endif; ?>

            <form id="otpForm" method="POST" class="mt-8" onsubmit="handleVerificationSubmit(event)">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken('customer-auth'), ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" id="verification_code" name="verification_code" value="">
                <div class="flex justify-center gap-2 sm:gap-4 mx-auto max-w-sm" id="otpContainer">
                    <input type="text" maxlength="1" inputmode="numeric" class="otp-input w-12 h-14 sm:w-14 sm:h-16 text-center text-xl font-bold bg-gray-50 border border-gray-200 rounded-xl focus:bg-white focus:border-[#1b4b4b] focus:ring-2 focus:ring-[#1b4b4b]/10 outline-none transition-all" required />
                    <input type="text" maxlength="1" inputmode="numeric" class="otp-input w-12 h-14 sm:w-14 sm:h-16 text-center text-xl font-bold bg-gray-50 border border-gray-200 rounded-xl focus:bg-white focus:border-[#1b4b4b] focus:ring-2 focus:ring-[#1b4b4b]/10 outline-none transition-all" required />
                    <input type="text" maxlength="1" inputmode="numeric" class="otp-input w-12 h-14 sm:w-14 sm:h-16 text-center text-xl font-bold bg-gray-50 border border-gray-200 rounded-xl focus:bg-white focus:border-[#1b4b4b] focus:ring-2 focus:ring-[#1b4b4b]/10 outline-none transition-all" required />
                    <input type="text" maxlength="1" inputmode="numeric" class="otp-input w-12 h-14 sm:w-14 sm:h-16 text-center text-xl font-bold bg-gray-50 border border-gray-200 rounded-xl focus:bg-white focus:border-[#1b4b4b] focus:ring-2 focus:ring-[#1b4b4b]/10 outline-none transition-all" required />
                    <input type="text" maxlength="1" inputmode="numeric" class="otp-input w-12 h-14 sm:w-14 sm:h-16 text-center text-xl font-bold bg-gray-50 border border-gray-200 rounded-xl focus:bg-white focus:border-[#1b4b4b] focus:ring-2 focus:ring-[#1b4b4b]/10 outline-none transition-all" required />
                    <input type="text" maxlength="1" inputmode="numeric" class="otp-input w-12 h-14 sm:w-14 sm:h-16 text-center text-xl font-bold bg-gray-50 border border-gray-200 rounded-xl focus:bg-white focus:border-[#1b4b4b] focus:ring-2 focus:ring-[#1b4b4b]/10 outline-none transition-all" required />
                </div>

                <button type="submit" class="w-full mt-8 inline-flex items-center justify-center rounded-xl bg-[#1b4b4b] px-6 py-4 text-sm font-semibold text-white shadow-sm hover:bg-[#123333] transition-colors duration-200">
                    Verify & Continue
                </button>
            </form>

            <div class="mt-8 pt-6 border-t border-gray-100 flex flex-col sm:flex-row items-center justify-between gap-4 text-sm">
                <p class="text-gray-500">
                    Didn't get a code? <a href="verify-email.php?resend=1" class="font-semibold text-[#1b4b4b] hover:underline">Resend code</a>
                </p>
                <a href="Support&FAQ.php" class="text-gray-400 hover:text-[#1b4b4b] text-xs transition-colors">
                    Need help? Contact Support
                </a>
            </div>
        </div>
    </main>

    <script>
        const inputs = document.querySelectorAll('.otp-input');

        inputs.forEach((input, index) => {
            input.addEventListener('input', (e) => {
                if (input.value.length > 1) {
                    input.value = input.value.slice(0, 1);
                }
                if (input.value !== "" && index < inputs.length - 1) {
                    inputs[index + 1].focus();
                }
            });

            input.addEventListener('keydown', (e) => {
                if (e.key === "Backspace" && input.value === "" && index > 0) {
                    inputs[index - 1].focus();
                }
            });
        });

        document.getElementById('otpContainer').addEventListener('paste', (e) => {
            const pasteData = (e.clipboardData || window.clipboardData).getData('text').trim();
            if (/^\d{6}$/.test(pasteData)) {
                inputs.forEach((input, idx) => {
                    input.value = pasteData[idx];
                });
                inputs[inputs.length - 1].focus();
                e.preventDefault();
            }
        });

        function handleVerificationSubmit(e) {
            e.preventDefault();
            let code = "";
            inputs.forEach(input => code += input.value);
            document.getElementById('verification_code').value = code;
            e.target.submit();
        }
    </script>
    <script src="./js/cust-ui.js"></script>
</body>
</html>