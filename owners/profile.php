<?php
require_once __DIR__ . '/includes/guard.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/includes/owner-helpers.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/file-upload.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$ownerId = (int) ($_SESSION['owner_id'] ?? 0);
$owner_error = $_SESSION['owner_error'] ?? '';
$owner_success = $_SESSION['owner_success'] ?? '';
unset($_SESSION['owner_error'], $_SESSION['owner_success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-profile')) {
    $_SESSION['owner_error'] = 'Security check failed. Please try again.';
    header('Location: profile.php');
    exit;
}

$profile = [
    'full_name' => '',
    'company_name' => '',
    'business_email' => '',
    'business_phone' => '',
    'address' => '',
    'payout_method' => 'MOMO',
    'payout_account' => '',
    'business_settings' => [],
];

$verificationStatus = ['overall_status' => 'Pending', 'documents' => [], 'status_counts' => []];

// Handle document uploads
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['verification_document'])) {
    $documentType = trim($_POST['document_type'] ?? '');
    $file = $_FILES['verification_document'] ?? null;

    if ($ownerId > 0 && $documentType !== '' && is_array($file)) {
        if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-profile')) {
            $_SESSION['owner_error'] = 'Security check failed. Please try again.';
        } else {
            $uploadDir = __DIR__ . '/../../uploads/kyc/';
            $uploadedFile = secureUploadFile($file, [
                'destination_dir' => $uploadDir,
                'prefix' => 'owner_' . $ownerId . '_' . $documentType,
                'allowed_extensions' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
                'allowed_mime_types' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'],
                'max_size' => 10 * 1024 * 1024,
                'process_image' => false,
                'project_root' => dirname(__DIR__),
                'return_errors' => true,
            ]);

            if (is_array($uploadedFile) && isset($uploadedFile['stored_path'])) {
                $relativePath = $uploadedFile['stored_path'];
                if (uploadOwnerDocument($ownerId, $documentType, $relativePath)) {
                    $_SESSION['owner_success'] = 'Document uploaded successfully. It will be reviewed by our team.';
                } else {
                    $_SESSION['owner_error'] = 'Failed to save document information.';
                }
            } else {
                $_SESSION['owner_error'] = is_array($uploadedFile) && !empty($uploadedFile['error'])
                    ? $uploadedFile['error']
                    : 'Please select a valid KYC document to upload.';
            }
        }
        header('Location: profile.php');
        exit;
    }
}

