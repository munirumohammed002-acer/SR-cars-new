<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/maintenance-check.php';
require_once __DIR__ . '/../includes/security.php';
enforceMaintenanceMode($pdo);

$owner_error = $_SESSION['owner_error'] ?? '';
$owner_success = $_SESSION['owner_success'] ?? '';
unset($_SESSION['owner_error'], $_SESSION['owner_success']);

// Handle email verification completion redirect
$verificationStatus = isset($_GET['status']) && $_GET['status'] === 'verified' ? 'verified' : '';
if ($verificationStatus === 'verified' && !$owner_success) {
    $owner_success = '✓ Email verified successfully! Your account is now active. Please log in.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Owner Login | Smart Rental Partner</title>
    <style>
        :root {
            --color-white: #ffffff;
            --color-cream: #f9f9f8;
            --color-teal-500: #1b4b4b;
            --color-teal-600: #143a3a;
            --color-slate-500: #64748b;
            --color-slate-900: #0f172a;
            
            --font-main: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            --radius: 12px;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: var(--font-main);
            color: var(--color-slate-900);
            background-color: var(--color-cream);
            height: 100vh;
        }

        .split-layout { display: flex; height: 100vh; }

        .split-layout__left {
            flex: 0 0 50%;
            padding: 60px;
            display: flex;
            flex-direction: column;
            background-color: var(--color-white);
        }

        .split-layout__right {
            flex: 1;
            background-color: var(--color-teal-500);
            position: relative;
            overflow: hidden;
        }

        .hero-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            opacity: 0.6;
        }

        .logo h1 {
            font-size: 24px;
            font-weight: 900;
            text-transform: uppercase;
            color: var(--color-teal-500);
            margin-bottom: 60px;
        }

        .logo span { color: var(--color-yellow-400); }

        .content-container {
            max-width: 380px;
            width: 100%;
            margin: auto;
        }

        .header-box { margin-bottom: 32px; text-align: left; }
        .header-box h2 { font-size: 36px; font-weight: 800; letter-spacing: -1.5px; line-height: 1.1; }
        .header-box p { color: var(--color-slate-500); font-size: 15px; margin-top: 12px; }

        .login-form { display: flex; flex-direction: column; gap: 20px; }

        .form-group { display: flex; flex-direction: column; gap: 8px; }

        .form-label { font-size: 11px; font-weight: 800; text-transform: uppercase; color: var(--color-slate-500); letter-spacing: 1px; }

        .form-control {
            width: 100%;
            padding: 14px 18px;
            border: 1px solid #e2e8f0;
            border-radius: var(--radius);
            font-size: 15px;
            outline: none;
            transition: 0.2s;
        }

        .form-control:focus { border-color: var(--color-teal-500); box-shadow: 0 0 0 4px rgba(27, 75, 75, 0.05); }

        .options-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 13px;
            margin-top: 4px;
        }

        .remember-me { display: flex; align-items: center; gap: 8px; cursor: pointer; color: var(--color-slate-500); }
        .remember-me input { accent-color: var(--color-teal-500); width: 16px; height: 16px; }

        .forgot-link { color: var(--color-teal-500); font-weight: 700; text-decoration: none; }

        .btn-login {
            background: var(--color-teal-500);
            color: white;
            padding: 18px;
            border: none;
            border-radius: var(--radius);
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 2px;
            cursor: pointer;
            transition: 0.3s;
            margin-top: 10px;
        }

        .btn-login:hover { background: var(--color-teal-600); transform: translateY(-1px); box-shadow: 0 10px 20px rgba(0,0,0,0.1); }

        .signup-prompt { text-align: center; margin-top: 32px; font-size: 14px; color: var(--color-slate-500); }
        .signup-prompt a { color: var(--color-teal-500); font-weight: 700; text-decoration: none; }

        .footer-secure { margin-top: auto; display: flex; align-items: center; gap: 8px; font-size: 11px; color: #94a3b8; font-weight: 700; text-transform: uppercase; }

        @media (max-width: 900px) {
            .split-layout__right { display: none; }
            .split-layout__left { flex: 0 0 100%; padding: 40px; }
        }
    </style>
</head>
<body>

    <div class="split-layout">
        <div class="split-layout__left">
            <header class="logo">
                <h1>Smart<span>Rental</span></h1>
            </header>

            <div class="content-container">
                <div class="header-box">
                    <h2>Partner<br>Access</h2>
                    <p>Secure login for vehicle owners and fleet managers.</p>
                </div>

                <?php if ($owner_error !== ''): ?>
                    <div style="margin-bottom: 16px; padding: 12px 14px; border-radius: 10px; background: #fee2e2; color: #991b1b; font-size: 13px; font-weight: 700;"><?= htmlspecialchars($owner_error, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
                <?php if ($owner_success !== ''): ?>
                    <div style="margin-bottom: 16px; padding: 12px 14px; border-radius: 10px; background: #dcfce7; color: #166534; font-size: 13px; font-weight: 700;"><?= htmlspecialchars($owner_success, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>

                <form class="login-form" action="includes/auth.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken('owner-auth'), ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="form-group">
                        <label class="form-label">Work Email</label>
                        <input type="email" name="email" class="form-control" placeholder="fleet@yourcompany.com" autocomplete="username" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control" placeholder="••••••••" autocomplete="current-password" required>
                    </div>

                    <div class="options-bar">
                        <label class="remember-me">
                            <input type="checkbox" name="remember"> Keep me signed in
                        </label>
                        <a href="../password-reset.php?role=Owner" class="forgot-link">Forgot Password?</a>
                    </div>

                    <button type="submit" name="login_owner" class="btn-login">Sign In to Dashboard</button>
                </form>

                <div class="signup-prompt">
                    Not a partner yet? <a href="register.php">Register your fleet</a>
                </div>
            </div>

            <div class="footer-secure">
                <svg style="width:14px;height:14px" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd"></path></svg>
                End-to-End Encrypted Session
            </div>
        </div>

        <div class="split-layout__right">
            <img src="../assets/images/signup1-image.jpg" alt="Fleet management background" class="hero-image">
            <div style="position: absolute; inset: 0; background: linear-gradient(to top, var(--color-teal-500), transparent);"></div>
            <div style="position: absolute; bottom: 60px; left: 60px; color: white; max-width: 450px;">
                <h3 style="font-size: 28px; font-weight: 800; line-height: 1.2; margin-bottom: 16px;">Verified Fleet Performance.</h3>
                <p style="font-size: 16px; opacity: 0.8; line-height: 1.5;">Access real-time analytics, booking requests, and secure MOMO payouts for your vehicle assets.</p>
            </div>
        </div>
    </div>
</body>
</html>
