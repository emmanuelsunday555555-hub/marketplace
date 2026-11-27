<?php
// TEMPORARY test page for the wallet engine. Works only on your local machine. DELETE before going live.
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/WalletService.php';

if (APP_ENV !== 'local') {
    http_response_code(404);
    exit('Not found');
}

Auth::requireLogin();
$userId = (int) Auth::id();

if (is_post()) {
    Csrf::requireValid();

    $action = input_string($_POST, 'action', 30);
    $result = null;

    if ($action === 'credit_new') {
        $reference = 'TEST-' . bin2hex(random_bytes(6));
        Session::set('wt_last_ref', $reference);
        $result = WalletService::apply($userId, 'deposit', '5000', $reference, 'Test top-up');
    } elseif ($action === 'credit_same') {
        $reference = (string) Session::get('wt_last_ref', '');

        if ($reference === '') {
            flash_set('info', 'Do a "new credit" first, then repeat it.');
        } else {
            $result = WalletService::apply($userId, 'deposit', '5000', $reference, 'Test top-up (repeat attempt)');
        }
    } elseif ($action === 'debit') {
        $result = WalletService::apply($userId, 'purchase', '1000', 'TESTD-' . bin2hex(random_bytes(6)), 'Test purchase', 'test', 1);
    } elseif ($action === 'debit_big') {
        $result = WalletService::apply($userId, 'purchase', '99999999', 'TESTD-' . bin2hex(random_bytes(6)), 'Test oversized purchase', 'test', 1);
    }

    if ($result !== null) {
        if ($result['status'] === 'done') {
            flash_set('success', 'Done. New balance: ' . format_money($result['balance']));
        } elseif ($result['status'] === 'duplicate') {
            flash_set('info', 'Duplicate reference ignored: nothing was added twice.');
        } elseif ($result['status'] === 'insufficient') {
            flash_set('error', 'Refused: not enough money in the wallet. Nothing changed.');
        } else {
            flash_set('error', 'The change failed (' . $result['status'] . ').');
        }
    }

    redirect('wallet-test.php');
}

$balance   = WalletService::balance($userId);
$integrity = WalletService::checkIntegrity($userId);
$recent    = WalletService::recent($userId, 6);

$pageTitle = 'Wallet test';
require BASE_PATH . '/app/views/layout/header.php';
?>

<section class="section">
    <div class="container">
        <h1>Wallet test (temporary)</h1>
        <p>Balance: <strong><?php echo e(format_money($balance)); ?></strong></p>
        <p class="<?php echo $integrity['ok'] ? '' : 'field-error'; ?>">
            Ledger total <?php echo e(format_money($integrity['ledger'])); ?> vs wallet <?php echo e(format_money($integrity['wallet'])); ?>:
            <strong><?php echo $integrity['ok'] ? 'match &#10004;' : 'MISMATCH'; ?></strong>
        </p>

        <form method="post" data-loading style="display:grid;gap:8px;max-width:360px">
            <?php echo Csrf::field(); ?>
            <button class="btn btn-primary" type="submit" name="action" value="credit_new">Credit &#8358;5,000 (new reference)</button>
            <button class="btn btn-outline" type="submit" name="action" value="credit_same">Repeat the SAME credit (same reference)</button>
            <button class="btn btn-outline" type="submit" name="action" value="debit">Debit &#8358;1,000 (test purchase)</button>
            <button class="btn btn-outline" type="submit" name="action" value="debit_big">Try to debit &#8358;99,999,999 (too much)</button>
        </form>

        <h2 style="margin-top:24px">Latest entries</h2>
        <?php if (!$recent): ?>
            <p class="muted">No entries yet.</p>
        <?php else: ?>
            <ul>
                <?php foreach ($recent as $t): ?>
                    <li>
                        <?php echo e($t['type']); ?>:
                        <?php echo $t['direction'] === 'credit' ? '+' : '&minus;'; ?><?php echo e(format_money($t['amount'])); ?>
                        &rarr; balance <?php echo e(format_money($t['balance_after'])); ?>
                        <span class="muted">(<?php echo e($t['reference']); ?>)</span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</section>

<?php require BASE_PATH . '/app/views/layout/footer.php'; ?>account.css