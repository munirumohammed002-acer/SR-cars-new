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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Owner Registration | Smart Rental Partner</title>
    <style>
        :root {
            --color-white: #ffffff;
            --color-cream: #f9f9f8;
            --color-teal-500: #1b4b4b;
            --color-teal-600: #143a3a;
            --color-yellow-400: #facd05;
            --color-slate-500: #64748b;
            --color-slate-900: #0f172a;
            
            --font-main: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            --radius: 12px;
            --space-24: 24px;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: var(--font-main);
            color: var(--color-slate-900);
            background-color: var(--color-cream);
            line-height: 1.5;
        }

        .split-layout { display: flex; min-height: 100vh; }

        .split-layout__left {
            flex: 0 0 55%;
            padding: 40px;
            display: flex;
            flex-direction: column;
            overflow-y: auto;
        }

        .split-layout__right {
            flex: 1;
            background-color: var(--color-teal-500);
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .hero-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            opacity: 0.4;
        }

        .logo h1 {
            font-size: 24px;
            font-weight: 900;
            text-transform: uppercase;
            color: var(--color-teal-500);
            margin-bottom: 40px;
        }

        .logo span { color: var(--color-yellow-400); }

        .form-container {
            max-width: 480px;
            width: 100%;
            margin: auto;
        }

        .header-box { margin-bottom: 32px; }
        .header-box h2 { font-size: 32px; font-weight: 800; letter-spacing: -1px; }
        .header-box p { color: var(--color-slate-500); font-size: 14px; }

        .owner-form { display: grid; grid-template-cols: 1fr 1fr; gap: 16px; }

        .full-width { grid-column: span 2; }

        .form-group { display: flex; flex-direction: column; gap: 6px; }

        .form-label { font-size: 11px; font-weight: 800; text-transform: uppercase; color: var(--color-slate-500); }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid #e2e8f0;
            border-radius: var(--radius);
            font-size: 14px;
            outline: none;
            transition: 0.2s;
        }

        .form-control:focus { border-color: var(--color-teal-500); box-shadow: 0 0 0 4px rgba(27, 75, 75, 0.05); }

        .file-upload {
            border: 2px dashed #e2e8f0;
            padding: 20px;
            border-radius: var(--radius);
            text-align: center;
            background: white;
            cursor: pointer;
        }

        .checkbox-group {
            grid-column: span 2;
            display: flex;
            gap: 12px;
            font-size: 13px;
            color: var(--color-slate-500);
            margin-top: 8px;
        }

        .btn-submit {
            grid-column: span 2;
            background: var(--color-teal-500);
            color: white;
            padding: 16px;
            border: none;
            border-radius: var(--radius);
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1px;
            cursor: pointer;
            margin-top: 16px;
            transition: 0.3s;
        }

        .btn-submit:hover { background: var(--color-teal-600); transform: translateY(-1px); }

        .footer-note { text-align: center; margin-top: 24px; font-size: 13px; color: var(--color-slate-500); }
        .footer-note a { color: var(--color-teal-500); font-weight: 700; text-decoration: none; }

        @media (max-width: 1024px) {
            .split-layout__left { flex: 0 0 100%; }
            .split-layout__right { display: none; }
        }
    </style>
</head>
<body>

    <div class="split-layout">
        <div class="split-layout__left">
            <header class="logo">
                <h1>Smart<span>Rental</span></h1>
            </header>

            <div class="form-container">
                <div class="header-box">
                    <h2>Partner Registration</h2>
                    <p>Register your fleet management business to start earning.</p>
                </div>

                <?php if ($owner_error !== ''): ?>
                    <div style="margin-bottom: 16px; padding: 12px 14px; border-radius: 10px; background: #fee2e2; color: #991b1b; font-size: 13px; font-weight: 700;"><?= htmlspecialchars($owner_error, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
                <?php if ($owner_success !== ''): ?>
                    <div style="margin-bottom: 16px; padding: 12px 14px; border-radius: 10px; background: #dcfce7; color: #166534; font-size: 13px; font-weight: 700;"><?= htmlspecialchars($owner_success, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>

                <form class="owner-form" action="includes/auth.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken('owner-auth'), ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="form-group">
                        <label class="form-label">Full Name</label>
                        <input type="text" name="full_name" class="form-control" placeholder="John Mensah" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Email Address</label>
                        <input type="email" name="email" class="form-control" placeholder="john@fleet.com" required>
                    </div>

                    <div class="form-group full-width">
                        <label class="form-label">Business / Company Name</label>
                        <input type="text" name="business_name" class="form-control" placeholder="e.g. Mensah Logistics Ltd">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Business Type</label>
                        <select name="business_type" class="form-control">
                            <option value="individual">Individual Owner</option>
                            <option value="company">Rental Company</option>
                            <option value="agent">Fleet Agent</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Phone (MOMO Linked)</label>
                        <input type="tel" name="phone" class="form-control" placeholder="024 XXX XXXX" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Confirm Password</label>
                        <input type="password" name="confirm_password" class="form-control" required>
                    </div>

                    <div class="form-group full-width">
                        <label class="form-label">Business License or National ID</label>
                        <div class="file-upload">
                            <p style="font-size: 12px; color: var(--color-slate-500);">Click to upload (PDF, PNG, JPG, WEBP)</p>
                            <input type="file" name="verification_doc" accept=".pdf,.jpg,.jpeg,.png,.webp" style="display: none;" id="doc-upload">
                        </div>
                    </div>

                    <div class="checkbox-group">
                        <input type="checkbox" name="terms" required>
                        <label>I agree to the <a href="#" style="color: var(--color-teal-500); font-weight: 700;">Owner Partnership Agreement</a> and Fleet Safety Standards.</label>
                    </div>

                    <button type="submit" name="register_owner" class="btn-submit">Register as Owner</button>
                </form>

                <div class="footer-note">
                    Already have an account? <a href="login.php">Sign In</a>
                </div>
            </div>
        </div>

        <div class="split-layout__right">
            <img src="../assets/images/login-image.jpg" alt="Business Partnership" class="hero-image">
            <div style="position: absolute; bottom: 60px; left: 60px; color: white; max-width: 400px;">
                <p style="text-transform: uppercase; font-size: 10px; font-weight: 900; letter-spacing: 3px; color: var(--color-yellow-400); margin-bottom: 12px;">Institutional Trust</p>
                <h3 style="font-size: 32px; font-weight: 800; line-height: 1.1; margin-bottom: 20px;">Secure Assets. Guaranteed Revenue.</h3>
                <p style="font-size: 15px; opacity: 0.8;">Join the network that handles the insurance, the escrow, and the verification—so you can focus on growing your fleet.</p>
            </div>
        </div>
    </div>
</body>
</html>
