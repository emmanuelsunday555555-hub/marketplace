<?php
define('ADMIN_AREA', true);
require __DIR__ . '/../../app/bootstrap.php';
require BASE_PATH . '/app/services/CategoryService.php';

AdminAuth::requireRole(['super_admin', 'admin']);
$adminId = AdminAuth::id();

// ?id=5 means "edit category 5"; no id means "create a new one"
$rawId  = $_GET['id'] ?? '';
$id     = (is_string($rawId) && ctype_digit($rawId)) ? (int) $rawId : 0;
$isEdit = $id > 0;

$category = null;
if ($isEdit) {
    $category = CategoryService::find($id);

    if (!$category) {
        flash_set('error', 'That category no longer exists.');
        redirect('admin/categories.php');
    }
}

$errors = [];
$old    = [
    'name'         => $category['name'] ?? '',
    'description'  => $category['description'] ?? '',
    'sort_order'   => (string) ($category['sort_order'] ?? '0'),
    'is_published' => true,
];

if (is_post()) {
    Csrf::requireValid();

    $old['name']         = input_string($_POST, 'name', 100);
    $old['description']  = input_string($_POST, 'description', 500);
    $old['sort_order']   = input_string($_POST, 'sort_order', 6);
    $old['is_published'] = isset($_POST['is_published']);

    $errors = CategoryService::validate($old['name'], $old['description'], $old['sort_order'], $id);

    if (!$errors) {
        $sortOrder = (int) $old['sort_order']; // an empty box counts as 0

        try {
            if ($isEdit) {
                CategoryService::update($id, $old['name'], $old['description'], $sortOrder);
                AuditLog::record($adminId, 'category.update', 'category', $id, 'Edited category "' . $old['name'] . '"');
                flash_set('success', 'Category updated.');
            } else {
                $newId = CategoryService::create($old['name'], $old['description'], $sortOrder, $old['is_published']);
                AuditLog::record($adminId, 'category.create', 'category', $newId, 'Created category "' . $old['name'] . '"');
                flash_set('success', 'Category created.');
            }

            redirect('admin/categories.php');
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                // Someone saved the same name a split second ago
                $errors['name'] = 'A category with this name already exists.';
            } else {
                error_log('Saving category failed: ' . $e->getMessage());
                $errors['form'] = 'Something went wrong. Please try again.';
            }
        }
    }
}

$fieldClass = function (string $key) use ($errors): string {
    return isset($errors[$key]) ? 'field has-error' : 'field';
};

$pageTitle = $isEdit ? 'Edit category' : 'Add category';
$extraCss  = ['auth.css'];
require BASE_PATH . '/app/views/admin/header.php';
?>

<section class="admin-page">
    <div class="container">
        <div class="page-head">
            <h1><?php echo e($pageTitle); ?></h1>
            <a class="btn btn-outline" href="<?php echo e(url('admin/categories.php')); ?>">Back to categories</a>
        </div>

        <div class="card form-card">
            <?php if (isset($errors['form'])): ?>
                <div class="alert alert-error" role="alert"><?php echo e($errors['form']); ?></div>
            <?php elseif ($errors): ?>
                <div class="alert alert-error" role="alert">Please fix the highlighted fields.</div>
            <?php endif; ?>

            <form method="post"
                  action="<?php echo e(url('admin/category-form.php' . ($isEdit ? '?id=' . $id : ''))); ?>"
                  data-loading>
                <?php echo Csrf::field(); ?>

                <div class="<?php echo e($fieldClass('name')); ?>">
                    <label for="name">Name</label>
                    <input type="text" id="name" name="name" value="<?php echo e($old['name']); ?>" maxlength="100" required>
                    <?php if (isset($errors['name'])): ?>
                        <div class="field-error"><?php echo e($errors['name']); ?></div>
                    <?php endif; ?>
                </div>

                <div class="<?php echo e($fieldClass('description')); ?>">
                    <label for="description">Description (optional)</label>
                    <textarea id="description" name="description" rows="3" maxlength="500"><?php echo e($old['description']); ?></textarea>
                    <?php if (isset($errors['description'])): ?>
                        <div class="field-error"><?php echo e($errors['description']); ?></div>
                    <?php endif; ?>
                </div>

                <div class="<?php echo e($fieldClass('sort_order')); ?>">
                    <label for="sort_order">Sort order</label>
                    <input type="number" id="sort_order" name="sort_order" value="<?php echo e($old['sort_order']); ?>"
                           min="0" max="9999" inputmode="numeric">
                    <div class="help">Smaller numbers appear first. Categories with the same number are sorted by name.</div>
                    <?php if (isset($errors['sort_order'])): ?>
                        <div class="field-error"><?php echo e($errors['sort_order']); ?></div>
                    <?php endif; ?>
                </div>

                <?php if ($isEdit): ?>
                    <p class="help">Web address name (slug): <strong><?php echo e($category['slug']); ?></strong>. It stays the same when you rename a category.</p>
                <?php else: ?>
                    <label class="check">
                        <input type="checkbox" name="is_published" value="1" <?php echo $old['is_published'] ? 'checked' : ''; ?>>
                        <span>Publish immediately (visible to customers)</span>
                    </label>
                <?php endif; ?>

                <button class="btn btn-primary btn-block" type="submit" style="margin-top:12px">
                    <?php echo $isEdit ? 'Save changes' : 'Create category'; ?>
                </button>
            </form>
        </div>
    </div>
</section>

<?php require BASE_PATH . '/app/views/admin/footer.php'; ?>