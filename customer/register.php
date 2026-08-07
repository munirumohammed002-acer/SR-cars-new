<?php
session_start();
require_once __DIR__ . '/../includes/maintenance-check.php';
require_once __DIR__ . '/../includes/security.php';
enforceMaintenanceMode($pdo);

$authError = $_SESSION['auth_error'] ?? '';
$authSuccess = $_SESSION['auth_success'] ?? '';
$authOld = $_SESSION['auth_old'] ?? [];
unset($_SESSION['auth_error'], $_SESSION['auth_success'], $_SESSION['auth_old']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account | Smart Rental</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        :root {
            --color-white: rgba(255, 255, 255, 1);
            --color-cream-50: rgba(252, 252, 249, 1);
            --color-gray-200: rgba(245, 245, 245, 1);
            --color-gray-300: rgba(167, 169, 169, 1);
            --color-slate-500: rgba(98, 108, 113, 1);
            --color-slate-900: rgba(19, 52, 59, 1);
            --color-teal-500: #1b4b4b; /* Matched to Branding */
            --color-teal-600: rgba(29, 116, 128, 1);
            --color-teal-700: rgba(26, 104, 115, 1);
            --color-yellow-400: #facd05; /* Accent Color */
            
            --font-family-base: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            --radius-base: 8px;
            --radius-lg: 12px;
            --space-4: 4px;
            --space-8: 8px;
            --space-12: 12px;
            --space-16: 16px;
            --space-24: 24px;
            --space-32: 32px;
            --shadow-sm: 0 1px 3px rgba(0, 0, 0, 0.1);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: var(--font-family-base);
            color: var(--color-slate-900);
            line-height: 1.6;
            background-color: var(--color-cream-50);
        }

        .split-layout { display: flex; min-height: 100vh; width: 100%; }

        .split-layout__left {
            flex: 0 0 50%;
            display: flex;
            flex-direction: column;
            padding: var(--space-32);
            overflow-y: auto;
        }

        .split-layout__right {
            flex: 1;
            position: relative;
            overflow: hidden;
            background-color: var(--color-teal-500);
        }

        .hero-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            opacity: 0.85;
            filter: contrast(1.1);
        }

        .logo h1 {
            font-size: 24px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: -1px;
            color: var(--color-teal-500);
            margin-bottom: var(--space-32);
        }

        .logo span { color: var(--color-yellow-400); }

        .content-container {
            max-width: 400px;
            width: 100%;
            margin: auto;
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .section-header { margin-bottom: var(--space-24); }

        .heading {
            font-size: 32px;
            font-weight: 800;
            letter-spacing: -0.5px;
            margin-bottom: var(--space-8);
        }

        .subtitle { color: var(--color-slate-500); font-size: 15px; }

        /* DYNAMIC_DATA_PLACEHOLDER: */

        .registration-form { display: flex; flex-direction: column; gap: var(--space-16); }

        .form-group { display: flex; flex-direction: column; gap: 6px; }

        .form-label { font-size: 13px; font-weight: 700; text-transform: uppercase; color: var(--color-slate-500); }

        .form-control {
            width: 100%;
            padding: 14px var(--space-16);
            font-size: 15px;
            background-color: var(--color-white);
            border: 1px solid #e2e8f0;
            border-radius: var(--radius-base);
            transition: all 0.2s ease;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--color-yellow-400);
            box-shadow: 0 0 0 4px rgba(250, 205, 5, 0.1);
        }

        .terms-group {
            display: flex;
            align-items: flex-start;
            gap: var(--space-12);
            margin: var(--space-8) 0;
            font-size: 14px;
        }

        .terms-group input { width: 18px; height: 18px; cursor: pointer; accent-color: var(--color-teal-500); }

        .btn {
            padding: 16px;
            border-radius: var(--radius-base);
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.3s;
            border: none;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .btn--primary {
            background: var(--color-teal-500);
            color: var(--color-white);
        }

        .btn--primary:hover {
            background: #143a3a;
            transform: translateY(-1px);
            box-shadow: var(--shadow-md);
        }

        .signup-prompt {
            text-align: center;
            margin-top: var(--space-24);
            font-size: 14px;
            color: var(--color-slate-500);
        }

        .signup-prompt a { color: var(--color-teal-500); font-weight: 700; text-decoration: none; }

        .footer { margin-top: auto; padding-top: var(--space-32); font-size: 12px; color: var(--color-slate-500); }

        @media (max-width: 768px) {
            .split-layout__right { display: none; }
            .split-layout__left { flex: 0 0 100%; }
        }
    </style>
</head>
<body>
    <div class="split-layout">
        <div class="split-layout__left">
            <header>
                <div class="logo">
                    <h1>Smart<span>Rental</span></h1>
                </div>
            </header>
            
            <div class="content-container">
                <section>
                    <div class="section-header">
                        <h2 class="heading">Get Started</h2>
                        <p class="subtitle">Create an account to browse and book vehicles.</p>
                    </div>

                    <?php if ($authError || $authSuccess): ?>
                        <div role="alert" class="mb-6 rounded-2xl border px-4 py-4 shadow-sm <?php echo $authError ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700'; ?>">
                            <div class="flex items-start justify-between gap-4">
                                <p class="text-sm font-medium"><?php echo htmlspecialchars($authError ?: $authSuccess); ?></p>
                                <button type="button" onclick="this.closest('[role=alert]').remove()" class="text-sm font-bold text-current opacity-70 hover:opacity-100">×</button>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <form class="registration-form" action="includes/auth.php" method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken('customer-auth'), ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="user_role" value="Customer">
                        <div class="form-group">
                            <label for="username" class="form-label">Full Name</label>
                            <input type="text" id="username" name="full_name" class="form-control" placeholder="John Doe" required value="<?php echo htmlspecialchars($authOld['full_name'] ?? ''); ?>">
                        </div>

                        <div class="form-group">
                            <label for="email" class="form-label">Email Address</label>
                            <input type="email" id="email" name="email" class="form-control" placeholder="name@company.com" autocomplete="email" required value="<?php echo htmlspecialchars($authOld['email'] ?? ''); ?>">
                        </div>

                        <div class="form-group">
                            <label for="phone" class="form-label">Phone Number</label>
                            <input type="tel" id="phone" name="phone_number" class="form-control" placeholder="+233 24 000 0000" required value="<?php echo htmlspecialchars($authOld['phone_number'] ?? ''); ?>">
                        </div>

                        <div class="form-group">
                            <label for="password" class="form-label">Create Password</label>
                            <input type="password" id="password" name="password" class="form-control" autocomplete="new-password" placeholder="Min. 8 characters" required>
                            <p class="text-xs text-gray-500 mt-2">Password must be at least 8 characters long and include numbers/symbols.</p>
                        </div>

                        <div class="form-group">
                            <label for="confirm-password" class="form-label">Confirm Password</label>
                            <input type="password" id="confirm-password" name="confirm_password" class="form-control" autocomplete="new-password" required>
                        </div>

                        <div class="terms-group">
                            <input type="checkbox" id="terms" name="accept_terms" required>
                            <label for="terms">I agree to the <a href="../terms.php" style="color: var(--color-teal-500); font-weight: 600;">Terms of Service</a> and <a href="../privacy.php" style="color: var(--color-teal-500); font-weight: 600;">Privacy Policy</a>.</label>
                        </div>

                        <button type="submit" name="register" class="btn btn--primary">Create Account</button>
                    </form>
                    
                    <div class="signup-prompt">
                        Already have an account? 
                        <a href="login.php">Sign In</a>
                    </div>
                </section>
            </div>
            
            <footer class="footer">
                <span>&copy; 2026 Smart Rental Trust. All rights reserved.</span>
            </footer>
        </div>
        
        <div class="split-layout__right">
            <img src="../assets/images/signup3-image.jpg" alt="Luxury car interior" class="hero-image">
            <div style="position: absolute; bottom: 40px; left: 40px; color: white; max-width: 400px;">
                <h3 style="font-size: 24px; font-weight: 800; margin-bottom: 12px;">Premium Quality. Verified Owners.</h3>
                <p style="font-size: 16px; opacity: 0.8;">Join thousands of users who trust Smart Rental for their daily commutes and luxury escapes.</p>
            </div>
        </div>
    </div>

    <script>
        document.querySelector('.registration-form').addEventListener('submit', function(e) {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm-password').value;
            if (password !== confirmPassword) {
                e.preventDefault();
                if (window.CustUI && typeof window.CustUI.showToast === 'function') {
                    window.CustUI.showToast('warning', 'Passwords do not match');
                } else {
                    var fb = document.createElement('div');
                    fb.textContent = 'Passwords do not match';
                    fb.style.position = 'fixed';
                    fb.style.right = '16px';
                    fb.style.top = '16px';
                    fb.style.background = '#f59e0b';
                    fb.style.color = '#000';
                    fb.style.padding = '10px 14px';
                    fb.style.borderRadius = '8px';
                    fb.style.boxShadow = '0 8px 24px rgba(0,0,0,0.12)';
                    document.body.appendChild(fb);
                    setTimeout(function () { fb.remove(); }, 4200);
                }
            }
        });
    </script>
    <script src="./js/cust-ui.js"></script>
</body>
</html>


