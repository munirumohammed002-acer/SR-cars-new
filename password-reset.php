<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/security.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function passwordResetRedirect(string $location, string $message, string $type = 'error'): void
{
    $flashKey = $type === 'success' ? 'auth_success' : 'auth_error';
    $_SESSION[$flashKey] = $message;
    header('Location: ' . $location);
    exit;
}

function passwordResetSendEmail(string $recipientEmail, string $recipientName, string $resetToken, string $role): bool
{
    $mail = new PHPMailer(true);
    $config = require __DIR__ . '/config/app.php';
    $brevoConfig = $config['brevo'];

    try {
        $mail->isSMTP();
        $mail->Host = $brevoConfig['host'];
        $mail->SMTPAuth = true;
        $mail->Username = $brevoConfig['username'];
        $mail->Password = $brevoConfig['password'];
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = $brevoConfig['port'];

        $resetLink = getResetUrlBase() . '/SR-cars-new/password-reset.php?token=' . rawurlencode($resetToken) . '&role=' . rawurlencode($role);

        $mail->setFrom('smarental.cv@gmail.com', 'Smart Rental');
        $mail->addAddress($recipientEmail, $recipientName ?: 'User');
        $mail->isHTML(true);
        $mail->Subject = 'Smart Rental Password Reset';
        $mail->Body = '<p>Hello ' . htmlspecialchars($recipientName ?: 'User', ENT_QUOTES, 'UTF-8') . ',</p><p>We received a password reset request for your Smart Rental account. Use the secure link below to set a new password. This link expires in 1 hour.</p><p><a href="' . htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8') . '</a></p><p>If you did not request a reset, you can ignore this email.</p>';
        $mail->AltBody = 'Reset your Smart Rental password using this link: ' . $resetLink . '. This link expires in 1 hour.';

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('Password reset email failed: ' . $e->getMessage());
        return false;
    }
}

