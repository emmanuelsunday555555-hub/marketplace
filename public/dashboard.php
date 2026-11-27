<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/VerificationService.php';
require BASE_PATH . '/app/services/WalletService.php';
require BASE_PATH . '/app/services/AccountService.php';
require BASE_PATH . '/app/services/PinService.php';
require BASE_PATH . '/app/services/CatalogService.php';
require BASE_PATH . '/app/services/ImageService.php';

Auth::requireLogin();
$user   = Auth::user();
$userId = (int) $user['id'];

// Buttons on this page: resend verification email, finish / replay the first-time guide
if (is_post()) {
    Csrf::requireValid();

    $action = input_string($_POST, 'action', 30);

    try {
        if ($action === 'resend_verification') {
            $result = VerificationService::resend($userId, client_ip());
            flash_set($result['ok'] ? 'success' : 'error', $result['message']);
        } elseif ($action === 'finish_tutorial') {
            AccountService::setTutorialCompleted($userId, true);
        } elseif ($action === 'restart_tutorial') {
            AccountService::setTutorialCompleted($userId, false);
        }
    } catch (Throwable $e) {
        error_log('Dashboard action failed: ' . $e->getMessage());
        flash_set('error', 'Something went wrong. Please try again.');
    }

    redirect('dashboard.php');
}

$nameParts    = explode(' ', trim($user['full_name']));
$firstName    = $nameParts[0];
$isVerified   = ($user['email_verified_at'] !== null);
$showTutorial = ((int) $user['tutorial_completed'] !== 1);

$hour     = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');

$balance   = WalletService::balance($userId);
$summary   = WalletService::summary($userId);
$entries   = WalletService::recent($userId, 5);
$pinStatus = PinService::status($userId);

// The marketplace, right on the dashboard
$categories = array_values(array_filter(
    CatalogService::categories(),
    fn($c) => (int) $c['product_count'] > 0
));
$featured = CatalogService::featured(4);
$latest   = CatalogService::latest(8);

$renderCards = function (array $items): void {
    echo '<div class="product-grid">';
    foreach ($items as $card) {
        require BASE_PATH . '/app/views/partials/product-card.php';
    }
    echo '</div>';
};

