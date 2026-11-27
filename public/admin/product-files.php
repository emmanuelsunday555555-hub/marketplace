<?php
define('ADMIN_AREA', true);
require __DIR__ . '/../../app/bootstrap.php';
require BASE_PATH . '/app/services/ProductService.php';
require BASE_PATH . '/app/services/ProductFileService.php';
require BASE_PATH . '/app/services/ProductInfoService.php';

AdminAuth::requireRole(['super_admin', 'admin']);
$adminId = AdminAuth::id();

$rawId     = $_GET['id'] ?? '';
$productId = (is_string($rawId) && ctype_digit($rawId)) ? (int) $rawId : 0;
$product   = $productId > 0 ? ProductService::find($productId) : null;

if (!$product) {
    flash_set('error', 'That product no longer exists.');
    redirect('admin/products.php');
}

$self       = 'admin/product-files.php?id=' . $productId;
$infoErrors = [];
$infoRows   = null; // set when saving fails, so the typed values are shown again

// The browser sent more than PHP accepts: PHP then throws away the whole form
if (is_post() && empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    flash_set('error', 'The upload was larger than this server allows (limit ' . ini_get('post_max_size') . ' per upload).');
    redirect($self);
}

if (is_post()) {
    Csrf::requireValid();

    $action = input_string($_POST, 'action', 30);

    try {
        if ($action === 'upload_files') {
            $uploads = ProductFileService::normalizeUploads($_FILES['files'] ?? []);

            if (!$uploads) {
                flash_set('error', 'Please choose at least one file.');
            } elseif (count($uploads) > ProductFileService::MAX_UPLOADS_PER_REQUEST) {
                flash_set('error', 'Please upload at most ' . ProductFileService::MAX_UPLOADS_PER_REQUEST . ' files at a time.');
            } elseif (ProductFileService::count($productId) + count($uploads) > ProductFileService::MAX_FILES_PER_PRODUCT) {
                flash_set('error', 'A product can have at most ' . ProductFileService::MAX_FILES_PER_PRODUCT . ' files.');
            } else {
                $added = 0;

                foreach ($uploads as $upload) {
                    $result = ProductFileService::add($productId, $upload);

                    if ($result['ok']) {
                        $added++;
                        AuditLog::record(
                            $adminId,
                            'product.file_add',
                            'product',
                            $productId,
                            'Added file "' . $result['file']['name'] . '" (' . ProductFileService::formatSize($result['file']['size']) . ') to "' . $product['title'] . '"'
                        );
                    } else {
                        flash_set('error', mb_substr($upload['name'], 0, 80, 'UTF-8') . ': ' . $result['error']);
                    }
                }

                if ($added > 0) {
                    flash_set('success', $added === 1 ? '1 file uploaded.' : $added . ' files uploaded.');
                }
            }

            redirect($self);
        }

        if ($action === 'delete_file') {
            $rawFileId = $_POST['file_id'] ?? '';
            $fileId    = (is_string($rawFileId) && ctype_digit($rawFileId)) ? (int) $rawFileId : 0;
            $file      = $fileId > 0 ? ProductFileService::find($fileId) : null;

            // The file must exist AND belong to THIS product
            if (!$file || (int) $file['product_id'] !== $productId) {
                flash_set('error', 'That file no longer exists.');
            } else {
                ProductFileService::delete($file);
                AuditLog::record($adminId, 'product.file_delete', 'product', $productId, 'Deleted file "' . $file['original_name'] . '" from "' . $product['title'] . '"');
                flash_set('success', 'File "' . $file['original_name'] . '" was deleted.');

                // A published product must always have something to deliver
                if ($product['status'] === 'published' && ProductFileService::count($productId) === 0) {
                    ProductService::setStatus($productId, 'draft');
                    AuditLog::record($adminId, 'product.unpublish', 'product', $productId, '"' . $product['title'] . '" set to draft automatically: its last file was deleted');
                    flash_set('warning', 'This product has no files left, so it was changed to a draft (hidden from customers).');
                }
            }

            redirect($self);
        }

        if ($action === 'save_info') {
            $parsed = ProductInfoService::parse($_POST['info_label'] ?? [], $_POST['info_value'] ?? []);

            if ($parsed['errors']) {
                $infoErrors = $parsed['errors'];
                $infoRows   = $parsed['rows'];
            } else {
                ProductInfoService::replaceAll($productId, $parsed['rows']);
                AuditLog::record($adminId, 'product.info_update', 'product', $productId, 'Updated additional information of "' . $product['title'] . '" (' . count($parsed['rows']) . ' rows)');
                flash_set('success', 'Additional information saved.');
                redirect($self);
            }
        }
    } catch (Throwable $e) {
        error_log('Product files page failed: ' . $e->getMessage());
        flash_set('error', 'Something went wrong. Please try again.');
        redirect($self);
    }
}

$files = ProductFileService::listForProduct($productId);

if ($infoRows === null) {
    $infoRows = [];
    foreach (ProductInfoService::all($productId) as $row) {
        $infoRows[] = ['label' => $row['label'], 'value' => $row['info_value']];
    }
}

