<?php
// LOCAL TESTING TOOL: sends a pretend Flutterwave webhook to your own site.
// (Flutterwave itself cannot reach "localhost", so this lets you test the webhook on your laptop.)
define('ADMIN_AREA', true);
require __DIR__ . '/../../app/bootstrap.php';
require BASE_PATH . '/app/services/PaymentService.php';

AdminAuth::requireRole(['super_admin']);

if (APP_ENV !== 'local') {
    http_response_code(404);
    exit('Not found');
}

$result = null;
$error  = '';

if (is_post()) {
    Csrf::requireValid();

    $reference = input_string($_POST, 'reference', 30);
    $mode      = input_string($_POST, 'mode', 10) === 'bad' ? 'bad' : 'good';

    if (!PaymentService::isValidReference($reference)) {
        $error = 'That is not a valid payment reference.';
    } elseif (!function_exists('curl_init')) {
        $error = 'The PHP cURL extension is not enabled.';
    } else {
        $body = json_encode([
            'event' => 'charge.completed',
            'data'  => ['tx_ref' => $reference, 'status' => 'successful'],
        ]);

        // "good" sends your real secret, "bad" sends a wrong one (to prove it is refused)
        $hash = ($mode === 'bad') ? 'this-is-a-wrong-secret' : FLW_WEBHOOK_HASH;

        $ch = curl_init(url('webhook-flutterwave.php'));
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'verif-hash: ' . $hash],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 60,
        ]);

        $answer = curl_exec($ch);
        $result = [
            'mode' => $mode,
            'http' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE),
            'body' => $answer === false ? ('cURL error: ' . curl_error($ch)) : (string) $answer,
        ];
    }
}

$recent = Database::getConnection()->query(
    "SELECT reference, amount, status, created_at
     FROM transactions WHERE provider = 'flutterwave' ORDER BY id DESC LIMIT 10"
)->fetchAll();

$pageTitle = 'Webhook test';
require BASE_PATH . '/app/views/admin/header.php';
?>

<section class="admin-page">
    <div class="container">
        <div class="page-head">
            <h1>Webhook test (local only)</h1>
            <a class="btn btn-outline" href="<?php echo e(url('admin/index.php')); ?>">Back to dashboard</a>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error" role="alert"><?php echo e($error); ?></div>
        <?php endif; ?>

        <?php if ($result !== null): ?>
            <div class="alert <?php echo $result['http'] === 200 ? 'alert-success' : 'alert-info'; ?>" role="alert">
                Sent a <strong><?php echo e($result['mode']); ?></strong> webhook.
                Your site answered <strong>HTTP <?php echo e((string) $result['http']); ?></strong>: <?php echo e($result['body']); ?>
            </div>
        <?php endif; ?>

        <?php if (!$recent): ?>
            <div class="empty-state"><h3>No Flutterwave payments yet</h3><p>Start one from the Add funds page first.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Reference</th><th>Amount</th><th>Status</th><th>Send test webhook</th></tr></thead>
                    <tbody>
                        <?php foreach ($recent as $r): ?>
                            <tr>
                                <td><?php echo e($r['reference']); ?></td>
                                <td><?php echo e(format_money($r['amount'])); ?></td>
                                <td><?php echo e($r['status']); ?></td>
                                <td>
                                    <form class="inline-form" method="post" action="<?php echo e(url('admin/webhook-test.php')); ?>" data-loading>
                                        <?php echo Csrf::field(); ?>
                                        <input type="hidden" name="reference" value="<?php echo e($r['reference']); ?>">
                                        <button class="btn btn-outline btn-sm" type="submit" name="mode" value="good">Real secret</button>
                                        <button class="btn btn-outline btn-sm" type="submit" name="mode" value="bad">Wrong secret</button>
                                    </form>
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