$pageTitle = 'Home';
$extraCss  = ['account.css', 'shop.css'];
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="account-page">
    <div class="container">

        <div class="dash-hero">
            <div class="greeting"><?php echo e($greeting); ?></div>
            <h1><?php echo e($firstName); ?></h1>

            <div class="dash-balance">
                <div>
                    <div class="label">Wallet balance</div>
                    <div class="amount"><?php echo e(format_money($balance)); ?></div>
                </div>
                <div class="wallet-actions" style="display:flex;gap:8px;flex-wrap:wrap">
                    <a class="btn btn-light" href="<?php echo e(url('add-funds.php')); ?>">Add funds</a>
                    <a class="btn btn-outline-light" href="<?php echo e(url('wallet.php')); ?>">Wallet</a>
                </div>
            </div>

            <div class="dash-mini">
                <div>Total spent <strong><?php echo e(format_money($summary['spent'])); ?></strong></div>
                <div>Purchases <strong><?php echo e((string) $summary['purchases']); ?></strong></div>
                <div>Email <strong><?php echo $isVerified ? 'Verified &#10004;' : 'Not verified'; ?></strong></div>
            </div>
        </div>

        <?php if (!$isVerified): ?>
            <div class="alert alert-warning" role="alert">
                <p><strong>Please verify your email address.</strong> We sent a link to <?php echo e($user['email']); ?>. Some features stay locked until you verify.</p>
                <form method="post" action="<?php echo e(url('dashboard.php')); ?>" data-loading>
                    <?php echo Csrf::field(); ?>
                    <input type="hidden" name="action" value="resend_verification">
                    <button class="btn btn-outline" type="submit">Resend verification email</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if (!$pinStatus['set']): ?>
            <div class="nudge">
                <p><strong>Set your payment PIN.</strong> You need a 4-digit PIN to pay for products from your wallet.</p>
                <a class="btn btn-primary btn-sm" href="<?php echo e(url('payment-pin.php')); ?>">Create PIN</a>
            </div>
        <?php endif; ?>

        <?php if ($showTutorial): ?>
            <div class="tutorial">
                <h2>Quick guide: how <?php echo e(APP_NAME); ?> works</h2>
                <ol>
                    <li><strong>Add funds</strong> to your wallet.</li>
                    <li><strong>Create your payment PIN</strong> to keep your wallet safe.</li>
                    <li><strong>Choose a product</strong> in the marketplace and pay from your wallet.</li>
                    <li><strong>Download</strong> your purchase any time from your account.</li>
                </ol>
                <form method="post" action="<?php echo e(url('dashboard.php')); ?>">
                    <?php echo Csrf::field(); ?>
                    <input type="hidden" name="action" value="finish_tutorial">
                    <button class="btn btn-primary" type="submit">Got it, thanks</button>
                </form>
            </div>
        <?php endif; ?>

        <div class="tile-grid">
            <a class="tile" href="<?php echo e(url('add-funds.php')); ?>">
                <span class="tile-icon" aria-hidden="true">&#128179;</span>
                <strong>Add funds</strong>
                <small>Top up your wallet</small>
            </a>
            <a class="tile" href="<?php echo e(url('marketplace.php')); ?>">
                <span class="tile-icon" aria-hidden="true">&#128722;</span>
                <strong>Marketplace</strong>
                <small>Browse everything</small>
            </a>
            <a class="tile" href="<?php echo e(url('payments.php')); ?>">
                <span class="tile-icon" aria-hidden="true">&#129534;</span>
                <strong>Payments</strong>
                <small>Your payment history</small>
            </a>
            <a class="tile" href="<?php echo e(url('payment-pin.php')); ?>">
                <span class="tile-icon" aria-hidden="true">&#128273;</span>
                <strong>Payment PIN</strong>
                <small><?php echo $pinStatus['set'] ? 'Change or reset' : 'Not set yet'; ?></small>
            </a>
        </div>

        <div class="section-head">
            <h2>Find something</h2>
            <a href="<?php echo e(url('marketplace.php')); ?>">Open marketplace</a>
        </div>

        <form class="dash-search" action="<?php echo e(url('marketplace.php')); ?>" method="get" role="search">
            <input type="search" name="q" placeholder="Search products" maxlength="100" aria-label="Search products">
            <button class="btn btn-primary" type="submit">Search</button>
        </form>

        <?php if ($categories): ?>
            <nav class="chips" aria-label="Categories">
                <?php foreach ($categories as $c): ?>
                    <a class="chip" href="<?php echo e(url('marketplace.php?category=' . rawurlencode($c['slug']))); ?>">
                        <?php echo e($c['name']); ?>
                    </a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>

        <?php if ($featured): ?>
            <div class="section-head">
                <h2>Featured</h2>
            </div>
            <?php $renderCards($featured); ?>
        <?php endif; ?>

        <div class="section-head">
            <h2>Recently added</h2>
            <?php if ($latest): ?>
                <a href="<?php echo e(url('marketplace.php')); ?>">View all</a>
            <?php endif; ?>
        </div>

        <?php if ($latest): ?>
            <?php $renderCards($latest); ?>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-icon">&#128722;</div>
                <h3>No products yet</h3>
                <p>New content is on the way. Please check back soon.</p>
            </div>
        <?php endif; ?>

        <div class="section-head">
            <h2>Recent transactions</h2>
            <?php if ($entries): ?>
                <a href="<?php echo e(url('wallet.php')); ?>">View all</a>
            <?php endif; ?>
        </div>

        <?php if (!$entries): ?>
            <div class="empty-state">
                <div class="empty-icon">&#128179;</div>
                <h3>No transactions yet</h3>
                <p>When you add funds or buy something, it will show up here.</p>
            </div>
        <?php else: ?>
            <?php require BASE_PATH . '/app/views/partials/ledger-list.php'; ?>
        <?php endif; ?>

        <div class="card" style="margin-top:24px">
            <h3>Your details</h3>
            <p><strong>Name:</strong> <?php echo e($user['full_name']); ?></p>
            <p><strong>Email:</strong> <?php echo e($user['email']); ?></p>
            <p><strong>Member since:</strong> <?php echo e(date('j F Y', strtotime((string) $user['created_at']))); ?></p>

            <?php if (!$showTutorial): ?>
                <form method="post" action="<?php echo e(url('dashboard.php')); ?>">
                    <?php echo Csrf::field(); ?>
                    <input type="hidden" name="action" value="restart_tutorial">
                    <button class="btn btn-ghost btn-sm" type="submit">Show the quick guide again</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>