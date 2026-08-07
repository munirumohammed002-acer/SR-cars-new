<?php
/**
 * Migration: Add Owner Email Verification Columns
 * 
 * Adds secure token-based email verification for owner registration workflow.
 * Columns added: verification_token, token_expires_at
 * 
 * Usage: php migrations/add_owner_email_verification.php
 */

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/security.php';

try {
    echo "Starting migration: Add owner email verification columns...\n";

    // Check if columns already exist
    $checkStmt = $pdo->prepare(
        "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS 
         WHERE TABLE_NAME = 'Users' 
         AND TABLE_SCHEMA = :db_name 
         AND COLUMN_NAME IN ('verification_token', 'token_expires_at')"
    );
    $checkStmt->execute(['db_name' => getenv('DB_NAME')]);
    $existingColumns = $checkStmt->fetchAll(PDO::FETCH_COLUMN);

    if (in_array('verification_token', $existingColumns, true) && 
        in_array('token_expires_at', $existingColumns, true)) {
        echo "✓ Verification columns already exist. Migration skipped.\n";
        exit(0);
    }

    $pdo->beginTransaction();

    // Add verification_token column if it doesn't exist
    if (!in_array('verification_token', $existingColumns, true)) {
        $pdo->exec(
            "ALTER TABLE Users ADD COLUMN verification_token VARCHAR(64) 
             UNIQUE NULL DEFAULT NULL AFTER email_verified_at"
        );
        echo "✓ Added verification_token column\n";
    }

    // Add token_expires_at column if it doesn't exist
    if (!in_array('token_expires_at', $existingColumns, true)) {
        $pdo->exec(
            "ALTER TABLE Users ADD COLUMN token_expires_at DATETIME 
             NULL DEFAULT NULL AFTER verification_token"
        );
        echo "✓ Added token_expires_at column\n";
    }

    // Create index for faster token lookups
    $pdo->exec(
        "ALTER TABLE Users ADD INDEX idx_verification_token (verification_token)"
    );
    echo "✓ Created verification_token index\n";

    $pdo->commit();
    echo "\n✅ Migration completed successfully!\n";
    echo "The Users table now supports secure token-based email verification.\n";

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "❌ Migration failed: " . $e->getMessage() . "\n";
    exit(1);
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "❌ Migration error: " . $e->getMessage() . "\n";
    exit(1);
}
