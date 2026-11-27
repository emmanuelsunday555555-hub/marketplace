<?php
define('ADMIN_AREA', true);
require __DIR__ . '/../../app/bootstrap.php';
require BASE_PATH . '/app/services/FlutterwaveClient.php';

AdminAuth::requireRole(['super_admin']);

$configured = FlutterwaveClient::isConfigured();
$isTestKey  = $configured && FlutterwaveClient::isTestKey();
$result     = null;

// Only runs when you press the button (never on page load)
if (is_post()) {
    Csrf::requireValid();
    // Asks Flutterwave for the list of Nigerian banks. That only works with a valid key.
    $result = FlutterwaveClient::request('GET', '/banks/NG');
}

$hint = '';
if ($result !== null && !$result['ok']) {
    if ($result['errno'] === 60 || $result['errno'] === 77) {
        $hint = 'Your PHP cannot check Flutterwave\'s security certificate (common on XAMPP). Tell me you see this and I will give you the 2-minute fix.';
    } elseif ($result['errno'] === 6) {
        $hint = 'Your computer could not find Flutterwave\'s address. Check your internet connection or DNS.';
    } elseif ($result['errno'] === 28) {
        $hint = 'The connection timed out. Check your internet connection and try again.';
    } elseif ($result['http'] === 401 || $result['http'] === 403) {
        $hint = 'Flutterwave rejected the key. Check that you copied the whole Test Secret Key, and that the dashboard is in Test mode.';
    }
}

$pageTitle = 'Flutterwave check';
require BASE_PATH . '/app/views/admin/header.php';
?>

<section class="admin-page">
    <div class="container">
        <div class="page-head">
            <h1>Flutterwave check</h1>
            <a class="btn btn-outline" href="<?php echo e(url('admin/index.php')); ?>">Back to dashboard</a>
        </div>

        <div class="card form-card">
            <?php if (!$configured): ?>
                <div class="alert alert-error" role="alert">
                    No valid Flutterwave secret key was found in <strong>config.php</strong>. Paste your Test Secret Key
                    (it starts with FLWSECK_TEST-) into the FLW_SECRET_KEY line.
                </div>
            <?php else: ?>
                <p>Key found: <strong><?php echo $isTestKey ? 'TEST key' : 'LIVE key'; ?></strong></p>

                <?php if (APP_ENV === 'local' && !$isTestKey): ?>
                    <div class="alert alert-warning" role="alert">
                        You are using a <strong>LIVE</strong> key on your local machine. Use the TEST key while developing,
                        so no real money can move by accident.
                    </div>
                <?php elseif (APP_ENV === 'production' && $isTestKey): ?>
                    <div class="alert alert-warning" role="alert">
                        This is a live website but the key is a <strong>TEST</strong> key, so no real payments will work.
                    </div>
                <?php endif; ?>

                <?php if ($result !== null): ?>
                    <?php if ($result['ok']): ?>
                        <div class="alert alert-success" role="alert">
                            &#10004; Flutterwave accepted your key.
                            (<?php echo e((string) count($result['data']['data'] ?? [])); ?> banks returned.)
                        </div>
                    <?php else: ?>
                        <div class="alert alert-error" role="alert">
                            &#10008; The check failed: <?php echo e((string) $result['error']); ?>
                            <?php if ($result['http'] > 0): ?>(HTTP <?php echo e((string) $result['http']); ?>)<?php endif; ?>
                        </div>
                        <?php if ($hint !== ''): ?>
                            <p><?php echo e($hint); ?></p>
                        <?php endif; ?>
                    <?php endif; ?>
                <?php endif; ?>

                <form method="post" action="<?php echo e(url('admin/flutterwave-check.php')); ?>" data-loading>
                    <?php echo Csrf::field(); ?>
                    <button class="btn btn-primary" type="submit">Run check</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require BASE_PATH . '/app/views/admin/footer.php'; ?>