<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/OrderService.php';
require BASE_PATH . '/app/services/PurchaseService.php';
require BASE_PATH . '/app/services/ImageService.php';

Auth::requireLogin();
$userId = (int) Auth::id();

// If a purchase was interrupted after the money was taken, finish it now
try {
    OrderService::recoverPending($userId);
} catch (Throwable $e) {
    error_log('Recovering pending orders failed: ' . $e->getMessage());
}

$pageNumber = (is_string($_GET['page'] ?? null) && ctype_digit($_GET['page'])) ? max(1, (int) $_GET['page']) : 1;
$history    = PurchaseService::listForUser($userId, $pageNumber);

$pager = [
    'page'  => $history['page'],
    'pages' => $history['pages'],
    'url'   => function (int $p): string {
        return url('purchases.php' . ($p > 1 ? '?page=' . $p : ''));
    },
];

$pageTitle = 'My purchases';
$extraCss  = ['account.css', 'shop.css'];
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="account-page">
    <div class="container">
        <div class="page-head">
            <h1>My purchases</h1>
            <a class="btn btn-outline" href="<?php echo e(url('marketplace.php')); ?>">Browse marketplace</a>
        </div>

        <?php if (!$history['items']): ?>
            <div class="empty-state">
                <div class="empty-icon">&#128230;</div>
                <h3>No purchases yet</h3>
                <p>Products you buy will appear here, ready to download.</p>
                <a class="btn btn-primary" href="<?php echo e(url('marketplace.php')); ?>">Browse marketplace</a>
            </div>
        <?php else: ?>
            <ul class="ledger">
                <?php foreach ($history['items'] as $p): ?>
                    <?php $thumb = ImageService::thumbnailUrl($p['thumbnail']); ?>
                    <li style="flex-wrap:wrap;align-items:center">
                        <div style="display:flex;gap:12px;align-items:center;min-width:0;flex:1 1 260px">
                            <div class="product-media" style="width:64px;flex:none;border-radius:10px;aspect-ratio:1/1;font-size:1.4rem">
                                <?php if ($thumb): ?>
                                    <img src="<?php echo e($thumb); ?>" alt="" width="64" height="64" loading="lazy">
                                <?php else: ?>
                                    <span aria-hidden="true">&#128230;</span>
                                <?php endif; ?>
                            </div>
                            <div class="l-main">
                                <div class="l-title"><?php echo e($p['title']); ?></div>
                                <div class="l-meta">
                                    Bought <?php echo e(date('j M Y, g:i A', strtotime((string) $p['created_at']))); ?>
                                    &middot; <?php echo e(format_money($p['total_amount'])); ?>
                                </div>
                                <div class="l-meta">
                                    Order <?php echo e($p['order_reference']); ?>
                                    &middot; <?php echo e((string) $p['file_count']); ?> file<?php echo (int) $p['file_count'] === 1 ? '' : 's'; ?>
                                    <?php if ($p['status'] !== 'active'): ?>&middot; <span class="amt-debit">Access removed</span><?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div style="display:flex;gap:6px;flex-wrap:wrap">
                            <?php if ($p['status'] === 'active'): ?>
                                <button class="btn btn-primary btn-sm" type="button" disabled>Download</button>
                            <?php endif; ?>
                            <a class="btn btn-outline btn-sm" href="<?php echo e(url('receipt.php?ref=' . rawurlencode($p['order_reference']))); ?>">Receipt</a>
                            <a class="btn btn-ghost btn-sm" href="<?php echo e(url('product.php?slug=' . rawurlencode($p['slug']))); ?>">View</a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>

            <?php if (APP_ENV === 'local'): ?>
                <p class="muted" style="margin-top:12px">Developer note: the protected download button is built in the next part (19c).</p>
            <?php endif; ?>

            <?php require BASE_PATH . '/app/views/partials/pagination.php'; ?>
        <?php endif; ?>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>