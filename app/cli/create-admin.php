<?php
// Creates the FIRST admin account. Run from the command line ONLY (never from a browser):
//   cd C:\xampp\htdocs\marketplace
//   C:\xampp\php\php.exe app\cli\create-admin.php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

define('BASE_PATH', dirname(__DIR__, 2));
require BASE_PATH . '/app/config/config.php';
require BASE_PATH . '/app/core/Database.php';

date_default_timezone_set(APP_TIMEZONE);

function ask(string $label): string
{
    echo $label . ': ';
    $line = fgets(STDIN);
    return $line === false ? '' : trim($line);
}

echo "\n=== Create the first admin account ===\n\n";

$name     = ask('Full name');
$email    = strtolower(ask('Email'));
$password = ask('Password (at least 12 characters, with letters and numbers)');
$confirm  = ask('Confirm password');

$errors = [];

if (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 120) {
    $errors[] = 'Name must be 2 to 120 characters.';
}
if ($email === '' || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'Please enter a valid email address.';
}
if (strlen($password) < 12) {
    $errors[] = 'Password must be at least 12 characters.';
} elseif (strlen($password) > 72) {
    $errors[] = 'Password must be 72 characters or fewer.';
} elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
    $errors[] = 'Password must contain at least one letter and one number.';
}
if ($password !== $confirm) {
    $errors[] = 'The two passwords do not match.';
}

if ($errors) {
    echo "\nNothing was created:\n";
    foreach ($errors as $error) {
        echo ' - ' . $error . "\n";
    }
    exit(1);
}

try {
    $pdo = Database::getConnection();

    $stmt = $pdo->prepare('SELECT 1 FROM admins WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    if ($stmt->fetchColumn()) {
        echo "\nAn admin with that email already exists. Nothing was created.\n";
        exit(1);
    }

    $stmt = $pdo->prepare(
        "INSERT INTO admins (full_name, email, password_hash, role)
         VALUES (:full_name, :email, :password_hash, 'super_admin')"
    );
    $stmt->execute([
        ':full_name'     => $name,
        ':email'         => $email,
        ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
    ]);

    echo "\nDone! Super admin created for {$email}.\n";
    echo "Log in at: " . APP_URL . "/admin/login.php\n\n";
} catch (Throwable $e) {
    echo "\nCould not create the admin: " . $e->getMessage() . "\n";
    exit(1);
}