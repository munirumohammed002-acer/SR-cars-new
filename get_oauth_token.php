<?php
require_once __DIR__ . '/includes/security.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$context = 'vendor-phpmailer-get-oauth';

// On POST: verify CSRF then let the vendor script handle the request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, $context)) {
        http_response_code(403);
        echo 'Security check failed. CSRF token missing or invalid.';
        exit;
    }

    // Proxy POST handling to the vendor script
    require __DIR__ . '/vendor/phpmailer/phpmailer/get_oauth_token.php';
    exit;
}

// On GET: include vendor script output but inject a hidden CSRF input into POST forms
ob_start();
require __DIR__ . '/vendor/phpmailer/phpmailer/get_oauth_token.php';
$html = ob_get_clean();

$csrfInput = '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken($context), ENT_QUOTES, 'UTF-8') . '">';

// Inject CSRF input immediately after form open tags that use POST
$html = preg_replace_callback('#(<form[^>]*method\s*=\s*["\']?post["\']?[^>]*>)#i', function ($m) use ($csrfInput) {
    return $m[1] . "\n" . $csrfInput;
}, $html);

echo $html;
