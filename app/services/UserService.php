<?php
// Everything about customer accounts lives here, so the pages stay small and clean.

class UserService
{
    // Remove spaces, dashes, dots and brackets from a phone number
    public static function normalizePhone(string $phone): string
    {
        return preg_replace('/[\s\-().]/', '', $phone) ?? '';
    }

    public static function emailExists(string $email): bool
    {
        $stmt = Database::getConnection()->prepare('SELECT 1 FROM users WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        return (bool) $stmt->fetchColumn();
    }

    // Password rules, shared by registration, password reset and (later) change-password.
    // Returns errors keyed 'password' / 'password_confirm' (empty array = all good).
    public static function validatePassword(string $password, string $confirm, string $email = ''): array
    {
        $errors = [];

        // bcrypt only uses the first 72 bytes, so we cap it there
        $bytes = strlen($password);
        if ($bytes < PASSWORD_MIN_LENGTH) {
            $errors['password'] = 'Your password must be at least ' . PASSWORD_MIN_LENGTH . ' characters long.';
        } elseif ($bytes > 72) {
            $errors['password'] = 'Your password is too long (maximum 72 characters).';
        } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            $errors['password'] = 'Your password must contain at least one letter and one number.';
        } elseif ($email !== '' && strtolower($password) === strtolower($email)) {
            $errors['password'] = 'Your password cannot be the same as your email.';
        }

        if (!isset($errors['password']) && $password !== $confirm) {
            $errors['password_confirm'] = 'The two passwords do not match.';
        }

        return $errors;
    }

    // Checks every registration field on the SERVER. Returns an array of errors (empty = all good).
    public static function validateRegistration(
        string $fullName,
        string $email,
        string $phone,
        string $password,
        string $confirm,
        bool $acceptedTerms
    ): array {
        $errors = [];

        // Full name
        $nameLength = mb_strlen($fullName, 'UTF-8');
        if ($nameLength < 2 || $nameLength > 120) {
            $errors['full_name'] = 'Please enter your full name (2 to 120 characters).';
        } elseif (!preg_match('/^[\p{L}\p{M}\s.\'’-]+$/u', $fullName)) {
            $errors['full_name'] = 'Your name can only contain letters, spaces, hyphens, apostrophes and dots.';
        }

        // Email
        if ($email === '' || mb_strlen($email, 'UTF-8') > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address.';
        } elseif (self::emailExists($email)) {
            $errors['email'] = 'This email is already registered. Try logging in instead.';
        }

        // Phone (optional, but must be valid if given)
        if ($phone !== '' && !preg_match('/^\+?[0-9]{10,15}$/', $phone)) {
            $errors['phone'] = 'Enter a valid phone number, for example 08012345678 or +2348012345678.';
        }

        // Password and confirmation
        $errors = array_merge($errors, self::validatePassword($password, $confirm, $email));

        // Terms
        if (!$acceptedTerms) {
            $errors['terms'] = 'You must accept the Terms and Privacy Policy to continue.';
        }

        return $errors;
    }

    // Saves a new customer. The password is stored ONLY as a bcrypt hash. Returns the new user ID.
    public static function create(string $fullName, string $email, string $phone, string $password): int
    {
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare(
            'INSERT INTO users (full_name, email, phone, password_hash)
             VALUES (:full_name, :email, :phone, :password_hash)'
        );
        $stmt->execute([
            ':full_name'     => $fullName,
            ':email'         => $email,
            ':phone'         => $phone !== '' ? $phone : null,
            ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ]);

        return (int) $pdo->lastInsertId();
    }
}