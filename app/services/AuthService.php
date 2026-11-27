<?php
// Customer login: checks the password and protects against brute-force guessing.

class AuthService
{
    private const WINDOW_SECONDS      = 900; // look at the last 15 minutes
    private const MAX_FAILS_PER_EMAIL = 10;  // wrong passwords allowed per email in that window
    private const MAX_FAILS_PER_IP    = 20;  // wrong passwords allowed per connection in that window

    // Returns ['ok' => bool, 'error' => string|null, 'user_id' => int|null]
    public static function attempt(string $email, string $password, string $ip): array
    {
        if (self::isBlocked($email, $ip)) {
            return self::fail('Too many failed attempts. Please wait 15 minutes and try again.');
        }

        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare('SELECT id, password_hash, status FROM users WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        // Deleted accounts behave exactly like accounts that never existed
        if ($user && $user['status'] === 'deleted') {
            $user = false;
        }

        if ($user) {
            $valid = password_verify($password, $user['password_hash']);
        } else {
            // No such account: still spend the same time, so response speed never reveals who has an account
            password_hash($password, PASSWORD_DEFAULT);
            $valid = false;
        }

        if (!$valid) {
            self::record($email, $ip, false);
            return self::fail('Incorrect email or password.');
        }

        // Correct password, but the account is switched off
        if ($user['status'] !== 'active') {
            return self::fail('This account is not active. Please contact support.');
        }

        // Success
        self::record($email, $ip, true);
        self::clearFailures($email);

        $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id')
            ->execute([':id' => $user['id']]);

        // Upgrade old password hashes automatically if our hashing settings get stronger later
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id')
                ->execute([':hash' => password_hash($password, PASSWORD_DEFAULT), ':id' => $user['id']]);
        }

        return ['ok' => true, 'error' => null, 'user_id' => (int) $user['id']];
    }

    private static function fail(string $message): array
    {
        return ['ok' => false, 'error' => $message, 'user_id' => null];
    }

    // Too many recent wrong passwords for this email OR from this connection?
    private static function isBlocked(string $email, string $ip): bool
    {
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM login_attempts
             WHERE account_type = 'customer' AND identifier = :identifier AND was_successful = 0
               AND attempted_at > DATE_SUB(NOW(), INTERVAL " . self::WINDOW_SECONDS . " SECOND)"
        );
        $stmt->execute([':identifier' => $email]);
        if ((int) $stmt->fetchColumn() >= self::MAX_FAILS_PER_EMAIL) {
            return true;
        }

        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM login_attempts
             WHERE account_type = 'customer' AND ip_address = :ip AND was_successful = 0
               AND attempted_at > DATE_SUB(NOW(), INTERVAL " . self::WINDOW_SECONDS . " SECOND)"
        );
        $stmt->execute([':ip' => $ip]);

        return (int) $stmt->fetchColumn() >= self::MAX_FAILS_PER_IP;
    }

    private static function record(string $email, string $ip, bool $success): void
    {
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare(
            "INSERT INTO login_attempts (account_type, identifier, ip_address, was_successful)
             VALUES ('customer', :identifier, :ip, :success)"
        );
        $stmt->execute([':identifier' => $email, ':ip' => $ip, ':success' => $success ? 1 : 0]);

        // Housekeeping: now and then, delete records older than 7 days
        if (random_int(1, 50) === 1) {
            $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 7 DAY)');
        }
    }

    // After a successful login the person's failed-attempt counter starts fresh
    private static function clearFailures(string $email): void
    {
        $stmt = Database::getConnection()->prepare(
            "DELETE FROM login_attempts
             WHERE account_type = 'customer' AND identifier = :identifier AND was_successful = 0"
        );
        $stmt->execute([':identifier' => $email]);
    }
}