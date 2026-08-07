<?php
declare(strict_types=1);

require_once __DIR__ . '/../db.php';

try {
    $pdo->exec(
        'ALTER TABLE Users
         ADD COLUMN IF NOT EXISTS password_reset_token_hash VARCHAR(64) DEFAULT NULL,
         ADD COLUMN IF NOT EXISTS password_reset_expires_at DATETIME DEFAULT NULL,
         ADD COLUMN IF NOT EXISTS password_reset_requested_at DATETIME DEFAULT NULL'
    );
    echo "Password reset columns ensured.\n";
} catch (PDOException $e) {
    error_log('Failed to add password reset columns: ' . $e->getMessage());
    echo 'Migration error: ' . $e->getMessage() . "\n";
}
