<?php
// Creates ONE safe database connection that the whole site reuses.

class Database
{
    private static ?PDO $pdo = null;

    private function __construct() {}

    public static function getConnection(): PDO
    {
        // Reuse the connection if we already made one
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // errors become exceptions
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // rows come back as arrays
            PDO::ATTR_EMULATE_PREPARES   => false,                  // real prepared statements (blocks SQL injection)
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            $pdo->exec("SET time_zone = '" . DB_TIMEZONE_OFFSET . "'");
        } catch (PDOException $e) {
            // Real details go to the private log only
            error_log('Database connection failed: ' . $e->getMessage());

            // Visitors never see technical details on the live site
            $message = (APP_ENV === 'local')
                ? 'Database connection failed: ' . $e->getMessage()
                : 'Service temporarily unavailable. Please try again later.';

            throw new RuntimeException($message);
        }

        self::$pdo = $pdo;
        return self::$pdo;
    }
}