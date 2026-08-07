<?php
declare(strict_types=1);

require_once __DIR__ . '/../db.php';

try {
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS Owner_Withdrawals (
            withdrawal_id INT AUTO_INCREMENT PRIMARY KEY,
            owner_id INT NOT NULL,
            amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            payment_method VARCHAR(50) NOT NULL DEFAULT "MOMO",
            payment_account VARCHAR(255) NOT NULL,
            status ENUM("Pending", "Completed", "Rejected") NOT NULL DEFAULT "Pending",
            requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            processed_at TIMESTAMP NULL,
            notes TEXT NULL,
            FOREIGN KEY (owner_id) REFERENCES Users(user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    echo "Owner withdrawals table ensured.\n";
} catch (PDOException $e) {
    error_log('Failed to create owner withdrawals table: ' . $e->getMessage());
    echo 'Migration error: ' . $e->getMessage() . "\n";
}
