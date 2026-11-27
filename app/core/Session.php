<?php
// Starts and manages sessions securely.
// There are two separate "worlds": the customer site and the admin area.
// Each has its own cookie name, its own time limits and its own data.

class Session
{
    private const SETTINGS = [
        'customer' => ['name' => 'mp_session',       'idle' => 1800, 'absolute' => 28800], // 30 min idle, 8 h max
        'admin'    => ['name' => 'mp_admin_session', 'idle' => 900,  'absolute' => 14400], // 15 min idle, 4 h max
    ];

    private static string $context = 'customer';

    public static function start(string $context = 'customer'): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        self::$context = isset(self::SETTINGS[$context]) ? $context : 'customer';

        self::begin();

        $now      = time();
        $settings = self::SETTINGS[self::$context];

        // End sessions that were idle too long or lived too long
        if (isset($_SESSION['_last_activity'], $_SESSION['_created_at'])) {
            $idle = $now - $_SESSION['_last_activity'];
            $age  = $now - $_SESSION['_created_at'];

            if ($idle > $settings['idle'] || $age > $settings['absolute']) {
                self::destroy();
                self::begin();
            }
        }

        if (!isset($_SESSION['_created_at'])) {
            $_SESSION['_created_at'] = $now;
        }
        $_SESSION['_last_activity'] = $now;
    }

    // The admin cookie is only sent by the browser to pages under /admin
    private static function cookiePath(): string
    {
        if (self::$context === 'admin') {
            return rtrim((string) parse_url(APP_URL, PHP_URL_PATH), '/') . '/admin';
        }
        return '/';
    }

    // Opens the session with safe cookie settings
    private static function begin(): void
    {
        ini_set('session.use_strict_mode', '1');  // refuse session IDs the server did not create
        ini_set('session.use_only_cookies', '1'); // never accept session IDs from the URL
        ini_set('session.use_trans_sid', '0');

        session_name(self::SETTINGS[self::$context]['name']);
        session_set_cookie_params([
            'lifetime' => 0,                 // cookie dies when the browser closes
            'path'     => self::cookiePath(),
            'domain'   => '',
            'secure'   => self::isHttps(),   // HTTPS-only on the live site
            'httponly' => true,              // JavaScript cannot read it
            'samesite' => 'Lax',             // blocks most cross-site request attacks
        ]);

        session_start();
    }

    // Call this right after login/logout or any privilege change
    public static function regenerate(): void
    {
        session_regenerate_id(true); // new ID, old one is deleted
    }

    public static function destroy(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') == 443);
    }

    public static function get(string $key, $default = null)
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }
}