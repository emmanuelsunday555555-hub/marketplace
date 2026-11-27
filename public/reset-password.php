<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/UserService.php';
require BASE_PATH . '/app/services/PasswordResetService.php';

// The token comes from the email link (GET) and is carried through the form (POST)
if (is_post()) {
    $token = is_string($_POST['token'] ?? null) ? $_POST['token'] : '';
} else {
    $token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
}

$tokenRow = PasswordResetService::findValidToken($token);
$errors   = [];

if ($tokenRow && is_post()) {
    Csrf::requireValid();

    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm  = is_string($_POST['password_confirm'] ?? null) ? $_POST['password_confirm'] : '';

    $errors = UserService::validatePassword($password, $confirm, $tokenRow['email']);

    if (!$errors) {
        $result = PasswordResetService::resetPassword($token, $password);

        if ($result['ok']) {
            flash_set('success', 'Your password has been changed. Please log in with your new password.');
            redirect('login.php');
        }

        if ($result['reason'] === 'same') {
            $errors['password'] = 'Please choose a password that is different from your current one.';
        } else {
            $tokenRow = null; // the link was used or expired a moment ago
        }
    }
}

if (!$tokenRow) {
    http_response_code(400);
}

$fieldClass = function (string $key) use ($errors): string {
    return isset($errors[$key]) ? 'field has-error' : 'field';
};

$pageTitle = 'Reset password';
$extraCss  = ['auth.css'];
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="auth-wrap">
    <div class="container">
        <div class="card auth-card">
            <?php if (!$tokenRow): ?>
                <div class="text-center">
                    <div class="status-icon">&#9888;&#65039;</div>
                    <h1>Link not valid</h1>
                    <p>This reset link is invalid, has expired, or has already been used. Please request a new one.</p>
                    <a class="btn btn-primary btn-block" href="<?php echo e(url('forgot-password.php')); ?>">Request a new link</a>
                </div>
            <?php else: ?>
                <h1>Choose a new password</h1>
                <p class="subtitle">Pick a strong password you have not used before.</p>

                <?php if ($errors): ?>
                    <div class="alert alert-error" role="alert">Please fix the highlighted fields.</div>
                <?php endif; ?>

                <form method="post" action="<?php echo e(url('reset-password.php')); ?>" data-loading>
                    <?php echo Csrf::field(); ?>
                    <input type="hidden" name="token" value="<?php echo e($token); ?>">

                    <div class="<?php echo e($fieldClass('password')); ?>">
                        <label for="password">New password</label>
                        <input type="password" id="password" name="password" maxlength="72"
                               autocomplete="new-password" required>
                        <div class="help">At least <?php echo e((string) PASSWORD_MIN_LENGTH); ?> characters, with a letter and a number.</div>
                        <?php if (isset($errors['password'])): ?>
                            <div class="field-error"><?php echo e($errors['password']); ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="<?php echo e($fieldClass('password_confirm')); ?>">
                        <label for="password_confirm">Confirm new password</label>
                        <input type="password" id="password_confirm" name="password_confirm" maxlength="72"
                               autocomplete="new-password" required>
                        <?php if (isset($errors['password_confirm'])): ?>
                            <div class="field-error"><?php echo e($errors['password_confirm']); ?></div>
                        <?php endif; ?>
                    </div>

                    <button class="btn btn-primary btn-block" type="submit">Change password</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>