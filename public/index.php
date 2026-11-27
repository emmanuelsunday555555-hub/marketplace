<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/CatalogService.php';
require BASE_PATH . '/app/services/ImageService.php';

// A logged-in customer does not need the welcome page: send them to their own home
if (Auth::check()) {
    redirect('dashboard.php');
}

$categories = array_values(array_filter(
    CatalogService::categories(),
    fn($c) => (int) $c['product_count'] > 0
));
$featured = CatalogService::featured(8);
$popular  = CatalogService::popular(8);
$latest   = CatalogService::latest(8);

$renderCards = function (array $items): void {
    echo '<div class="product-grid">';
    foreach ($items as $card) {
        require BASE_PATH . '/app/views/partials/product-card.php';
    }
    echo '</div>';
};

$pageTitle = 'Home';
$extraCss  = ['shop.css'];
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="hero">
    <div class="container">
        <h1>Quality digital content, delivered securely.</h1>
        <p>Create a free account, add funds to your wallet and get access to your purchases from any device.</p>
        <div class="hero-actions">
            <a class="btn btn-light" href="<?php echo e(url('marketplace.php')); ?>">Browse marketplace</a>
            <a class="btn btn-outline-light" href="<?php echo e(url('register.php')); ?>">Create free account</a>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="grid grid-3">
            <div class="trust-item">
                <div class="trust-icon">&#128274;</div>
                <h3>Secure payments</h3>
                <p>Every payment is verified before anything is unlocked.</p>
            </div>
            <div class="trust-item">
                <div class="trust-icon">&#128230;</div>
                <h3>Protected downloads</h3>
                <p>Only you can access what you have paid for.</p>
            </div>
            <div class="trust-item">
                <div class="trust-icon">&#128172;</div>
                <h3>Friendly support</h3>
                <p>Real help whenever you have a question.</p>
            </div>
        </div>
    </div>
</section>

<?php if ($categories): ?>
    <section class="section">
        <div class="container">
            <div class="section-head">
                <h2>Browse by category</h2>
            </div>
            <div class="category-grid">
                <?php foreach ($categories as $c): ?>
                    <a class="category-card" href="<?php echo e(url('marketplace.php?category=' . rawurlencode($c['slug']))); ?>">
                        <strong><?php echo e($c['name']); ?></strong>
                        <span><?php echo e((string) $c['product_count']); ?> product<?php echo (int) $c['product_count'] === 1 ? '' : 's'; ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php endif; ?>

<?php if ($featured): ?>
    <section class="section">
        <div class="container">
            <div class="section-head">
                <h2>Featured products</h2>
                <a href="<?php echo e(url('marketplace.php')); ?>">View all</a>
            </div>
            <?php $renderCards($featured); ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($popular): ?>
    <section class="section">
        <div class="container">
            <div class="section-head">
                <h2>Popular products</h2>
                <a href="<?php echo e(url('marketplace.php?sort=popular')); ?>">View all</a>
            </div>
            <?php $renderCards($popular); ?>
        </div>
    </section>
<?php endif; ?>

<section class="section">
    <div class="container">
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
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="section-title">
            <h2>How it works</h2>
            <p>Four simple steps, even if it is your first time.</p>
        </div>
        <div class="grid grid-4">
            <div class="card step">
                <div class="step-number">1</div>
                <h3>Create an account</h3>
                <p>Sign up and verify your email.</p>
            </div>
            <div class="card step">
                <div class="step-number">2</div>
                <h3>Add funds</h3>
                <p>Top up your wallet safely.</p>
            </div>
            <div class="card step">
                <div class="step-number">3</div>
                <h3>Choose a product</h3>
                <p>Browse, search and pick what you need.</p>
            </div>
            <div class="card step">
                <div class="step-number">4</div>
                <h3>Download</h3>
                <p>Access it right away from My Purchases.</p>
            </div>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="cta-band">
            <h2>Ready to get started?</h2>
            <p>It takes less than a minute to create your account.</p>
            <a class="btn btn-light" href="<?php echo e(url('register.php')); ?>">Create free account</a>
        </div>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>