// Always show a few empty rows to type into (up to the maximum)
$targetRows = min(ProductInfoService::MAX_ROWS, count($infoRows) + 3);
while (count($infoRows) < $targetRows) {
    $infoRows[] = ['label' => '', 'value' => ''];
}

$acceptList = '.' . implode(',.', ProductFileService::allowedExtensions());

$pageTitle = 'Files and information';
$extraCss  = ['auth.css'];
require BASE_PATH . '/app/views/admin/header.php';
?>

<section class="admin-page">
    <div class="container">
        <div class="page-head">
            <h1>Files &amp; information</h1>
            <a class="btn btn-outline" href="<?php echo e(url('admin/products.php')); ?>">Back to products</a>
        </div>
        <p class="subtitle">
            <?php echo e($product['title']); ?> &middot;
            <?php echo $product['status'] === 'published'
                ? '<span class="badge badge-green">Published</span>'
                : '<span class="badge badge-grey">Draft</span>'; ?>
            &middot; <a href="<?php echo e(url('admin/product-form.php?id=' . $productId)); ?>">Edit product details</a>
        </p>

        <div class="card">
            <h2>Product files</h2>
            <p class="muted">These are what customers receive after paying. They are stored privately and can never be reached by a web address.</p>

            <?php if (!$files): ?>
                <div class="empty-state">
                    <div class="empty-icon">&#128196;</div>
                    <h3>No files yet</h3>
                    <p>Upload at least one file. A product cannot be published without one.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr><th>File</th><th>Size</th><th>Added</th><th>Actions</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($files as $f): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo e(mb_strimwidth($f['original_name'], 0, 45, '...', 'UTF-8')); ?></strong>
                                        <div class="sub"><?php echo e(strtoupper($f['extension'])); ?></div>
                                    </td>
                                    <td><?php echo e(ProductFileService::formatSize((int) $f['file_size'])); ?></td>
                                    <td><?php echo e(date('j M Y, g:i A', strtotime((string) $f['created_at']))); ?></td>
                                    <td>
                                        <div class="actions">
                                            <a class="btn btn-outline btn-sm" href="<?php echo e(url('admin/product-file.php?id=' . $f['id'])); ?>">Download</a>

                                            <form class="inline-form" method="post" action="<?php echo e(url($self)); ?>"
                                                  data-confirm="Delete the file &quot;<?php echo e($f['original_name']); ?>&quot;? This cannot be undone.">
                                                <?php echo Csrf::field(); ?>
                                                <input type="hidden" name="action" value="delete_file">
                                                <input type="hidden" name="file_id" value="<?php echo e((string) $f['id']); ?>">
                                                <button class="btn btn-danger btn-sm" type="submit">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" action="<?php echo e(url($self)); ?>" data-loading style="margin-top:16px">
                <?php echo Csrf::field(); ?>
                <input type="hidden" name="action" value="upload_files">

                <div class="field">
                    <label for="files">Add files</label>
                    <input type="file" id="files" name="files[]" multiple accept="<?php echo e($acceptList); ?>">
                    <div class="help">
                        Allowed: <?php echo e(strtoupper(implode(', ', ProductFileService::allowedExtensions()))); ?>.
                        Up to <?php echo e(ProductFileService::formatSize(ProductFileService::MAX_BYTES)); ?> per file,
                        <?php echo e((string) ProductFileService::MAX_UPLOADS_PER_REQUEST); ?> files at a time.
                    </div>
                </div>

                <button class="btn btn-primary" type="submit">Upload files</button>
            </form>
        </div>

        <div class="card" style="margin-top:20px">
            <h2>Additional information</h2>
            <p class="muted">Optional details shown on the product page, such as "Format: PDF" or "Pages: 120". Leave a row empty to skip it, or clear both boxes to remove it.</p>

            <?php if ($infoErrors): ?>
                <div class="alert alert-error" role="alert">
                    <?php foreach ($infoErrors as $error): ?>
                        <div><?php echo e($error); ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="post" action="<?php echo e(url($self)); ?>" data-loading>
                <?php echo Csrf::field(); ?>
                <input type="hidden" name="action" value="save_info">

                <?php foreach ($infoRows as $i => $row): ?>
                    <div class="form-row">
                        <div class="field">
                            <input type="text" name="info_label[]" value="<?php echo e($row['label']); ?>"
                                   maxlength="80" placeholder="Label" aria-label="Label <?php echo e((string) ($i + 1)); ?>">
                        </div>
                        <div class="field">
                            <input type="text" name="info_value[]" value="<?php echo e($row['value']); ?>"
                                   maxlength="500" placeholder="Value" aria-label="Value <?php echo e((string) ($i + 1)); ?>">
                        </div>
                    </div>
                <?php endforeach; ?>

                <button class="btn btn-primary" type="submit">Save information</button>
            </form>
        </div>
    </div>
</section>

<?php require BASE_PATH . '/app/views/admin/footer.php'; ?>