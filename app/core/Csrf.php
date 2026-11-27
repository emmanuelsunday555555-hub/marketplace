<?php
// CSRF protection: every form carries a secret token that the server checks.

class Csrf
{
    private const KEY = '_csrf_token';

    // Returns this session's token (creates it if needed)
    public static function token(): string
    {
        if (empty($_SESSION[self::KEY])) {
            $_SESSION[self::KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::KEY];
    }

    // Prints the hidden input to place inside every POST form
    public static function field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . e(self::token()) . '">';
    }

    // Safe comparison of a submitted token against the stored one
    public static function verify($token): bool
    {
        $stored = $_SESSION[self::KEY] ?? '';

        if (!is_string($token) || $token === '' || $stored === '') {
            return false;
        }
        return hash_equals($stored, $token);
    }

    // Checks the token from a form field or an X-CSRF-Token header (for JavaScript requests)
    public static function verifyRequest(): bool
    {
        $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        return self::verify($token);
    }

    // Stops the request immediately if the token is missing or wrong
    public static function requireValid(): void
    {
        if (!self::verifyRequest()) {
            http_response_code(419);
            exit('Your session expired or the request was invalid. Please go back, refresh the page and try again.');
        }
    }
}