if ($ownerId > 0) {
    try {
        $stmt = $pdo->prepare('SELECT up.full_name, up.business_settings, u.email, u.phone_number FROM User_Profiles up JOIN Users u ON u.user_id = up.user_id WHERE up.user_id = :user_id LIMIT 1');
        $stmt->execute(['user_id' => $ownerId]);
        $row = $stmt->fetch();

        if ($row) {
            $profile['full_name'] = $row['full_name'] ?? '';
            $profile['business_email'] = $row['email'] ?? '';
            $profile['business_phone'] = $row['phone_number'] ?? '';
            $profile['business_settings'] = json_decode($row['business_settings'] ?? '{}', true) ?: [];
            $profile['company_name'] = $profile['business_settings']['company_name'] ?? '';
            $profile['address'] = $profile['business_settings']['address'] ?? '';
            $profile['payout_method'] = $profile['business_settings']['payout_method'] ?? 'MOMO';
            $profile['payout_account'] = $profile['business_settings']['payout_account'] ?? '';
        }

        $verificationStatus = getOwnerVerificationStatus($ownerId);
    } catch (PDOException $e) {
        error_log("Profile data retrieval query failure: " . $e->getMessage());
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_owner_profile'])) {
    $companyName = trim($_POST['company_name'] ?? '');
    $businessEmail = trim($_POST['business_email'] ?? '');
    $businessPhone = trim($_POST['business_phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $payoutMethod = trim($_POST['payout_method'] ?? 'MOMO');
    $payoutAccount = trim($_POST['payout_account'] ?? '');

    if ($ownerId > 0) {
        try {
            $businessSettings = $profile['business_settings'];
            $businessSettings['company_name'] = $companyName;
            $businessSettings['address'] = $address;
            $businessSettings['payout_method'] = $payoutMethod;
            $businessSettings['payout_account'] = $payoutAccount;

            $pdo->beginTransaction();

            $pdo->prepare('UPDATE Users SET email = :email, phone_number = :phone_number WHERE user_id = :user_id')->execute([
                'email' => $businessEmail,
                'phone_number' => $businessPhone,
                'user_id' => $ownerId,
            ]);

            $pdo->prepare('UPDATE User_Profiles SET business_settings = :business_settings WHERE user_id = :user_id')->execute([
                'business_settings' => json_encode($businessSettings),
                'user_id' => $ownerId,
            ]);

            $pdo->commit();
            $_SESSION['owner_success'] = 'Profile updated successfully.';
            header('Location: profile.php');
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_SESSION['owner_error'] = 'We could not update your profile right now.';
            header('Location: profile.php');
            exit;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_owner_password'])) {
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($ownerId <= 0) {
        $_SESSION['owner_error'] = 'Your owner session could not be verified.';
    } elseif ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
        $_SESSION['owner_error'] = 'Please fill in all password fields.';
    } elseif (strlen($newPassword) < 8) {
        $_SESSION['owner_error'] = 'New password must be at least 8 characters long.';
    } elseif ($newPassword !== $confirmPassword) {
        $_SESSION['owner_error'] = 'New password and confirmation do not match.';
    } else {
        try {
            $passwordStmt = $pdo->prepare('SELECT password_hash FROM Users WHERE user_id = :user_id LIMIT 1');
            $passwordStmt->execute(['user_id' => $ownerId]);
            $userPassword = $passwordStmt->fetchColumn();

            if (!is_string($userPassword) || $userPassword === '' || !password_verify($currentPassword, $userPassword)) {
                $_SESSION['owner_error'] = 'The current password you entered is incorrect.';
            } else {
                $pdo->prepare('UPDATE Users SET password_hash = :password_hash WHERE user_id = :user_id')->execute([
                    'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                    'user_id' => $ownerId,
                ]);
                $_SESSION['owner_success'] = 'Password updated successfully.';
            }
        } catch (PDOException $e) {
            error_log('Owner password update failed: ' . $e->getMessage());
            $_SESSION['owner_error'] = 'We could not update your password right now.';
        }
    }

    header('Location: profile.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Owner Profile & Settings | Smart Rental Partner</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        :root {
            --brand-primary: #1b4b4b;
            --brand-accent: #facd05;
        }
    </style>
</head>
<body class="bg-[#f8fafc] text-slate-900 antialiased min-h-screen flex">

    <?php $sidebarActive = 'profile'; require_once __DIR__ . '/includes/owner-sidebar.php'; ?>

    <!-- Content Workspace Box Wrapper Structure -->
    <div class="flex-grow lg:ml-64 min-h-screen flex flex-col justify-between">
        
        <div>
            <!-- Desktop Layout Integrated Header Component -->
            <header class="bg-white border-b border-slate-200 h-20 px-6 lg:px-12 flex items-center justify-between sticky top-0 z-40 shadow-sm">
                <div>
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Credential & Compliance Management</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Corporate identities and trust verification metrics</p>
                </div>
                <div class="flex items-center gap-6">
                    <div class="flex items-center gap-2 text-[10px] font-bold uppercase text-emerald-600 bg-emerald-50 border border-emerald-100 px-3 py-1 rounded-full">
                        <span class="w-1.5 h-1.5 bg-emerald-500 rounded-full animate-pulse"></span>
                        Channel Online
                    </div>
                </div>
            </header>

            <!-- Responsive Mobile Dashboard Header Header component overlay wrapper -->
            <header class="flex lg:hidden items-center justify-between p-4 bg-white border-b border-slate-200 sticky top-0 z-40 shadow-sm">
                <div>
                    <h1 class="text-lg font-extrabold uppercase tracking-tight text-[#1b4b4b]">Smart<span class="text-[#facd05]">Rental</span></h1>
                    <p class="text-[8px] font-bold opacity-60 tracking-wider">PROFILE NODE</p>
                </div>
                <div class="flex items-center gap-3">
                    <a href="logout.php" class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition" title="Sign Out">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                    </a>
                </div>
            </header>

            <main class="p-6 lg:p-12">
                
                <!-- Notification Injections -->
                <?php if ($owner_error !== ''): ?>
                    <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-100 text-rose-800 text-xs font-semibold flex items-center gap-3 shadow-sm">
                        <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0"></span>
                        <?= htmlspecialchars($owner_error, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>
                <?php if ($owner_success !== ''): ?>
                    <div class="mb-6 p-4 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-800 text-xs font-semibold flex items-center gap-3 shadow-sm">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span>
                        <?= htmlspecialchars($owner_success, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <!-- Title Header Banner section -->
                <header class="mb-10 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                    <div>
                        <h2 class="text-2xl font-extrabold text-slate-900 uppercase tracking-tight">Partner Profile</h2>
                        <p class="text-slate-500 text-sm font-medium">Manage your corporate governance profiles and security validations.</p>
                    </div>
                    <?php 
                        $statusClass = 'bg-amber-50 text-amber-700 border-amber-100';
                        $statusDot = 'bg-amber-500';
                        if (($verificationStatus['overall_status'] ?? '') === 'Verified') {
                            $statusClass = 'bg-emerald-50 text-emerald-700 border-emerald-100';
                            $statusDot = 'bg-emerald-500';
                        }
                    ?>
                    <div class="flex items-center gap-2 border px-4 py-2 rounded-xl font-bold text-[10px] uppercase tracking-wider shadow-sm <?= $statusClass ?>">
                        <span class="w-1.5 h-1.5 rounded-full animate-pulse <?= $statusDot ?>"></span>
                        <?= htmlspecialchars($verificationStatus['overall_status'] ?? 'Pending Check', ENT_QUOTES, 'UTF-8') ?> Node
                    </div>
                </header>

                <div class="grid grid-cols-1 xl:grid-cols-12 gap-8">
                    
                    <div class="xl:col-span-8 space-y-6">
                        
                        <!-- Core Settings Configuration Card -->
                        <div class="bg-white rounded-2xl p-6 border border-slate-200/60 shadow-sm">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-6 flex items-center gap-2">
                                <svg class="w-4 h-4 text-[#facd05]" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                Business Governance Identity
                            </h3>
                            
                            <form action="profile.php" method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs font-semibold text-slate-700">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken('owner-profile'), ENT_QUOTES, 'UTF-8'); ?>">
                                <div class="sm:col-span-2">
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">Legal Company Entity</label>
                                    <input type="text" name="company_name" value="<?= htmlspecialchars($profile['company_name'], ENT_QUOTES, 'UTF-8') ?>" class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">Authorized Communications Email</label>
                                    <input type="email" name="business_email" value="<?= htmlspecialchars($profile['business_email'], ENT_QUOTES, 'UTF-8') ?>" class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">Corporate Contact Phone</label>
                                    <input type="tel" name="business_phone" value="<?= htmlspecialchars($profile['business_phone'], ENT_QUOTES, 'UTF-8') ?>" class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition">
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">Registered Headquarters Physical Address</label>
                                    <textarea name="address" class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition" rows="2"><?= htmlspecialchars($profile['address'], ENT_QUOTES, 'UTF-8') ?></textarea>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">Preferred Payout Method</label>
                                    <select name="payout_method" class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition">
                                        <option value="MOMO" <?= ($profile['payout_method'] === 'MOMO') ? 'selected' : '' ?>>MoMo</option>
                                        <option value="BANK" <?= ($profile['payout_method'] === 'BANK') ? 'selected' : '' ?>>Bank Transfer</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">Payout Account / Wallet</label>
                                    <input type="text" name="payout_account" value="<?= htmlspecialchars($profile['payout_account'], ENT_QUOTES, 'UTF-8') ?>" class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition">
                                </div>
                                <div class="sm:col-span-2 pt-2">
                                    <button type="submit" name="update_owner_profile" class="px-5 py-3 bg-[#1b4b4b] text-white rounded-xl font-bold text-xs uppercase tracking-wider hover:bg-slate-800 transition shadow-md">Commit Profile Modification</button>
                                </div>
                            </form>
                        </div>

                        <!-- Liquidation Disbursal Settings Card -->
                        <div class="bg-white rounded-2xl p-6 border border-slate-200/60 shadow-sm">
                            <div class="flex justify-between items-center mb-6">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 flex items-center gap-2">
                                    <svg class="w-4 h-4 text-[#facd05]" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    Revenue Disbursal Protocol
                                </h3>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-100 uppercase tracking-wide">Primary Target</span>
                            </div>
                            <div class="flex flex-col sm:flex-row items-start sm:items-center gap-4 p-4 bg-slate-50/50 border border-slate-100 rounded-xl">
                                <div class="w-10 h-10 bg-amber-400 rounded-xl flex items-center justify-center font-extrabold text-[#1b4b4b] text-[10px] shrink-0 border border-amber-500/20 shadow-sm">MOMO</div>
                                <div class="flex-grow min-w-0">
                                    <p class="text-xs font-bold text-slate-800">Mobile Money Wallet Node</p>
                                    <p class="text-[11px] font-mono text-slate-500 uppercase tracking-tight mt-0.5">MTN Corporate Trunk • 024 ••• ••90</p>
                                </div>
                                <button class="w-full sm:w-auto px-4 py-2 border border-slate-200 hover:border-[#1b4b4b] bg-white rounded-xl font-bold text-[10px] uppercase tracking-wider text-slate-600 hover:text-[#1b4b4b] transition shadow-sm shrink-0">Modify Node</button>
                            </div>
                        </div>

                        <!-- Verification Registry History Component -->
                        <div class="bg-white rounded-2xl p-6 border border-slate-200/60 shadow-sm">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-6 flex items-center gap-2">
                                <svg class="w-4 h-4 text-[#facd05]" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                                Compliance Documentation Vault
                            </h3>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
                                <?php if (!empty($verificationStatus['documents'])): ?>
                                    <?php foreach ($verificationStatus['documents'] as $doc): ?>
                                        <?php
                                        $statusBadge = 'bg-amber-50 text-amber-600 border-amber-100';
                                        if ($doc['verification_status'] === 'Verified') $statusBadge = 'bg-emerald-50 text-emerald-700 border-emerald-100';
                                        if ($doc['verification_status'] === 'Rejected') $statusBadge = 'bg-rose-50 text-rose-700 border-rose-100';
                                        ?>
                                        <div class="p-4 border border-slate-200/60 rounded-xl shadow-sm flex flex-col justify-between">
                                            <div>
                                                <div class="flex items-start justify-between gap-2 mb-2">
                                                    <h4 class="text-xs font-bold text-slate-800 uppercase truncate"><?= htmlspecialchars(str_replace('_', ' ', $doc['document_type']), ENT_QUOTES, 'UTF-8'); ?></h4>
                                                    <span class="text-[9px] font-bold px-2 py-0.5 rounded border uppercase tracking-wide <?= $statusBadge ?>"><?= htmlspecialchars($doc['verification_status'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                </div>
                                                <p class="text-[10px] font-mono font-medium text-slate-400 uppercase tracking-tight">Logged: <?= htmlspecialchars(date('M d, Y', strtotime($doc['upload_date'])), ENT_QUOTES, 'UTF-8'); ?></p>
                                                <p class="text-[10px] font-medium text-slate-500 mt-2">Status: <?= htmlspecialchars($doc['verification_status'] ?? 'Pending', ENT_QUOTES, 'UTF-8'); ?></p>
                                                
                                                <?php if ($doc['admin_notes']): ?>
                                                    <p class="text-[10px] font-medium text-slate-600 bg-slate-50 border border-slate-100 p-2 rounded-lg mt-2 leading-relaxed"><?= htmlspecialchars($doc['admin_notes'], ENT_QUOTES, 'UTF-8'); ?></p>
                                                <?php else: ?>
                                                    <p class="text-[10px] font-medium text-slate-400 bg-slate-50 border border-slate-100 p-2 rounded-lg mt-2 leading-relaxed">No review notes yet. The document is awaiting admin review.</p>
                                                <?php endif; ?>
                                            </div>
                                            <a href="<?= htmlspecialchars('../admin/serve-document.php?file=' . rawurlencode((string) $doc['document_url']), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="text-[10px] font-bold text-[#1b4b4b] hover:underline uppercase tracking-wider mt-3 inline-block">Inspect Archive &rarr;</a>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="col-span-2 border border-dashed border-slate-200 rounded-xl p-6 text-center text-xs font-medium text-slate-400 bg-slate-50/50">No security files verified in this repository.</div>
                                <?php endif; ?>
                            </div>

                            <!-- Document Upload Section -->
                            <div class="border-t border-slate-100 pt-6">
                                <h4 class="text-xs font-bold uppercase text-slate-400 tracking-wider mb-3">Append Compliance Document</h4>
                                <form action="profile.php" method="POST" enctype="multipart/form-data" class="flex flex-col sm:flex-row gap-3">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken('owner-profile'), ENT_QUOTES, 'UTF-8'); ?>">
                                    <select name="document_type" required class="flex-grow p-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 outline-none focus:border-[#1b4b4b]">
                                        <option value="">Choose profile target...</option>
                                        <option value="business_license">Business License</option>
                                        <option value="national_id">National ID</option>
                                        <option value="tax_certificate">Tax Certificate</option>
                                    </select>
                                    <input type="file" name="verification_document" required accept=".pdf,.jpg,.jpeg,.png,.webp" class="flex-grow p-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-500 outline-none file:mr-2 file:py-1 file:px-2 file:rounded-md file:border-0 file:text-[10px] file:font-bold file:bg-[#1b4b4b] file:text-white">
                                    <button type="submit" class="bg-[#1b4b4b] hover:bg-slate-800 text-white px-4 h-10 rounded-xl font-bold text-xs uppercase tracking-wider transition shadow-md shrink-0">Upload</button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column Side panels -->
                    <div class="xl:col-span-4 space-y-6">
                        
                        <div class="bg-[#1b4b4b] rounded-2xl p-6 text-white border border-teal-950/40 shadow-sm relative overflow-hidden">
                            <h4 class="text-[10px] font-extrabold uppercase tracking-widest text-[#facd05] mb-5">Trust Analytics Matrix</h4>
                            <div class="space-y-4 text-xs font-medium text-teal-100/80">
                                <div class="flex items-center justify-between border-b border-white/5 pb-2">
                                    <span class="opacity-70 uppercase tracking-wide">Dispatch Reliability</span>
                                    <span class="text-sm font-extrabold text-white">100%</span>
                                </div>
                                <div class="flex items-center justify-between border-b border-white/5 pb-2">
                                    <span class="opacity-70 uppercase tracking-wide">Response Latency</span>
                                    <span class="text-sm font-extrabold text-white">14 min</span>
                                </div>
                                <div class="flex items-center justify-between pb-1">
                                    <span class="opacity-70 uppercase tracking-wide">Aggregate Feedback</span>
                                    <span class="text-sm font-extrabold text-[#facd05]">4.9 ★</span>
                                </div>
                            </div>
                            <div class="mt-6 pt-4 border-t border-white/10 text-center">
                                <p class="text-[9px] font-bold uppercase opacity-50 tracking-wider">Accra Regional Position</p>
                                <p class="text-xs font-bold text-white mt-1">Top 5% Partner Node Tier</p>
                            </div>
                        </div>

                        <div class="bg-white rounded-2xl p-6 border border-slate-200/60 shadow-sm">
                            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-800 mb-2">Security Enforcement Protocol</h4>
                            <p class="text-xs text-slate-500 leading-relaxed mb-5 italic font-medium">"Modifications affecting payout ledger accounts, corporate identities, or structural contact indices trigger an immediate 24-hour verification block on pending payouts."</p>
                            <form action="profile.php" method="POST" class="space-y-3">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken('owner-profile'), ENT_QUOTES, 'UTF-8'); ?>">
                                <input type="password" name="current_password" placeholder="Current password" class="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium outline-none focus:border-[#1b4b4b]" required>
                                <input type="password" name="new_password" placeholder="New password" class="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium outline-none focus:border-[#1b4b4b]" required>
                                <input type="password" name="confirm_password" placeholder="Confirm new password" class="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium outline-none focus:border-[#1b4b4b]" required>
                                <button type="submit" name="update_owner_password" class="w-full py-2.5 border border-slate-200 hover:border-[#1b4b4b] rounded-xl font-bold text-xs uppercase tracking-wider text-slate-600 hover:text-[#1b4b4b] transition bg-white shadow-sm">Update Password</button>
                            </form>
                        </div>

                        <div class="text-center py-2">
                            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Encountering configuration constraints?</p>
                            <a href="support&faq.php" class="text-xs font-bold text-[#1b4b4b] hover:underline uppercase tracking-wide mt-1 inline-block">Contact Partner Support &rarr;</a>
                        </div>
                    </div>
                </div>
            </main>
        </div>

        <!-- Global Dashboard Unified Sticky Footer Layout component -->
        <footer class="bg-white border-t border-slate-200 h-16 flex items-center px-6 lg:px-12 shrink-0">
            <div class="w-full flex flex-col md:flex-row justify-between items-center gap-2 text-center md:text-left">
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">&copy; 2026 Smart Rental Trust Network • Institutional Governance Node</p>
                <div class="flex gap-4 text-[10px] font-bold text-slate-400 uppercase tracking-wide">
                    <a href="#" class="hover:text-[#1b4b4b] transition">Terms</a>
                    <a href="#" class="hover:text-[#1b4b4b] transition">Insurance Core</a>
                </div>
            </div>
        </footer>
    </div>

    <script src="js/owner-app.js"></script>
    <script src="js/owner-ui.js"></script>
</body>
</html>