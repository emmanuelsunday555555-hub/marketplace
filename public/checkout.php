<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/CatalogService.php';
require BASE_PATH . '/app/services/ImageService.php';
require BASE_PATH . '/app/services/WalletService.php';
require BASE_PATH . '/app/services/PinService.php';
require BASE_PATH . '/app/services/OrderService.php';

Auth::requireLogin();
$userId = (int) Auth::id();

// The product is always looked up from the database by its address name. Nothing else decides what is bought or the price.
$slug    = is_string($_GET['slug'] ?? null) ? strtolower(trim($_GET['slug'])) : '';
$product = CatalogService::findBySlug($slug);

if (!$product) {
    http_response_code(404);
    $pageTitle = 'Product not found';
    $extraCss  = ['shop.css'];
    require BASE_PATH . '/app/views/layout/header.php';
    ?>
    <section class="section">
        <div class="container">
            <div class="empty-state">
                <div class="empty-icon">&#128269;</div>
                <h3>Product not found</h3>
                <p>This product does not exist or is no longer available.</p>
                <a class="btn btn-primary" href="<?php echo e(url('marketplace.php')); ?>">Browse the marketplace</a>
            </div>
        </div>
    </section>
    <?php
    require BASE_PATH . '/app/views/layout/footer.php';
    exit;
}

$productId   = (int) $product['id'];
$price       = (string) $product['price'];
$checkoutUrl = 'checkout.php?slug=' . rawurlencode($product['slug']);

$error = '';

if (is_post() && !OrderService::ownsProduct($userId, $productId)) {
    Csrf::requireValid();

    $pin       = is_string($_POST['pin'] ?? null) ? $_POST['pin'] : '';
    $balance   = WalletService::balance($userId);
    $pinStatus = PinService::status($userId);
    $stock     = OrderService::stockFor($productId);

    try {
        if ($product['availability'] !== 'available') {
            $error = 'This product cannot be bought right now.';
        } elseif ($stock !== null && $stock <= 0) {
            $error = 'Sorry, this product has just been sold.';
        } elseif (!$pinStatus['set']) {
            flash_set('info', 'Create your payment PIN first, then come back to pay.');
            redirect('payment-pin.php');
        } elseif ($pinStatus['locked']) {
            $error = 'Your payment PIN is locked. Try again in about ' . $pinStatus['minutes_left'] . ' minutes, or reset it by email.';
        } elseif ((float) $balance + 0.009 < (float) $price) {
            $error = 'You do not have enough money in your wallet.';
        } else {
            $check = PinService::verify($userId, $pin);

            if ($check['status'] === 'ok') {
                $result = OrderService::buy($userId, $product);

                if ($result['status'] === 'done' || $result['status'] === 'owned') {
                    flash_set('success', 'Purchase successful. Thank you!');
                    redirect($checkoutUrl);
                } elseif ($result['status'] === 'soldout') {
                    $error = 'Sorry, someone else just bought this product. You have not been charged.';
                } elseif ($result['status'] === 'insufficient') {
                    $error = 'You do not have enough money in your wallet.';
                } elseif ($result['status'] === 'busy') {
                    $error = 'Your purchase is already being processed. Please wait a moment and check your wallet.';
                } elseif ($result['status'] === 'unavailable') {
                    $error = 'This product cannot be bought right now.';
                } else {
                    $error = 'Something went wrong on our side. You have not been charged twice. Please check your wallet and try again.';
                }
            } elseif ($check['status'] === 'locked') {
                $error = 'Too many wrong PINs. Your payment PIN is locked for ' . $check['minutes'] . ' minutes.';
            } elseif ($check['status'] === 'wrong') {
                $error = 'That PIN is not correct. ' . $check['remaining'] . ' attempt' . ($check['remaining'] === 1 ? '' : 's') . ' left before it is locked.';
            } else {
                $error = 'Please enter your 4-digit payment PIN.';
            }
        }
    } catch (Throwable $e) {
        error_log('Checkout failed: ' . $e->getMessage());
        $error = 'Something went wrong on our side. Please try again.';
    }
}

