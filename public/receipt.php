<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/PurchaseService.php';

Auth::requireLogin();
$userId = (int) Auth::id();

$ref     = is_string($_GET['ref'] ?? null) ? $_GET['ref'] : '';
$receipt = PurchaseService::receipt($userId, $ref);

if (!$receipt) {
    flash_set('error', 'That receipt was not found.');
    redirect('purchases.php');
}

$pageTitle = 'Receipt ' . $receipt['reference'];
$extraCss  = ['account.css', 'shop.css'];
require BASE_PATH . '/app/views/layout/header.php';
?>

<style>
    @media print {
        .site-header, .site-footer, .flash-wrap, .no-print { display: none !important; }
        body { background: #fff; }
        .receipt { box-shadow: none !important; border: 0 !important; }
    }
</style>

<section class="account-page">
    <div class="container">
        <div class="page-head no-print">
            <h1>Receipt</h1>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button class="btn btn-primary" type="button" onclick="window.print()">Print or save as PDF</button>
                <a class="btn btn-outline" href="<?php echo e(url('purchases.php')); ?>">My purchases</a>
            </div>
        </div>

        <div class="card receipt" style="max-width:560px">
            <h2 style="margin-bottom:2px"><?php echo e(APP_NAME); ?></h2>
            <p class="muted" style="margin-bottom:16px">Payment receipt</p>

            <table class="info-table">
                <tbody>
                    <tr><th scope="row">Receipt for</th><td><?php echo e($receipt['full_name']); ?><br><span class="muted"><?php echo e($receipt['email']); ?></span></td></tr>
                    <tr><th scope="row">Product</th><td><?php echo e($receipt['product_title']); ?></td></tr>
                    <tr><th scope="row">Amount paid</th><td><strong><?php echo e(format_money($receipt['total_amount'])); ?></strong></td></tr>
                    <tr><th scope="row">Payment method</th><td>Wallet</td></tr>
                    <tr><th scope="row">Order reference</th><td><?php echo e($receipt['reference']); ?></td></tr>
                    <?php if (!empty($receipt['wallet_reference'])): ?>
                        <tr><th scope="row">Transaction reference</th><td><?php echo e($receipt['wallet_reference']); ?></td></tr>
                    <?php endif; ?>
                    <tr><th scope="row">Date</th><td><?php echo e(date('j F Y, g:i A', strtotime((string) ($receipt['paid_at'] ?? $receipt['created_at'])))); ?></td></tr>
                    <tr><th scope="row">Status</th><td><strong><?php echo $receipt['status'] === 'refunded' ? 'Refunded' : 'Paid'; ?></strong></td></tr>
                </tbody>
            </table>

            <p class="muted" style="margin-top:16px;margin-bottom:0">Thank you for your purchase.</p>
        </div>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>