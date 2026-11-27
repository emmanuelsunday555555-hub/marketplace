<?php
// "Forgot payment PIN": an emailed one-time link that, together with being logged in and knowing the
// account password, lets the customer choose a new PIN. Needs PinService to be loaded as well.

class PinResetService
{
    private const TTL_MINUTES = 30;

    // Emails a reset link to the logged-in customer. Returns ['ok' => bool, 'message' => string]
    public static function request(array $user, string $ip): array
    {
        $userId = (int) $user['id'];

        if (
            RateLimiter::tooMany('pin_reset_user', (string) $userId, 3, 3600)
            || RateLimiter::tooMany('pin_reset_ip', $ip, 10, 3600)
        ) {
            return ['ok' => false, 'message' => 'Too many requests. Please try again later.'];
        }

        RateLimiter::hit('pin_reset_user', (string) $userId);
        RateLimiter::hit('pin_reset_ip', $ip);

        try {
            $pdo = Database::getConnection();

            // Any older unused link stops working
            $pdo->prepare('UPDATE payment_pin_resets SET used_at = NOW() WHERE user_id = :user_id AND used_at IS NULL')
                ->execute([':user_id' => $userId]);

            $rawToken = bin2hex(random_bytes(32)); // the email gets this; the database keeps only its hash

            $pdo->prepare(
                'INSERT INTO payment_pin_resets (user_id, token_hash, ip_address, expires_at)
                 VALUES (:user_id, :token_hash, :ip, DATE_ADD(NOW(), INTERVAL ' . self::TTL_MINUTES . ' MINUTE))'
            )->execute([
                ':user_id'    => $userId,
                ':token_hash' => hash('sha256', $rawToken),
                ':ip'         => $ip,
            ]);

            $link = url('reset-pin.php?token=' . $rawToken);
            $mins = self::TTL_MINUTES;

            $text = "Hi {$user['full_name']},\n\n"
                . 'We received a request to reset your ' . APP_NAME . " payment PIN. While logged in to your account, open this link:\n\n"
                . $link . "\n\n"
                . "It expires in {$mins} minutes and can be used once. You will also need your account password. "
                . 'If you did not ask for this, ignore this email and consider changing your account password.';

            $html = '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;padding:20px;color:#0f172a">'
                . '<h2 style="margin:0 0 12px">Reset your payment PIN</h2>'
                . '<p>Hi ' . e($user['full_name']) . ',</p>'
                . '<p>We received a request to reset your ' . e(APP_NAME) . ' payment PIN. While logged in to your account, use the button below.</p>'
                . '<p><a href="' . e($link) . '" style="display:inline-block;background:#4f46e5;color:#ffffff;'
                . 'padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:bold">Choose a new PIN</a></p>'
                . '<p style="color:#64748b;font-size:14px">It expires in ' . $mins . ' minutes and can be used once. You will also need your account password. '
                . 'If the button does not work, copy this address into your browser:<br>' . e($link) . '</p>'
                . '<p style="color:#64748b;font-size:14px">If you did not ask for this, ignore this email and consider changing your account password.</p>'
                . '</div>';

            Mailer::send($user['email'], $user['full_name'], 'Reset your payment PIN', $html, $text);

            return ['ok' => true, 'message' => 'We sent a reset link to ' . VerificationService_mask($user['email']) . '. It works for ' . $mins . ' minutes.'];
        } catch (Throwable $e) {
            error_log('PIN reset request failed: ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Something went wrong on our side. Please try again.'];
        }
    }

    // Is this link real, unused, not expired, and issued to THIS customer? Changes nothing.
    public static function isValid(string $rawToken, int $userId): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            return false;
        }

        $stmt = Database::getConnection()->prepare(
            'SELECT 1 FROM payment_pin_resets
             WHERE token_hash = :token_hash AND user_id = :user_id AND used_at IS NULL AND expires_at > NOW()
             LIMIT 1'
        );
        $stmt->execute([':token_hash' => hash('sha256', $rawToken), ':user_id' => $userId]);

        return (bool) $stmt->fetchColumn();
    }

    // Sets the new PIN and uses up the link in ONE all-or-nothing step. Returns true on success.
    public static function complete(string $rawToken, int $userId, string $newPin): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            return false;
        }

        $pdo = Database::getConnection();
        $pdo->beginTransaction();

        try {
            // FOR UPDATE: two simultaneous clicks cannot both use the link
            $stmt = $pdo->prepare(
                'SELECT id FROM payment_pin_resets
                 WHERE token_hash = :token_hash AND user_id = :user_id AND used_at IS NULL AND expires_at > NOW()
                 FOR UPDATE'
            );
            $stmt->execute([':token_hash' => hash('sha256', $rawToken), ':user_id' => $userId]);

            if (!$stmt->fetchColumn()) {
                $pdo->rollBack();
                return false;
            }

            PinService::setPin($userId, $newPin); // also clears any lockout

            $pdo->prepare('UPDATE payment_pin_resets SET used_at = NOW() WHERE user_id = :user_id AND used_at IS NULL')
                ->execute([':user_id' => $userId]);

            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('PIN reset failed: ' . $e->getMessage());
            return false;
        }
    }
}

// j***@gmail.com (a tiny helper so the message does not show the whole address)
function VerificationService_mask(string $email): string
{
    $parts = explode('@', $email, 2);

    if (count($parts) !== 2) {
        return 'your email';
    }
    return mb_substr($parts[0], 0, 1, 'UTF-8') . '***@' . $parts[1];
}