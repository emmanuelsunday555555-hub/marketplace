<?php
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/CatalogService.php';
require BASE_PATH . '/app/services/ImageService.php';

// ----- Read and clean what the visitor asked for -----
$q    = input_string($_GET, 'q', 100);
$sort = (is_string($_GET['sort'] ?? null) && in_array($_GET['sort'], ['newest', 'price_asc', 'price_desc', 'popular'], true))
    ? $_GET['sort'] : 'newest';
$pageNumber = (is_string($_GET['page'] ?? null) && ctype_digit($_GET['page'])) ? max(1, (int) $_GET['page']) : 1;

$categories   = CatalogService::categories();
$categorySlug = '';
$activeCategory = null;

if (is_string($_GET['category'] ?? null)) {
    foreach ($categories as $c) {
        if ($c['slug'] === $_GET['category']) {
            $categorySlug   = $c['slug'];
            $activeCategory = $c;
            break;
        }
    }
}

$result = CatalogService::browse($q, $categorySlug, $sort, $pageNumber);

// Builds a marketplace address that keeps the current search, category and sort
$buildUrl = function (array $override) use ($q, $categorySlug, $sort): string {
    $params = array_merge([
        'q'        => $q,
        'category' => $categorySlug,
        'sort'     => $sort === 'newest' ? '' : $sort,
        'page'     => '',
    ], $override);

    $params = array_filter($params, fn($v) => (string) $v !== '');

    return url('marketplace.php' . ($params ? '?' . http_build_query($params) : ''));
};

$pager = [
    'page'  => $result['page'],
    'pages' => $result['pages'],
    'url'   => function (int $p) use ($buildUrl): string {
        return $buildUrl(['page' => $p > 1 ? (string) $p : '']);
    },
];

$renderCards = function (array $items): void {
    echo '<div class="product-grid">';
    foreach ($items as $card) {
        require BASE_PATH . '/app/views/partials/product-card.php';
    }
    echo '</div>';
};

$hasFilters = ($q !== '' || $categorySlug !== '');
$sortLabels = [
    'newest'     => 'Newest first',
    'price_asc'  => 'Price: low to high',
    'price_desc' => 'Price: high to low',
    'popular'    => 'Most popular',
];

$pageTitle       = $activeCategory ? $activeCategory['name'] : 'Marketplace';
$pageDescription = $activeCategory && !empty($activeCategory['description'])
    ? $activeCategory['description']
    : 'Browse and search our digital products.';
$extraCss = ['shop.css'];
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="section">
    <div class="container">
        <h1><?php echo e($activeCategory ? $activeCategory['name'] : 'Marketplace'); ?></h1>

        <?php if ($activeCategory && !empty($activeCategory['description'])): ?>
            <p class="muted"><?php echo e($activeCategory['description']); ?></p>
        <?php endif; ?>

        <?php if ($categories): ?>
            <nav class="chips" aria-label="Categories">
                <a class="chip <?php echo $categorySlug === '' ? 'active' : ''; ?>"
                   href="<?php echo e($buildUrl(['category' => '', 'page' => ''])); ?>">All</a>
                <?php foreach ($categories as $c): ?>
                    <a class="chip <?php echo $categorySlug === $c['slug'] ? 'active' : ''; ?>"
                       href="<?php echo e($buildUrl(['category' => $c['slug'], 'page' => ''])); ?>">
                        <?php echo e($c['name']); ?>
                    </a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>

        <form class="shop-toolbar" method="get" action="<?php echo e(url('marketplace.php')); ?>">
            <?php if ($categorySlug !== ''): ?>
                <input type="hidden" name="category" value="<?php echo e($categorySlug); ?>">
            <?php endif; ?>

            <div class="toolbar-row">
                <input type="search" name="q" value="<?php echo e($q); ?>" placeholder="Search products" maxlength="100" aria-label="Search products">
                <button class="btn btn-primary" type="submit">Search</button>
            </div>

            <select name="sort" aria-label="Sort by" onchange="this.form.submit()">
                <?php foreach ($sortLabels as $value => $label): ?>
                    <option value="<?php echo e($value); ?>" <?php echo $sort === $value ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                <?php endforeach; ?>
            </select>
        </form>

        <?php if (!$result['items']): ?>
            <div class="empty-state">
                <div class="empty-icon">&#128269;</div>
                <?php if ($hasFilters): ?>
                    <h3>No products found</h3>
                    <p>Try different words, or look at everything.</p>
                    <a class="btn btn-primary" href="<?php echo e(url('marketplace.php')); ?>">Show all products</a>
                <?php else: ?>
                    <h3>No products yet</h3>
                    <p>New content is on the way. Please check back soon.</p>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p class="result-count">
                <?php echo e((string) $result['total']); ?> product<?php echo $result['total'] === 1 ? '' : 's'; ?>
                <?php if ($q !== ''): ?> for &ldquo;<?php echo e($q); ?>&rdquo;<?php endif; ?>
            </p>

            <?php $renderCards($result['items']); ?>

            <?php require BASE_PATH . '/app/views/partials/pagination.php'; ?>
        <?php endif; ?>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>