<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/VerificationService.php';

// Who are we waiting to verify? This comes from the SERVER session, never from the browser.
$userId = (int) Session::get('pending_verify_user_id', 0);
$email  = (string) Session::get('pending_verify_email', '');

if ($userId < 1 || $email === '') {
    flash_set('info', 'Log in to your account to request a new verification email.');
    redirect('');
}

// Already verified (for example in another tab)? Nothing more to do here.
if (VerificationService::isVerified($userId)) {
    Session::forget('pending_verify_user_id');
    Session::forget('pending_verify_email');
    flash_set('success', 'Your email is verified.');
    redirect('');
}

// "Resend email" button
if (is_post()) {
    Csrf::requireValid();

    $result = VerificationService::resend($userId, client_ip());
    flash_set($result['ok'] ? 'success' : 'error', $result['message']);
    redirect('verify-notice.php');
}

$hours     = (int) (VERIFY_TOKEN_TTL_MINUTES / 60);
$pageTitle = 'Check your email';
$extraCss  = ['auth.css'];
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="auth-wrap">
    <div class="container">
        <div class="card auth-card text-center">
            <div class="status-icon">&#9993;&#65039;</div>
            <h1>Check your email</h1>
            <p>We sent a verification link to <strong><?php echo e(VerificationService::maskEmail($email)); ?></strong>.
               The link works for <?php echo e((string) $hours); ?> hours.</p>
            <p class="muted">Can't find it? Check your spam or junk folder.</p>

            <?php if (APP_ENV === 'local' && MAIL_DRIVER === 'log'): ?>
                <div class="alert alert-info">
                    Local test mode: no real email is sent. Open <strong>storage/logs/mail.log</strong> to find your link.
                </div>
            <?php endif; ?>

            <form method="post" action="<?php echo e(url('verify-notice.php')); ?>" data-loading>
                <?php echo Csrf::field(); ?>
                <button class="btn btn-outline btn-block" type="submit">Resend email</button>
            </form>
        </div>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>