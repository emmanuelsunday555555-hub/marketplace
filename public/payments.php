<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/PaymentHistoryService.php';

Auth::requireLogin();
$userId = (int) Auth::id();

// ?ref=EVF-... shows one payment; otherwise the full list
$ref     = is_string($_GET['ref'] ?? null) ? $_GET['ref'] : '';
$payment = null;

if ($ref !== '') {
    $payment = PaymentHistoryService::findForUser($userId, $ref);

    if (!$payment) {
        flash_set('error', 'That payment was not found.');
        redirect('payments.php');
    }
}

$pageNumber = (is_string($_GET['page'] ?? null) && ctype_digit($_GET['page'])) ? max(1, (int) $_GET['page']) : 1;
$history    = $payment ? null : PaymentHistoryService::history($userId, $pageNumber);

// Colour for a status, using styles we already have
$statusClass = function (string $status): string {
    if ($status === 'successful') {
        return 'amt-credit';
    }
    if ($status === 'failed' || $status === 'cancelled') {
        return 'amt-debit';
    }
    return 'muted';
};

$pager = null;
if ($history) {
    $pager = [
        'page'  => $history['page'],
        'pages' => $history['pages'],
        'url'   => function (int $p): string {
            return url('payments.php' . ($p > 1 ? '?page=' . $p : ''));
        },
    ];
}

$pageTitle = $payment ? 'Payment details' : 'Payment history';
$extraCss  = ['account.css', 'shop.css'];
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="account-page">
    <div class="container">
        <?php if ($payment): ?>
            <?php
            $displayStatus = PaymentHistoryService::displayStatus($payment);
            $isFlutterwave = ($payment['provider'] === 'flutterwave');
            ?>
            <div class="page-head">
                <h1>Payment details</h1>
                <a class="btn btn-outline" href="<?php echo e(url('payments.php')); ?>">All payments</a>
            </div>

            <div class="card">
                <h2><?php echo e(PaymentHistoryService::typeLabel($payment)); ?></h2>
                <p class="<?php echo e($statusClass($displayStatus)); ?>">
                    <strong><?php echo e(PaymentHistoryService::STATUS_LABELS[$displayStatus] ?? $displayStatus); ?></strong>
                </p>

                <table class="info-table">
                    <tbody>
                        <tr><th scope="row">Reference</th><td><?php echo e($payment['reference']); ?></td></tr>
                        <tr><th scope="row">Amount</th><td><strong><?php echo e(format_money($payment['amount'])); ?></strong></td></tr>
                        <?php if ($payment['charged_amount'] !== null): ?>
                            <tr><th scope="row">Total you paid</th><td><?php echo e(format_money($payment['charged_amount'])); ?></td></tr>
                        <?php endif; ?>
                        <?php if ($payment['fee'] !== null && (float) $payment['fee'] > 0): ?>
                            <tr><th scope="row">Processing fee</th><td><?php echo e(format_money($payment['fee'])); ?></td></tr>
                        <?php endif; ?>
                        <tr><th scope="row">Payment method</th><td><?php echo e(PaymentHistoryService::methodLabel($payment)); ?></td></tr>
                        <tr><th scope="row">Started</th><td><?php echo e(date('j M Y, g:i A', strtotime((string) $payment['created_at']))); ?></td></tr>
                        <?php if ($payment['completed_at'] !== null): ?>
                            <tr><th scope="row">Completed</th><td><?php echo e(date('j M Y, g:i A', strtotime((string) $payment['completed_at']))); ?></td></tr>
                        <?php endif; ?>
                        <?php if ($displayStatus === 'successful'): ?>
                            <tr><th scope="row">Result</th><td>Added to your wallet</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>

                <div style="margin-top:16px;display:grid;gap:8px">
                    <?php if ($isFlutterwave && in_array($payment['status'], ['pending', 'review'], true)): ?>
                        <a class="btn btn-primary" href="<?php echo e(url('payment-callback.php?tx_ref=' . rawurlencode($payment['reference']))); ?>">Check payment status</a>
                    <?php endif; ?>
                    <a class="btn btn-outline" href="<?php echo e(url('wallet.php')); ?>">Go to my wallet</a>
                </div>
            </div>
        <?php else: ?>
            <div class="page-head">
                <h1>Payment history</h1>
                <a class="btn btn-primary" href="<?php echo e(url('add-funds.php')); ?>">Add funds</a>
            </div>

            <?php if (!$history['items']): ?>
                <div class="empty-state">
                    <div class="empty-icon">&#129534;</div>
                    <h3>No payments yet</h3>
                    <p>When you add funds to your wallet, your payments will show up here.</p>
                    <a class="btn btn-primary" href="<?php echo e(url('add-funds.php')); ?>">Add funds</a>
                </div>
            <?php else: ?>
                <ul class="ledger">
                    <?php foreach ($history['items'] as $p): ?>
                        <?php $displayStatus = PaymentHistoryService::displayStatus($p); ?>
                        <li>
                            <div class="l-main">
                                <div class="l-title">
                                    <a href="<?php echo e(url('payments.php?ref=' . rawurlencode($p['reference']))); ?>">
                                        <?php echo e(PaymentHistoryService::typeLabel($p)); ?>
                                    </a>
                                </div>
                                <div class="l-meta">
                                    <?php echo e(date('j M Y, g:i A', strtotime((string) $p['created_at']))); ?>
                                    &middot; <?php echo e(PaymentHistoryService::methodLabel($p)); ?>
                                </div>
                                <div class="l-meta">Ref: <?php echo e($p['reference']); ?></div>
                            </div>
                            <div class="l-amount">
                                <?php echo e(format_money($p['amount'])); ?>
                                <div class="l-bal <?php echo e($statusClass($displayStatus)); ?>">
                                    <?php echo e(PaymentHistoryService::STATUS_LABELS[$displayStatus] ?? $displayStatus); ?>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <?php require BASE_PATH . '/app/views/partials/pagination.php'; ?>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>