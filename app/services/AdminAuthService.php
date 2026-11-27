<?php
// Admin login: same idea as customer login, but stricter.

class AdminAuthService
{
    private const WINDOW_SECONDS      = 900; // last 15 minutes
    private const MAX_FAILS_PER_EMAIL = 5;
    private const MAX_FAILS_PER_IP    = 10;

    // Returns ['ok' => bool, 'error' => string|null, 'admin_id' => int|null]
    public static function attempt(string $email, string $password, string $ip): array
    {
        if (self::isBlocked($email, $ip)) {
            return self::fail('Too many failed attempts. Please wait 15 minutes and try again.');
        }

        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare('SELECT id, password_hash, status FROM admins WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        $admin = $stmt->fetch();

        if ($admin) {
            $valid = password_verify($password, $admin['password_hash']);
        } else {
            // Unknown email: do the same slow work so timing reveals nothing
            password_hash($password, PASSWORD_DEFAULT);
            $valid = false;
        }

        // Wrong password, unknown email and disabled account all look identical from outside
        if (!$valid || $admin['status'] !== 'active') {
            self::record($email, $ip, false);
            return self::fail('Incorrect email or password.');
        }

        self::record($email, $ip, true);
        self::clearFailures($email);

        $pdo->prepare('UPDATE admins SET last_login_at = NOW() WHERE id = :id')
            ->execute([':id' => $admin['id']]);

        if (password_needs_rehash($admin['password_hash'], PASSWORD_DEFAULT)) {
            $pdo->prepare('UPDATE admins SET password_hash = :hash WHERE id = :id')
                ->execute([':hash' => password_hash($password, PASSWORD_DEFAULT), ':id' => $admin['id']]);
        }

        return ['ok' => true, 'error' => null, 'admin_id' => (int) $admin['id']];
    }

    private static function fail(string $message): array
    {
        return ['ok' => false, 'error' => $message, 'admin_id' => null];
    }

    private static function isBlocked(string $email, string $ip): bool
    {
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM login_attempts
             WHERE account_type = 'admin' AND identifier = :identifier AND was_successful = 0
               AND attempted_at > DATE_SUB(NOW(), INTERVAL " . self::WINDOW_SECONDS . " SECOND)"
        );
        $stmt->execute([':identifier' => $email]);
        if ((int) $stmt->fetchColumn() >= self::MAX_FAILS_PER_EMAIL) {
            return true;
        }

        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM login_attempts
             WHERE account_type = 'admin' AND ip_address = :ip AND was_successful = 0
               AND attempted_at > DATE_SUB(NOW(), INTERVAL " . self::WINDOW_SECONDS . " SECOND)"
        );
        $stmt->execute([':ip' => $ip]);

        return (int) $stmt->fetchColumn() >= self::MAX_FAILS_PER_IP;
    }

    private static function record(string $email, string $ip, bool $success): void
    {
        $stmt = Database::getConnection()->prepare(
            "INSERT INTO login_attempts (account_type, identifier, ip_address, was_successful)
             VALUES ('admin', :identifier, :ip, :success)"
        );
        $stmt->execute([':identifier' => $email, ':ip' => $ip, ':success' => $success ? 1 : 0]);
    }

    private static function clearFailures(string $email): void
    {
        $stmt = Database::getConnection()->prepare(
            "DELETE FROM login_attempts
             WHERE account_type = 'admin' AND identifier = :identifier AND was_successful = 0"
        );
        $stmt->execute([':identifier' => $email]);
    }
}