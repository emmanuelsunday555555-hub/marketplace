<?php
// Answers one question: "who is logged in?"
// The answer ALWAYS comes from the server session and the database, never from the browser.

class Auth
{
    private static ?array $user = null;
    private static bool $loaded = false;

    // Call right after a correct password. $remember = "keep me logged in" on this device.
    public static function login(int $userId, bool $remember = false): void
    {
        Session::regenerate(); // brand-new session ID: blocks session fixation

        $_SESSION['user_id']      = $userId;
        $_SESSION['logged_in_at'] = time();

        self::$user   = null;
        self::$loaded = false;

        if ($remember) {
            try {
                RememberMe::issue($userId);
            } catch (Throwable $e) {
                error_log('Could not create remember-me token: ' . $e->getMessage());
            }
        }
    }

    public static function logout(): void
    {
        RememberMe::forget(); // this device's "keep me logged in" ends too

        $_SESSION = [];
        Session::regenerate(); // old session ID is deleted on the server

        self::$user   = null;
        self::$loaded = true;
    }

    // The logged-in customer (fresh from the database, once per request), or null
    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;

        $id = (int) ($_SESSION['user_id'] ?? 0);

        // No session login? Maybe this device asked to be remembered.
        if ($id < 1) {
            $rememberedId = RememberMe::resume();

            if ($rememberedId === null) {
                return null;
            }

            Session::regenerate();
            $_SESSION['user_id']      = $rememberedId;
            $_SESSION['logged_in_at'] = time();
            $id = $rememberedId;
        }

        $stmt = Database::getConnection()->prepare(
            'SELECT id, full_name, email, phone, email_verified_at, status, tutorial_completed,
                    password_changed_at, created_at
             FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $user = $stmt->fetch();

        // Account deleted or disabled while logged in: end the session immediately
        if (!$user || $user['status'] !== 'active') {
            self::logout();
            return null;
        }

        // Password changed AFTER this session started (for example a reset on another device): end it
        if ($user['password_changed_at'] !== null) {
            $changedAt  = strtotime((string) $user['password_changed_at']);
            $loggedInAt = (int) ($_SESSION['logged_in_at'] ?? 0);

            if ($changedAt !== false && $changedAt > $loggedInAt) {
                self::logout();
                return null;
            }
        }

        self::$user = $user;
        return self::$user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user ? (int) $user['id'] : null;
    }

    public static function isVerified(): bool
    {
        $user = self::user();
        return $user !== null && $user['email_verified_at'] !== null;
    }

    // Put this at the top of every page that needs a logged-in customer
    public static function requireLogin(): void
    {
        if (!self::check()) {
            flash_set('info', 'Please log in to continue.');
            redirect('login.php');
        }
    }
}