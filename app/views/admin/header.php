<?php
// Header for every admin page. A page sets $pageTitle (and optionally $extraCss) BEFORE including this file.
header('X-Robots-Tag: noindex, nofollow'); // keep the admin area out of search engines

$fullTitle    = isset($pageTitle) ? $pageTitle . ' | Admin | ' . APP_NAME : 'Admin | ' . APP_NAME;
$extraCss     = $extraCss ?? [];
$assetVersion = APP_ENV === 'local' ? (string) time() : '1';
$flashTypes   = ['success', 'error', 'info', 'warning'];
$currentAdmin = AdminAuth::admin(); // null when nobody is logged in
$canManage    = $currentAdmin && in_array($currentAdmin['role'], ['super_admin', 'admin'], true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0f172a">
    <title><?php echo e($fullTitle); ?></title>
    <link rel="stylesheet" href="<?php echo e(url('assets/css/style.css?v=' . $assetVersion)); ?>">
    <link rel="stylesheet" href="<?php echo e(url('assets/css/admin.css?v=' . $assetVersion)); ?>">
    <?php foreach ($extraCss as $cssFile): ?>
    <link rel="stylesheet" href="<?php echo e(url('assets/css/' . $cssFile . '?v=' . $assetVersion)); ?>">
    <?php endforeach; ?>
</head>
<body>

<header class="admin-bar">
    <div class="container admin-bar-inner">
        <a class="admin-brand" href="<?php echo e(url('admin/index.php')); ?>"><?php echo e(APP_NAME); ?> Admin</a>

        <?php if ($currentAdmin): ?>
            <nav class="admin-nav" aria-label="Admin">
                <a href="<?php echo e(url('admin/index.php')); ?>">Dashboard</a>
                <?php if ($canManage): ?>
                    <a href="<?php echo e(url('admin/products.php')); ?>">Products</a>
                    <a href="<?php echo e(url('admin/categories.php')); ?>">Categories</a>
                <?php endif; ?>
                <a href="<?php echo e(url('')); ?>" target="_blank" rel="noopener">View site</a>
                <form class="inline-form" method="post" action="<?php echo e(url('admin/logout.php')); ?>">
                    <?php echo Csrf::field(); ?>
                    <button class="btn btn-ghost" type="submit">Log out</button>
                </form>
            </nav>
        <?php endif; ?>
    </div>
</header>

<main id="main">
<?php $flashMessages = flash_get_all(); ?>
<?php if ($flashMessages): ?>
    <div class="container flash-wrap">
        <?php foreach ($flashMessages as $flash): ?>
            <?php $type = in_array($flash['type'], $flashTypes, true) ? $flash['type'] : 'info'; ?>
            <div class="alert alert-<?php echo e($type); ?>" role="alert"><?php echo e($flash['message']); ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>