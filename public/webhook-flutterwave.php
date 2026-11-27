<?php
// Flutterwave calls this address in the background when a payment finishes.
// It is NOT trusted on its own: it only tells us which payment to check. PaymentService::settle()
// then asks Flutterwave directly before any money is added.

define('SKIP_SESSION', true); // there is no customer logged in here
require __DIR__ . '/../app/bootstrap.php';
require BASE_PATH . '/app/services/WalletService.php';
require BASE_PATH . '/app/services/FlutterwaveClient.php';
require BASE_PATH . '/app/services/PaymentService.php';

header('Content-Type: text/plain; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

// Refuse everything until a real secret has been set in config.php
if (strlen(FLW_WEBHOOK_HASH) < 24 || strpos(FLW_WEBHOOK_HASH, 'change-this') === 0) {
    error_log('Flutterwave webhook refused: FLW_WEBHOOK_HASH is not configured.');
    http_response_code(503);
    exit('Not configured');
}

// Flutterwave puts the secret you chose in the "verif-hash" header
$given = (string) ($_SERVER['HTTP_VERIF_HASH'] ?? '');

if ($given === '' || !hash_equals(FLW_WEBHOOK_HASH, $given)) {
    error_log('Flutterwave webhook refused: wrong or missing verif-hash from ' . client_ip());
    http_response_code(401);
    exit('Unauthorized');
}

$raw = file_get_contents('php://input');

if ($raw === false || strlen($raw) > 100000) {
    http_response_code(413);
    exit('Too large');
}

$payload = json_decode($raw, true);
$event   = is_array($payload) ? (string) ($payload['event'] ?? '') : '';
$ref     = (is_array($payload) && isset($payload['data']['tx_ref']) && is_string($payload['data']['tx_ref']))
    ? $payload['data']['tx_ref'] : '';

// Only payment events about OUR references matter. Anything else is acknowledged and ignored.
if ($event === 'charge.completed' && PaymentService::isValidReference($ref)) {
    // Looks the payment up, asks Flutterwave directly, credits once. Safe to run any number of times.
    PaymentService::settle($ref, null, '', false);
}

// Always answer 200 so Flutterwave does not keep resending
http_response_code(200);
echo 'ok';