<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/WalletService.php';

Auth::requireLogin();

// Always the logged-in customer's own wallet: the ID comes from the server session, never from the address bar
$userId = (int) Auth::id();

$pageNumber = (is_string($_GET['page'] ?? null) && ctype_digit($_GET['page'])) ? max(1, (int) $_GET['page']) : 1;

$balance = WalletService::balance($userId);
$history = WalletService::history($userId, $pageNumber);
$entries = $history['items'];

$pager = [
    'page'  => $history['page'],
    'pages' => $history['pages'],
    'url'   => function (int $p): string {
        return url('wallet.php' . ($p > 1 ? '?page=' . $p : ''));
    },
];

$pageTitle = 'My wallet';
$extraCss  = ['account.css'];
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="account-page">
    <div class="container">
        <div class="page-head">
            <h1>My wallet</h1>
            <a class="btn btn-outline" href="<?php echo e(url('dashboard.php')); ?>">Back to my account</a>
        </div>

        <div class="wallet-card">
            <div class="wallet-label">Available balance</div>
            <div class="wallet-amount"><?php echo e(format_money($balance)); ?></div>
            <div class="wallet-actions">
                <a class="btn btn-light" href="<?php echo e(url('add-funds.php')); ?>">Add funds</a>
                <a class="btn btn-outline-light" href="<?php echo e(url('payments.php')); ?>">Payment history</a>
                <a class="btn btn-outline-light" href="<?php echo e(url('marketplace.php')); ?>">Browse marketplace</a>
            </div>
        </div>

        <div class="section-head">
            <h2>Wallet transactions</h2>
            <span class="muted"><?php echo e((string) $history['total']); ?> total</span>
        </div>

        <?php if (!$entries): ?>
            <div class="empty-state">
                <div class="empty-icon">&#128179;</div>
                <h3>No transactions yet</h3>
                <p>When you add funds or buy something, it will show up here.</p>
                <a class="btn btn-primary" href="<?php echo e(url('add-funds.php')); ?>">Add funds</a>
            </div>
        <?php else: ?>
            <?php require BASE_PATH . '/app/views/partials/ledger-list.php'; ?>
            <?php require BASE_PATH . '/app/views/partials/pagination.php'; ?>
        <?php endif; ?>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>