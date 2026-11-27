<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/PinService.php';

Auth::requireLogin();
$user   = Auth::user();
$userId = (int) $user['id'];

$status = PinService::status($userId);
$errors = [];

if (is_post()) {
    Csrf::requireValid();

    $action     = input_string($_POST, 'action', 10);
    $newPin     = is_string($_POST['new_pin'] ?? null) ? $_POST['new_pin'] : '';
    $confirmPin = is_string($_POST['confirm_pin'] ?? null) ? $_POST['confirm_pin'] : '';

    try {
        if ($action === 'create' && !$status['set']) {
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

            if (RateLimiter::tooMany('pin_setup_pw', (string) $userId, 5, 900)) {
                $errors['form'] = 'Too many attempts. Please wait 15 minutes and try again.';
            } elseif (!PinService::passwordMatches($userId, $password)) {
                RateLimiter::hit('pin_setup_pw', (string) $userId);
                $errors['password'] = 'That is not your account password.';
            } elseif (($formatError = PinService::formatError($newPin, (string) ($user['phone'] ?? ''))) !== null) {
                $errors['new_pin'] = $formatError;
            } elseif ($newPin !== $confirmPin) {
                $errors['confirm_pin'] = 'The two PINs do not match.';
            } else {
                PinService::setPin($userId, $newPin);
                PinService::notifyChanged($user, true);
                flash_set('success', 'Your payment PIN is set. You will need it to pay from your wallet.');
                redirect('payment-pin.php');
            }
        } elseif ($action === 'change' && $status['set'] && !$status['locked']) {
            $currentPin = is_string($_POST['current_pin'] ?? null) ? $_POST['current_pin'] : '';

            // Check the NEW pin first, so a typo there does not use up an attempt on the current one
            if (($formatError = PinService::formatError($newPin, (string) ($user['phone'] ?? ''))) !== null) {
                $errors['new_pin'] = $formatError;
            } elseif ($newPin !== $confirmPin) {
                $errors['confirm_pin'] = 'The two PINs do not match.';
            } else {
                $check = PinService::verify($userId, $currentPin);

                if ($check['status'] === 'ok') {
                    PinService::setPin($userId, $newPin);
                    PinService::notifyChanged($user, false);
                    flash_set('success', 'Your payment PIN was changed.');
                    redirect('payment-pin.php');
                } elseif ($check['status'] === 'locked') {
                    $errors['form'] = 'Too many wrong PINs. Your payment PIN is locked for ' . $check['minutes'] . ' minutes.';
                } elseif ($check['status'] === 'wrong') {
                    $errors['current_pin'] = 'That is not your current PIN. ' . $check['remaining'] . ' attempt'
                        . ($check['remaining'] === 1 ? '' : 's') . ' left before it is locked.';
                } else {
                    $errors['current_pin'] = 'Please enter your current 4-digit PIN.';
                }
            }

            $status = PinService::status($userId); // it may have just been locked
        }
    } catch (Throwable $e) {
        error_log('Payment PIN page failed: ' . $e->getMessage());
        $errors['form'] = 'Something went wrong on our side. Please try again.';
    }
}

$fieldClass = function (string $key) use ($errors): string {
    return isset($errors[$key]) ? 'field has-error' : 'field';
};

