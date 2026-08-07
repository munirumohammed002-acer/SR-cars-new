<?php

require_once __DIR__ . '/../../db.php';

function ensureOwnerVerificationDocumentsTable(): void
{
    global $pdo;

    if (!isset($pdo)) {
        return;
    }

    try {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS Owner_Verification_Documents (
                document_id INT AUTO_INCREMENT PRIMARY KEY,
                owner_id INT NOT NULL,
                document_type VARCHAR(100) NOT NULL,
                document_url VARCHAR(255) NOT NULL,
                upload_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                verification_status ENUM("Pending", "Verified", "Rejected") DEFAULT "Pending",
                admin_notes LONGTEXT,
                verified_by INT,
                verified_date TIMESTAMP NULL,
                FOREIGN KEY (owner_id) REFERENCES Users(user_id),
                FOREIGN KEY (verified_by) REFERENCES Users(user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    } catch (PDOException $e) {
        error_log('Failed to create Owner_Verification_Documents table: ' . $e->getMessage());
    }
}

function uploadOwnerDocument(int $ownerId, string $documentType, string $filePath): bool
{
    global $pdo;

    if (!isset($pdo)) {
        return false;
    }

    ensureOwnerVerificationDocumentsTable();

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO Owner_Verification_Documents (owner_id, document_type, document_url, verification_status)
             VALUES (:owner_id, :document_type, :document_url, "Pending")'
        );
        $stmt->execute([
            'owner_id' => $ownerId,
            'document_type' => $documentType,
            'document_url' => $filePath,
        ]);
        return true;
    } catch (PDOException $e) {
        error_log('Failed to upload owner document: ' . $e->getMessage());
        return false;
    }
}

function getOwnerVerificationDocuments(int $ownerId): array
{
    global $pdo;

    if (!isset($pdo)) {
        return [];
    }

    ensureOwnerVerificationDocumentsTable();

    try {
        $stmt = $pdo->prepare(
            'SELECT document_id, owner_id, document_type, document_url, upload_date, verification_status, admin_notes, verified_date
             FROM Owner_Verification_Documents
             WHERE owner_id = :owner_id
             ORDER BY upload_date DESC'
        );
        $stmt->execute(['owner_id' => $ownerId]);
        return $stmt->fetchAll() ?: [];
    } catch (PDOException $e) {
        error_log('Failed to retrieve owner documents: ' . $e->getMessage());
        return [];
    }
}

function getOwnerVerificationStatus(int $ownerId): array
{
    global $pdo;

    if (!isset($pdo)) {
        return ['overall_status' => 'Pending', 'documents' => []];
    }

    try {
        $documents = getOwnerVerificationDocuments($ownerId);
        
        $statusCounts = ['Verified' => 0, 'Pending' => 0, 'Rejected' => 0];
        foreach ($documents as $doc) {
            $statusCounts[$doc['verification_status']] = ($statusCounts[$doc['verification_status']] ?? 0) + 1;
        }

        // Overall status: Verified only if all documents are verified
        $overallStatus = 'Pending';
        if (count($documents) > 0 && $statusCounts['Rejected'] === 0 && $statusCounts['Pending'] === 0) {
            $overallStatus = 'Verified';
        } elseif ($statusCounts['Rejected'] > 0) {
            $overallStatus = 'Rejected';
        }

        return [
            'overall_status' => $overallStatus,
            'documents' => $documents,
            'status_counts' => $statusCounts,
        ];
    } catch (Exception $e) {
        error_log('Failed to get verification status: ' . $e->getMessage());
        return ['overall_status' => 'Pending', 'documents' => []];
    }
}
