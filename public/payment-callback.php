<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/WalletService.php';
require BASE_PATH . '/app/services/FlutterwaveClient.php';
require BASE_PATH . '/app/services/PaymentService.php';

Auth::requireLogin();
$userId = (int) Auth::id();

// Flutterwave sends the customer here with ?status=...&tx_ref=...&transaction_id=...
// Only the reference is used to look things up. Everything else is a hint at most.
$reference    = is_string($_GET['tx_ref'] ?? null) ? $_GET['tx_ref'] : '';
$returnStatus = is_string($_GET['status'] ?? null) ? strtolower($_GET['status']) : '';

$result = PaymentService::settle($reference, $userId, $returnStatus);

$icons = [
    'successful' => '&#9989;',
    'pending'    => '&#9203;',
    'failed'     => '&#10060;',
    'cancelled'  => '&#128683;',
    'review'     => '&#128270;',
    'unknown'    => '&#10067;',
];
$titles = [
    'successful' => 'Payment successful',
    'pending'    => 'Waiting for confirmation',
    'failed'     => 'Payment failed',
    'cancelled'  => 'Payment cancelled',
    'review'     => 'Payment under review',
    'unknown'    => 'Payment not found',
];
$state = $result['state'];

$pageTitle = $titles[$state] ?? 'Payment';
$extraCss  = ['account.css', 'auth.css'];
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="auth-wrap">
    <div class="container">
        <div class="card auth-card text-center">
            <div class="status-icon"><?php echo $icons[$state] ?? ''; ?></div>
            <h1><?php echo e($titles[$state] ?? 'Payment'); ?></h1>
            <p><?php echo e($result['message']); ?></p>

            <?php if ($result['amount'] !== null): ?>
                <p>Amount: <strong><?php echo e(format_money($result['amount'])); ?></strong></p>
            <?php endif; ?>

            <?php if ($state === 'successful' && $result['balance'] !== null): ?>
                <p>Your wallet balance: <strong><?php echo e(format_money($result['balance'])); ?></strong></p>
            <?php endif; ?>

            <?php if ($reference !== '' && PaymentService::isValidReference($reference)): ?>
                <p class="muted">Reference: <?php echo e($reference); ?></p>
            <?php endif; ?>

            <?php if ($state === 'pending'): ?>
                <a class="btn btn-primary btn-block" href="<?php echo e(url('payment-callback.php?tx_ref=' . rawurlencode($reference))); ?>">Check again</a>
                <a class="btn btn-outline btn-block" href="<?php echo e(url('wallet.php')); ?>">Go to my wallet</a>
            <?php elseif ($state === 'successful'): ?>
                <a class="btn btn-primary btn-block" href="<?php echo e(url('wallet.php')); ?>">Go to my wallet</a>
                <a class="btn btn-outline btn-block" href="<?php echo e(url('marketplace.php')); ?>">Browse marketplace</a>
            <?php elseif ($state === 'failed' || $state === 'cancelled' || $state === 'unknown'): ?>
                <a class="btn btn-primary btn-block" href="<?php echo e(url('add-funds.php')); ?>">Try again</a>
                <a class="btn btn-outline btn-block" href="<?php echo e(url('wallet.php')); ?>">Go to my wallet</a>
            <?php else: ?>
                <a class="btn btn-outline btn-block" href="<?php echo e(url('wallet.php')); ?>">Go to my wallet</a>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>