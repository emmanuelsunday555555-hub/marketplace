<?php
// Manual bank-transfer top-ups: the customer asks to add funds, pays into our bank account with a
// unique reference, tells us they paid, then an admin confirms it and the wallet is credited.

class TopupService
{
    public const PER_PAGE = 20;

    // No 0 / O / 1 / I, so a reference can be read out or typed without mix-ups
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function isValidReference(string $reference): bool
    {
        return (bool) preg_match('/^EV-[A-HJ-NP-Z2-9]{8}$/', $reference);
    }

    private static function newReference(): string
    {
        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }
        return 'EV-' . $code;
    }

    // Requests nobody paid in time are closed
    public static function expireOld(): void
    {
        Database::getConnection()->exec(
            "UPDATE transactions SET status = 'expired'
             WHERE provider = 'manual_transfer' AND status = 'pending'
               AND expires_at IS NOT NULL AND expires_at < NOW()"
        );
    }

    // Starts a top-up request. Returns ['ok' => bool, 'error' => string|null, 'reference' => string|null]
    public static function createRequest(int $userId, string $rawAmount, string $ip): array
    {
        $amount = WalletService::normalizeAmount($rawAmount);

        if ($amount === null) {
            return self::fail('Please enter a valid amount, for example 5000.');
        }
        if ((float) $amount < TOPUP_MIN) {
            return self::fail('The smallest amount you can add is ' . format_money(TOPUP_MIN) . '.');
        }
        if ((float) $amount > TOPUP_MAX) {
            return self::fail('The largest amount you can add at once is ' . format_money(TOPUP_MAX) . '.');
        }

        if (
            RateLimiter::tooMany('topup_user', (string) $userId, TOPUP_LIMIT_PER_HOUR_USER, 3600)
            || RateLimiter::tooMany('topup_ip', $ip, TOPUP_LIMIT_PER_HOUR_IP, 3600)
        ) {
            return self::fail('You have made too many requests. Please try again later.');
        }

        try {
            self::expireOld();

            $pdo  = Database::getConnection();
            $open = $pdo->prepare(
                "SELECT COUNT(*) FROM transactions
                 WHERE user_id = :user_id AND provider = 'manual_transfer' AND status IN ('pending', 'submitted')"
            );
            $open->execute([':user_id' => $userId]);

            if ((int) $open->fetchColumn() >= TOPUP_MAX_OPEN_REQUESTS) {
                return self::fail('You already have ' . TOPUP_MAX_OPEN_REQUESTS . ' open requests. Please finish or cancel one first.');
            }

            RateLimiter::hit('topup_user', (string) $userId);
            RateLimiter::hit('topup_ip', $ip);

            $insert = $pdo->prepare(
                "INSERT INTO transactions
                    (user_id, reference, purpose, provider, amount, currency, status, ip_address, expires_at)
                 VALUES
                    (:user_id, :reference, 'wallet_topup', 'manual_transfer', :amount, 'NGN', 'pending', :ip,
                     DATE_ADD(NOW(), INTERVAL " . (int) TOPUP_REQUEST_HOURS . " HOUR))"
            );

            // In the very unlikely event of a duplicate reference, try a fresh one
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $reference = self::newReference();

                try {
                    $insert->execute([
                        ':user_id'   => $userId,
                        ':reference' => $reference,
                        ':amount'    => $amount,
                        ':ip'        => $ip,
                    ]);

                    return ['ok' => true, 'error' => null, 'reference' => $reference];
                } catch (PDOException $e) {
                    if ($e->getCode() !== '23000') {
                        throw $e;
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('Creating top-up request failed: ' . $e->getMessage());
        }

        return self::fail('Something went wrong on our side. Please try again.');
    }

    private static function fail(string $message): array
    {
        return ['ok' => false, 'error' => $message, 'reference' => null];
    }

    // One of THIS customer's requests (someone else's reference returns null)
    public static function findForUser(int $userId, string $reference): ?array
    {
        if (!self::isValidReference($reference)) {
            return null;
        }

        self::expireOld();

        $stmt = Database::getConnection()->prepare(
            "SELECT id, reference, amount, status, payer_name, payer_bank, customer_note, expires_at,
                    created_at, submitted_at, completed_at, failure_reason, admin_note
             FROM transactions
             WHERE reference = :reference AND user_id = :user_id AND provider = 'manual_transfer'
             LIMIT 1"
        );
        $stmt->execute([':reference' => $reference, ':user_id' => $userId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    // Requests still waiting for payment or for confirmation
    public static function openRequests(int $userId): array
    {
        self::expireOld();

        $stmt = Database::getConnection()->prepare(
            "SELECT reference, amount, status, expires_at, created_at
             FROM transactions
             WHERE user_id = :user_id AND provider = 'manual_transfer' AND status IN ('pending', 'submitted')
             ORDER BY id DESC"
        );
        $stmt->execute([':user_id' => $userId]);

        return $stmt->fetchAll();
    }

    // Only a request that has not been paid yet can be cancelled
    public static function cancel(int $userId, string $reference): bool
    {
        if (!self::isValidReference($reference)) {
            return false;
        }

        $stmt = Database::getConnection()->prepare(
            "UPDATE transactions SET status = 'cancelled'
             WHERE reference = :reference AND user_id = :user_id
               AND provider = 'manual_transfer' AND status = 'pending'"
        );
        $stmt->execute([':reference' => $reference, ':user_id' => $userId]);

        return $stmt->rowCount() > 0;
    }

    // Checks the "I have paid" form on the SERVER. Returns errors keyed by field (empty = all good).
    public static function validateClaim(string $payerName, string $payerBank): array
    {
        $errors = [];

        $nameLength = mb_strlen($payerName, 'UTF-8');
        if ($nameLength < 2 || $nameLength > 120) {
            $errors['payer_name'] = 'Enter the name on the bank account you paid from.';
        } elseif (!preg_match('/^[\p{L}\p{M}\s.\'’&-]+$/u', $payerName)) {
            $errors['payer_name'] = 'The name can only contain letters, spaces and . - & \'';
        }

        $bankLength = mb_strlen($payerBank, 'UTF-8');
        if ($bankLength < 2 || $bankLength > 80) {
            $errors['payer_bank'] = 'Enter the name of the bank you paid from.';
        } elseif (!preg_match('/^[\p{L}\p{N}\s.\'’&()-]+$/u', $payerBank)) {
            $errors['payer_bank'] = 'The bank name contains characters that are not allowed.';
        }

        return $errors;
    }

    // "I have paid". Works on an unpaid request, or one that expired (the customer may have paid just in time).
    // Returns false if it was already submitted, cancelled, or is not theirs.
    public static function submitClaim(int $userId, string $reference, string $payerName, string $payerBank, string $note): bool
    {
        if (!self::isValidReference($reference)) {
            return false;
        }

        $stmt = Database::getConnection()->prepare(
            "UPDATE transactions
             SET status = 'submitted', payer_name = :payer_name, payer_bank = :payer_bank,
                 customer_note = :note, submitted_at = NOW()
             WHERE reference = :reference AND user_id = :user_id
               AND provider = 'manual_transfer' AND status IN ('pending', 'expired')"
        );
        $stmt->execute([
            ':payer_name' => $payerName,
            ':payer_bank' => $payerBank,
            ':note'       => $note !== '' ? $note : null,
            ':reference'  => $reference,
            ':user_id'    => $userId,
        ]);

        return $stmt->rowCount() > 0;
    }

    // All of one customer's top-up requests, newest first (used by the payments history page)
    public static function history(int $userId, int $page): array
    {
        $pdo = Database::getConnection();

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM transactions WHERE user_id = :user_id AND provider = 'manual_transfer'");
        $countStmt->execute([':user_id' => $userId]);
        $total = (int) $countStmt->fetchColumn();

        $pages  = max(1, (int) ceil($total / self::PER_PAGE));
        $page   = min(max(1, $page), $pages);
        $offset = ($page - 1) * self::PER_PAGE;

        self::expireOld();

        $stmt = $pdo->prepare(
            "SELECT reference, amount, status, created_at, completed_at
             FROM transactions
             WHERE user_id = :user_id AND provider = 'manual_transfer'
             ORDER BY id DESC LIMIT " . self::PER_PAGE . " OFFSET " . $offset
        );
        $stmt->execute([':user_id' => $userId]);

        return ['items' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }
}