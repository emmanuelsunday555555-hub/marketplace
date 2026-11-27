<?php
// =====================================================
// Central settings for the whole site.
// On the live server, change APP_ENV and the DB_ values.
// NEVER share this file once it has real passwords/keys.
// =====================================================

// Block direct access: this file may only be loaded through bootstrap.php
if (!defined('BASE_PATH')) {
    http_response_code(403);
    exit('Forbidden');
}

// 'local' while developing, 'production' on the live server
define('APP_ENV', 'local');

define('APP_NAME', 'EmziVault');
define('APP_URL', 'http://localhost/marketplace/public');
define('APP_TIMEZONE', 'Africa/Lagos');
define('APP_CURRENCY', 'NGN');

// Database (XAMPP defaults: user root, no password)
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'marketplace_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');
define('DB_TIMEZONE_OFFSET', '+01:00'); // matches Africa/Lagos

// Account rules
define('PASSWORD_MIN_LENGTH', 8);

// Email
// 'log' = write emails to storage/logs/mail.log (local testing ONLY, refuses to run in production)
define('MAIL_DRIVER', 'log');
define('MAIL_FROM_EMAIL', 'no-reply@yourdomain.com'); // change to your real address when you have a domain
define('MAIL_FROM_NAME', APP_NAME);
define('VERIFY_TOKEN_TTL_MINUTES', 1440); // verification links last 24 hours

// Adding funds
define('TOPUP_MIN', 100);                  // smallest top-up in naira
define('TOPUP_MAX', 500000);               // largest top-up in naira
define('TOPUP_LIMIT_PER_HOUR_USER', 6);    // top-up requests one customer may start per hour
define('TOPUP_LIMIT_PER_HOUR_IP', 12);     // top-up requests one connection may start per hour
define('TOPUP_REQUEST_HOURS', 24);         // an unpaid request expires after this many hours
define('TOPUP_MAX_OPEN_REQUESTS', 3);      // unpaid or waiting requests one customer may have at once
// false = anyone can pay; true = the customer's email must be verified first
define('PAYMENTS_REQUIRE_VERIFIED_EMAIL', false);

// Manual bank transfer: customers pay into THIS account (use your real details)
define('BANK_NAME', 'OPAY');
define('BANK_ACCOUNT_NAME', 'EMMANUEL SUNDAY NGBEDE');
define('BANK_ACCOUNT_NUMBER', '9043955332');

// Payment gateway (only needed if you add Flutterwave or another provider later)
define('FLW_API_BASE', 'https://api.flutterwave.com/v3');
define('FLW_SECRET_KEY', 'FLWSECK_TEST-d8c348ed8d11e85d13eb24853ae9d931-X');
define('FLW_WEBHOOK_HASH', '19521661d28839339f6fd649a4a2d89415f6d4ab2614b2ba');

// Private folders (outside public access)
define('STORAGE_PATH', BASE_PATH . '/storage');
define('LOG_PATH', STORAGE_PATH . '/logs');

// Public folder on disk. On shared hosting this becomes the public_html path.
define('PUBLIC_PATH', BASE_PATH . '/public');
define('THUMBNAIL_PATH', PUBLIC_PATH . '/uploads/thumbnails');