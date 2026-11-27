<?php
// "Who is the logged-in ADMIN?" Works only inside the admin session.
// Same rule as customers: the browser is never trusted, the database decides.

class AdminAuth
{
    private static ?array $admin = null;
    private static bool $loaded = false;

    // Call right after the admin's password was verified.
    // (This is also the one place where a 2FA step can be added later.)
    public static function login(int $adminId): void
    {
        Session::regenerate(); // brand-new session ID: blocks session fixation

        $_SESSION['admin_id']           = $adminId;
        $_SESSION['admin_logged_in_at'] = time();

        self::$admin  = null;
        self::$loaded = false;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        Session::regenerate();

        self::$admin  = null;
        self::$loaded = true;
    }

    // The logged-in admin (fresh from the database once per request), or null
    public static function admin(): ?array
    {
        if (self::$loaded) {
            return self::$admin;
        }
        self::$loaded = true;

        $id = (int) ($_SESSION['admin_id'] ?? 0);
        if ($id < 1) {
            return null;
        }

        $stmt = Database::getConnection()->prepare(
            'SELECT id, full_name, email, role, status, password_changed_at
             FROM admins WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $admin = $stmt->fetch();

        // Disabled or removed while logged in: out immediately
        if (!$admin || $admin['status'] !== 'active') {
            self::logout();
            return null;
        }

        // Password changed after this session started: out
        if ($admin['password_changed_at'] !== null) {
            $changedAt  = strtotime((string) $admin['password_changed_at']);
            $loggedInAt = (int) ($_SESSION['admin_logged_in_at'] ?? 0);

            if ($changedAt !== false && $changedAt > $loggedInAt) {
                self::logout();
                return null;
            }
        }

        self::$admin = $admin;
        return self::$admin;
    }

    public static function check(): bool
    {
        return self::admin() !== null;
    }

    public static function id(): ?int
    {
        $admin = self::admin();
        return $admin ? (int) $admin['id'] : null;
    }

    // Top of every admin page
    public static function requireLogin(): void
    {
        if (!self::check()) {
            flash_set('info', 'Please log in to continue.');
            redirect('admin/login.php');
        }
    }

    // For pages only some roles may use, e.g. AdminAuth::requireRole(['super_admin', 'admin'])
    public static function requireRole(array $allowedRoles): void
    {
        self::requireLogin();

        $admin = self::admin();
        if (!$admin || !in_array($admin['role'], $allowedRoles, true)) {
            http_response_code(403);
            exit('You do not have permission to view this page.');
        }
    }
}