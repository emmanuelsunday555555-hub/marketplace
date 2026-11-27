<?php
define('ADMIN_AREA', true);
require __DIR__ . '/../../app/bootstrap.php';
require BASE_PATH . '/app/services/CategoryService.php';
require BASE_PATH . '/app/services/ProductService.php';
require BASE_PATH . '/app/services/ProductFileService.php';
require BASE_PATH . '/app/services/ImageService.php';

AdminAuth::requireRole(['super_admin', 'admin']);
$adminId = AdminAuth::id();

// ?id=5 means "edit product 5"; no id means "create a new one"
$rawId  = $_GET['id'] ?? '';
$id     = (is_string($rawId) && ctype_digit($rawId)) ? (int) $rawId : 0;
$isEdit = $id > 0;

$product = null;
if ($isEdit) {
    $product = ProductService::find($id);

    if (!$product) {
        flash_set('error', 'That product no longer exists.');
        redirect('admin/products.php');
    }
}

$categories = CategoryService::all();
$errors     = [];

$old = [
    'title'             => $product['title'] ?? '',
    'category_id'       => (string) ($product['category_id'] ?? ''),
    'short_description' => $product['short_description'] ?? '',
    'description'       => $product['description'] ?? '',
    'what_you_receive'  => $product['what_you_receive'] ?? '',
    'price'             => $product['price'] ?? '',
    'availability'      => $product['availability'] ?? 'available',
    'status'            => $product['status'] ?? 'draft',
    'is_featured'       => !empty($product['is_featured']),
];

