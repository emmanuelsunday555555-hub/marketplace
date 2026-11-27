<?php
require __DIR__ . '/../app/bootstrap.php';

// Environment checks (from Step 1)
$checks = [
    'PHP version is 8.0 or higher' => version_compare(PHP_VERSION, '8.0.0', '>='),
    'PDO extension loaded'         => extension_loaded('pdo'),
    'PDO MySQL driver loaded'      => extension_loaded('pdo_mysql'),
    'OpenSSL extension loaded'     => extension_loaded('openssl'),
    'cURL extension loaded'        => extension_loaded('curl'),
    'fileinfo extension loaded'    => extension_loaded('fileinfo'),
    'app folder found'             => is_dir(BASE_PATH . '/app'),
    'storage folder found'         => is_dir(BASE_PATH . '/storage'),
];

// Database check (new in Step 3)
$expectedTables = ['admins', 'email_verifications', 'login_attempts', 'password_resets', 'users'];
$dbError = '';
$tables  = [];

try {
    $pdo    = Database::getConnection();
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {
    $dbError = $e->getMessage();
}

$checks['Database connection works'] = ($dbError === '');
foreach ($expectedTables as $table) {
    $checks["Table '$table' exists"] = in_array($table, $tables, true);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Marketplace Setup Check</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 20px; max-width: 480px; margin: auto; }
        li { margin: 8px 0; }
        .ok { color: green; }
        .bad { color: red; }
        .err { background: #fee; border: 1px solid #f99; padding: 10px; border-radius: 6px; }
    </style>
</head>
<body>
    <h2>Setup Check</h2>
    <p>PHP version: <strong><?php echo htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8'); ?></strong></p>

    <?php if ($dbError !== ''): ?>
        <p class="err"><?php echo htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>

    <ul>
        <?php foreach ($checks as $label => $passed): ?>
            <li class="<?php echo $passed ? 'ok' : 'bad'; ?>">
                <?php echo $passed ? '✔' : '✘'; ?> <?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>
            </li>
        <?php endforeach; ?>
    </ul>
</body>
</html>