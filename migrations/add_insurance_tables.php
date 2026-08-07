<?php
// Migration: Create insurance and claims payout tables
require_once __DIR__ . '/../db.php';

try {
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS Insurance_Policies (
            policy_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            policy_name VARCHAR(100) NOT NULL,
            policy_description TEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            base_multiplier DECIMAL(6, 2) NOT NULL DEFAULT 1.00,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_policy_name (policy_name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS Claim_Payout_Logs (
            payout_log_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            claim_id BIGINT UNSIGNED NOT NULL,
            admin_id BIGINT UNSIGNED NULL,
            action VARCHAR(50) NOT NULL,
            payout_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
            note TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_claim_payout_claim FOREIGN KEY (claim_id) REFERENCES Claims(claim_id) ON DELETE CASCADE,
            CONSTRAINT fk_claim_payout_admin FOREIGN KEY (admin_id) REFERENCES Users(user_id) ON DELETE SET NULL,
            INDEX idx_claim_log (claim_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    echo "Insurance tables created successfully.\n";
} catch (PDOException $e) {
    error_log('Insurance migration failed: ' . $e->getMessage());
    echo 'Migration error: ' . $e->getMessage() . "\n";
}
