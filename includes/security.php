<?php
declare(strict_types=1);

if (!function_exists('securityStartSession')) {
    function securityStartSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Lax');
        if ($secure) {
            ini_set('session.cookie_secure', '1');
        }

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => $_SERVER['HTTP_HOST'] ?? '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }
}

if (!function_exists('applySecureSessionCookieParams')) {
    function applySecureSessionCookieParams(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE || headers_sent()) {
            return;
        }

        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $params = [
            'lifetime' => 0,
            'path' => '/',
            'domain' => $_SERVER['HTTP_HOST'] ?? '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ];

        session_set_cookie_params($params);
    }
}

if (!function_exists('csrfToken')) {
    function csrfToken(string $context = 'default'): string
    {
        securityStartSession();

        if (empty($_SESSION['csrf_tokens']) || !is_array($_SESSION['csrf_tokens'])) {
            $_SESSION['csrf_tokens'] = [];
        }

        if (empty($_SESSION['csrf_tokens'][$context]) || !is_string($_SESSION['csrf_tokens'][$context])) {
            $_SESSION['csrf_tokens'][$context] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_tokens'][$context];
    }
}

if (!function_exists('csrfField')) {
    function csrfField(string $context = 'default'): string
    {
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken($context), ENT_QUOTES, 'UTF-8') . '">';
    }
}

if (!function_exists('verifyCsrfToken')) {
    function verifyCsrfToken(?string $submittedToken, string $context = 'default'): bool
    {
        securityStartSession();

        if ($submittedToken === null || $submittedToken === '') {
            return false;
        }

        $storedToken = $_SESSION['csrf_tokens'][$context] ?? '';

        return is_string($storedToken) && $storedToken !== '' && hash_equals($storedToken, $submittedToken);
    }
}

if (!function_exists('regenerateSessionId')) {
    function regenerateSessionId(): void
    {
        securityStartSession();
        session_regenerate_id(true);
    }
}

if (!function_exists('loadUserProfileRecord')) {
    function loadUserProfileRecord(PDO $pdo, int $userId): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT u.user_id, u.email, u.phone_number, u.user_role, u.account_status, p.full_name, p.business_settings
             FROM Users u
             LEFT JOIN User_Profiles p ON p.user_id = u.user_id
             WHERE u.user_id = :user_id
             LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row !== false ? $row : null;
    }
}

if (!function_exists('missingCustomerProfileFields')) {
    function missingCustomerProfileFields(array $profileRow): array
    {
        $missing = [];

        if (trim((string) ($profileRow['full_name'] ?? '')) === '') {
            $missing[] = 'full_name';
        }

        if (trim((string) ($profileRow['phone_number'] ?? '')) === '') {
            $missing[] = 'phone_number';
        }

        return $missing;
    }
}

if (!function_exists('missingOwnerProfileFields')) {
    function missingOwnerProfileFields(array $profileRow): array
    {
        $missing = missingCustomerProfileFields($profileRow);

        // Allow approved owners into the portal with a basic profile while they complete
        // business details later from the profile page. The portal should not block
        // access on optional payout/address fields alone.
        if (trim((string) ($profileRow['email'] ?? '')) === '') {
            $missing[] = 'email';
        }

        return array_values(array_unique($missing));
    }
}

if (!function_exists('enforceCustomerProfileCompletion')) {
    function enforceCustomerProfileCompletion(PDO $pdo, int $userId, string $redirectLocation = 'complete-profile.php'): void
    {
        securityStartSession();

        $profileRow = loadUserProfileRecord($pdo, $userId);
        if (!is_array($profileRow)) {
            return;
        }

        if (($profileRow['account_status'] ?? '') !== 'Active') {
            return;
        }

        if (missingCustomerProfileFields($profileRow) !== []) {
            $_SESSION['auth_error'] = 'Please complete your profile details before continuing.';
            header('Location: ' . $redirectLocation);
            exit;
        }
    }
}

if (!function_exists('isCustomerIdentityVerified')) {
    function isCustomerIdentityVerified(PDO $pdo, ?int $userId): bool
    {
        if ($userId === null || $userId <= 0) {
            return false;
        }

        try {
            $ivStmt = $pdo->prepare('SELECT verification_status FROM Identity_Verifications WHERE user_id = :user_id LIMIT 1');
            $ivStmt->execute(['user_id' => $userId]);
            $ivRow = $ivStmt->fetch(PDO::FETCH_ASSOC);
            if ($ivRow && strtolower((string) ($ivRow['verification_status'] ?? '')) === 'verified') {
                return true;
            }

            $profileStmt = $pdo->prepare('SELECT business_settings FROM User_Profiles WHERE user_id = :user_id LIMIT 1');
            $profileStmt->execute(['user_id' => $userId]);
            $profileRow = $profileStmt->fetch(PDO::FETCH_ASSOC);
            if ($profileRow && is_string($profileRow['business_settings']) && $profileRow['business_settings'] !== '') {
                $bs = json_decode($profileRow['business_settings'], true) ?: [];
                $diditStatus = strtolower((string) ($bs['didit_verification_status'] ?? ''));
                if (in_array($diditStatus, ['approved', 'verified', 'approve'], true)) {
                    return true;
                }
                if (!empty($bs['didit_verified_at'])) {
                    return true;
                }
            }
        } catch (PDOException $e) {
            error_log('[security] Identity verification check failed: ' . $e->getMessage());
        }

        return false;
    }
}

if (!function_exists('enforceOwnerProfileCompletion')) {
    function enforceOwnerProfileCompletion(PDO $pdo, int $userId, string $redirectLocation = 'profile.php'): void
    {
        securityStartSession();

        $profileRow = loadUserProfileRecord($pdo, $userId);
        if (!is_array($profileRow)) {
            $_SESSION['owner_error'] = 'Please complete your profile before using the owner portal.';
            header('Location: ' . $redirectLocation);
            exit;
        }

        if (missingOwnerProfileFields($profileRow) !== []) {
            $_SESSION['owner_error'] = 'Please complete your profile before using the owner portal.';
            header('Location: ' . $redirectLocation);
            exit;
        }
    }
}

if (!function_exists('enforceProfileCompletion')) {
    function enforceProfileCompletion(PDO $pdo, int $userId, string $userRole, string $redirectLocation = 'complete-profile.php'): void
    {
        securityStartSession();

        if ($userRole === 'Owner') {
            enforceOwnerProfileCompletion($pdo, $userId, $redirectLocation);
            return;
        }

        enforceCustomerProfileCompletion($pdo, $userId, $redirectLocation);
    }
}

if (!function_exists('secureGenerateResetToken')) {
    function secureGenerateResetToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
    }
}

if (!function_exists('secureHashResetToken')) {
    function secureHashResetToken(string $token): string
    {
        return hash('sha256', $token);
    }
}

if (!function_exists('getResetUrlBase')) {
    function getResetUrlBase(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

        return $scheme . '://' . $host;
    }
}
