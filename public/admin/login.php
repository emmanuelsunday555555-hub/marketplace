<?php
define('ADMIN_AREA', true);
require __DIR__ . '/../../app/bootstrap.php';
require BASE_PATH . '/app/services/AdminAuthService.php';

if (AdminAuth::check()) {
    redirect('admin/index.php');
}

$error = '';
$email = '';

if (is_post()) {
    Csrf::requireValid();

    $email    = strtolower(input_string($_POST, 'email', 190));
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } elseif (strlen($password) > 200) {
        $error = 'Incorrect email or password.';
    } else {
        try {
            $result = AdminAuthService::attempt($email, $password, client_ip());

            if ($result['ok']) {
                AdminAuth::login($result['admin_id']);
                AuditLog::record($result['admin_id'], 'admin.login', 'admin', $result['admin_id'], 'Logged in');
                flash_set('success', 'Welcome back.');
                redirect('admin/index.php');
            }

            $error = $result['error'];
        } catch (Throwable $e) {
            error_log('Admin login failed: ' . $e->getMessage());
            $error = 'Something went wrong. Please try again.';
        }
    }
}

$pageTitle = 'Admin login';
$extraCss  = ['auth.css'];
require BASE_PATH . '/app/views/admin/header.php';
?>

<section class="auth-wrap">
    <div class="container">
        <div class="card auth-card">
            <h1>Admin login</h1>
            <p class="subtitle">Authorised staff only.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error" role="alert"><?php echo e($error); ?></div>
            <?php endif; ?>

            <form method="post" action="<?php echo e(url('admin/login.php')); ?>" data-loading>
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
                </div>

                <button class="btn btn-primary btn-block" type="submit">Log in</button>
            </form>
        </div>
    </div>
</section>

<?php require BASE_PATH . '/app/views/admin/footer.php'; ?>