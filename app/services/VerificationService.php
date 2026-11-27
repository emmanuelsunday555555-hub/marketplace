<?php
// Creates, sends and checks email verification links.

class VerificationService
{
    // Makes a new random token, stores only its HASH, returns the raw token for the email link
    private static function createToken(int $userId, string $email): string
    {
        $pdo = Database::getConnection();

        // Any older unused links stop working
        $pdo->prepare('UPDATE email_verifications SET used_at = NOW() WHERE user_id = :user_id AND used_at IS NULL')
            ->execute([':user_id' => $userId]);

        $rawToken = bin2hex(random_bytes(32));

        $stmt = $pdo->prepare(
            'INSERT INTO email_verifications (user_id, email, token_hash, expires_at)
             VALUES (:user_id, :email, :token_hash, DATE_ADD(NOW(), INTERVAL ' . (int) VERIFY_TOKEN_TTL_MINUTES . ' MINUTE))'
        );
        $stmt->execute([
            ':user_id'    => $userId,
            ':email'      => $email,
            ':token_hash' => hash('sha256', $rawToken),
        ]);

        return $rawToken;
    }

    // Creates a link and emails it. Returns true if the email was handed over successfully.
    public static function send(int $userId, string $fullName, string $email): bool
    {
        try {
            $rawToken = self::createToken($userId, $email);
            $link     = url('verify-email.php?token=' . $rawToken);

            // Starts the 60-second cooldown for "resend"
            RateLimiter::hit('verify_resend_cooldown', (string) $userId);

            $hours = (int) (VERIFY_TOKEN_TTL_MINUTES / 60);

            $text = "Hi {$fullName},\n\n"
                . 'Welcome to ' . APP_NAME . ". Please confirm your email address by opening this link:\n\n"
                . $link . "\n\n"
                . "This link expires in {$hours} hours. If you did not create this account, you can ignore this email.";

            $html = '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;padding:20px;color:#0f172a">'
                . '<h2 style="margin:0 0 12px">Verify your email</h2>'
                . '<p>Hi ' . e($fullName) . ',</p>'
                . '<p>Welcome to ' . e(APP_NAME) . '. Please confirm your email address to activate your account.</p>'
                . '<p><a href="' . e($link) . '" style="display:inline-block;background:#4f46e5;color:#ffffff;'
                . 'padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:bold">Verify my email</a></p>'
                . '<p style="color:#64748b;font-size:14px">This link expires in ' . $hours . ' hours. '
                . 'If the button does not work, copy this address into your browser:<br>' . e($link) . '</p>'
                . '<p style="color:#64748b;font-size:14px">If you did not create this account, you can ignore this email.</p>'
                . '</div>';

            return Mailer::send($email, $fullName, 'Verify your email address', $html, $text);
        } catch (Throwable $e) {
            error_log('Could not send verification email: ' . $e->getMessage());
            return false;
        }
    }

    // "Resend" with protection against spamming. Returns ['ok' => bool, 'message' => string].
    public static function resend(int $userId, string $ip): array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT id, full_name, email, email_verified_at, status FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch();

        if (!$user || $user['status'] !== 'active') {
            return ['ok' => false, 'message' => 'We could not find your account. Please log in or register again.'];
        }

        if ($user['email_verified_at'] !== null) {
            return ['ok' => true, 'message' => 'Your email is already verified.'];
        }

        if (RateLimiter::tooMany('verify_resend_cooldown', (string) $userId, 1, 60)) {
            return ['ok' => false, 'message' => 'Please wait a minute before requesting another email.'];
        }

        if (
            RateLimiter::tooMany('verify_resend_user', (string) $userId, 3, 3600)
            || RateLimiter::tooMany('verify_resend_ip', $ip, 10, 3600)
        ) {
            return ['ok' => false, 'message' => 'Too many requests. Please try again later.'];
        }

        RateLimiter::hit('verify_resend_user', (string) $userId);
        RateLimiter::hit('verify_resend_ip', $ip);

        if (self::send((int) $user['id'], $user['full_name'], $user['email'])) {
            return ['ok' => true, 'message' => 'A new verification email has been sent.'];
        }

        return ['ok' => false, 'message' => 'We could not send the email right now. Please try again shortly.'];
    }

    // Checks a link's token. Returns: 'success', 'already', 'expired' or 'invalid'.
    public static function verify(string $rawToken): string
    {
        // Real tokens are exactly 64 hex characters
        if (!preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            return 'invalid';
        }

        $pdo = Database::getConnection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT ev.id, ev.user_id, ev.email AS token_email, ev.used_at,
                        (ev.expires_at < NOW()) AS is_expired,
                        u.email AS current_email, u.email_verified_at, u.status
                 FROM email_verifications ev
                 JOIN users u ON u.id = ev.user_id
                 WHERE ev.token_hash = :token_hash
                 FOR UPDATE'
            );
            $stmt->execute([':token_hash' => hash('sha256', $rawToken)]);
            $row = $stmt->fetch();

            if (!$row || $row['status'] !== 'active') {
                $pdo->rollBack();
                return 'invalid';
            }

            if ($row['used_at'] !== null) {
                $pdo->rollBack();
                return ($row['email_verified_at'] !== null && $row['current_email'] === $row['token_email'])
                    ? 'already'
                    : 'invalid';
            }

            if ((int) $row['is_expired'] === 1) {
                $pdo->rollBack();
                return 'expired';
            }

            // The link was for an old email address that has since been changed
            if ($row['token_email'] !== $row['current_email']) {
                $pdo->rollBack();
                return 'invalid';
            }

            $pdo->prepare('UPDATE email_verifications SET used_at = NOW() WHERE id = :id')
                ->execute([':id' => $row['id']]);

            $pdo->prepare('UPDATE users SET email_verified_at = NOW() WHERE id = :user_id AND email_verified_at IS NULL')
                ->execute([':user_id' => $row['user_id']]);

            $pdo->commit();
            return 'success';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Email verification failed: ' . $e->getMessage());
            return 'invalid';
        }
    }

    public static function isVerified(int $userId): bool
    {
        $stmt = Database::getConnection()->prepare('SELECT email_verified_at FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $value = $stmt->fetchColumn();

        return $value !== false && $value !== null;
    }

    // j***@gmail.com
    public static function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);

        if (count($parts) !== 2) {
            return '***';
        }
        return mb_substr($parts[0], 0, 1, 'UTF-8') . '***@' . $parts[1];
    }
}