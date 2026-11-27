<?php
// Limits how often something can be done (resend emails, sign-ups, and later logins, PINs, forms).

class RateLimiter
{
    // True if $identifier has already done $action $max times in the last $seconds
    public static function tooMany(string $action, string $identifier, int $max, int $seconds): bool
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT COUNT(*) FROM rate_limits
             WHERE action = :action AND identifier = :identifier
               AND created_at > DATE_SUB(NOW(), INTERVAL ' . (int) $seconds . ' SECOND)'
        );
        $stmt->execute([':action' => $action, ':identifier' => $identifier]);

        return (int) $stmt->fetchColumn() >= $max;
    }

    // Record that $identifier just did $action
    public static function hit(string $action, string $identifier): void
    {
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare('INSERT INTO rate_limits (action, identifier) VALUES (:action, :identifier)');
        $stmt->execute([':action' => $action, ':identifier' => $identifier]);

        // Housekeeping: now and then, delete records older than a day
        if (random_int(1, 50) === 1) {
            $pdo->exec('DELETE FROM rate_limits WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
        }
    }
}