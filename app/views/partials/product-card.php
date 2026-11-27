<?php
// One product card. Expects $card (a row from CatalogService). Needs ImageService to be loaded.
$cardUrl   = url('product.php?slug=' . rawurlencode($card['slug']));
$cardThumb = ImageService::thumbnailUrl($card['thumbnail']);
?>
<a class="product-card" href="<?php echo e($cardUrl); ?>">
    <div class="product-media">
        <?php if ($cardThumb): ?>
            <img src="<?php echo e($cardThumb); ?>" alt="<?php echo e($card['title']); ?>" width="400" height="300" loading="lazy">
        <?php else: ?>
            <span aria-hidden="true">&#128230;</span>
        <?php endif; ?>
    </div>
    <div class="product-body">
        <span class="product-cat"><?php echo e($card['category_name']); ?></span>
        <h3 class="product-title"><?php echo e($card['title']); ?></h3>
        <p class="product-desc"><?php echo e($card['short_description']); ?></p>
        <div class="product-foot">
            <span class="price"><?php echo e(format_money($card['price'])); ?></span>
            <?php if ($card['availability'] === 'unavailable'): ?>
                <span class="tag-unavailable">Unavailable</span>
            <?php endif; ?>
        </div>
    </div>
</a>