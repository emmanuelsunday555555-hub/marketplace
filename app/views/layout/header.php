<?php
// Shared page header. A page sets $pageTitle (and optionally $pageDescription
// and $extraCss) BEFORE including this file.

$fullTitle       = isset($pageTitle) ? $pageTitle . ' | ' . APP_NAME : APP_NAME;
$pageDescription = $pageDescription ?? 'Secure digital marketplace with protected downloads and fast support.';
$extraCss        = $extraCss ?? [];
$assetVersion    = APP_ENV === 'local' ? (string) time() : '1'; // forces fresh CSS/JS while developing
$flashTypes      = ['success', 'error', 'info', 'warning'];
$currentUser     = Auth::user(); // null when nobody is logged in

// "Home" means the welcome page for visitors, and the customer's own dashboard once logged in
$homeUrl = $currentUser ? url('dashboard.php') : url('');

// Wallet balance for the menu. If this ever fails, the rest of the page still works.
$walletBalance = null;
if ($currentUser) {
    try {
        require_once BASE_PATH . '/app/services/WalletService.php';
        $walletBalance = WalletService::balance((int) $currentUser['id']);
    } catch (Throwable $e) {
        error_log('Could not load wallet balance for the menu: ' . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#4f46e5">
    <meta name="description" content="<?php echo e($pageDescription); ?>">
    <title><?php echo e($fullTitle); ?></title>
    <link rel="stylesheet" href="<?php echo e(url('assets/css/style.css?v=' . $assetVersion)); ?>">
    <?php foreach ($extraCss as $cssFile): ?>
    <link rel="stylesheet" href="<?php echo e(url('assets/css/' . $cssFile . '?v=' . $assetVersion)); ?>">
    <?php endforeach; ?>
</head>
<body>

<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="<?php echo e($homeUrl); ?>">
            <span class="brand-mark"><?php echo e(mb_strtoupper(mb_substr(APP_NAME, 0, 1, 'UTF-8'), 'UTF-8')); ?></span>
            <span class="brand-name"><?php echo e(APP_NAME); ?></span>
        </a>

        <button class="nav-toggle" type="button" aria-label="Open menu" aria-expanded="false" aria-controls="site-nav">
            <span></span><span></span><span></span>
        </button>

        <nav id="site-nav" class="site-nav" aria-label="Main">
            <form class="search" action="<?php echo e(url('marketplace.php')); ?>" method="get" role="search">
                <input type="search" name="q" placeholder="Search products" maxlength="100" aria-label="Search products">
                <button class="btn btn-primary" type="submit">Search</button>
            </form>

            <ul>
                <li><a href="<?php echo e($homeUrl); ?>">Home</a></li>
                <li><a href="<?php echo e(url('marketplace.php')); ?>">Marketplace</a></li>
                <li><a href="<?php echo e(url('faq.php')); ?>">FAQ</a></li>
                <li><a href="<?php echo e(url('support.php')); ?>">Support</a></li>
                <?php if ($walletBalance !== null): ?>
                    <li><a href="<?php echo e(url('wallet.php')); ?>">Wallet: <strong><?php echo e(format_money($walletBalance)); ?></strong></a></li>
                <?php endif; ?>
            </ul>

            <div class="nav-actions">
                <?php if ($currentUser): ?>
                    <a class="btn btn-primary" href="<?php echo e(url('dashboard.php')); ?>">My account</a>
                    <form method="post" action="<?php echo e(url('logout.php')); ?>" style="display:contents">
                        <?php echo Csrf::field(); ?>
                        <button class="btn btn-ghost" type="submit">Log out</button>
                    </form>
                <?php else: ?>
                    <a class="btn btn-ghost" href="<?php echo e(url('login.php')); ?>">Log in</a>
                    <a class="btn btn-primary" href="<?php echo e(url('register.php')); ?>">Sign up</a>
                <?php endif; ?>
            </div>
        </nav>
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