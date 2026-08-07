<?php

declare(strict_types=1);

require_once __DIR__ . '/../db.php';

$migrations = [
    'admin_tasks' => "
        CREATE TABLE IF NOT EXISTS admin_tasks (
            task_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            assigned_by BIGINT UNSIGNED NOT NULL,
            assigned_to BIGINT UNSIGNED NOT NULL,
            task_type VARCHAR(100) NOT NULL,
            entity_type VARCHAR(100) DEFAULT NULL,
            entity_id BIGINT UNSIGNED DEFAULT NULL,
            title VARCHAR(255) NOT NULL,
            description LONGTEXT,
            priority ENUM('Low', 'Medium', 'High', 'Critical') DEFAULT 'Medium',
            status ENUM('Pending', 'In_Progress', 'Completed', 'Overdue') DEFAULT 'Pending',
            due_date DATETIME DEFAULT NULL,
            completed_at TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_task_assigned_by FOREIGN KEY (assigned_by) REFERENCES users(user_id),
            CONSTRAINT fk_task_assigned_to FOREIGN KEY (assigned_to) REFERENCES users(user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ",
    'support_case_notes' => "
        CREATE TABLE IF NOT EXISTS support_case_notes (
            note_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            ticket_id BIGINT UNSIGNED NOT NULL,
            admin_id BIGINT UNSIGNED DEFAULT NULL,
            note_content TEXT NOT NULL,
            escalation_level VARCHAR(50) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_support_case_ticket FOREIGN KEY (ticket_id) REFERENCES support_tickets(ticket_id) ON DELETE CASCADE,
            CONSTRAINT fk_support_case_admin FOREIGN KEY (admin_id) REFERENCES users(user_id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ",
    'owner_verification_documents' => "
        CREATE TABLE IF NOT EXISTS owner_verification_documents (
            document_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            owner_id BIGINT UNSIGNED NOT NULL,
            document_type VARCHAR(100) NOT NULL,
            document_url VARCHAR(255) NOT NULL,
            upload_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            verification_status ENUM('Pending', 'Verified', 'Rejected') DEFAULT 'Pending',
            admin_notes LONGTEXT,
            verified_by BIGINT UNSIGNED DEFAULT NULL,
            verified_date TIMESTAMP NULL DEFAULT NULL,
            CONSTRAINT fk_owner_doc_owner FOREIGN KEY (owner_id) REFERENCES users(user_id) ON DELETE CASCADE,
            CONSTRAINT fk_owner_doc_verifier FOREIGN KEY (verified_by) REFERENCES users(user_id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ",
];

foreach ($migrations as $tableName => $sql) {
    try {
        $pdo->exec($sql);
        echo "Table ensured: {$tableName}\n";
    } catch (PDOException $e) {
        error_log("Migration add_missing_tables failed for {$tableName}: " . $e->getMessage());
        echo "Migration error ({$tableName}): " . $e->getMessage() . "\n";
    }
}
