<?php
require_once __DIR__ . '/../db.php';

function releaseEscrow(PDO $pdo): int
{
    $pdo->beginTransaction();

    try {
        $selectStmt = $pdo->prepare(
            'SELECT e.escrow_id, e.booking_id, e.amount, e.release_at, b.vehicle_id, v.owner_id, t.base_vehicle_cost, t.chauffeur_cost
             FROM Escrows e
             JOIN Bookings b ON b.booking_id = e.booking_id
             JOIN Vehicles v ON v.vehicle_id = b.vehicle_id
             LEFT JOIN Transactions t ON t.booking_id = e.booking_id
             WHERE e.status = :status
               AND e.release_at <= NOW()'
        );
        $selectStmt->execute(['status' => 'held']);
        $pendingEscrows = $selectStmt->fetchAll();

        if (empty($pendingEscrows)) {
            $pdo->commit();
            return 0;
        }

        foreach ($pendingEscrows as $escrow) {
            $ownerId = (int) ($escrow['owner_id'] ?? 0);
            $escrowAmount = (float) ($escrow['amount'] ?? 0.00);
            $ownerPayoutAmount = (float) ($escrow['base_vehicle_cost'] ?? 0.00) + (float) ($escrow['chauffeur_cost'] ?? 0.00);

            $updateStmt = $pdo->prepare(
                'UPDATE Escrows
                 SET status = :status
                 WHERE escrow_id = :escrow_id AND status = :existing_status'
            );
            $updateStmt->execute([
                'status' => 'released',
                'escrow_id' => (int) $escrow['escrow_id'],
                'existing_status' => 'held',
            ]);

            if ($ownerId > 0 && $ownerPayoutAmount > 0.00) {
                $creditStmt = $pdo->prepare(
                    'UPDATE Users
                     SET earnings_balance = COALESCE(earnings_balance, 0.00) + :amount
                     WHERE user_id = :owner_id'
                );
                $creditStmt->execute([
                    'amount' => $ownerPayoutAmount,
                    'owner_id' => $ownerId,
                ]);
            }

            $transactionStmt = $pdo->prepare(
                'UPDATE Transactions
                 SET payment_status = :payment_status
                 WHERE booking_id = :booking_id'
            );
            $transactionStmt->execute([
                'payment_status' => 'Paid',
                'booking_id' => (int) $escrow['booking_id'],
            ]);
        }

        $pdo->commit();
        return count($pendingEscrows);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }
}

try {
    $releasedCount = releaseEscrow($pdo);
    echo 'Released ' . $releasedCount . ' escrow record(s).';
} catch (Throwable $e) {
    error_log('Escrow release cron failed: ' . $e->getMessage());
    echo 'Escrow release cron failed.';
}
