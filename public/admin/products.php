<?php
define('ADMIN_AREA', true);
require __DIR__ . '/../../app/bootstrap.php';
require BASE_PATH . '/app/services/CategoryService.php';
require BASE_PATH . '/app/services/ProductService.php';
require BASE_PATH . '/app/services/ProductFileService.php';
require BASE_PATH . '/app/services/ImageService.php';

AdminAuth::requireRole(['super_admin', 'admin']);
$adminId = AdminAuth::id();

// Builds "admin/products.php?q=...&category=..." from whitelisted filter values only
$buildPath = function (array $params): string {
    $clean = [];
    foreach (['q', 'category', 'status', 'page'] as $key) {
        $value = $params[$key] ?? '';
        if (is_string($value) && $value !== '' && $value !== '0') {
            $clean[$key] = mb_substr($value, 0, 100, 'UTF-8');
        }
    }
    return 'admin/products.php' . ($clean ? '?' . http_build_query($clean) : '');
};

// Publish / feature / delete buttons
if (is_post()) {
    Csrf::requireValid();

    $action = input_string($_POST, 'action', 30);
    $rawId  = $_POST['id'] ?? '';
    $id     = (is_string($rawId) && ctype_digit($rawId)) ? (int) $rawId : 0;

    $product = $id > 0 ? ProductService::find($id) : null;

    try {
        if (!$product) {
            flash_set('error', 'That product no longer exists.');
        } elseif ($action === 'toggle_status') {
            $publish = ($product['status'] !== 'published');

            if ($publish && ProductFileService::count($id) < 1) {
                flash_set('error', 'Add at least one file to "' . $product['title'] . '" before publishing it.');
            } else {
                ProductService::setStatus($id, $publish ? 'published' : 'draft');
                AuditLog::record(
                    $adminId,
                    $publish ? 'product.publish' : 'product.unpublish',
                    'product',
                    $id,
                    ($publish ? 'Published' : 'Unpublished') . ' product "' . $product['title'] . '"'
                );
                flash_set('success', '"' . $product['title'] . '" is now ' . ($publish ? 'published.' : 'a draft (hidden).'));
            }
        } elseif ($action === 'toggle_featured') {
            $feature = ((int) $product['is_featured'] !== 1);
            ProductService::setFeatured($id, $feature);
            AuditLog::record(
                $adminId,
                $feature ? 'product.feature' : 'product.unfeature',
                'product',
                $id,
                ($feature ? 'Featured' : 'Un-featured') . ' product "' . $product['title'] . '"'
            );
            flash_set('success', '"' . $product['title'] . '" is ' . ($feature ? 'now featured.' : 'no longer featured.'));
        } elseif ($action === 'delete') {
            // Remember the stored files first: the database rows disappear with the product
            $storedFiles = ProductFileService::storedFilesOf($id);

            try {
                ProductService::delete($id);
                ImageService::deleteThumbnail($product['thumbnail']);
                ProductFileService::removeFromDisk($storedFiles);
                AuditLog::record($adminId, 'product.delete', 'product', $id, 'Deleted product "' . $product['title'] . '"');
                flash_set('success', '"' . $product['title'] . '" was deleted.');
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    flash_set('error', '"' . $product['title'] . '" has orders and cannot be deleted. Unpublish it instead.');
                } else {
                    throw $e;
                }
            }
        }
    } catch (Throwable $e) {
        error_log('Product action failed: ' . $e->getMessage());
        flash_set('error', 'Something went wrong. Please try again.');
    }

    // Go back to the same filtered page
    $back = [];
    parse_str(is_string($_POST['return_to'] ?? null) ? $_POST['return_to'] : '', $back);
    redirect($buildPath($back));
}

// ----- Filters (from the address bar) -----
$q              = input_string($_GET, 'q', 100);
$categoryFilter = (is_string($_GET['category'] ?? null) && ctype_digit($_GET['category'])) ? (int) $_GET['category'] : 0;
$statusFilter   = (is_string($_GET['status'] ?? null) && in_array($_GET['status'], ['draft', 'published'], true)) ? $_GET['status'] : '';
$pageNumber     = (is_string($_GET['page'] ?? null) && ctype_digit($_GET['page'])) ? max(1, (int) $_GET['page']) : 1;

$result     = ProductService::search($q, $categoryFilter, $statusFilter, $pageNumber);
$categories = CategoryService::all();
$fileCounts = ProductFileService::countsFor(array_column($result['items'], 'id'));

$currentParams = [
    'q'        => $q,
    'category' => $categoryFilter > 0 ? (string) $categoryFilter : '',
    'status'   => $statusFilter,
    'page'     => (string) $result['page'],
];
$returnTo = http_build_query(array_filter($currentParams, fn($v) => $v !== ''));

$pager = [
    'page'  => $result['page'],
    'pages' => $result['pages'],
    'url'   => function (int $p) use ($currentParams, $buildPath): string {
        return url($buildPath(array_merge($currentParams, ['page' => (string) $p])));
    },
];

$hasFilters = ($q !== '' || $categoryFilter > 0 || $statusFilter !== '');

$pageTitle = 'Products';
require BASE_PATH . '/app/views/admin/header.php';
?>

