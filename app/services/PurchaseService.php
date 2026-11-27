<?php
// A customer's purchases and receipts. Every query includes the customer's own ID,
// so nobody can see another person's purchases or receipts by guessing an address.

class PurchaseService
{
    public const PER_PAGE = 12;

    public static function isValidOrderReference(string $reference): bool
    {
        return (bool) preg_match('/^ORD-[A-F0-9]{12}$/', $reference);
    }

    // The customer's purchases, newest first, with pagination
    public static function listForUser(int $userId, int $page): array
    {
        $pdo = Database::getConnection();

        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM purchases WHERE user_id = :user_id');
        $countStmt->execute([':user_id' => $userId]);
        $total = (int) $countStmt->fetchColumn();

        $pages  = max(1, (int) ceil($total / self::PER_PAGE));
        $page   = min(max(1, $page), $pages);
        $offset = ($page - 1) * self::PER_PAGE;

        $stmt = $pdo->prepare(
            'SELECT p.id AS purchase_id, p.status, p.created_at,
                    pr.id AS product_id, pr.title, pr.slug, pr.thumbnail,
                    o.reference AS order_reference, o.total_amount,
                    (SELECT COUNT(*) FROM product_files f WHERE f.product_id = pr.id) AS file_count
             FROM purchases p
             JOIN products pr ON pr.id = p.product_id
             JOIN orders o ON o.id = p.order_id
             WHERE p.user_id = :user_id
             ORDER BY p.id DESC
             LIMIT ' . self::PER_PAGE . ' OFFSET ' . $offset
        );
        $stmt->execute([':user_id' => $userId]);

        return ['items' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    // One receipt, only if the order belongs to THIS customer and was actually paid
    public static function receipt(int $userId, string $orderReference): ?array
    {
        if (!self::isValidOrderReference($orderReference)) {
            return null;
        }

        $stmt = Database::getConnection()->prepare(
            "SELECT o.reference, o.total_amount, o.status, o.payment_method, o.paid_at, o.created_at,
                    u.full_name, u.email,
                    i.product_title, i.price,
                    pr.slug,
                    wt.reference AS wallet_reference
             FROM orders o
             JOIN users u ON u.id = o.user_id
             JOIN order_items i ON i.order_id = o.id
             LEFT JOIN products pr ON pr.id = i.product_id
             LEFT JOIN wallet_transactions wt ON wt.id = o.wallet_transaction_id
             WHERE o.reference = :reference AND o.user_id = :user_id AND o.status IN ('paid', 'refunded')
             LIMIT 1"
        );
        $stmt->execute([':reference' => $orderReference, ':user_id' => $userId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }
}