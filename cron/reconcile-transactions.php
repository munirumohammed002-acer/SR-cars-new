<?php
require_once __DIR__ . '/../db.php';

function reconcileTransactions(PDO $pdo): array
{
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare(
            'SELECT t.transaction_id, t.booking_id, t.total_price, t.payment_status, t.momo_transaction_ref, b.booking_status
             FROM Transactions t
             JOIN Bookings b ON b.booking_id = t.booking_id
             WHERE t.momo_transaction_ref IS NOT NULL'
        );
        $stmt->execute();
        $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $discrepancies = [];
        foreach ($transactions as $transaction) {
            $reference = (string) ($transaction['momo_transaction_ref'] ?? '');
            $parts = explode('|', $reference);
            $gatewayRef = $parts[0] ?? '';
            if ($gatewayRef === '') {
                continue;
            }

            $bookingId = (int) ($transaction['booking_id'] ?? 0);
            $status = (string) ($transaction['payment_status'] ?? '');
            $totalPrice = (float) ($transaction['total_price'] ?? 0.0);
            if ($status === 'Escrow' && $totalPrice <= 0.0) {
                $discrepancies[] = [
                    'transaction_id' => (int) $transaction['transaction_id'],
                    'booking_id' => $bookingId,
                    'issue' => 'Missing amount',
                ];
            }

            if ($bookingId > 0 && (string) ($transaction['booking_status'] ?? '') === 'Cancelled') {
                $discrepancies[] = [
                    'transaction_id' => (int) $transaction['transaction_id'],
                    'booking_id' => $bookingId,
                    'issue' => 'Cancelled booking',
                ];
            }
        }

        $pdo->commit();
        return $discrepancies;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }
}

try {
    $discrepancies = reconcileTransactions($pdo);
    echo 'Found ' . count($discrepancies) . ' reconciliation issue(s).';
} catch (Throwable $e) {
    error_log('Transaction reconciliation cron failed: ' . $e->getMessage());
    echo 'Transaction reconciliation cron failed.';
}
