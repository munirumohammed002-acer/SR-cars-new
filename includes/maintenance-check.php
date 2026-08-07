<?php

require_once __DIR__ . '/system-settings.php';
require_once __DIR__ . '/../db.php';

function enforceMaintenanceMode(PDO $pdo): void
{
    if (basename($_SERVER['SCRIPT_NAME']) === 'maintenance.php') {
        return;
    }

    if (isSystemMaintenanceModeEnabled($pdo)) {
        // Check if this is a JSON/AJAX request
        $isJsonRequest = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || (isset($_SERVER['HTTP_ACCEPT']) && stripos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
        
        if ($isJsonRequest) {
            http_response_code(503);
            echo json_encode(['success' => false, 'message' => 'System maintenance in progress.']);
        } else {
            require_once __DIR__ . '/../maintenance.php';
        }
        exit;
    }
}
