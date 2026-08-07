<?php
declare(strict_types=1);
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('Content-Type: application/json; charset=utf-8');

try {
    session_start();
    require_once __DIR__ . '/../db.php';
    require_once __DIR__ . '/../includes/security.php';
} catch (Throwable $e) {
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error occurred.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

$csrf = $_POST['csrf_token'] ?? null;
// Accept tokens issued for dashboard or public browse newsletter forms
if (!(
    verifyCsrfToken($csrf, 'customer-dashboard') ||
    verifyCsrfToken($csrf, 'public-browse') ||
    verifyCsrfToken($csrf, 'default')
)) {
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Security check failed']);
    exit;
}

$email = trim((string) ($_POST['email'] ?? ''));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Please provide a valid email address']);
    exit;
}

try {
    $stmt = $pdo->prepare('INSERT INTO newsletter_subscribers (email, subscribed_at) VALUES (:email, NOW()) ON DUPLICATE KEY UPDATE subscribed_at = NOW()');
    $stmt->execute(['email' => $email]);
    ob_end_clean();
    echo json_encode(['success' => true, 'message' => 'Thanks — you are subscribed!']);
    exit;
} catch (PDOException $e) {
    error_log('Newsletter DB save failed: ' . $e->getMessage());
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Unable to save subscription']);
    exit;
}
