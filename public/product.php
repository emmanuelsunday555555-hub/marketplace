<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/CatalogService.php';
require BASE_PATH . '/app/services/ProductInfoService.php';
require BASE_PATH . '/app/services/ImageService.php';
require BASE_PATH . '/app/services/OrderService.php';

$slug    = is_string($_GET['slug'] ?? null) ? strtolower(trim($_GET['slug'])) : '';
$product = CatalogService::findBySlug($slug);

$extraCss = ['shop.css'];

// Drafts, hidden categories and unknown names all look exactly the same: not found
if (!$product) {
    http_response_code(404);
    $pageTitle = 'Product not found';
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
$info        = ProductInfoService::all($productId);
$files       = CatalogService::fileSummary($productId);
$related     = CatalogService::related((int) $product['category_id'], $productId, 4);
$thumbUrl    = ImageService::thumbnailUrl($product['thumbnail']);
$isAvailable = ($product['availability'] === 'available');
$loggedIn    = Auth::check();
$owned       = $loggedIn && OrderService::ownsProduct((int) Auth::id(), $productId);

$renderCards = function (array $items): void {
    echo '<div class="product-grid">';
    foreach ($items as $card) {
        require BASE_PATH . '/app/views/partials/product-card.php';
    }
    echo '</div>';
};

$pageTitle       = $product['title'];
$pageDescription = mb_strimwidth($product['short_description'], 0, 155, '...', 'UTF-8');
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="section">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?php echo e(url('')); ?>">Home</a> <span>/</span>
            <a href="<?php echo e(url('marketplace.php')); ?>">Marketplace</a> <span>/</span>
            <a href="<?php echo e(url('marketplace.php?category=' . rawurlencode($product['category_slug']))); ?>"><?php echo e($product['category_name']); ?></a> <span>/</span>
            <span class="current"><?php echo e(mb_strimwidth($product['title'], 0, 40, '...', 'UTF-8')); ?></span>
        </nav>

        <div class="detail-grid">
            <div class="detail-media">
                <?php if ($thumbUrl): ?>
                    <img src="<?php echo e($thumbUrl); ?>" alt="<?php echo e($product['title']); ?>" width="800" height="600">
                <?php else: ?>
                    <span aria-hidden="true">&#128230;</span>
                <?php endif; ?>
            </div>

            <div>
                <span class="product-cat"><?php echo e($product['category_name']); ?></span>
                <h1 class="detail-title"><?php echo e($product['title']); ?></h1>
                <p class="detail-short"><?php echo e($product['short_description']); ?></p>
                <div class="detail-price"><?php echo e(format_money($product['price'])); ?></div>

                <div class="buy-box">
                    <?php if ($owned): ?>
                        <div class="alert alert-success" role="alert" style="margin-bottom:10px"><strong>You own this product.</strong></div>
                        <a class="btn btn-primary btn-block" href="<?php echo e(url('purchases.php')); ?>">Go to My Purchases</a>
                    <?php elseif (!$isAvailable): ?>
                        <button class="btn btn-block" type="button" disabled>Currently unavailable</button>
                        <p class="buy-note">This product cannot be bought right now. Please check back later.</p>
                    <?php elseif (!$loggedIn): ?>
                        <a class="btn btn-primary btn-block" href="<?php echo e(url('login.php')); ?>">Log in to buy</a>
                        <a class="btn btn-outline btn-block" href="<?php echo e(url('register.php')); ?>">Create a free account</a>
                        <p class="buy-note">You get access to the files right after your payment is confirmed.</p>
                    <?php else: ?>
                        <a class="btn btn-primary btn-block" href="<?php echo e(url('checkout.php?slug=' . rawurlencode($product['slug']))); ?>">Buy now</a>
                        <p class="buy-note">You pay from your wallet with your payment PIN.</p>
                    <?php endif; ?>
                </div>

                <?php if ($files['total'] > 0): ?>
                    <p class="buy-note">
                        <strong>Includes:</strong>
                        <?php echo e((string) $files['total']); ?> file<?php echo $files['total'] === 1 ? '' : 's'; ?>
                        <?php if ($files['formats'] !== ''): ?>(<?php echo e($files['formats']); ?>)<?php endif; ?>
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <div class="detail-section">
            <h2>Description</h2>
            <p><?php echo nl2br(e($product['description'])); ?></p>
        </div>

        <?php if ($product['what_you_receive'] !== null && $product['what_you_receive'] !== ''): ?>
            <div class="detail-section">
                <h2>What you receive</h2>
                <p><?php echo nl2br(e($product['what_you_receive'])); ?></p>
            </div>
        <?php endif; ?>

        <?php if ($info): ?>
            <div class="detail-section">
                <h2>Additional information</h2>
                <table class="info-table">
                    <tbody>
                        <?php foreach ($info as $row): ?>
                            <tr>
                                <th scope="row"><?php echo e($row['label']); ?></th>
                                <td><?php echo e($row['info_value']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr>
                            <th scope="row">Added</th>
                            <td><?php echo e(date('j F Y', strtotime((string) $product['created_at']))); ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($related): ?>
            <div class="detail-section">
                <h2>More in <?php echo e($product['category_name']); ?></h2>
                <?php $renderCards($related); ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>