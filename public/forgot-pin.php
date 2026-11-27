<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/PinService.php';
require BASE_PATH . '/app/services/PinResetService.php';

Auth::requireLogin();
$user   = Auth::user();
$userId = (int) $user['id'];

// Nothing to reset if no PIN exists yet
if (!PinService::status($userId)['set']) {
    flash_set('info', 'You have not created a payment PIN yet. Create one here.');
    redirect('payment-pin.php');
}

if (is_post()) {
    Csrf::requireValid();

    $result = PinResetService::request($user, client_ip());
    flash_set($result['ok'] ? 'success' : 'error', $result['message']);
    redirect('payment-pin.php');
}

$pageTitle = 'Forgot payment PIN';
$extraCss  = ['account.css', 'auth.css'];
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="account-page">
    <div class="container">
        <div class="page-head">
            <h1>Forgot your payment PIN?</h1>
            <a class="btn btn-outline" href="<?php echo e(url('payment-pin.php')); ?>">Back</a>
        </div>

        <div class="card form-card" style="max-width:520px">
            <p>We will email a one-time link to <strong><?php echo e(PinService_maskEmail($user['email'])); ?></strong>.
               Open it while you are logged in, then enter your account password to choose a new PIN.</p>

            <?php if (APP_ENV === 'local' && MAIL_DRIVER === 'log'): ?>
                <div class="alert alert-info">Local test mode: the email is written to <strong>storage/logs/mail.log</strong>.</div>
            <?php endif; ?>

            <form method="post" action="<?php echo e(url('forgot-pin.php')); ?>" data-loading>
                <?php echo Csrf::field(); ?>
                <button class="btn btn-primary btn-block" type="submit">Email me a reset link</button>
            </form>
        </div>
    </div>
</section>

<?php
function PinService_maskEmail(string $email): string
{
    return VerificationService_mask($email);
}

require BASE_PATH . '/app/views/layout/footer.php';