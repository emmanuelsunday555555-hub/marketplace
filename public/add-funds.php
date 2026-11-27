<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/WalletService.php';
require BASE_PATH . '/app/services/FlutterwaveClient.php';
require BASE_PATH . '/app/services/PaymentService.php';

Auth::requireLogin();
$user   = Auth::user();
$userId = (int) $user['id'];

if (PAYMENTS_REQUIRE_VERIFIED_EMAIL && !Auth::isVerified()) {
    flash_set('warning', 'Please verify your email address before adding funds.');
    redirect('dashboard.php');
}

$error       = '';
$amountInput = '';

if (is_post()) {
    Csrf::requireValid();

    $amountInput = input_string($_POST, 'amount', 15);
    $result      = PaymentService::startTopup($user, $amountInput, client_ip());

    if ($result['ok']) {
        // Off to Flutterwave's secure payment page (the link was checked to be on flutterwave.com)
        header('Location: ' . $result['link']);
        exit;
    }

    $error = $result['error'];
}

$pageTitle = 'Add funds';
$extraCss  = ['account.css'];
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="account-page">
    <div class="container">
        <div class="page-head">
            <h1>Add funds</h1>
            <a class="btn btn-outline" href="<?php echo e(url('wallet.php')); ?>">Back to my wallet</a>
        </div>

        <?php if (!FlutterwaveClient::isConfigured()): ?>
            <div class="alert alert-warning" role="alert">
                Online payments are not set up yet.
                <?php if (APP_ENV === 'local'): ?>Developer note: add your Flutterwave test secret key to config.php.<?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="card">
            <h2>How much do you want to add?</h2>
            <p class="muted">
                Minimum <?php echo e(format_money(TOPUP_MIN)); ?>, maximum <?php echo e(format_money(TOPUP_MAX)); ?>.
                You will pay on Flutterwave's secure page by card, bank transfer or USSD.
                A small processing fee may be added there.
            </p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error" role="alert"><?php echo e($error); ?></div>
            <?php endif; ?>

            <form method="post" action="<?php echo e(url('add-funds.php')); ?>" data-loading>
                <?php echo Csrf::field(); ?>

                <div class="field">
                    <label for="amount">Amount (<?php echo e(APP_CURRENCY); ?>)</label>
                    <input type="text" id="amount" name="amount" value="<?php echo e($amountInput); ?>"
                           inputmode="decimal" maxlength="15" placeholder="5000" required>
                </div>

                <button class="btn btn-primary btn-block" type="submit">Continue to payment</button>
            </form>
        </div>

        <?php if (APP_ENV === 'local' && FlutterwaveClient::isConfigured() && FlutterwaveClient::isTestKey()): ?>
            <div class="alert alert-info" style="margin-top:16px">
                <strong>Test mode:</strong> no real money moves. On Flutterwave's page you can use the test card
                <strong>5531 8866 5214 2950</strong>, expiry <strong>09/32</strong>, CVV <strong>564</strong>.
                If it asks for a PIN or OTP, the page shows the test values to use.
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>