<section class="admin-page">
    <div class="container">
        <div class="page-head">
            <h1>Products <span class="muted" style="font-size:1rem;font-weight:400">(<?php echo e((string) $result['total']); ?>)</span></h1>
            <a class="btn btn-primary" href="<?php echo e(url('admin/product-form.php')); ?>">Add product</a>
        </div>

        <form class="filter-bar" method="get" action="<?php echo e(url('admin/products.php')); ?>">
            <input type="search" name="q" value="<?php echo e($q); ?>" placeholder="Search products" maxlength="100" aria-label="Search products">

            <select name="category" aria-label="Category">
                <option value="">All categories</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?php echo e((string) $c['id']); ?>" <?php echo ((int) $c['id'] === $categoryFilter) ? 'selected' : ''; ?>>
                        <?php echo e($c['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="status" aria-label="Status">
                <option value="">Any status</option>
                <option value="published" <?php echo $statusFilter === 'published' ? 'selected' : ''; ?>>Published</option>
                <option value="draft" <?php echo $statusFilter === 'draft' ? 'selected' : ''; ?>>Draft</option>
            </select>

            <div class="filter-buttons">
                <button class="btn btn-primary" type="submit">Filter</button>
                <?php if ($hasFilters): ?>
                    <a class="btn btn-outline" href="<?php echo e(url('admin/products.php')); ?>">Clear</a>
                <?php endif; ?>
            </div>
        </form>

        <?php if (!$result['items']): ?>
            <div class="empty-state">
                <div class="empty-icon">&#128230;</div>
                <?php if ($hasFilters): ?>
                    <h3>No products match your search</h3>
                    <p>Try different words or clear the filters.</p>
                <?php else: ?>
                    <h3>No products yet</h3>
                    <p>Add your first product to get started.</p>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr><th></th><th>Product</th><th>Category</th><th>Price</th><th>Files</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($result['items'] as $p): ?>
                            <?php
                            $isPublished = ($p['status'] === 'published');
                            $isFeatured  = ((int) $p['is_featured'] === 1);
                            $thumbUrl    = ImageService::thumbnailUrl($p['thumbnail']);
                            $fileCount   = $fileCounts[(int) $p['id']] ?? 0;
                            ?>
                            <tr>
                                <td>
                                    <?php if ($thumbUrl): ?>
                                        <img class="thumb" src="<?php echo e($thumbUrl); ?>" alt="" width="44" height="44" loading="lazy">
                                    <?php else: ?>
                                        <div class="thumb-placeholder" aria-hidden="true">&#128247;</div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo e(mb_strimwidth($p['title'], 0, 45, '...', 'UTF-8')); ?></strong>
                                    <div class="sub"><?php echo e($p['slug']); ?></div>
                                </td>
                                <td><?php echo e($p['category_name']); ?></td>
                                <td><?php echo e(format_money($p['price'])); ?></td>
                                <td>
                                    <?php if ($fileCount > 0): ?>
                                        <?php echo e((string) $fileCount); ?>
                                    <?php else: ?>
                                        <span class="badge badge-amber">None</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($isPublished): ?>
                                        <span class="badge badge-green">Published</span>
                                    <?php else: ?>
                                        <span class="badge badge-grey">Draft</span>
                                    <?php endif; ?>
                                    <?php if ($p['availability'] === 'unavailable'): ?>
                                        <span class="badge badge-amber">Unavailable</span>
                                    <?php endif; ?>
                                    <?php if ($isFeatured): ?>
                                        <span class="badge badge-green">&#9733; Featured</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="actions">
                                        <a class="btn btn-outline btn-sm" href="<?php echo e(url('admin/product-form.php?id=' . $p['id'])); ?>">Edit</a>
                                        <a class="btn btn-outline btn-sm" href="<?php echo e(url('admin/product-files.php?id=' . $p['id'])); ?>">Files &amp; info</a>

                                        <form class="inline-form" method="post" action="<?php echo e(url('admin/products.php')); ?>">
                                            <?php echo Csrf::field(); ?>
                                            <input type="hidden" name="id" value="<?php echo e((string) $p['id']); ?>">
                                            <input type="hidden" name="return_to" value="<?php echo e($returnTo); ?>">
                                            <input type="hidden" name="action" value="toggle_status">
                                            <button class="btn btn-outline btn-sm" type="submit"><?php echo $isPublished ? 'Unpublish' : 'Publish'; ?></button>
                                        </form>

                                        <form class="inline-form" method="post" action="<?php echo e(url('admin/products.php')); ?>">
                                            <?php echo Csrf::field(); ?>
                                            <input type="hidden" name="id" value="<?php echo e((string) $p['id']); ?>">
                                            <input type="hidden" name="return_to" value="<?php echo e($returnTo); ?>">
                                            <input type="hidden" name="action" value="toggle_featured">
                                            <button class="btn btn-outline btn-sm" type="submit"><?php echo $isFeatured ? 'Unfeature' : 'Feature'; ?></button>
                                        </form>

                                        <form class="inline-form" method="post" action="<?php echo e(url('admin/products.php')); ?>"
                                              data-confirm="Delete &quot;<?php echo e($p['title']); ?>&quot; and all its files? This cannot be undone.">
                                            <?php echo Csrf::field(); ?>
                                            <input type="hidden" name="id" value="<?php echo e((string) $p['id']); ?>">
                                            <input type="hidden" name="return_to" value="<?php echo e($returnTo); ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <button class="btn btn-danger btn-sm" type="submit">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php require BASE_PATH . '/app/views/partials/pagination.php'; ?>
        <?php endif; ?>
    </div>
</section>

<?php require BASE_PATH . '/app/views/admin/footer.php'; ?>