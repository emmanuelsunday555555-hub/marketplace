<?php
// Wallet top-ups through Flutterwave: start a payment, then verify it and credit the wallet.

class PaymentService
{
    public static function isValidReference(string $reference): bool
    {
        return (bool) preg_match('/^EVF-[A-F0-9]{16}$/', $reference);
    }

    // The payment page link must really belong to Flutterwave before we send a customer there.
    // Live pages are on flutterwave.com; the test environment is on dev-flutterwave.com (test keys only).
    private static function isFlutterwaveLink(string $link): bool
    {
        $parts = parse_url($link);

        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || !isset($parts['host'])) {
            return false;
        }

        $host = strtolower($parts['host']);

        if (preg_match('/(^|\.)flutterwave\.com$/', $host) === 1) {
            return true;
        }

        return FlutterwaveClient::isTestKey() && preg_match('/(^|\.)dev-flutterwave\.com$/', $host) === 1;
    }

    private static function fail(string $message): array
    {
        return ['ok' => false, 'error' => $message, 'link' => null, 'reference' => null];
    }

    // ------------------------------------------------------------------
    // STARTING a payment
    // ------------------------------------------------------------------

    // $user is the logged-in customer (from Auth::user()).
    // Returns ['ok' => bool, 'error' => string|null, 'link' => string|null, 'reference' => string|null]
    public static function startTopup(array $user, string $rawAmount, string $ip): array
    {
        $userId = (int) $user['id'];
        $amount = WalletService::normalizeAmount($rawAmount);

        if ($amount === null) {
            return self::fail('Please enter a valid amount, for example 5000.');
        }
        if ((float) $amount < TOPUP_MIN) {
            return self::fail('The smallest amount you can add is ' . format_money(TOPUP_MIN) . '.');
        }
        if ((float) $amount > TOPUP_MAX) {
            return self::fail('The largest amount you can add at once is ' . format_money(TOPUP_MAX) . '.');
        }

        if (!FlutterwaveClient::isConfigured()) {
            return self::fail('Online payments are not available right now. Please try again later.');
        }

        if (
            RateLimiter::tooMany('topup_user', (string) $userId, TOPUP_LIMIT_PER_HOUR_USER, 3600)
            || RateLimiter::tooMany('topup_ip', $ip, TOPUP_LIMIT_PER_HOUR_IP, 3600)
        ) {
            return self::fail('You have made too many payment attempts. Please try again later.');
        }

        RateLimiter::hit('topup_user', (string) $userId);
        RateLimiter::hit('topup_ip', $ip);

        try {
            $pdo       = Database::getConnection();
            $reference = 'EVF-' . strtoupper(bin2hex(random_bytes(8)));

            // Record the attempt FIRST: this row is the truth about what this payment is worth
            $insert = $pdo->prepare(
                "INSERT INTO transactions
                    (user_id, reference, purpose, provider, amount, currency, status, ip_address, expires_at)
                 VALUES
                    (:user_id, :reference, 'wallet_topup', 'flutterwave', :amount, 'NGN', 'pending', :ip,
                     DATE_ADD(NOW(), INTERVAL 1 HOUR))"
            );
            $insert->execute([
                ':user_id'   => $userId,
                ':reference' => $reference,
                ':amount'    => $amount,
                ':ip'        => $ip,
            ]);
            $transactionId = (int) $pdo->lastInsertId();

            $customer = ['email' => $user['email'], 'name' => $user['full_name']];
            if (!empty($user['phone'])) {
                $customer['phonenumber'] = $user['phone'];
            }

            $api = FlutterwaveClient::initialize([
                'tx_ref'         => $reference,
                'amount'         => (float) $amount,
                'currency'       => 'NGN',
                'redirect_url'   => url('payment-callback.php'),
                'customer'       => $customer,
                'customizations' => ['title' => APP_NAME, 'description' => 'Wallet top-up'],
                'meta'           => ['user_id' => $userId],
                'configurations' => ['session_duration' => 30, 'max_retry_attempt' => 3],
            ]);

            $answer = is_array($api['data']) ? $api['data'] : [];
            $inner  = (isset($answer['data']) && is_array($answer['data'])) ? $answer['data'] : [];
            $link   = (string) ($inner['link'] ?? '');

            // Work out exactly what went wrong, if anything
            $problem = '';

            if (!$api['ok']) {
                $problem = (string) ($api['error'] ?? 'The request failed.');
            } elseif ($link === '') {
                $problem = 'Flutterwave answered but did not include a payment link. Fields in its answer: '
                    . (implode(', ', array_keys($answer)) ?: 'none')
                    . ' | inside "data": ' . (implode(', ', array_keys($inner)) ?: 'none') . '.';
            } elseif (!self::isFlutterwaveLink($link)) {
                $host    = (string) (parse_url($link, PHP_URL_HOST) ?: 'unknown');
                $problem = 'The payment link points to "' . $host . '", which is not on our allowed list.';
            }

            if ($problem !== '') {
                $reason = mb_substr($problem, 0, 250, 'UTF-8');

                $pdo->prepare("UPDATE transactions SET status = 'failed', failure_reason = :reason WHERE id = :id")
                    ->execute([':reason' => $reason, ':id' => $transactionId]);

                error_log('Starting Flutterwave payment failed: ' . $reason);

                return self::fail(
                    APP_ENV === 'local'
                        ? 'Flutterwave said: ' . $problem
                        : 'We could not start your payment. Please try again.'
                );
            }

            return ['ok' => true, 'error' => null, 'link' => $link, 'reference' => $reference];
        } catch (Throwable $e) {
            error_log('Starting top-up failed: ' . $e->getMessage());
            return self::fail('Something went wrong on our side. Please try again.');
        }
    }

    // ------------------------------------------------------------------
    // CHECKING a payment and crediting the wallet
    // ------------------------------------------------------------------

    private static function state(string $state, string $message, ?string $amount = null, ?string $balance = null): array
    {
        return ['state' => $state, 'message' => $message, 'amount' => $amount, 'balance' => $balance];
    }

    // Changes the saved status (never touches a payment that is already successful)
    private static function mark(int $transactionId, string $status, string $reason): void
    {
        Database::getConnection()->prepare(
            "UPDATE transactions SET status = :status, failure_reason = :reason
             WHERE id = :id AND status <> 'successful'"
        )->execute([
            ':status' => $status,
            ':reason' => mb_substr($reason, 0, 250, 'UTF-8'),
            ':id'     => $transactionId,
        ]);
    }

    // Asks Flutterwave what happened and, only if everything checks out, credits the wallet ONCE.
    // $userId: when set, the payment must belong to that customer (the return page). Null for the webhook.
    // $returnStatus: the "status" Flutterwave put in the return address (only a hint, never trusted).
    // Returns ['state' => successful|pending|failed|cancelled|review|unknown, 'message', 'amount', 'balance']
    public static function settle(string $reference, ?int $userId, string $returnStatus = '', bool $throttle = true): array
    {
        if (!self::isValidReference($reference)) {
            return self::state('unknown', 'We could not find that payment.');
        }

        try {
            $pdo  = Database::getConnection();
            $stmt = $pdo->prepare(
                "SELECT id, user_id, reference, amount, currency, status
                 FROM transactions
                 WHERE reference = :reference AND provider = 'flutterwave' AND purpose = 'wallet_topup'
                 LIMIT 1"
            );
            $stmt->execute([':reference' => $reference]);
            $row = $stmt->fetch();

            // Not found, or it belongs to someone else: look exactly the same
            if (!$row || ($userId !== null && (int) $row['user_id'] !== $userId)) {
                return self::state('unknown', 'We could not find that payment.');
            }

            $rowId      = (int) $row['id'];
            $ownerId    = (int) $row['user_id'];
            $rowAmount  = (string) $row['amount'];

            if ($row['status'] === 'successful') {
                return self::state('successful', 'This payment was completed and the money is in your wallet.', $rowAmount, WalletService::balance($ownerId));
            }

            // Refreshing the page over and over must not hammer Flutterwave
            if ($throttle) {
                if (RateLimiter::tooMany('pay_verify', $reference, 10, 600)) {
                    return self::state('pending', 'Still waiting for confirmation. Please wait a few minutes and check again.', $rowAmount);
                }
                RateLimiter::hit('pay_verify', $reference);
            }

            // Ask Flutterwave directly. Nothing from the browser is believed.
            $api  = FlutterwaveClient::verifyByReference($reference);
            $data = ($api['ok'] && isset($api['data']['data']) && is_array($api['data']['data'])) ? $api['data']['data'] : null;

            if ($data === null) {
                // Flutterwave has no record yet (or could not be reached)
                if ($returnStatus === 'cancelled') {
                    self::mark($rowId, 'cancelled', 'Cancelled by the customer.');
                    return self::state('cancelled', 'You cancelled this payment. Nothing was charged.', $rowAmount);
                }
                return self::state('pending', 'We could not confirm your payment yet. If you have paid, please wait a minute and check again.', $rowAmount);
            }

            $flwStatus = strtolower((string) ($data['status'] ?? ''));

            if ($flwStatus !== 'successful') {
                if ($flwStatus === 'failed') {
                    self::mark($rowId, 'failed', 'The payment failed at Flutterwave.');
                    return self::state('failed', 'The payment did not go through. You have not been charged.', $rowAmount);
                }
                if ($returnStatus === 'cancelled') {
                    self::mark($rowId, 'cancelled', 'Cancelled by the customer.');
                    return self::state('cancelled', 'You cancelled this payment. Nothing was charged.', $rowAmount);
                }
                return self::state('pending', 'Your payment is still being processed. Please check again in a minute.', $rowAmount);
            }

            // ---- Flutterwave says SUCCESSFUL. Now make sure it is the payment WE expected. ----
            $problem    = '';
            $providerId = (string) (int) ($data['id'] ?? 0);
            $paidAmount = (float) ($data['amount'] ?? 0);
            $charged    = (float) ($data['charged_amount'] ?? ($data['amount'] ?? 0));

            if (($data['tx_ref'] ?? '') !== $reference) {
                $problem = 'The reference Flutterwave reported does not match ours.';
            } elseif (strtoupper((string) ($data['currency'] ?? '')) !== strtoupper((string) $row['currency'])) {
                $problem = 'The currency does not match.';
            } elseif (abs($paidAmount - (float) $rowAmount) > 0.009) {
                $problem = 'The amount does not match (expected ' . $rowAmount . ', Flutterwave says ' . $paidAmount . ').';
            } elseif ($charged + 0.009 < (float) $rowAmount) {
                $problem = 'The customer paid less than the expected amount.';
            } elseif ($providerId === '0') {
                $problem = 'Flutterwave did not give a payment number.';
            } else {
                $dup = $pdo->prepare(
                    "SELECT 1 FROM transactions
                     WHERE provider = 'flutterwave' AND provider_transaction_id = :pid AND reference <> :reference LIMIT 1"
                );
                $dup->execute([':pid' => $providerId, ':reference' => $reference]);

                if ($dup->fetchColumn()) {
                    $problem = 'This Flutterwave payment number is already attached to another payment.';
                }
            }

            if ($problem !== '') {
                self::mark($rowId, 'review', $problem);
                error_log('Payment ' . $reference . ' needs review: ' . $problem);

                return self::state('review', 'Your payment is being checked by our team and will be sorted out shortly. Your money is safe.', $rowAmount);
            }

            // ---- All good: credit OUR recorded amount. The unique ledger reference makes a second credit impossible. ----
            $credit = WalletService::apply(
                $ownerId,
                'deposit',
                $rowAmount,
                'DEP-' . $reference,
                'Wallet top-up via Flutterwave (' . $reference . ')',
                'transaction',
                $rowId
            );

            if ($credit['status'] !== 'done' && $credit['status'] !== 'duplicate') {
                error_log('Payment ' . $reference . ' confirmed but the wallet credit failed: ' . $credit['status']);

                return self::state('pending', 'We confirmed your payment but could not add it to your wallet just yet. Please check again shortly. Your money is safe.', $rowAmount);
            }

            // "duplicate" = it was credited earlier (for example the server stopped before saving). Find that entry.
            $walletTxId = $credit['transaction_id'];
            if ($walletTxId === null) {
                $find = $pdo->prepare('SELECT id FROM wallet_transactions WHERE reference = :reference LIMIT 1');
                $find->execute([':reference' => 'DEP-' . $reference]);
                $found      = $find->fetchColumn();
                $walletTxId = $found === false ? null : (int) $found;
            }

            try {
                $pdo->prepare(
                    "UPDATE transactions
                     SET status = 'successful', provider_transaction_id = :pid, charged_amount = :charged,
                         fee = :fee, payment_method = :method, wallet_transaction_id = :wallet_tx,
                         failure_reason = NULL, completed_at = NOW()
                     WHERE id = :id AND status <> 'successful'"
                )->execute([
                    ':pid'       => $providerId,
                    ':charged'   => number_format($charged, 2, '.', ''),
                    ':fee'       => isset($data['app_fee']) ? number_format((float) $data['app_fee'], 2, '.', '') : null,
                    ':method'    => isset($data['payment_type']) ? mb_substr((string) $data['payment_type'], 0, 40, 'UTF-8') : null,
                    ':wallet_tx' => $walletTxId,
                    ':id'        => $rowId,
                ]);
            } catch (PDOException $e) {
                // The money IS in the wallet already; only the bookkeeping failed. Log it and carry on.
                error_log('Payment ' . $reference . ' credited, but saving its details failed: ' . $e->getMessage());
            }

            return self::state('successful', 'Payment received. The money has been added to your wallet.', $rowAmount, WalletService::balance($ownerId));
        } catch (Throwable $e) {
            error_log('Checking payment ' . $reference . ' failed: ' . $e->getMessage());
            return self::state('pending', 'We could not check your payment just now. Please try again in a minute.');
        }
    }
}