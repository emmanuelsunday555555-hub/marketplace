<?php
require __DIR__ . '/../app/bootstrap.php';

// Logging out only works through the logout button (a POST with a security token).
// Opening this address directly does nothing.
if (!is_post()) {
    redirect('');
}

Csrf::requireValid();

Auth::logout();
flash_set('success', 'You have been logged out.');
redirect('login.php');