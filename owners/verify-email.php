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

function ownerNormalizeVerificationToken(string $token): string
{
    return preg_replace('/\D+/', '', trim($token));
}

function ownerRedirectWithMessage(string $location, string $message, string $messageType = 'error'): void
{
    if ($messageType === 'success') {
        $_SESSION['owner_success'] = $message;
    } else {
        $_SESSION['owner_error'] = $message;
    }

    header('Location: ' . $location);
    exit();
}

function ownerLoadVerificationRowByUserId(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT u.user_id, u.email, u.account_status, u.email_verification_code, u.email_verification_expires, p.full_name
         FROM Users u
         LEFT JOIN User_Profiles p ON p.user_id = u.user_id
         WHERE u.user_id = :user_id
         AND u.user_role = "Owner"
         LIMIT 1'
    );
    $stmt->execute(['user_id' => $userId]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row !== false ? $row : null;
}

function ownerLoadVerificationRowByEmail(PDO $pdo, string $email): ?array
{
    $stmt = $pdo->prepare(
        'SELECT u.user_id, u.email, u.account_status, u.email_verification_code, u.email_verification_expires, p.full_name
         FROM Users u
         LEFT JOIN User_Profiles p ON p.user_id = u.user_id
         WHERE u.email = :email
         AND u.user_role = "Owner"
         LIMIT 1'
    );
    $stmt->execute(['email' => $email]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row !== false ? $row : null;
}

function ownerLoadVerificationRowByCode(PDO $pdo, string $code): ?array
{
    $stmt = $pdo->prepare(
        'SELECT u.user_id, u.email, u.account_status, u.email_verification_code, u.email_verification_expires, p.full_name
         FROM Users u
         LEFT JOIN User_Profiles p ON p.user_id = u.user_id
         WHERE u.email_verification_code = :code
         AND u.user_role = "Owner"
         LIMIT 1'
    );
    $stmt->execute(['code' => $code]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row !== false ? $row : null;
}

function ownerActivateAccount(PDO $pdo, int $userId): void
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

function ownerResetVerificationFlags(): void
{
    unset($_SESSION['owner_verification_pending'], $_SESSION['owner_email_otp'], $_SESSION['owner_otp_expires']);
}

function ownerFinishVerification(array $userRow, string $message, string $redirectLocation, bool $regenerateSession = true): void
{
    if ($regenerateSession && session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }

    ownerResetVerificationFlags();
    $_SESSION['owner_success'] = $message;
    header('Location: ' . $redirectLocation);
    exit();
}

function ownerDeterminePostVerificationRedirect(array $userRow): string
{
    if (isset($_SESSION['owner_id']) && (int) $_SESSION['owner_id'] === (int) $userRow['user_id']) {
        return ($userRow['account_status'] === 'Active') ? 'dashboard.php' : 'login.php';
    }

    return 'login.php';
}

$code = ownerNormalizeVerificationToken((string) ($_GET['token'] ?? ''));
$verifyError = '';
$verifySuccess = '';

if ($code !== '') {
    try {
        $codeUserRow = ownerLoadVerificationRowByCode($pdo, $code);

        if (! $codeUserRow) {
            ownerRedirectWithMessage('login.php', 'The verification code is invalid or has already been used.');
        }

        if ($codeUserRow['account_status'] === 'Active') {
            ownerActivateAccount($pdo, (int) $codeUserRow['user_id']);
            ownerFinishVerification($codeUserRow, 'Your email is already verified. You can sign in now.', ownerDeterminePostVerificationRedirect($codeUserRow), false);
        }

        if (empty($codeUserRow['email_verification_expires']) || strtotime((string) $codeUserRow['email_verification_expires']) < time()) {
            ownerRedirectWithMessage('login.php', 'The verification code has expired. Please request a new one.');
        }

        ownerActivateAccount($pdo, (int) $codeUserRow['user_id']);
        ownerFinishVerification($codeUserRow, 'Email verified successfully. You can now log in.', ownerDeterminePostVerificationRedirect($codeUserRow));
    } catch (PDOException $e) {
        error_log('Owner email code verification failed: ' . $e->getMessage());
        ownerRedirectWithMessage('login.php', 'Unable to verify your account right now. Please try again later.');
    }
}

if (isset($_GET['resend'])) {
    $resendEmail = $_SESSION['owner_pending_verification_email'] ?? '';
    $resendName = $_SESSION['owner_pending_verification_name'] ?? '';
    $userId = null;

    if ($resendEmail !== '') {
        try {
            $userData = ownerLoadVerificationRowByEmail($pdo, $resendEmail);
            if ($userData && $userData['account_status'] !== 'Active') {
                $userId = (int) $userData['user_id'];
                $resendName = $userData['full_name'] ?? $resendName;
            }
        } catch (PDOException $e) {
            error_log('Owner resend verification lookup failed: ' . $e->getMessage());
        }
    }

    if ($userId !== null) {
        $emailSent = sendOwnerVerificationEmail($pdo, $userId, $resendEmail, $resendName);
        if ($emailSent) {
            $_SESSION['owner_success'] = 'A new verification code has been sent to your inbox.';
            header('Location: verify-email.php');
            exit();
        }
    }

    $_SESSION['owner_error'] = 'Unable to resend the verification code right now. Please try again later.';
    header('Location: verify-email.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-auth')) {
        $verifyError = 'Security check failed. Please try again.';
    } else {
        $submittedCode = ownerNormalizeVerificationToken((string) ($_POST['verification_code'] ?? ''));

        if ($submittedCode === '' || strlen($submittedCode) !== 6) {
            $verifyError = 'Enter the 6-digit verification code.';
        } else {
            $verifiedWithSession = false;
            $verifiedWithDb = false;

            $sessionOtp = ownerNormalizeVerificationToken((string) ($_SESSION['owner_email_otp'] ?? ''));
            $sessionOtpExpires = (int) ($_SESSION['owner_otp_expires'] ?? 0);

            if ($sessionOtp !== '' && $sessionOtpExpires >= time() && hash_equals($sessionOtp, $submittedCode)) {
                $verifiedWithSession = true;
            }

            $userVerification = null;
            if (! $verifiedWithSession) {
                try {
                    $userVerification = ownerLoadVerificationRowByCode($pdo, $submittedCode);
                } catch (PDOException $e) {
                    error_log('Owner email verification lookup failed: ' . $e->getMessage());
                    $verifyError = 'Unable to verify your account right now. Please try again later.';
                }

                if ($verifyError === '') {
                    if (! $userVerification) {
                        $verifyError = 'The verification code is invalid or expired.';
                    } elseif ($userVerification['account_status'] === 'Active') {
                        ownerActivateAccount($pdo, (int) $userVerification['user_id']);
                        ownerFinishVerification($userVerification, 'Your email is already verified. You can sign in now.', ownerDeterminePostVerificationRedirect($userVerification), false);
                    } elseif (empty($userVerification['email_verification_expires']) || strtotime((string) $userVerification['email_verification_expires']) < time()) {
                        $verifyError = 'The verification code has expired. Please request a new one.';
                    } elseif (hash_equals((string) $userVerification['email_verification_code'], $submittedCode)) {
                        $verifiedWithDb = true;
                    } else {
                        $verifyError = 'The verification code is invalid or expired.';
                    }
                }
            }

            if ($verifiedWithDb) {
                try {
                    ownerActivateAccount($pdo, (int) $userVerification['user_id']);
                    ownerFinishVerification($userVerification, 'Email verified successfully. You can now log in.', ownerDeterminePostVerificationRedirect($userVerification));
                } catch (PDOException $e) {
                    error_log('Owner email activation failed: ' . $e->getMessage());
                    $verifyError = 'Unable to complete email verification right now. Please try again later.';
                }
            } elseif ($verifiedWithSession) {
                $ownerEmail = $_SESSION['owner_pending_verification_email'] ?? $_SESSION['owner_email'] ?? '';
                $userRow = null;

                if (! empty($_SESSION['owner_id'])) {
                    $userRow = ownerLoadVerificationRowByUserId($pdo, (int) $_SESSION['owner_id']);
                }

                if ($userRow === null && $ownerEmail !== '') {
                    $userRow = ownerLoadVerificationRowByEmail($pdo, $ownerEmail);
                }

                if ($userRow !== null) {
                    try {
                        ownerActivateAccount($pdo, (int) $userRow['user_id']);
                        ownerFinishVerification($userRow, 'Email verified successfully. You can now log in.', ownerDeterminePostVerificationRedirect($userRow));
                    } catch (PDOException $e) {
                        error_log('Owner email activation failed: ' . $e->getMessage());
                        $verifyError = 'Unable to complete email verification right now. Please try again later.';
                    }
                } else {
                    ownerResetVerificationFlags();
                    $verifySuccess = 'Verification code accepted. Please sign in to continue.';
                }
            }
        }
    }
}

$userEmail = $_SESSION['owner_pending_verification_email'] ?? $_SESSION['owner_email'] ?? '';

if ($userEmail === '') {
    header('Location: login.php');
    exit();
}

$infoMessage = $_SESSION['owner_info'] ?? '';
unset($_SESSION['owner_info']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Verify Owner Email | Smart Rental</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');
        :root {
            --brand-primary: #1b4b4b;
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
        </div>
    </header>

    <main class="flex-grow flex items-center justify-center px-4 py-12">
        <div class="max-w-xl w-full bg-white rounded-3xl border border-gray-100 shadow-[0_8px_30px_rgb(0,0,0,0.02)] p-8 sm:p-12 text-center">
            <span class="inline-flex items-center rounded-full bg-gray-50 px-4 py-1.5 text-xs font-semibold tracking-wider text-gray-500 uppercase">
                Owner Email Verification
            </span>
            <div class="mx-auto my-6 w-16 h-16 bg-[#1b4b4b]/5 rounded-2xl flex items-center justify-center text-[#1b4b4b]">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-8 h-8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.333 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.249-8.25-3.286Zm0 3.036h.008v.008H12V5.75Z" />
                </svg>
            </div>
            <h1 class="text-3xl font-extrabold tracking-tight text-[#1b4b4b]">Enter your verification code</h1>
            <p class="mt-3 text-sm text-gray-500 leading-relaxed">
                We sent a 6-digit code to <span class="font-semibold text-[#1b4b4b]"><?php echo htmlspecialchars($userEmail); ?></span>. Enter it below to activate your owner account.
            </p>

            <?php if ($infoMessage || $verifySuccess || $verifyError): ?>
                <div class="mt-6 rounded-2xl border px-4 py-4 text-left <?php echo $verifyError ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700'; ?>">
                    <?php echo htmlspecialchars($verifyError ?: $verifySuccess ?: $infoMessage); ?>
                </div>
            <?php endif; ?>

            <form id="otpForm" method="POST" class="mt-8" onsubmit="handleVerificationSubmit(event)">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken('owner-auth'), ENT_QUOTES, 'UTF-8'); ?>">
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
                <a href="login.php" class="text-gray-400 hover:text-[#1b4b4b] text-xs transition-colors">
                    Back to Login
                </a>
            </div>
        </div>
    </main>

    <script>
        const inputs = document.querySelectorAll('.otp-input');

        inputs.forEach((input, index) => {
            input.addEventListener('input', () => {
                if (input.value.length > 1) {
                    input.value = input.value.slice(0, 1);
                }
                if (input.value !== '' && index < inputs.length - 1) {
                    inputs[index + 1].focus();
                }
            });

            input.addEventListener('keydown', (e) => {
                if (e.key === 'Backspace' && input.value === '' && index > 0) {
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
            let code = '';
            inputs.forEach(input => code += input.value);
            document.getElementById('verification_code').value = code;
            e.target.submit();
        }
    </script>
</body>
</html>
