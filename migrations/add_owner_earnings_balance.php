<?php
declare(strict_types=1);

require_once __DIR__ . '/../db.php';

try {
    $pdo->exec(
        'ALTER TABLE Users
         ADD COLUMN IF NOT EXISTS earnings_balance DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER account_status'
    );
    echo "Owner earnings balance column ensured.\n";
} catch (PDOException $e) {
    error_log('Failed to add owner earnings balance column: ' . $e->getMessage());
    echo 'Migration error: ' . $e->getMessage() . "\n";
}
