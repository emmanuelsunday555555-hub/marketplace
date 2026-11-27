<?php
// The Payment PIN: a separate 4-digit code needed to pay from the wallet (never for browsing).
// It is stored as a hash of (user id + PIN) scrambled with a server-side secret (PIN_PEPPER),
// so a stolen database alone cannot reveal anyone's PIN.

class PinService
{
    private const MAX_ATTEMPTS = 5;   // wrong PINs allowed in a row
    private const LOCK_MINUTES = 30;  // then the PIN is locked for this long

    private static function pepper(): string
    {
        $file = BASE_PATH . '/app/config/secrets.php';

        if (is_file($file)) {
            require_once $file;
        }

        if (!defined('PIN_PEPPER') || strlen(PIN_PEPPER) < 32 || strpos(PIN_PEPPER, 'PASTE') === 0) {
            throw new RuntimeException('PIN_PEPPER is not set in app/config/secrets.php.');
        }

        return PIN_PEPPER;
    }

    private static function derive(int $userId, string $pin): string
    {
        return hash_hmac('sha256', $userId . ':' . $pin, self::pepper());
    }

    // Returns an error message if the PIN is not acceptable, or null if it is fine
    public static function formatError(string $pin, ?string $phone = null): ?string
    {
        if (!preg_match('/^\d{4}$/', $pin)) {
            return 'Your PIN must be exactly 4 digits.';
        }

        $easy = [
            '0123', '1234', '2345', '3456', '4567', '5678', '6789',
            '3210', '4321', '5432', '6543', '7654', '8765', '9876',
            '1212', '2121', '1122', '2211', '1010', '0101', '2580', '0852', '1357', '2468', '1004',
        ];

        if (preg_match('/^(\d)\1{3}$/', $pin) || in_array($pin, $easy, true)) {
            return 'That PIN is too easy to guess. Please choose a different one.';
        }

        if ($phone !== null && $phone !== '' && substr($phone, -4) === $pin) {
            return 'Please do not use the last 4 digits of your phone number.';
        }

        return null;
    }

    // Is a PIN set, and is it locked right now? ['set' => bool, 'locked' => bool, 'minutes_left' => int]
    public static function status(int $userId): array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT payment_pin_hash IS NOT NULL AS has_pin,
                    (pin_locked_until IS NOT NULL AND pin_locked_until > NOW()) AS is_locked,
                    GREATEST(1, CEIL(TIMESTAMPDIFF(SECOND, NOW(), pin_locked_until) / 60)) AS minutes_left
             FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();

        if (!$row) {
            return ['set' => false, 'locked' => false, 'minutes_left' => 0];
        }

        $locked = ((int) $row['is_locked'] === 1);

