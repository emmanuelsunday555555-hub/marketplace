<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/UserService.php';
require BASE_PATH . '/app/services/VerificationService.php';

$errors = [];
$old    = ['full_name' => '', 'email' => '', 'phone' => ''];
$terms  = false;

if (is_post()) {
    Csrf::requireValid();

    // Bot trap: a real person never fills this hidden field
    if (input_string($_POST, 'website_url', 100) !== '') {
        redirect('register.php');
    }

    $old['full_name'] = input_string($_POST, 'full_name', 120);
    $old['email']     = strtolower(input_string($_POST, 'email', 190));
    $old['phone']     = UserService::normalizePhone(input_string($_POST, 'phone', 30));

    // Passwords are never trimmed or cleaned, only checked
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm  = is_string($_POST['password_confirm'] ?? null) ? $_POST['password_confirm'] : '';
    $terms    = isset($_POST['terms']);

    $errors = UserService::validateRegistration(
        $old['full_name'], $old['email'], $old['phone'], $password, $confirm, $terms
    );

    $userId = 0;

    if (!$errors) {
        if (RateLimiter::tooMany('register_ip', client_ip(), 10, 3600)) {
            $errors['form'] = 'Too many accounts were created from this connection. Please try again later.';
        } else {
            try {
                $userId = UserService::create($old['full_name'], $old['email'], $old['phone'], $password);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    // Duplicate email (someone registered it a split second ago)
                    $errors['email'] = 'This email is already registered. Try logging in instead.';
                } else {
                    error_log('Registration failed: ' . $e->getMessage());
                    $errors['form'] = 'Something went wrong on our side. Please try again.';
                }
            }
        }
    }

    // Account created: send the verification email and move on
    if ($userId > 0) {
        RateLimiter::hit('register_ip', client_ip());

        $sent = VerificationService::send($userId, $old['full_name'], $old['email']);

        Session::regenerate();
        Session::set('pending_verify_user_id', $userId);
        Session::set('pending_verify_email', $old['email']);

        if (!$sent) {
            flash_set('warning', 'Your account was created, but we could not send the verification email. Please use the resend button.');
        }

        redirect('verify-notice.php');
    }
}

$fieldClass = function (string $key) use ($errors): string {
    return isset($errors[$key]) ? 'field has-error' : 'field';
};

$pageTitle = 'Create account';
$extraCss  = ['auth.css'];
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="auth-wrap">
    <div class="container">
        <div class="card auth-card">
            <h1>Create your account</h1>
            <p class="subtitle">It only takes a minute.</p>

            <?php if (isset($errors['form'])): ?>
                <div class="alert alert-error" role="alert"><?php echo e($errors['form']); ?></div>
            <?php elseif ($errors): ?>
                <div class="alert alert-error" role="alert">Please fix the highlighted fields.</div>
            <?php endif; ?>

            <form method="post" action="<?php echo e(url('register.php')); ?>" data-loading>
                <?php echo Csrf::field(); ?>

                <div class="hp-field" aria-hidden="true">
                    <label for="website_url">Leave this field empty</label>
                    <input type="text" id="website_url" name="website_url" tabindex="-1" autocomplete="off">
                </div>

                <div class="<?php echo e($fieldClass('full_name')); ?>">
                    <label for="full_name">Full name</label>
                    <input type="text" id="full_name" name="full_name" value="<?php echo e($old['full_name']); ?>"
                           maxlength="120" autocomplete="name" required>
                    <?php if (isset($errors['full_name'])): ?>
                        <div class="field-error"><?php echo e($errors['full_name']); ?></div>
                    <?php endif; ?>
                </div>

                <div class="<?php echo e($fieldClass('email')); ?>">
                    <label for="email">Email address</label>
                    <input type="email" id="email" name="email" value="<?php echo e($old['email']); ?>"
                           maxlength="190" autocomplete="email" autocapitalize="none" required>
                    <?php if (isset($errors['email'])): ?>
                        <div class="field-error"><?php echo e($errors['email']); ?></div>
                    <?php endif; ?>
                </div>

                <div class="<?php echo e($fieldClass('phone')); ?>">
                    <label for="phone">Phone number (optional)</label>
                    <input type="tel" id="phone" name="phone" value="<?php echo e($old['phone']); ?>"
                           maxlength="30" autocomplete="tel" inputmode="tel" placeholder="08012345678">
                    <?php if (isset($errors['phone'])): ?>
                        <div class="field-error"><?php echo e($errors['phone']); ?></div>
                    <?php endif; ?>
                </div>

                <div class="<?php echo e($fieldClass('password')); ?>">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" maxlength="72"
                           autocomplete="new-password" required>
                    <div class="help">At least <?php echo e((string) PASSWORD_MIN_LENGTH); ?> characters, with a letter and a number.</div>
                    <?php if (isset($errors['password'])): ?>
                        <div class="field-error"><?php echo e($errors['password']); ?></div>
                    <?php endif; ?>
                </div>

                <div class="<?php echo e($fieldClass('password_confirm')); ?>">
                    <label for="password_confirm">Confirm password</label>
                    <input type="password" id="password_confirm" name="password_confirm" maxlength="72"
                           autocomplete="new-password" required>
                    <?php if (isset($errors['password_confirm'])): ?>
                        <div class="field-error"><?php echo e($errors['password_confirm']); ?></div>
                    <?php endif; ?>
                </div>

                <div class="<?php echo e($fieldClass('terms')); ?>">
                    <label class="check">
                        <input type="checkbox" name="terms" value="1" <?php echo $terms ? 'checked' : ''; ?> required>
                        <span>I agree to the
                            <a href="<?php echo e(url('terms.php')); ?>" target="_blank" rel="noopener">Terms &amp; Conditions</a>
                            and
                            <a href="<?php echo e(url('privacy.php')); ?>" target="_blank" rel="noopener">Privacy Policy</a>.
                        </span>
                    </label>
                    <?php if (isset($errors['terms'])): ?>
                        <div class="field-error"><?php echo e($errors['terms']); ?></div>
                    <?php endif; ?>
                </div>

                <button class="btn btn-primary btn-block" type="submit">Create account</button>
            </form>

            <p class="auth-alt">Already have an account? <a href="<?php echo e(url('login.php')); ?>">Log in</a></p>
        </div>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>