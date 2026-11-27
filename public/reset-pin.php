<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/PinService.php';
require BASE_PATH . '/app/services/PinResetService.php';

// The link only works for a logged-in customer (log in first, then open the link again)
Auth::requireLogin();
$user   = Auth::user();
$userId = (int) $user['id'];

if (is_post()) {
    $token = is_string($_POST['token'] ?? null) ? $_POST['token'] : '';
} else {
    $token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
}

$valid  = PinResetService::isValid($token, $userId);
$errors = [];

if ($valid && is_post()) {
    Csrf::requireValid();

    $password   = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $newPin     = is_string($_POST['new_pin'] ?? null) ? $_POST['new_pin'] : '';
    $confirmPin = is_string($_POST['confirm_pin'] ?? null) ? $_POST['confirm_pin'] : '';

    try {
        if (RateLimiter::tooMany('pin_setup_pw', (string) $userId, 5, 900)) {
            $errors['form'] = 'Too many attempts. Please wait 15 minutes and try again.';
        } elseif (!PinService::passwordMatches($userId, $password)) {
            RateLimiter::hit('pin_setup_pw', (string) $userId);
            $errors['password'] = 'That is not your account password.';
        } elseif (($formatError = PinService::formatError($newPin, (string) ($user['phone'] ?? ''))) !== null) {
            $errors['new_pin'] = $formatError;
        } elseif ($newPin !== $confirmPin) {
            $errors['confirm_pin'] = 'The two PINs do not match.';
        } elseif (PinResetService::complete($token, $userId, $newPin)) {
            PinService::notifyChanged($user, false);
            flash_set('success', 'Your payment PIN was reset. You can use it right away.');
            redirect('payment-pin.php');
        } else {
            $valid = false; // used or expired a moment ago
        }
    } catch (Throwable $e) {
        error_log('Reset PIN page failed: ' . $e->getMessage());
        $errors['form'] = 'Something went wrong on our side. Please try again.';
    }
}

if (!$valid) {
    http_response_code(400);
}

$fieldClass = function (string $key) use ($errors): string {
    return isset($errors[$key]) ? 'field has-error' : 'field';
};

$pageTitle = 'Reset payment PIN';
$extraCss  = ['account.css', 'auth.css'];
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="account-page">
    <div class="container">
        <div class="card form-card" style="max-width:520px">
            <?php if (!$valid): ?>
                <div class="text-center">
                    <div class="status-icon">&#9888;&#65039;</div>
                    <h1>Link not valid</h1>
                    <p>This reset link is invalid, has expired, has already been used, or belongs to a different account. Please request a new one.</p>
                    <a class="btn btn-primary btn-block" href="<?php echo e(url('forgot-pin.php')); ?>">Request a new link</a>
                </div>
            <?php else: ?>
                <h1>Choose a new payment PIN</h1>

                <?php if (isset($errors['form'])): ?>
                    <div class="alert alert-error" role="alert"><?php echo e($errors['form']); ?></div>
                <?php elseif ($errors): ?>
                    <div class="alert alert-error" role="alert">Please fix the highlighted fields.</div>
                <?php endif; ?>

                <form method="post" action="<?php echo e(url('reset-pin.php')); ?>" data-loading autocomplete="off">
                    <?php echo Csrf::field(); ?>
                    <input type="hidden" name="token" value="<?php echo e($token); ?>">

                    <div class="<?php echo e($fieldClass('password')); ?>">
                        <label for="password">Your account password</label>
                        <input type="password" id="password" name="password" maxlength="200" autocomplete="current-password" required>
                        <?php if (isset($errors['password'])): ?>
                            <div class="field-error"><?php echo e($errors['password']); ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="<?php echo e($fieldClass('new_pin')); ?>">
                        <label for="new_pin">New PIN (4 digits)</label>
                        <input type="password" id="new_pin" name="new_pin" inputmode="numeric" pattern="[0-9]*"
                               maxlength="4" autocomplete="off" required>
                        <?php if (isset($errors['new_pin'])): ?>
                            <div class="field-error"><?php echo e($errors['new_pin']); ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="<?php echo e($fieldClass('confirm_pin')); ?>">
                        <label for="confirm_pin">Confirm new PIN</label>
                        <input type="password" id="confirm_pin" name="confirm_pin" inputmode="numeric" pattern="[0-9]*"
                               maxlength="4" autocomplete="off" required>
                        <?php if (isset($errors['confirm_pin'])): ?>
                            <div class="field-error"><?php echo e($errors['confirm_pin']); ?></div>
                        <?php endif; ?>
                    </div>

                    <button class="btn btn-primary btn-block" type="submit">Set new PIN</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>