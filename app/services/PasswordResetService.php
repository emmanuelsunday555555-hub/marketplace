<?php
// Forgot-password flow: create a reset link, check it, and set the new password.

class PasswordResetService
{
    private const TOKEN_TTL_MINUTES = 60; // reset links last 1 hour

    // Called when someone submits the "forgot password" form.
    // It never reveals whether the email has an account: the caller shows the same message either way.
    public static function requestReset(string $email, string $ip): void
    {
        // Limits apply silently, so the response never changes
        if (
            RateLimiter::tooMany('reset_request_ip', $ip, 10, 3600)
            || RateLimiter::tooMany('reset_request_email', $email, 3, 3600)
        ) {
            return;
        }
        RateLimiter::hit('reset_request_ip', $ip);
        RateLimiter::hit('reset_request_email', $email);

        try {
            $pdo = Database::getConnection();

            $stmt = $pdo->prepare("SELECT id, full_name, email FROM users WHERE email = :email AND status = 'active' LIMIT 1");
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if (!$user) {
                return; // no account: do nothing (and say nothing)
            }

            // Older unused reset links stop working
            $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = :user_id AND used_at IS NULL')
                ->execute([':user_id' => $user['id']]);

            // Random token: the email gets the raw token, the database keeps only its hash
            $rawToken = bin2hex(random_bytes(32));

            $pdo->prepare(
                'INSERT INTO password_resets (user_id, token_hash, ip_address, expires_at)
                 VALUES (:user_id, :token_hash, :ip, DATE_ADD(NOW(), INTERVAL ' . self::TOKEN_TTL_MINUTES . ' MINUTE))'
            )->execute([
                ':user_id'    => $user['id'],
                ':token_hash' => hash('sha256', $rawToken),
                ':ip'         => $ip,
            ]);

            $link = url('reset-password.php?token=' . $rawToken);
            $mins = self::TOKEN_TTL_MINUTES;

            $text = "Hi {$user['full_name']},\n\n"
                . "We received a request to reset your " . APP_NAME . " password. Open this link to choose a new one:\n\n"
                . $link . "\n\n"
                . "This link expires in {$mins} minutes and can only be used once. "
                . "If you did not ask for this, ignore this email: your password will stay the same.";

            $html = '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;padding:20px;color:#0f172a">'
                . '<h2 style="margin:0 0 12px">Reset your password</h2>'
                . '<p>Hi ' . e($user['full_name']) . ',</p>'
                . '<p>We received a request to reset your ' . e(APP_NAME) . ' password.</p>'
                . '<p><a href="' . e($link) . '" style="display:inline-block;background:#4f46e5;color:#ffffff;'
                . 'padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:bold">Choose a new password</a></p>'
                . '<p style="color:#64748b;font-size:14px">This link expires in ' . $mins . ' minutes and can only be used once. '
                . 'If the button does not work, copy this address into your browser:<br>' . e($link) . '</p>'
                . '<p style="color:#64748b;font-size:14px">If you did not ask for this, ignore this email: your password will stay the same.</p>'
                . '</div>';

            Mailer::send($user['email'], $user['full_name'], 'Reset your password', $html, $text);
        } catch (Throwable $e) {
            error_log('Password reset request failed: ' . $e->getMessage());
        }
    }

    // Is this token real, unused and not expired? Returns ['user_id', 'email'] or null. Changes nothing.
    public static function findValidToken(string $rawToken): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            return null;
        }

        $stmt = Database::getConnection()->prepare(
            "SELECT pr.user_id, u.email
             FROM password_resets pr
             JOIN users u ON u.id = pr.user_id
             WHERE pr.token_hash = :token_hash
               AND pr.used_at IS NULL
               AND pr.expires_at > NOW()
               AND u.status = 'active'
             LIMIT 1"
        );
        $stmt->execute([':token_hash' => hash('sha256', $rawToken)]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    // Sets the new password. Returns ['ok' => bool, 'reason' => '' | 'invalid' | 'same'].
    public static function resetPassword(string $rawToken, string $newPassword): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            return ['ok' => false, 'reason' => 'invalid'];
        }

        // Hashing is slow on purpose, so do it BEFORE locking database rows
        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

        $pdo = Database::getConnection();
        $pdo->beginTransaction();

        try {
            // FOR UPDATE locks the row, so two simultaneous clicks cannot both use the link
            $stmt = $pdo->prepare(
                "SELECT pr.user_id, u.email, u.full_name, u.password_hash
                 FROM password_resets pr
                 JOIN users u ON u.id = pr.user_id
                 WHERE pr.token_hash = :token_hash
                   AND pr.used_at IS NULL
                   AND pr.expires_at > NOW()
                   AND u.status = 'active'
                 FOR UPDATE"
            );
            $stmt->execute([':token_hash' => hash('sha256', $rawToken)]);
            $row = $stmt->fetch();

            if (!$row) {
                $pdo->rollBack();
                return ['ok' => false, 'reason' => 'invalid'];
            }

            if (password_verify($newPassword, $row['password_hash'])) {
                $pdo->rollBack();
                return ['ok' => false, 'reason' => 'same'];
            }

            // New password, and the moment it changed (this ends every older login session)
            $pdo->prepare('UPDATE users SET password_hash = :hash, password_changed_at = NOW() WHERE id = :id')
                ->execute([':hash' => $newHash, ':id' => $row['user_id']]);

            // Every outstanding reset link for this account is now dead
            $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = :user_id AND used_at IS NULL')
                ->execute([':user_id' => $row['user_id']]);

            // The owner proved they control the email, so lift any failed-login lockout
            $pdo->prepare("DELETE FROM login_attempts WHERE account_type = 'customer' AND identifier = :email")
                ->execute([':email' => $row['email']]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Password reset failed: ' . $e->getMessage());
            return ['ok' => false, 'reason' => 'invalid'];
        }

        self::sendChangedNotice($row['email'], $row['full_name']);

        return ['ok' => true, 'reason' => ''];
    }

    // "Your password was changed" security email
    private static function sendChangedNotice(string $email, string $fullName): void
    {
        try {
            $when = date('j F Y, g:i A');

            $text = "Hi {$fullName},\n\n"
                . "Your " . APP_NAME . " password was changed on {$when}.\n\n"
                . "If this was you, no action is needed. If it was not you, reset your password again straight away and contact support.";

            $html = '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;padding:20px;color:#0f172a">'
                . '<h2 style="margin:0 0 12px">Your password was changed</h2>'
                . '<p>Hi ' . e($fullName) . ',</p>'
                . '<p>Your ' . e(APP_NAME) . ' password was changed on ' . e($when) . '.</p>'
                . '<p>If this was you, no action is needed. If it was not you, reset your password again straight away and contact support.</p>'
                . '</div>';

            Mailer::send($email, $fullName, 'Your password was changed', $html, $text);
        } catch (Throwable $e) {
            error_log('Password changed notice failed: ' . $e->getMessage());
        }
    }
}