        return [
            'set'          => ((int) $row['has_pin'] === 1),
            'locked'       => $locked,
            'minutes_left' => $locked ? (int) $row['minutes_left'] : 0,
        ];
    }

    // Does this account password belong to the customer? (used before creating a PIN)
    public static function passwordMatches(int $userId, string $password): bool
    {
        $stmt = Database::getConnection()->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $hash = $stmt->fetchColumn();

        return is_string($hash) && password_verify($password, $hash);
    }

    // Saves a new PIN (only its scrambled form) and clears any lock
    public static function setPin(int $userId, string $pin): void
    {
        $stmt = Database::getConnection()->prepare(
            'UPDATE users SET payment_pin_hash = :hash, pin_failed_attempts = 0, pin_locked_until = NULL WHERE id = :id'
        );
        $stmt->execute([
            ':hash' => password_hash(self::derive($userId, $pin), PASSWORD_DEFAULT),
            ':id'   => $userId,
        ]);
    }

    // Checks a PIN. Wrong attempts are counted and, after too many, the PIN is locked.
    // Returns ['status' => ok|wrong|locked|not_set|invalid, 'remaining' => int, 'minutes' => int]
    public static function verify(int $userId, string $pin): array
    {
        $answer = static function (string $status, int $remaining = 0, int $minutes = 0): array {
            return ['status' => $status, 'remaining' => $remaining, 'minutes' => $minutes];
        };

        // Not a 4-digit PIN at all: a typo, so it is not counted as a guess
        if (!preg_match('/^\d{4}$/', $pin)) {
            return $answer('invalid');
        }

        $pdo = Database::getConnection();
        $pdo->beginTransaction();

        try {
            // FOR UPDATE: several guesses sent at the same moment are handled one after another
            $stmt = $pdo->prepare(
                'SELECT payment_pin_hash, pin_failed_attempts, pin_locked_until,
                        (pin_locked_until IS NOT NULL AND pin_locked_until > NOW()) AS is_locked,
                        GREATEST(1, CEIL(TIMESTAMPDIFF(SECOND, NOW(), pin_locked_until) / 60)) AS minutes_left
                 FROM users WHERE id = :id FOR UPDATE'
            );
            $stmt->execute([':id' => $userId]);
            $row = $stmt->fetch();

            if (!$row || $row['payment_pin_hash'] === null) {
                $pdo->rollBack();
                return $answer('not_set');
            }

            if ((int) $row['is_locked'] === 1) {
                $pdo->rollBack();
                return $answer('locked', 0, (int) $row['minutes_left']);
            }

            if (password_verify(self::derive($userId, $pin), $row['payment_pin_hash'])) {
                if ((int) $row['pin_failed_attempts'] > 0 || $row['pin_locked_until'] !== null) {
                    $pdo->prepare('UPDATE users SET pin_failed_attempts = 0, pin_locked_until = NULL WHERE id = :id')
                        ->execute([':id' => $userId]);
                }
                $pdo->commit();
                return $answer('ok');
            }

            $failed = (int) $row['pin_failed_attempts'] + 1;

            if ($failed >= self::MAX_ATTEMPTS) {
                $pdo->prepare(
                    'UPDATE users SET pin_failed_attempts = 0,
                            pin_locked_until = DATE_ADD(NOW(), INTERVAL ' . self::LOCK_MINUTES . ' MINUTE)
                     WHERE id = :id'
                )->execute([':id' => $userId]);
                $pdo->commit();
                return $answer('locked', 0, self::LOCK_MINUTES);
            }

            $pdo->prepare('UPDATE users SET pin_failed_attempts = :failed WHERE id = :id')
                ->execute([':failed' => $failed, ':id' => $userId]);
            $pdo->commit();

            return $answer('wrong', self::MAX_ATTEMPTS - $failed);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('PIN check failed: ' . $e->getMessage());
            throw $e;
        }
    }

    // Security email: "your payment PIN was created / changed"
    public static function notifyChanged(array $user, bool $isNew): void
    {
        try {
            $what = $isNew ? 'created' : 'changed';
            $when = date('j F Y, g:i A');

            $text = "Hi {$user['full_name']},\n\n"
                . 'Your ' . APP_NAME . " payment PIN was {$what} on {$when}.\n\n"
                . 'If this was you, no action is needed. If it was not you, change your account password straight away and contact support.';

            $html = '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;padding:20px;color:#0f172a">'
                . '<h2 style="margin:0 0 12px">Your payment PIN was ' . e($what) . '</h2>'
                . '<p>Hi ' . e($user['full_name']) . ',</p>'
                . '<p>Your ' . e(APP_NAME) . ' payment PIN was ' . e($what) . ' on ' . e($when) . '.</p>'
                . '<p>If this was you, no action is needed. If it was not you, change your account password straight away and contact support.</p>'
                . '</div>';

            Mailer::send($user['email'], $user['full_name'], 'Your payment PIN was ' . $what, $html, $text);
        } catch (Throwable $e) {
            error_log('PIN notice failed: ' . $e->getMessage());
        }
    }
}