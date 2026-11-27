<?php
// "Keep me logged in" using a selector + validator pair.
// The browser holds both; the database holds only a HASH of the validator.

class RememberMe
{
    private const COOKIE_NAME   = 'mp_remember';
    private const LIFETIME_DAYS = 30;
    private const MAX_DEVICES   = 5; // newest 5 devices per account

    // Create a token for this device and set the cookie. Call after a successful login.
    public static function issue(int $userId): void
    {
        $pdo = Database::getConnection();

        $selector  = bin2hex(random_bytes(12)); // 24 characters, finds the record
        $validator = bin2hex(random_bytes(32)); // 64 characters, the secret
        $userAgent = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255, 'UTF-8');

        $pdo->prepare(
            'INSERT INTO remember_tokens (user_id, selector, validator_hash, user_agent, expires_at)
             VALUES (:user_id, :selector, :validator_hash, :user_agent,
                     DATE_ADD(NOW(), INTERVAL ' . self::LIFETIME_DAYS . ' DAY))'
        )->execute([
            ':user_id'        => $userId,
            ':selector'       => $selector,
            ':validator_hash' => hash('sha256', $validator),
            ':user_agent'     => $userAgent !== '' ? $userAgent : null,
        ]);

        // Keep only the newest few devices for this account
        $pdo->prepare(
            'DELETE FROM remember_tokens
             WHERE user_id = :user_id
               AND id NOT IN (
                   SELECT id FROM (
                       SELECT id FROM remember_tokens WHERE user_id = :user_id_again
                       ORDER BY id DESC LIMIT ' . self::MAX_DEVICES . '
                   ) AS newest
               )'
        )->execute([':user_id' => $userId, ':user_id_again' => $userId]);

        // Housekeeping: now and then, delete expired tokens
        if (random_int(1, 50) === 1) {
            $pdo->exec('DELETE FROM remember_tokens WHERE expires_at < NOW()');
        }

        self::setCookie($selector . ':' . $validator, time() + self::LIFETIME_DAYS * 86400);
    }

    // Is there a valid remember cookie? Returns the user ID to log in, or null.
    public static function resume(): ?int
    {
        $cookie = $_COOKIE[self::COOKIE_NAME] ?? '';

        if ($cookie === '') {
            return null;
        }

        if (!is_string($cookie) || !preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $cookie, $m)) {
            self::clearCookie(); // junk cookie
            return null;
        }

        $selector  = $m[1];
        $validator = $m[2];

        $stmt = Database::getConnection()->prepare(
            'SELECT rt.id, rt.validator_hash, rt.created_at, (rt.expires_at < NOW()) AS is_expired,
                    rt.user_id, u.status, u.password_changed_at
             FROM remember_tokens rt
             JOIN users u ON u.id = rt.user_id
             WHERE rt.selector = :selector
             LIMIT 1'
        );
        $stmt->execute([':selector' => $selector]);
        $row = $stmt->fetch();

        if (!$row) {
            self::clearCookie();
            return null;
        }

        // Wrong secret for a real selector: someone is guessing or forging. Destroy that token.
        if (!hash_equals($row['validator_hash'], hash('sha256', $validator))) {
            self::deleteById((int) $row['id']);
            self::clearCookie();
            return null;
        }

        $passwordChangedAfterIssue = $row['password_changed_at'] !== null
            && strtotime((string) $row['password_changed_at']) > strtotime((string) $row['created_at']);

        if ((int) $row['is_expired'] === 1 || $row['status'] !== 'active' || $passwordChangedAfterIssue) {
            self::deleteById((int) $row['id']);
            self::clearCookie();
            return null;
        }

        Database::getConnection()
            ->prepare('UPDATE remember_tokens SET last_used_at = NOW() WHERE id = :id')
            ->execute([':id' => $row['id']]);

        return (int) $row['user_id'];
    }

    // Log out THIS device: delete its token and cookie
    public static function forget(): void
    {
        $cookie = $_COOKIE[self::COOKIE_NAME] ?? '';

        if (is_string($cookie) && preg_match('/^([a-f0-9]{24}):[a-f0-9]{64}$/', $cookie, $m)) {
            try {
                Database::getConnection()
                    ->prepare('DELETE FROM remember_tokens WHERE selector = :selector')
                    ->execute([':selector' => $m[1]]);
            } catch (Throwable $e) {
                error_log('Could not delete remember token: ' . $e->getMessage());
            }
        }

        self::clearCookie();
    }

    private static function deleteById(int $id): void
    {
        Database::getConnection()
            ->prepare('DELETE FROM remember_tokens WHERE id = :id')
            ->execute([':id' => $id]);
    }

    private static function setCookie(string $value, int $expires): void
    {
        if (headers_sent()) {
            return;
        }

        setcookie(self::COOKIE_NAME, $value, [
            'expires'  => $expires,
            'path'     => '/',
            'secure'   => Session::isHttps(), // HTTPS-only on the live site
            'httponly' => true,               // JavaScript cannot read it
            'samesite' => 'Lax',
        ]);
    }

    private static function clearCookie(): void
    {
        unset($_COOKIE[self::COOKIE_NAME]);
        self::setCookie('', time() - 3600);
    }
}