if (is_post()) {
    Csrf::requireValid();

    $old['title']             = input_string($_POST, 'title', 150);
    $old['category_id']       = input_string($_POST, 'category_id', 10);
    $old['short_description'] = input_string($_POST, 'short_description', 300);
    $old['description']       = input_string($_POST, 'description', 10000);
    $old['what_you_receive']  = input_string($_POST, 'what_you_receive', 1000);
    $old['price']             = input_string($_POST, 'price', 15);
    $old['availability']      = input_string($_POST, 'availability', 20);
    $old['status']            = input_string($_POST, 'status', 20);
    $old['is_featured']       = isset($_POST['is_featured']);

    $errors = ProductService::validate($old);

    // A product cannot be published until it has something to deliver
    if (!isset($errors['status']) && $old['status'] === 'published') {
        $fileCount = $isEdit ? ProductFileService::count($id) : 0;

        if ($fileCount < 1) {
            $errors['status'] = 'Add at least one file before publishing. Save as a draft, upload the files, then publish.';
        }
    }

    // The thumbnail is processed only when everything else is fine
    $newThumbnail  = null;
    $fileWasChosen = isset($_FILES['thumbnail']) && ($_FILES['thumbnail']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

    if (!$errors && $fileWasChosen) {
        $saved = ImageService::saveThumbnail($_FILES['thumbnail']);

        if ($saved['ok']) {
            $newThumbnail = $saved['file'];
        } else {
            $errors['thumbnail'] = $saved['error'];
        }
    }

    if (!$errors) {
        $data = [
            'category_id'       => (int) $old['category_id'],
            'title'             => $old['title'],
            'short_description' => $old['short_description'],
            'description'       => $old['description'],
            'what_you_receive'  => $old['what_you_receive'],
            'price'             => ProductService::parsePrice($old['price']),
            'availability'      => $old['availability'],
            'status'            => $old['status'],
            'is_featured'       => $old['is_featured'],
        ];

        try {
            if ($isEdit) {
                // null = keep the current image, '' = remove it, name = use the new one
                $thumbnailChange = null;
                if ($newThumbnail !== null) {
                    $thumbnailChange = $newThumbnail;
                } elseif (isset($_POST['remove_thumbnail'])) {
                    $thumbnailChange = '';
                }

                ProductService::update($id, $data, $thumbnailChange);

                if ($thumbnailChange !== null) {
                    ImageService::deleteThumbnail($product['thumbnail']); // old file is no longer needed
                }

                AuditLog::record(
                    $adminId,
                    'product.update',
                    'product',
                    $id,
                    'Edited product "' . $data['title'] . '"' . ($thumbnailChange !== null ? ' (image changed)' : '')
                );

                if ($product['price'] !== $data['price']) {
                    AuditLog::record(
                        $adminId,
                        'product.price_change',
                        'product',
                        $id,
                        'Price of "' . $data['title'] . '" changed from ' . $product['price'] . ' to ' . $data['price']
                    );
                }

                flash_set('success', 'Product updated.');
                redirect('admin/products.php');
            }

            $newId = ProductService::create($data, $newThumbnail);

            AuditLog::record(
                $adminId,
                'product.create',
                'product',
                $newId,
                'Created product "' . $data['title'] . '" at price ' . $data['price']
            );

            // Straight on to adding the product's files
            flash_set('success', 'Product created. Now add its files.');
            redirect('admin/product-files.php?id=' . $newId);
        } catch (Throwable $e) {
            // Saving failed: do not leave the freshly uploaded image lying around
            ImageService::deleteThumbnail($newThumbnail);
            error_log('Saving product failed: ' . $e->getMessage());
            $errors['form'] = 'Something went wrong. Please try again.';
        }
    }
}

$fieldClass = function (string $key) use ($errors): string {
    return isset($errors[$key]) ? 'field has-error' : 'field';
};

$currentThumbUrl = $product ? ImageService::thumbnailUrl($product['thumbnail']) : null;

$pageTitle = $isEdit ? 'Edit product' : 'Add product';
$extraCss  = ['auth.css'];
require BASE_PATH . '/app/views/admin/header.php';
?>

<section class="admin-page">
    <div class="container">
        <div class="page-head">
            <h1><?php echo e($pageTitle); ?></h1>
            <div class="actions">
                <?php if ($isEdit): ?>
                    <a class="btn btn-primary" href="<?php echo e(url('admin/product-files.php?id=' . $id)); ?>">Files &amp; info</a>
                <?php endif; ?>
                <a class="btn btn-outline" href="<?php echo e(url('admin/products.php')); ?>">Back to products</a>
            </div>
        </div>

        <?php if (!$categories): ?>
            <div class="alert alert-warning" role="alert">
                You need at least one category before adding products.
                <a href="<?php echo e(url('admin/category-form.php')); ?>">Create a category</a>
            </div>
        <?php endif; ?>

        <div class="card form-card">
            <?php if (isset($errors['form'])): ?>
                <div class="alert alert-error" role="alert"><?php echo e($errors['form']); ?></div>
            <?php elseif ($errors): ?>
                <div class="alert alert-error" role="alert">Please fix the highlighted fields.</div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data"
                  action="<?php echo e(url('admin/product-form.php' . ($isEdit ? '?id=' . $id : ''))); ?>"
                  data-loading>
                <?php echo Csrf::field(); ?>

                <div class="<?php echo e($fieldClass('title')); ?>">
                    <label for="title">Title</label>
                    <input type="text" id="title" name="title" value="<?php echo e($old['title']); ?>" maxlength="150" required>
                    <?php if (isset($errors['title'])): ?>
                        <div class="field-error"><?php echo e($errors['title']); ?></div>
                    <?php endif; ?>
                </div>

                <div class="<?php echo e($fieldClass('category_id')); ?>">
                    <label for="category_id">Category</label>
                    <select id="category_id" name="category_id" required>
                        <option value="">Choose a category</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?php echo e((string) $c['id']); ?>" <?php echo ((string) $c['id'] === $old['category_id']) ? 'selected' : ''; ?>>
                                <?php echo e($c['name']); ?><?php echo ((int) $c['is_published'] !== 1) ? ' (hidden)' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['category_id'])): ?>
                        <div class="field-error"><?php echo e($errors['category_id']); ?></div>
                    <?php endif; ?>
                </div>

                <div class="<?php echo e($fieldClass('short_description')); ?>">
                    <label for="short_description">Short description</label>
                    <textarea id="short_description" name="short_description" rows="2" maxlength="300" required><?php echo e($old['short_description']); ?></textarea>
                    <div class="help">Shown on product cards (10 to 300 characters).</div>
                    <?php if (isset($errors['short_description'])): ?>
                        <div class="field-error"><?php echo e($errors['short_description']); ?></div>
                    <?php endif; ?>
                </div>

                <div class="<?php echo e($fieldClass('description')); ?>">
                    <label for="description">Full description</label>
                    <textarea id="description" name="description" rows="7" maxlength="10000" required><?php echo e($old['description']); ?></textarea>
                    <?php if (isset($errors['description'])): ?>
                        <div class="field-error"><?php echo e($errors['description']); ?></div>
                    <?php endif; ?>
                </div>

                <div class="<?php echo e($fieldClass('what_you_receive')); ?>">
                    <label for="what_you_receive">What the customer receives (optional)</label>
                    <textarea id="what_you_receive" name="what_you_receive" rows="3" maxlength="1000"><?php echo e($old['what_you_receive']); ?></textarea>
                    <div class="help">For example: "1 ZIP file with 3 documents, ready to download after payment."</div>
                    <?php if (isset($errors['what_you_receive'])): ?>
                        <div class="field-error"><?php echo e($errors['what_you_receive']); ?></div>
                    <?php endif; ?>
                </div>

                <div class="form-row">
                    <div class="<?php echo e($fieldClass('price')); ?>">
                        <label for="price">Price (<?php echo e(APP_CURRENCY); ?>)</label>
                        <input type="text" id="price" name="price" value="<?php echo e((string) $old['price']); ?>"
                               inputmode="decimal" maxlength="15" placeholder="1500.00" required>
                        <?php if (isset($errors['price'])): ?>
                            <div class="field-error"><?php echo e($errors['price']); ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="<?php echo e($fieldClass('availability')); ?>">
                        <label for="availability">Availability</label>
                        <select id="availability" name="availability">
                            <option value="available" <?php echo $old['availability'] === 'available' ? 'selected' : ''; ?>>Available</option>
                            <option value="unavailable" <?php echo $old['availability'] === 'unavailable' ? 'selected' : ''; ?>>Unavailable (cannot be bought)</option>
                        </select>
                        <?php if (isset($errors['availability'])): ?>
                            <div class="field-error"><?php echo e($errors['availability']); ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="<?php echo e($fieldClass('status')); ?>">
                    <label for="status">Status</label>
                    <select id="status" name="status">
                        <option value="draft" <?php echo $old['status'] === 'draft' ? 'selected' : ''; ?>>Draft (hidden from customers)</option>
                        <option value="published" <?php echo $old['status'] === 'published' ? 'selected' : ''; ?>>Published (visible to customers)</option>
                    </select>
                    <div class="help">A product can only be published once it has at least one file.</div>
                    <?php if (isset($errors['status'])): ?>
                        <div class="field-error"><?php echo e($errors['status']); ?></div>
                    <?php endif; ?>
                </div>

                <div class="<?php echo e($fieldClass('thumbnail')); ?>">
                    <label for="thumbnail">Thumbnail image (optional)</label>

                    <?php if ($currentThumbUrl): ?>
                        <img class="preview" src="<?php echo e($currentThumbUrl); ?>" alt="Current thumbnail" width="140" height="140">
                        <label class="check">
                            <input type="checkbox" name="remove_thumbnail" value="1">
                            <span>Remove the current image</span>
                        </label>
                    <?php endif; ?>

                    <input type="file" id="thumbnail" name="thumbnail" accept="image/jpeg,image/png,image/webp">
                    <div class="help">JPG, PNG or WebP, up to 2 MB. If the form shows an error, please choose the image again.</div>
                    <?php if (isset($errors['thumbnail'])): ?>
                        <div class="field-error"><?php echo e($errors['thumbnail']); ?></div>
                    <?php endif; ?>
                </div>

                <label class="check">
                    <input type="checkbox" name="is_featured" value="1" <?php echo $old['is_featured'] ? 'checked' : ''; ?>>
                    <span>Featured (shown in the homepage's featured section)</span>
                </label>

                <button class="btn btn-primary btn-block" type="submit" style="margin-top:12px">
                    <?php echo $isEdit ? 'Save changes' : 'Create product'; ?>
                </button>
            </form>
        </div>
    </div>
</section>

<?php require BASE_PATH . '/app/views/admin/footer.php'; ?>