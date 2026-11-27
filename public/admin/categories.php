<?php
define('ADMIN_AREA', true);
require __DIR__ . '/../../app/bootstrap.php';
require BASE_PATH . '/app/services/CategoryService.php';

AdminAuth::requireRole(['super_admin', 'admin']);
$adminId = AdminAuth::id();

// Publish / unpublish / delete buttons
if (is_post()) {
    Csrf::requireValid();

    $action = input_string($_POST, 'action', 30);
    $rawId  = $_POST['id'] ?? '';
    $id     = (is_string($rawId) && ctype_digit($rawId)) ? (int) $rawId : 0;

    $category = $id > 0 ? CategoryService::find($id) : null;

    try {
        if (!$category) {
            flash_set('error', 'That category no longer exists.');
        } elseif ($action === 'toggle_publish') {
            $publish = ((int) $category['is_published'] !== 1);
            CategoryService::setPublished($id, $publish);
            AuditLog::record(
                $adminId,
                $publish ? 'category.publish' : 'category.unpublish',
                'category',
                $id,
                ($publish ? 'Published' : 'Unpublished') . ' category "' . $category['name'] . '"'
            );
            flash_set('success', 'Category "' . $category['name'] . '" is now ' . ($publish ? 'published.' : 'hidden.'));
        } elseif ($action === 'delete') {
            try {
                CategoryService::delete($id);
                AuditLog::record($adminId, 'category.delete', 'category', $id, 'Deleted category "' . $category['name'] . '"');
                flash_set('success', 'Category "' . $category['name'] . '" was deleted.');
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    // The database refused because products still belong to this category
                    flash_set('error', 'The category "' . $category['name'] . '" still has products in it. Move or delete those products first, or simply unpublish the category.');
                } else {
                    throw $e;
                }
            }
        }
    } catch (Throwable $e) {
        error_log('Category action failed: ' . $e->getMessage());
        flash_set('error', 'Something went wrong. Please try again.');
    }

    redirect('admin/categories.php');
}

$categories = CategoryService::all();

$pageTitle = 'Categories';
require BASE_PATH . '/app/views/admin/header.php';
?>

<section class="admin-page">
    <div class="container">
        <div class="page-head">
            <h1>Categories</h1>
            <a class="btn btn-primary" href="<?php echo e(url('admin/category-form.php')); ?>">Add category</a>
        </div>

        <?php if (!$categories): ?>
            <div class="empty-state">
                <div class="empty-icon">&#128193;</div>
                <h3>No categories yet</h3>
                <p>Create your first category to start organising products.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr><th>Name</th><th>Slug</th><th>Order</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $c): ?>
                            <?php $isPublished = ((int) $c['is_published'] === 1); ?>
                            <tr>
                                <td>
                                    <strong><?php echo e($c['name']); ?></strong>
                                    <?php if ($c['description'] !== null && $c['description'] !== ''): ?>
                                        <div class="sub"><?php echo e(mb_strimwidth($c['description'], 0, 50, '...', 'UTF-8')); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo e($c['slug']); ?></td>
                                <td><?php echo e((string) $c['sort_order']); ?></td>
                                <td>
                                    <?php if ($isPublished): ?>
                                        <span class="badge badge-green">Published</span>
                                    <?php else: ?>
                                        <span class="badge badge-grey">Hidden</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="actions">
                                        <a class="btn btn-outline btn-sm" href="<?php echo e(url('admin/category-form.php?id=' . $c['id'])); ?>">Edit</a>

                                        <form class="inline-form" method="post" action="<?php echo e(url('admin/categories.php')); ?>">
                                            <?php echo Csrf::field(); ?>
                                            <input type="hidden" name="id" value="<?php echo e((string) $c['id']); ?>">
                                            <input type="hidden" name="action" value="toggle_publish">
                                            <button class="btn btn-outline btn-sm" type="submit"><?php echo $isPublished ? 'Unpublish' : 'Publish'; ?></button>
                                        </form>

                                        <form class="inline-form" method="post" action="<?php echo e(url('admin/categories.php')); ?>"
                                              data-confirm="Delete the category &quot;<?php echo e($c['name']); ?>&quot;? This cannot be undone.">
                                            <?php echo Csrf::field(); ?>
                                            <input type="hidden" name="id" value="<?php echo e((string) $c['id']); ?>">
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
        <?php endif; ?>
    </div>
</section>

<?php require BASE_PATH . '/app/views/admin/footer.php'; ?>