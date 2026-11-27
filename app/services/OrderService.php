<?php
// Buying a product from the wallet. Needs WalletService to be loaded as well.
//
// The order of events is what keeps this safe:
//   1. one buyer + one product at a time (a named lock), so a double-tap cannot charge twice
//   2. a copy of the product is RESERVED (stock goes down by one, atomically), or the product is sold out
//   3. an order is saved as "pending" (title and price copied from the database)
//   4. the wallet is debited with the unique reference PUR-<order reference>
//   5. only then the order becomes "paid" and the access record is created
// If anything fails before the money is taken, the reserved copy is released again.
// If the server stops between 4 and 5, finalize() completes it later: nobody is charged without access.

class OrderService
{
    public static function ownsProduct(int $userId, int $productId): bool
    {
        $stmt = Database::getConnection()->prepare(
            "SELECT 1 FROM purchases WHERE user_id = :user_id AND product_id = :product_id AND status = 'active' LIMIT 1"
        );
        $stmt->execute([':user_id' => $userId, ':product_id' => $productId]);

        return (bool) $stmt->fetchColumn();
    }

    // Copies left: null = unlimited, 0 = sold out
    public static function stockFor(int $productId): ?int
    {
        $stmt = Database::getConnection()->prepare('SELECT stock_quantity FROM products WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $productId]);
        $value = $stmt->fetchColumn();

        if ($value === false) {
            return 0; // product not found: treat as sold out
        }
        return $value === null ? null : (int) $value;
    }

    // The wallet ledger entry for an order, or null if the money was never taken
    private static function ledgerId(string $orderReference): ?int
    {
        $stmt = Database::getConnection()->prepare('SELECT id FROM wallet_transactions WHERE reference = :reference LIMIT 1');
        $stmt->execute([':reference' => 'PUR-' . $orderReference]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    // Takes one copy. One single database command decides, so two buyers can never both get the last copy.
    // Returns 'reserved', 'unlimited' (no stock limit on this product) or 'soldout'.
    private static function reserveStock(int $productId): string
    {
        $pdo    = Database::getConnection();
        $update = $pdo->prepare(
            'UPDATE products SET stock_quantity = stock_quantity - 1
             WHERE id = :id AND stock_quantity IS NOT NULL AND stock_quantity > 0'
        );
        $update->execute([':id' => $productId]);

        if ($update->rowCount() > 0) {
            return 'reserved';
        }

        $check = $pdo->prepare('SELECT stock_quantity FROM products WHERE id = :id LIMIT 1');
        $check->execute([':id' => $productId]);
        $value = $check->fetchColumn();

        return ($value === null) ? 'unlimited' : 'soldout';
    }

    private static function releaseStock(int $productId): void
    {
        Database::getConnection()
            ->prepare('UPDATE products SET stock_quantity = stock_quantity + 1 WHERE id = :id AND stock_quantity IS NOT NULL')
            ->execute([':id' => $productId]);
    }

    // Closes an unpaid order and gives its reserved copy back (once)
    private static function failOrder(int $orderId): void
    {
        $pdo = Database::getConnection();
        $pdo->beginTransaction();

        try {
            $select = $pdo->prepare(
                'SELECT o.stock_reserved, i.product_id
                 FROM orders o JOIN order_items i ON i.order_id = o.id
                 WHERE o.id = :id LIMIT 1'
            );
            $select->execute([':id' => $orderId]);
            $row = $select->fetch();

            $update = $pdo->prepare("UPDATE orders SET status = 'failed', stock_reserved = 0 WHERE id = :id AND status = 'pending'");
            $update->execute([':id' => $orderId]);

            if ($update->rowCount() > 0 && $row && (int) $row['stock_reserved'] === 1) {
                self::releaseStock((int) $row['product_id']);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Closing order ' . $orderId . ' failed: ' . $e->getMessage());
        }
    }

    // $product comes from CatalogService (so it is published and the price is the database price).
    // Returns ['status' => done|owned|soldout|insufficient|unavailable|busy|error, 'reference' => string|null]
    public static function buy(int $userId, array $product): array
    {
        $productId = (int) $product['id'];

        if ($product['availability'] !== 'available') {
            return ['status' => 'unavailable', 'reference' => null];
        }

        $amount = number_format((float) $product['price'], 2, '.', '');
        $title  = (string) $product['title'];
        $pdo    = Database::getConnection();

        // One buyer + one product at a time
        $lock = $pdo->prepare('SELECT GET_LOCK(:name, 10)');
        $lock->execute([':name' => 'evbuy:' . $userId . ':' . $productId]);

        if ((int) $lock->fetchColumn() !== 1) {
            return ['status' => 'busy', 'reference' => null];
        }

        try {
            if (self::ownsProduct($userId, $productId)) {
                return ['status' => 'owned', 'reference' => null];
            }

            // Is there an unfinished order for this product already (for example a crash)?
            $find = $pdo->prepare(
                "SELECT o.id, o.reference, o.total_amount, o.stock_reserved
                 FROM orders o JOIN order_items i ON i.order_id = o.id
                 WHERE o.user_id = :user_id AND i.product_id = :product_id AND o.status = 'pending'
                 ORDER BY o.id DESC LIMIT 1"
            );
            $find->execute([':user_id' => $userId, ':product_id' => $productId]);
            $order = $find->fetch();

            if ($order) {
                $orderId   = (int) $order['id'];
                $reference = (string) $order['reference'];

                // The money was already taken earlier: just finish the job (no second charge)
                if (self::ledgerId($reference) !== null) {
                    return self::finalize($orderId)
                        ? ['status' => 'done', 'reference' => $reference]
                        : ['status' => 'error', 'reference' => null];
                }

                // Not charged yet: make sure it carries the CURRENT price
                if ($order['total_amount'] !== $amount) {
                    $pdo->prepare('UPDATE orders SET total_amount = :amount WHERE id = :id')
                        ->execute([':amount' => $amount, ':id' => $orderId]);
                    $pdo->prepare('UPDATE order_items SET price = :amount, product_title = :title WHERE order_id = :id')
                        ->execute([':amount' => $amount, ':title' => $title, ':id' => $orderId]);
                }

                // Make sure this order holds a copy
                if ((int) $order['stock_reserved'] !== 1) {
                    $state = self::reserveStock($productId);

                    if ($state === 'soldout') {
                        self::failOrder($orderId);
                        return ['status' => 'soldout', 'reference' => null];
                    }
                    if ($state === 'reserved') {
                        $pdo->prepare('UPDATE orders SET stock_reserved = 1 WHERE id = :id')->execute([':id' => $orderId]);
                    }
                }
            } else {
                // A brand-new purchase: take a copy FIRST
                $state = self::reserveStock($productId);

                if ($state === 'soldout') {
                    return ['status' => 'soldout', 'reference' => null];
                }

                $reference = 'ORD-' . strtoupper(bin2hex(random_bytes(6)));

                $pdo->beginTransaction();
                try {
                    $pdo->prepare(
                        "INSERT INTO orders (user_id, reference, total_amount, status, payment_method, stock_reserved)
                         VALUES (:user_id, :reference, :amount, 'pending', 'wallet', :reserved)"
                    )->execute([
                        ':user_id'   => $userId,
                        ':reference' => $reference,
                        ':amount'    => $amount,
                        ':reserved'  => $state === 'reserved' ? 1 : 0,
                    ]);
                    $orderId = (int) $pdo->lastInsertId();

                    $pdo->prepare(
                        'INSERT INTO order_items (order_id, product_id, product_title, price)
                         VALUES (:order_id, :product_id, :title, :price)'
                    )->execute([':order_id' => $orderId, ':product_id' => $productId, ':title' => $title, ':price' => $amount]);

                    $pdo->commit();
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    if ($state === 'reserved') {
                        self::releaseStock($productId); // the order was not created: give the copy back
                    }
                    throw $e;
                }
            }

            // Take the money. The unique reference means this can only ever happen once per order.
            $debit = WalletService::apply(
                $userId,
                'purchase',
                $amount,
                'PUR-' . $reference,
                'Purchase: ' . $title,
                'order',
                $orderId
            );

            if ($debit['status'] === 'insufficient') {
                self::failOrder($orderId); // also gives the copy back
                return ['status' => 'insufficient', 'reference' => null];
            }

            if ($debit['status'] !== 'done' && $debit['status'] !== 'duplicate') {
                // Leave the order pending (it keeps its copy); it is cleaned up later if it never completes
                error_log('Order ' . $reference . ': the wallet debit returned ' . $debit['status']);
                return ['status' => 'error', 'reference' => null];
            }

            return self::finalize($orderId)
                ? ['status' => 'done', 'reference' => $reference]
                : ['status' => 'error', 'reference' => null];
        } catch (Throwable $e) {
            error_log('Buying failed: ' . $e->getMessage());
            return ['status' => 'error', 'reference' => null];
        } finally {
            $release = $pdo->prepare('SELECT RELEASE_LOCK(:name)');
            $release->execute([':name' => 'evbuy:' . $userId . ':' . $productId]);
        }
    }

    // Marks a paid order as paid and gives the customer access. Safe to run more than once.
    // Does nothing (returns false) unless the money really was taken.
    public static function finalize(int $orderId): bool
    {
        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT o.id, o.user_id, o.reference, i.product_id
             FROM orders o JOIN order_items i ON i.order_id = o.id
             WHERE o.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $orderId]);
        $order = $stmt->fetch();

        if (!$order) {
            return false;
        }

        $ledgerId = self::ledgerId((string) $order['reference']);

        if ($ledgerId === null) {
            return false; // the wallet was never debited
        }

        $pdo->beginTransaction();

        try {
            $update = $pdo->prepare(
                "UPDATE orders SET status = 'paid', paid_at = NOW(), wallet_transaction_id = :wallet_tx
                 WHERE id = :id AND status = 'pending'"
            );
            $update->execute([':wallet_tx' => $ledgerId, ':id' => $orderId]);
            $newlyPaid = ($update->rowCount() > 0);

            // The access record (also re-activates an access that had been revoked earlier)
            $pdo->prepare(
                "INSERT INTO purchases (user_id, product_id, order_id, status)
                 VALUES (:user_id, :product_id, :order_id, 'active')
                 ON DUPLICATE KEY UPDATE order_id = VALUES(order_id), status = 'active', revoked_at = NULL"
            )->execute([
                ':user_id'    => $order['user_id'],
                ':product_id' => $order['product_id'],
                ':order_id'   => $orderId,
            ]);

            if ($newlyPaid) {
                $pdo->prepare('UPDATE products SET sales_count = sales_count + 1 WHERE id = :id')
                    ->execute([':id' => $order['product_id']]);
            }

            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Finishing order ' . $order['reference'] . ' failed: ' . $e->getMessage());
            return false;
        }
    }

    // Completes (or closes) a customer's unfinished orders. Called when they open their purchases.
    public static function recoverPending(int $userId): void
    {
        $stmt = Database::getConnection()->prepare(
            "SELECT id, reference, created_at FROM orders
             WHERE user_id = :user_id AND status = 'pending' AND created_at < DATE_SUB(NOW(), INTERVAL 1 MINUTE)"
        );
        $stmt->execute([':user_id' => $userId]);

        foreach ($stmt->fetchAll() as $order) {
            if (self::ledgerId((string) $order['reference']) !== null) {
                self::finalize((int) $order['id']); // money was taken: finish it
            } elseif (strtotime((string) $order['created_at']) < time() - 3600) {
                self::failOrder((int) $order['id']); // never paid: close it and give the copy back
            }
        }
    }
}