<?php
// What CUSTOMERS may see. Only published products in published categories ever come out of here.

class CatalogService
{
    public const PER_PAGE = 12;

    // Base query for product cards. Every public listing starts from this.
    private const SELECT = "SELECT p.id, p.title, p.slug, p.short_description, p.price, p.thumbnail,
                                   p.availability, p.sales_count, p.created_at,
                                   c.name AS category_name, c.slug AS category_slug
                            FROM products p
                            JOIN categories c ON c.id = p.category_id
                            WHERE p.status = 'published' AND c.is_published = 1";

    // Published categories with the number of published products in each
    public static function categories(): array
    {
        return Database::getConnection()->query(
            "SELECT c.id, c.name, c.slug, c.description, COUNT(p.id) AS product_count
             FROM categories c
             LEFT JOIN products p ON p.category_id = c.id AND p.status = 'published'
             WHERE c.is_published = 1
             GROUP BY c.id, c.name, c.slug, c.description, c.sort_order
             ORDER BY c.sort_order ASC, c.name ASC"
        )->fetchAll();
    }

    // The marketplace page: search + category + sort + pagination
    public static function browse(string $query, string $categorySlug, string $sort, int $page): array
    {
        $pdo    = Database::getConnection();
        $where  = '';
        $params = [];

        if ($query !== '') {
            $like          = '%' . addcslashes($query, '%_\\') . '%';
            $where        .= ' AND (p.title LIKE :q1 OR p.short_description LIKE :q2)';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }
        if ($categorySlug !== '') {
            $where                  .= ' AND c.slug = :category_slug';
            $params[':category_slug'] = $categorySlug;
        }

        // The sort comes from this fixed list, never straight from the browser
        $orders = [
            'newest'     => 'p.id DESC',
            'price_asc'  => 'p.price ASC, p.id DESC',
            'price_desc' => 'p.price DESC, p.id DESC',
            'popular'    => 'p.sales_count DESC, p.id DESC',
        ];
        $orderBy = $orders[$sort] ?? $orders['newest'];

        $countStmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM products p
             JOIN categories c ON c.id = p.category_id
             WHERE p.status = 'published' AND c.is_published = 1" . $where
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $pages  = max(1, (int) ceil($total / self::PER_PAGE));
        $page   = min(max(1, $page), $pages);
        $offset = ($page - 1) * self::PER_PAGE;

        $stmt = $pdo->prepare(
            self::SELECT . $where . " ORDER BY $orderBy LIMIT " . self::PER_PAGE . " OFFSET " . $offset
        );
        $stmt->execute($params);

        return ['items' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public static function featured(int $limit): array
    {
        return self::listing(' AND p.is_featured = 1', 'p.id DESC', $limit);
    }

    // Only products that have actually been sold
    public static function popular(int $limit): array
    {
        return self::listing(' AND p.sales_count > 0', 'p.sales_count DESC, p.id DESC', $limit);
    }

    public static function latest(int $limit): array
    {
        return self::listing('', 'p.id DESC', $limit);
    }

    // $extraWhere and $orderBy are fixed text written in this file, never user input
    private static function listing(string $extraWhere, string $orderBy, int $limit): array
    {
        $limit = max(1, min(24, $limit));

        return Database::getConnection()
            ->query(self::SELECT . $extraWhere . " ORDER BY $orderBy LIMIT " . $limit)
            ->fetchAll();
    }

    // One product by its web address name. Returns null for drafts, hidden categories and unknown names.
    public static function findBySlug(string $slug): ?array
    {
        if (!preg_match('/^[a-z0-9-]{1,170}$/', $slug)) {
            return null;
        }

        $stmt = Database::getConnection()->prepare(
            "SELECT p.id, p.title, p.slug, p.short_description, p.description, p.what_you_receive,
                    p.price, p.thumbnail, p.availability, p.created_at,
                    c.id AS category_id, c.name AS category_name, c.slug AS category_slug
             FROM products p
             JOIN categories c ON c.id = p.category_id
             WHERE p.slug = :slug AND p.status = 'published' AND c.is_published = 1
             LIMIT 1"
        );
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    // Other products from the same category
    public static function related(int $categoryId, int $excludeProductId, int $limit): array
    {
        $limit = max(1, min(12, $limit));

        $stmt = Database::getConnection()->prepare(
            self::SELECT . ' AND p.category_id = :category_id AND p.id <> :exclude_id ORDER BY p.id DESC LIMIT ' . $limit
        );
        $stmt->execute([':category_id' => $categoryId, ':exclude_id' => $excludeProductId]);

        return $stmt->fetchAll();
    }

    // Only a count and the formats, for example 2 files and "PDF, ZIP". Never names, sizes or paths.
    public static function fileSummary(int $productId): array
    {
        $stmt = Database::getConnection()->prepare(
            "SELECT COUNT(*) AS total,
                    GROUP_CONCAT(DISTINCT UPPER(extension) ORDER BY UPPER(extension) SEPARATOR ', ') AS formats
             FROM product_files WHERE product_id = :product_id"
        );
        $stmt->execute([':product_id' => $productId]);
        $row = $stmt->fetch();

        return ['total' => (int) ($row['total'] ?? 0), 'formats' => (string) ($row['formats'] ?? '')];
    }
}