<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/AuthService.php';

// Already logged in? Go straight to the account.
if (Auth::check()) {
    redirect('dashboard.php');
}

$error    = '';
$email    = '';
$remember = false;

if (is_post()) {
    Csrf::requireValid();

    $email    = strtolower(input_string($_POST, 'email', 190));
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $remember = isset($_POST['remember']);

    if ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } elseif (strlen($password) > 200) {
        // Absurdly long: cannot be real. Skip the expensive hashing.
        $error = 'Incorrect email or password.';
    } else {
        try {
            $result = AuthService::attempt($email, $password, client_ip());

            if ($result['ok']) {
                Auth::login($result['user_id'], $remember);
                flash_set('success', 'Welcome back!');
                redirect('dashboard.php');
            }

            $error = $result['error'];
        } catch (Throwable $e) {
            error_log('Login failed: ' . $e->getMessage());
            $error = 'Something went wrong on our side. Please try again.';
        }
    }
}

$pageTitle = 'Log in';
$extraCss  = ['auth.css'];
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="auth-wrap">
    <div class="container">
        <div class="card auth-card">
            <h1>Welcome back</h1>
            <p class="subtitle">Log in to your account.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error" role="alert"><?php echo e($error); ?></div>
            <?php endif; ?>

            <form method="post" action="<?php echo e(url('login.php')); ?>" data-loading>
                <?php echo Csrf::field(); ?>

                <div class="field">
                    <label for="email">Email address</label>
                    <input type="email" id="email" name="email" value="<?php echo e($email); ?>"
                           maxlength="190" autocomplete="username" autocapitalize="none" required>
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" maxlength="200"
                           autocomplete="current-password" required>
                    <div class="help"><a href="<?php echo e(url('forgot-password.php')); ?>">Forgot your password?</a></div>
                </div>

                <label class="check">
                    <input type="checkbox" name="remember" value="1" <?php echo $remember ? 'checked' : ''; ?>>
                    <span>Keep me logged in for 30 days<br>
                        <span class="muted">Only tick this on your own phone or computer.</span></span>
                </label>

                <button class="btn btn-primary btn-block" type="submit" style="margin-top:8px">Log in</button>
            </form>

            <p class="auth-alt">New here? <a href="<?php echo e(url('register.php')); ?>">Create an account</a></p>
        </div>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>