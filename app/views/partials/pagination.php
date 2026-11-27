<?php
// Page links. Expects: $pager = ['page' => int, 'pages' => int, 'url' => callable(int): string]
if ($pager['pages'] > 1):
    $current = $pager['page'];
    $last    = $pager['pages'];
    $start   = max(1, $current - 2);
    $end     = min($last, $current + 2);
?>
<nav class="pagination" aria-label="Pages">
    <?php if ($current > 1): ?>
        <a href="<?php echo e($pager['url']($current - 1)); ?>">&laquo; Prev</a>
    <?php endif; ?>

    <?php for ($i = $start; $i <= $end; $i++): ?>
        <?php if ($i === $current): ?>
            <span class="current" aria-current="page"><?php echo e((string) $i); ?></span>
        <?php else: ?>
            <a href="<?php echo e($pager['url']($i)); ?>"><?php echo e((string) $i); ?></a>
        <?php endif; ?>
    <?php endfor; ?>

    <?php if ($current < $last): ?>
        <a href="<?php echo e($pager['url']($current + 1)); ?>">Next &raquo;</a>
    <?php endif; ?>
</nav>
<?php endif; ?>