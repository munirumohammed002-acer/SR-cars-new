<?php
session_start();
require_once '../db.php';
require_once __DIR__ . '/../includes/maintenance-check.php';
enforceMaintenanceMode($pdo);
require_once __DIR__ . '/../includes/security.php';

function ensureSupportTicketColumns(PDO $pdo): void
{
    $trackingCheck = $pdo->query("SHOW COLUMNS FROM Support_Tickets LIKE 'tracking_id'");
    if ($trackingCheck->rowCount() === 0) {
        $pdo->exec("ALTER TABLE Support_Tickets ADD COLUMN tracking_id VARCHAR(50) UNIQUE AFTER status");
    }
}

if (empty($_SESSION['user_id']) || empty($_SESSION['logged_in'])) {
    header('Location: login.php');
    exit();
}

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'Customer') {
    header('Location: login.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: Support&FAQ.php');
    exit();
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'customer-support')) {
    $_SESSION['support_error'] = 'Security check failed. Please try again.';
    header('Location: Support&FAQ.php');
    exit();
}

$userId = (int) $_SESSION['user_id'];
$subject = trim((string) ($_POST['subject'] ?? 'General'));
$description = trim((string) ($_POST['description'] ?? ''));
$description = strip_tags($description);
$description = preg_replace('/\s+/', ' ', $description);
$description = trim($description);

if ($description === '') {
    $_SESSION['support_error'] = 'Please describe the issue before submitting.';
    header('Location: Support&FAQ.php');
    exit();
}

try {
    ensureSupportTicketColumns($pdo);

    $trackingId = 'SR-TKT-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

    $stmt = $pdo->prepare(
        'INSERT INTO Support_Tickets (user_id, subject, description, status, tracking_id)
         VALUES (:user_id, :subject, :description, :status, :tracking_id)'
    );
    $stmt->execute([
        'user_id' => $userId,
        'subject' => $subject,
        'description' => $description,
        'status' => 'Open',
        'tracking_id' => $trackingId,
    ]);

    $_SESSION['support_success'] = 'Your support ticket has been submitted.';
    header('Location: Support&FAQ.php');
    exit();
} catch (Throwable $e) {
    error_log('Support ticket submission failed: ' . $e->getMessage());
    $_SESSION['support_error'] = 'Unable to submit your support ticket right now.';
    header('Location: Support&FAQ.php');
    exit();
}