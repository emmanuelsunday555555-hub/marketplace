<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/PasswordResetService.php';

if (Auth::check()) {
    redirect('dashboard.php');
}

$error = '';
$email = '';

if (is_post()) {
    Csrf::requireValid();

    $email = strtolower(input_string($_POST, 'email', 190));

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        PasswordResetService::requestReset($email, client_ip());

        // Same message whether or not the account exists
        flash_set('success', 'If an account exists for that email, a password reset link is on its way. Please check your inbox and spam folder.');
        redirect('login.php');
    }
}

$pageTitle = 'Forgot password';
$extraCss  = ['auth.css'];
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="auth-wrap">
    <div class="container">
        <div class="card auth-card">
            <h1>Forgot your password?</h1>
            <p class="subtitle">Enter your email and we will send you a link to choose a new one.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error" role="alert"><?php echo e($error); ?></div>
            <?php endif; ?>

            <?php if (APP_ENV === 'local' && MAIL_DRIVER === 'log'): ?>
                <div class="alert alert-info">Local test mode: the email is written to <strong>storage/logs/mail.log</strong>.</div>
            <?php endif; ?>

            <form method="post" action="<?php echo e(url('forgot-password.php')); ?>" data-loading>
                <?php echo Csrf::field(); ?>

                <div class="field">
                    <label for="email">Email address</label>
                    <input type="email" id="email" name="email" value="<?php echo e($email); ?>"
                           maxlength="190" autocomplete="email" autocapitalize="none" required>
                </div>

                <button class="btn btn-primary btn-block" type="submit">Send reset link</button>
            </form>

            <p class="auth-alt"><a href="<?php echo e(url('login.php')); ?>">Back to log in</a></p>
        </div>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>