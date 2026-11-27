<?php
define('ADMIN_AREA', true);
require __DIR__ . '/../../app/bootstrap.php';

// Only works through the Log out button (a POST with a security token)
if (!is_post()) {
    redirect('admin/index.php');
}

Csrf::requireValid();

$adminId = AdminAuth::id();
if ($adminId !== null) {
    AuditLog::record($adminId, 'admin.logout', 'admin', $adminId, 'Logged out');
}

AdminAuth::logout();
flash_set('success', 'You have been logged out.');
redirect('admin/login.php');