$pageTitle = 'Payment PIN';
$extraCss  = ['account.css', 'auth.css'];
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="account-page">
    <div class="container">
        <div class="page-head">
            <h1>Payment PIN</h1>
            <a class="btn btn-outline" href="<?php echo e(url('dashboard.php')); ?>">Back to my account</a>
        </div>

        <div class="card form-card" style="max-width:520px">
            <p class="muted">
                Your payment PIN is a separate 4-digit code that confirms payments from your wallet.
                It is never needed just to browse. Never share it with anyone.
            </p>

            <?php if (isset($errors['form'])): ?>
                <div class="alert alert-error" role="alert"><?php echo e($errors['form']); ?></div>
            <?php elseif ($errors): ?>
                <div class="alert alert-error" role="alert">Please fix the highlighted fields.</div>
            <?php endif; ?>

            <?php if ($status['locked']): ?>
                <div class="alert alert-warning" role="alert">
                    Your payment PIN is locked after too many wrong attempts. Try again in about
                    <strong><?php echo e((string) $status['minutes_left']); ?> minute<?php echo $status['minutes_left'] === 1 ? '' : 's'; ?></strong>,
                    or <a href="<?php echo e(url('forgot-pin.php')); ?>">reset it by email</a>.
                </div>
            <?php endif; ?>

            <?php if (!$status['set']): ?>
                <h2>Create your PIN</h2>

                <form method="post" action="<?php echo e(url('payment-pin.php')); ?>" data-loading autocomplete="off">
                    <?php echo Csrf::field(); ?>
                    <input type="hidden" name="action" value="create">

                    <div class="<?php echo e($fieldClass('password')); ?>">
                        <label for="password">Your account password</label>
                        <input type="password" id="password" name="password" maxlength="200" autocomplete="current-password" required>
                        <div class="help">We ask for it to make sure it is really you.</div>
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
                        <label for="confirm_pin">Confirm PIN</label>
                        <input type="password" id="confirm_pin" name="confirm_pin" inputmode="numeric" pattern="[0-9]*"
                               maxlength="4" autocomplete="off" required>
                        <?php if (isset($errors['confirm_pin'])): ?>
                            <div class="field-error"><?php echo e($errors['confirm_pin']); ?></div>
                        <?php endif; ?>
                    </div>

                    <button class="btn btn-primary btn-block" type="submit">Create PIN</button>
                </form>
            <?php else: ?>
                <h2>Change your PIN</h2>

                <form method="post" action="<?php echo e(url('payment-pin.php')); ?>" data-loading autocomplete="off">
                    <?php echo Csrf::field(); ?>
                    <input type="hidden" name="action" value="change">

                    <div class="<?php echo e($fieldClass('current_pin')); ?>">
                        <label for="current_pin">Current PIN</label>
                        <input type="password" id="current_pin" name="current_pin" inputmode="numeric" pattern="[0-9]*"
                               maxlength="4" autocomplete="off" required <?php echo $status['locked'] ? 'disabled' : ''; ?>>
                        <?php if (isset($errors['current_pin'])): ?>
                            <div class="field-error"><?php echo e($errors['current_pin']); ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="<?php echo e($fieldClass('new_pin')); ?>">
                        <label for="new_pin">New PIN (4 digits)</label>
                        <input type="password" id="new_pin" name="new_pin" inputmode="numeric" pattern="[0-9]*"
                               maxlength="4" autocomplete="off" required <?php echo $status['locked'] ? 'disabled' : ''; ?>>
                        <?php if (isset($errors['new_pin'])): ?>
                            <div class="field-error"><?php echo e($errors['new_pin']); ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="<?php echo e($fieldClass('confirm_pin')); ?>">
                        <label for="confirm_pin">Confirm new PIN</label>
                        <input type="password" id="confirm_pin" name="confirm_pin" inputmode="numeric" pattern="[0-9]*"
                               maxlength="4" autocomplete="off" required <?php echo $status['locked'] ? 'disabled' : ''; ?>>
                        <?php if (isset($errors['confirm_pin'])): ?>
                            <div class="field-error"><?php echo e($errors['confirm_pin']); ?></div>
                        <?php endif; ?>
                    </div>

                    <button class="btn btn-primary btn-block" type="submit" <?php echo $status['locked'] ? 'disabled' : ''; ?>>Change PIN</button>
                </form>

                <p style="margin-top:12px">Forgot your PIN? <a href="<?php echo e(url('forgot-pin.php')); ?>">Reset it by email</a>.</p>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>