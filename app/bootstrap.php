<?php
// Every page loads this file first. It prepares the site.

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/config/config.php';

date_default_timezone_set(APP_TIMEZONE);

// Error handling: show errors locally, hide them on the live site
error_reporting(E_ALL);
ini_set('display_errors', APP_ENV === 'local' ? '1' : '0');
ini_set('log_errors', '1');

if (!is_dir(LOG_PATH)) {
    mkdir(LOG_PATH, 0750, true);
}
ini_set('error_log', LOG_PATH . '/php-error.log');

// Core classes and helpers
require BASE_PATH . '/app/core/Database.php';
require BASE_PATH . '/app/core/Session.php';
require BASE_PATH . '/app/core/Csrf.php';
require BASE_PATH . '/app/core/RememberMe.php';
require BASE_PATH . '/app/core/Auth.php';
require BASE_PATH . '/app/core/AdminAuth.php';
require BASE_PATH . '/app/core/AuditLog.php';
require BASE_PATH . '/app/core/RateLimiter.php';
require BASE_PATH . '/app/core/Mailer.php';
require BASE_PATH . '/app/helpers/functions.php';

// Security headers sent with every page
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');                          // stops other sites framing ours (clickjacking)
    header('X-Content-Type-Options: nosniff');                      // browsers must respect the declared file type
    header('Referrer-Policy: strict-origin-when-cross-origin');     // don't leak full URLs to other sites
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header_remove('X-Powered-By');                                  // don't advertise PHP

    // On the live site, force browsers to always use HTTPS
    if (APP_ENV === 'production' && Session::isHttps()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

// Start the secure session. Admin pages define ADMIN_AREA first and get the separate admin session.
// (A page can define SKIP_SESSION first if it never needs a session, e.g. payment webhooks.)
if (!defined('SKIP_SESSION')) {
    Session::start(defined('ADMIN_AREA') ? 'admin' : 'customer');
}