<?php
// The ONLY place a customer's balance may change. Every change is ONE database transaction
// that updates the balance AND writes a ledger row, so the two can never disagree.

class WalletService
{
    public const PER_PAGE = 20;

    // Allowed ledger types, and whether each one adds (credit) or removes (debit) money
    private const DIRECTIONS = [
        'deposit'           => 'credit',
        'refund'            => 'credit',
        'adjustment_credit' => 'credit',
        'purchase'          => 'debit',
        'adjustment_debit'  => 'debit',
    ];

    public const TYPE_LABELS = [
        'deposit'           => 'Wallet top-up',
        'purchase'          => 'Purchase',
        'refund'            => 'Refund',
        'adjustment_credit' => 'Adjustment (credit)',
        'adjustment_debit'  => 'Adjustment (debit)',
    ];

    // "1,500.5" becomes "1500.50". Returns null unless it is a valid amount above zero.
    public static function normalizeAmount(string $raw): ?string
    {
        $clean = str_replace([',', ' '], '', $raw);

        if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $clean) || (float) $clean <= 0) {
            return null;
        }
        return number_format((float) $clean, 2, '.', '');
    }

    // Current balance as text like "4000.00" (a customer with no wallet yet has 0.00)
    public static function balance(int $userId): string
    {
        $stmt = Database::getConnection()->prepare('SELECT balance FROM wallets WHERE user_id = :user_id LIMIT 1');
        $stmt->execute([':user_id' => $userId]);
        $value = $stmt->fetchColumn();

        return $value === false ? '0.00' : (string) $value;
    }

    // Changes a balance. Returns ['ok' => bool, 'status' => ..., 'balance' => string|null, 'transaction_id' => int|null]
    // status: 'done' | 'duplicate' (this reference was already processed: nothing changed) |
    //         'insufficient' | 'invalid' | 'error'
    public static function apply(
        int $userId,
        string $type,
        string $amount,
        string $reference,
        string $description,
        ?string $relatedType = null,
        ?int $relatedId = null,
        ?int $adminId = null
    ): array {
        if (!isset(self::DIRECTIONS[$type])) {
            return self::result('invalid');
        }

        $amount = self::normalizeAmount($amount);
        if ($amount === null || !preg_match('/^[A-Za-z0-9_.:-]{6,64}$/', $reference)) {
            return self::result('invalid');
        }

        $description = mb_substr(trim($description), 0, 255, 'UTF-8');
        if ($description === '') {
            return self::result('invalid');
        }

        $direction = self::DIRECTIONS[$type];
        $pdo       = Database::getConnection();

        $pdo->beginTransaction();

        try {
            // Make sure the wallet exists (does nothing if it already does)
            $pdo->prepare('INSERT IGNORE INTO wallets (user_id) VALUES (:user_id)')
                ->execute([':user_id' => $userId]);

            if ($direction === 'credit') {
                $pdo->prepare('UPDATE wallets SET balance = balance + :amount WHERE user_id = :user_id')
                    ->execute([':amount' => $amount, ':user_id' => $userId]);
            } else {
                // The "enough money?" check and the subtraction happen in ONE command,
                // so two simultaneous purchases can never overspend
                $update = $pdo->prepare(
                    'UPDATE wallets SET balance = balance - :amount
                     WHERE user_id = :user_id AND balance >= :amount_check'
                );
                $update->execute([':amount' => $amount, ':user_id' => $userId, ':amount_check' => $amount]);

                if ($update->rowCount() === 0) {
                    $pdo->rollBack();
                    return self::result('insufficient');
                }
            }

            $select = $pdo->prepare('SELECT id, balance FROM wallets WHERE user_id = :user_id LIMIT 1');
            $select->execute([':user_id' => $userId]);
            $wallet = $select->fetch();

            // The unique reference makes processing the same payment twice impossible
            $pdo->prepare(
                'INSERT INTO wallet_transactions
                    (wallet_id, user_id, type, direction, amount, balance_after, reference, description,
                     related_type, related_id, admin_id)
                 VALUES
                    (:wallet_id, :user_id, :type, :direction, :amount, :balance_after, :reference, :description,
                     :related_type, :related_id, :admin_id)'
            )->execute([
                ':wallet_id'     => $wallet['id'],
                ':user_id'       => $userId,
                ':type'          => $type,
                ':direction'     => $direction,
                ':amount'        => $amount,
                ':balance_after' => $wallet['balance'],
                ':reference'     => $reference,
                ':description'   => $description,
                ':related_type'  => $relatedType,
                ':related_id'    => $relatedId,
                ':admin_id'      => $adminId,
            ]);

            $transactionId = (int) $pdo->lastInsertId();
            $pdo->commit();

            return self::result('done', (string) $wallet['balance'], $transactionId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack(); // the balance change is undone too
            }

            if ($e instanceof PDOException && $e->getCode() === '23000'
                && stripos($e->getMessage(), 'uq_wallet_tx_reference') !== false) {
                return self::result('duplicate');
            }

            error_log('Wallet change failed: ' . $e->getMessage());
            return self::result('error');
        }
    }

    private static function result(string $status, ?string $balance = null, ?int $transactionId = null): array
    {
        return ['ok' => $status === 'done', 'status' => $status, 'balance' => $balance, 'transaction_id' => $transactionId];
    }

    // One customer's ledger, newest first, with pagination
    public static function history(int $userId, int $page): array
    {
        $pdo = Database::getConnection();

        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM wallet_transactions WHERE user_id = :user_id');
        $countStmt->execute([':user_id' => $userId]);
        $total = (int) $countStmt->fetchColumn();

        $pages  = max(1, (int) ceil($total / self::PER_PAGE));
        $page   = min(max(1, $page), $pages);
        $offset = ($page - 1) * self::PER_PAGE;

        $stmt = $pdo->prepare(
            'SELECT id, type, direction, amount, balance_after, reference, description, created_at
             FROM wallet_transactions WHERE user_id = :user_id
             ORDER BY id DESC LIMIT ' . self::PER_PAGE . ' OFFSET ' . $offset
        );
        $stmt->execute([':user_id' => $userId]);

        return ['items' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public static function recent(int $userId, int $limit): array
    {
        $limit = max(1, min(50, $limit));

        $stmt = Database::getConnection()->prepare(
            'SELECT id, type, direction, amount, balance_after, reference, description, created_at
             FROM wallet_transactions WHERE user_id = :user_id
             ORDER BY id DESC LIMIT ' . $limit
        );
        $stmt->execute([':user_id' => $userId]);

        return $stmt->fetchAll();
    }

    // Total spent (purchases minus refunds) and the number of purchases
    public static function summary(int $userId): array
    {
        $stmt = Database::getConnection()->prepare(
            "SELECT COALESCE(SUM(CASE WHEN type = 'purchase' THEN amount
                                      WHEN type = 'refund' THEN -amount
                                      ELSE 0 END), 0) AS spent,
                    COALESCE(SUM(type = 'purchase'), 0) AS purchases
             FROM wallet_transactions WHERE user_id = :user_id"
        );
        $stmt->execute([':user_id' => $userId]);
        $row = $stmt->fetch();

        return [
            'spent'     => number_format(max(0.0, (float) ($row['spent'] ?? 0)), 2, '.', ''),
            'purchases' => (int) ($row['purchases'] ?? 0),
        ];
    }

    // Does the ledger add up to the balance? (a health check, used by the test page and later by the admin)
    public static function checkIntegrity(int $userId): array
    {
        $stmt = Database::getConnection()->prepare(
            "SELECT COALESCE(SUM(CASE WHEN direction = 'credit' THEN amount ELSE -amount END), 0)
             FROM wallet_transactions WHERE user_id = :user_id"
        );
        $stmt->execute([':user_id' => $userId]);

        $ledger = number_format((float) $stmt->fetchColumn(), 2, '.', '');
        $wallet = number_format((float) self::balance($userId), 2, '.', '');

        return ['ledger' => $ledger, 'wallet' => $wallet, 'ok' => $ledger === $wallet];
    }
}