// What the page shows (read again, because the purchase may just have happened)
$owned     = OrderService::ownsProduct($userId, $productId);
$balance   = WalletService::balance($userId);
$pinStatus = PinService::status($userId);
$stock     = OrderService::stockFor($productId);
$soldOut   = ($stock !== null && $stock <= 0);
$enough    = ((float) $balance + 0.009 >= (float) $price);
$thumbUrl  = ImageService::thumbnailUrl($product['thumbnail']);

$pageTitle = 'Checkout';
$extraCss  = ['account.css', 'shop.css', 'auth.css'];
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="account-page">
    <div class="container">
        <div class="page-head">
            <h1>Checkout</h1>
            <a class="btn btn-outline" href="<?php echo e(url('product.php?slug=' . rawurlencode($product['slug']))); ?>">Back to product</a>
        </div>

        <div class="card form-card" style="max-width:560px">
            <div style="display:flex;gap:14px;align-items:center">
                <div class="product-media" style="width:88px;flex:none;border-radius:12px;aspect-ratio:1/1">
                    <?php if ($thumbUrl): ?>
                        <img src="<?php echo e($thumbUrl); ?>" alt="" width="88" height="88">
                    <?php else: ?>
                        <span aria-hidden="true">&#128230;</span>
                    <?php endif; ?>
                </div>
                <div style="min-width:0">
                    <div class="product-cat"><?php echo e($product['category_name']); ?></div>
                    <h2 style="margin:2px 0 4px;font-size:1.1rem"><?php echo e($product['title']); ?></h2>
                    <div class="price"><?php echo e(format_money($price)); ?></div>
                </div>
            </div>

            <hr style="border:0;border-top:1px solid var(--border);margin:16px 0">

            <?php if ($owned): ?>
                <div class="alert alert-success" role="alert">
                    <strong>You own this product.</strong> It is in your account.
                </div>
                <a class="btn btn-primary btn-block" href="<?php echo e(url('purchases.php')); ?>">Go to My Purchases</a>
            <?php elseif ($soldOut): ?>
                <div class="alert alert-warning" role="alert"><strong>Sold out.</strong> This product has already been bought by someone else.</div>
                <a class="btn btn-primary btn-block" href="<?php echo e(url('marketplace.php')); ?>">Browse other products</a>
            <?php elseif ($product['availability'] !== 'available'): ?>
                <div class="alert alert-warning" role="alert">This product cannot be bought right now. Please check back later.</div>
            <?php else: ?>
                <p>Wallet balance: <strong><?php echo e(format_money($balance)); ?></strong></p>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-error" role="alert"><?php echo e($error); ?></div>
                <?php endif; ?>

                <?php if (!$enough): ?>
                    <div class="alert alert-warning" role="alert">
                        You need <strong><?php echo e(format_money((string) ((float) $price - (float) $balance))); ?></strong> more in your wallet to buy this.
                    </div>
                    <a class="btn btn-primary btn-block" href="<?php echo e(url('add-funds.php')); ?>">Add funds</a>
                <?php elseif (!$pinStatus['set']): ?>
                    <div class="alert alert-warning" role="alert">You need a payment PIN to pay from your wallet.</div>
                    <a class="btn btn-primary btn-block" href="<?php echo e(url('payment-pin.php')); ?>">Create my PIN</a>
                <?php elseif ($pinStatus['locked']): ?>
                    <div class="alert alert-warning" role="alert">
                        Your payment PIN is locked. Try again in about <?php echo e((string) $pinStatus['minutes_left']); ?> minutes,
                        or <a href="<?php echo e(url('forgot-pin.php')); ?>">reset it by email</a>.
                    </div>
                <?php else: ?>
                    <form method="post" action="<?php echo e(url($checkoutUrl)); ?>" data-loading autocomplete="off">
                        <?php echo Csrf::field(); ?>

                        <div class="field">
                            <label for="pin">Enter your payment PIN to pay <?php echo e(format_money($price)); ?></label>
                            <input type="password" id="pin" name="pin" inputmode="numeric" pattern="[0-9]*"
                                   maxlength="4" autocomplete="off" required>
                        </div>

                        <button class="btn btn-primary btn-block" type="submit">Pay <?php echo e(format_money($price)); ?></button>
                    </form>
                    <p class="muted" style="margin-top:12px">
                        <a href="<?php echo e(url('forgot-pin.php')); ?>">Forgot your PIN?</a>
                    </p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>