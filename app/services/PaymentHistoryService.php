<?php
// A customer's payment attempts (money coming IN to the wallet), with friendly wording.
// Only ever reads rows that belong to the customer asking.

class PaymentHistoryService
{
    public const PER_PAGE = 20;

    public const STATUS_LABELS = [
        'pending'    => 'Awaiting payment',
        'submitted'  => 'Waiting for confirmation',
        'successful' => 'Successful',
        'failed'     => 'Failed',
        'cancelled'  => 'Cancelled',
        'review'     => 'Under review',
        'expired'    => 'Not completed',
    ];

    // A payment nobody finished in time is shown as "Not completed" (it can still be confirmed later if it was really paid)
    public static function displayStatus(array $row): string
    {
        $status = (string) $row['status'];

        if ($status === 'pending' && !empty($row['expires_at']) && strtotime((string) $row['expires_at']) < time()) {
            return 'expired';
        }
        return $status;
    }

    public static function methodLabel(array $row): string
    {
        if (($row['provider'] ?? '') === 'manual_transfer') {
            return 'Bank transfer (manual)';
        }

        $method = strtolower((string) ($row['payment_method'] ?? ''));
        $labels = [
            'card'         => 'Card',
            'banktransfer' => 'Bank transfer',
            'bank_transfer' => 'Bank transfer',
            'account'      => 'Bank account',
            'ussd'         => 'USSD',
        ];

        if ($method === '') {
            return 'Online payment';
        }
        return $labels[$method] ?? ucfirst($method);
    }

    public static function typeLabel(array $row): string
    {
        return ($row['purpose'] ?? '') === 'wallet_topup' ? 'Wallet top-up' : 'Payment';
    }

    public static function isValidReference(string $reference): bool
    {
        return (bool) preg_match('/^EVF?-[A-Z0-9]{8,16}$/', $reference);
    }

    // The customer's payments, newest first, with pagination
    public static function history(int $userId, int $page): array
    {
        $pdo = Database::getConnection();

        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM transactions WHERE user_id = :user_id');
        $countStmt->execute([':user_id' => $userId]);
        $total = (int) $countStmt->fetchColumn();

        $pages  = max(1, (int) ceil($total / self::PER_PAGE));
        $page   = min(max(1, $page), $pages);
        $offset = ($page - 1) * self::PER_PAGE;

        $stmt = $pdo->prepare(
            'SELECT reference, purpose, provider, amount, status, payment_method, expires_at, created_at, completed_at
             FROM transactions WHERE user_id = :user_id
             ORDER BY id DESC LIMIT ' . self::PER_PAGE . ' OFFSET ' . $offset
        );
        $stmt->execute([':user_id' => $userId]);

        return ['items' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    // One payment, only if it belongs to THIS customer
    public static function findForUser(int $userId, string $reference): ?array
    {
        if (!self::isValidReference($reference)) {
            return null;
        }

        $stmt = Database::getConnection()->prepare(
            'SELECT reference, purpose, provider, amount, charged_amount, fee, status, payment_method,
                    expires_at, created_at, completed_at, wallet_transaction_id
             FROM transactions
             WHERE reference = :reference AND user_id = :user_id
             LIMIT 1'
        );
        $stmt->execute([':reference' => $reference, ':user_id' => $userId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }
}