function passwordResetFindUserByEmailAndRole(PDO $pdo, string $email, string $role): ?array
{
    $stmt = $pdo->prepare('SELECT user_id, email, user_role, password_hash, account_status, email_verification_code, email_verification_expires FROM Users WHERE email = :email AND user_role = :role LIMIT 1');
    $stmt->execute(['email' => $email, 'role' => $role]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    return $user !== false ? $user : null;
}

function passwordResetStoreToken(PDO $pdo, int $userId, string $tokenHash): void
{
    $expiresAt = (new DateTime('+1 hour'))->format('Y-m-d H:i:s');

    $stmt = $pdo->prepare(
        'UPDATE Users
         SET password_reset_token_hash = :token_hash,
             password_reset_expires_at = :expires_at,
             password_reset_requested_at = NOW()
         WHERE user_id = :user_id'
    );
    $stmt->execute([
        'token_hash' => $tokenHash,
        'expires_at' => $expiresAt,
        'user_id' => $userId,
    ]);
}

function passwordResetClearToken(PDO $pdo, int $userId): void
{
    $stmt = $pdo->prepare('UPDATE Users SET password_reset_token_hash = NULL, password_reset_expires_at = NULL WHERE user_id = :user_id');
    $stmt->execute(['user_id' => $userId]);
}

function passwordResetRenderPage(?array $resetUser, ?string $token, string $role, string $flashMessage = '', string $flashType = 'error'): void
{
    $pageTitle = $resetUser ? 'Set New Password' : 'Reset Password';
    $displayMessage = $flashMessage;
    $csrf = csrfField('password-reset');
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?> | Smart Rental</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-950 text-slate-100 antialiased flex items-center justify-center px-4 py-12">
    <div class="w-full max-w-md rounded-[2rem] border border-slate-800 bg-slate-950/95 p-8 shadow-2xl shadow-slate-950/40">
        <p class="text-sm font-semibold uppercase tracking-[0.35em] text-slate-400">Smart Rental</p>
        <h1 class="mt-4 text-3xl font-black tracking-tight text-white"><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?></h1>
        <p class="mt-3 text-sm leading-6 text-slate-400">Use a secure reset token to restore access to your account.</p>

        <?php if ($displayMessage !== ''): ?>
            <div class="mt-6 rounded-2xl border px-4 py-3 text-sm <?php echo $flashType === 'success' ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-200' : 'border-red-500/30 bg-red-500/10 text-red-200'; ?>"><?php echo htmlspecialchars($displayMessage, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <?php if ($resetUser && $token !== null): ?>
            <form method="POST" class="mt-8 space-y-6">
                <?php echo $csrf; ?>
                <input type="hidden" name="password_reset_update" value="1">
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="role" value="<?php echo htmlspecialchars($role, ENT_QUOTES, 'UTF-8'); ?>">
                <div class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-[0.26em] text-slate-500">New Password</label>
                        <input type="password" name="password" required minlength="8" class="mt-3 w-full rounded-2xl border border-slate-700 bg-slate-900 px-4 py-3 text-slate-100 outline-none focus:border-[#facd05] focus:ring-2 focus:ring-[#facd05]/20">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-[0.26em] text-slate-500">Confirm Password</label>
                        <input type="password" name="confirm_password" required minlength="8" class="mt-3 w-full rounded-2xl border border-slate-700 bg-slate-900 px-4 py-3 text-slate-100 outline-none focus:border-[#facd05] focus:ring-2 focus:ring-[#facd05]/20">
                    </div>
                </div>
                <button type="submit" class="w-full rounded-3xl bg-gradient-to-r from-[#1b4b4b] via-slate-800 to-[#143a3a] px-5 py-3 text-sm font-extrabold uppercase tracking-[0.18em] text-white shadow-lg shadow-slate-950/30">Update Password</button>
            </form>
        <?php else: ?>
            <form method="POST" class="mt-8 space-y-6">
                <?php echo $csrf; ?>
                <input type="hidden" name="password_reset_request" value="1">
                <div class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-[0.26em] text-slate-500">Account Type</label>
                        <select name="role" class="mt-3 w-full rounded-2xl border border-slate-700 bg-slate-900 px-4 py-3 text-slate-100 outline-none focus:border-[#facd05] focus:ring-2 focus:ring-[#facd05]/20">
                            <option value="Customer" <?php echo $role === 'Customer' ? 'selected' : ''; ?>>Customer</option>
                            <option value="Owner" <?php echo $role === 'Owner' ? 'selected' : ''; ?>>Owner</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-[0.26em] text-slate-500">Email</label>
                        <input type="email" name="email" required class="mt-3 w-full rounded-2xl border border-slate-700 bg-slate-900 px-4 py-3 text-slate-100 outline-none focus:border-[#facd05] focus:ring-2 focus:ring-[#facd05]/20" placeholder="you@example.com">
                    </div>
                </div>
                <button type="submit" class="w-full rounded-3xl bg-gradient-to-r from-[#1b4b4b] via-slate-800 to-[#143a3a] px-5 py-3 text-sm font-extrabold uppercase tracking-[0.18em] text-white shadow-lg shadow-slate-950/30">Send Reset Link</button>
            </form>
        <?php endif; ?>

        <div class="mt-6 text-center text-sm text-slate-400">
            <a href="<?php echo $role === 'Owner' ? 'owners/login.php' : 'customer/login.php'; ?>" class="font-semibold text-[#facd05] hover:text-white">Back to login</a>
        </div>
    </div>
</body>
</html>
    <?php
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'password-reset')) {
        passwordResetRedirect($_SERVER['HTTP_REFERER'] ?? 'customer/login.php', 'Security check failed. Please try again.');
    }

    $role = (string) ($_POST['role'] ?? $_GET['role'] ?? 'Customer');
    $role = in_array($role, ['Customer', 'Owner', 'Admin'], true) ? $role : 'Customer';

    if (isset($_POST['password_reset_request'])) {
        $email = filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL);
        if (! $email) {
            passwordResetRedirect($role === 'Owner' ? 'owners/login.php' : 'customer/login.php', 'Please enter a valid email address.');
        }

        $user = passwordResetFindUserByEmailAndRole($pdo, $email, $role);
        if ($user) {
            $token = secureGenerateResetToken();
            passwordResetStoreToken($pdo, (int) $user['user_id'], secureHashResetToken($token));

            $recipientNameStmt = $pdo->prepare('SELECT full_name FROM User_Profiles WHERE user_id = :user_id LIMIT 1');
            $recipientNameStmt->execute(['user_id' => $user['user_id']]);
            $recipientName = (string) ($recipientNameStmt->fetchColumn() ?: 'User');

            if (!passwordResetSendEmail($email, $recipientName, $token, $role)) {
                passwordResetClearToken($pdo, (int) $user['user_id']);
                passwordResetRedirect($role === 'Owner' ? 'owners/login.php' : 'customer/login.php', 'Unable to send a reset email right now. Please try again later.');
            }
        }

        passwordResetRedirect($role === 'Owner' ? 'owners/login.php' : 'customer/login.php', 'If an account exists for that email, a password reset link has been sent.', 'success');
    }

    if (isset($_POST['password_reset_update'])) {
        $token = trim((string) ($_POST['token'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($token === '' || $password === '' || $confirmPassword === '') {
            passwordResetRedirect('password-reset.php?token=' . rawurlencode($token) . '&role=' . rawurlencode($role), 'Please complete all password fields.');
        }

        if (strlen($password) < 8) {
            passwordResetRedirect('password-reset.php?token=' . rawurlencode($token) . '&role=' . rawurlencode($role), 'Password must be at least 8 characters long.');
        }

        if ($password !== $confirmPassword) {
            passwordResetRedirect('password-reset.php?token=' . rawurlencode($token) . '&role=' . rawurlencode($role), 'Passwords do not match.');
        }

        $tokenHash = secureHashResetToken($token);
        $stmt = $pdo->prepare('SELECT user_id, password_reset_expires_at FROM Users WHERE password_reset_token_hash = :token_hash AND user_role = :role LIMIT 1');
        $stmt->execute(['token_hash' => $tokenHash, 'role' => $role]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (! $user) {
            passwordResetRedirect('password-reset.php?role=' . rawurlencode($role), 'The reset link is invalid or has already been used.');
        }

        if (empty($user['password_reset_expires_at']) || strtotime((string) $user['password_reset_expires_at']) < time()) {
            passwordResetClearToken($pdo, (int) $user['user_id']);
            passwordResetRedirect($role === 'Owner' ? 'owners/login.php' : 'customer/login.php', 'The reset link has expired. Please request a new one.');
        }

        $updateStmt = $pdo->prepare('UPDATE Users SET password_hash = :password_hash, password_reset_token_hash = NULL, password_reset_expires_at = NULL, password_reset_requested_at = NULL WHERE user_id = :user_id');
        $updateStmt->execute([
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'user_id' => $user['user_id'],
        ]);

        regenerateSessionId();
        passwordResetRedirect($role === 'Owner' ? 'owners/login.php' : 'customer/login.php', 'Your password has been updated successfully.', 'success');
    }
}

$token = trim((string) ($_GET['token'] ?? ''));
$role = (string) ($_GET['role'] ?? 'Customer');
$role = in_array($role, ['Customer', 'Owner', 'Admin'], true) ? $role : 'Customer';

if ($token !== '') {
    $stmt = $pdo->prepare('SELECT user_id, email, user_role, password_reset_expires_at FROM Users WHERE password_reset_token_hash = :token_hash AND user_role = :role LIMIT 1');
    $stmt->execute(['token_hash' => secureHashResetToken($token), 'role' => $role]);
    $resetUser = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($resetUser && !empty($resetUser['password_reset_expires_at']) && strtotime((string) $resetUser['password_reset_expires_at']) < time()) {
        passwordResetClearToken($pdo, (int) $resetUser['user_id']);
        $resetUser = null;
        $_SESSION['auth_error'] = 'The reset link has expired. Please request a new one.';
    }

    passwordResetRenderPage($resetUser, $token, $role, $_SESSION['auth_error'] ?? '', 'error');
    unset($_SESSION['auth_error']);
    exit;
}

passwordResetRenderPage(null, null, $role, $_SESSION['auth_error'] ?? '', 'error');
unset($_SESSION['auth_error']);
