<?php
// A list of wallet transactions. Expects $entries (rows from WalletService).
?>
<ul class="ledger">
    <?php foreach ($entries as $t): ?>
        <?php $isCredit = ($t['direction'] === 'credit'); ?>
        <li>
            <div class="l-main">
                <div class="l-title"><?php echo e($t['description']); ?></div>
                <div class="l-meta">
                    <?php echo e(WalletService::TYPE_LABELS[$t['type']] ?? $t['type']); ?>
                    &middot; <?php echo e(date('j M Y, g:i A', strtotime((string) $t['created_at']))); ?>
                </div>
                <div class="l-meta">Ref: <?php echo e($t['reference']); ?></div>
            </div>
            <div class="l-amount <?php echo $isCredit ? 'amt-credit' : 'amt-debit'; ?>">
                <?php echo $isCredit ? '+' : '&minus;'; ?><?php echo e(format_money($t['amount'])); ?>
                <div class="l-bal">Balance: <?php echo e(format_money($t['balance_after'])); ?></div>
            </div>
        </li>
    <?php endforeach; ?>
</ul>