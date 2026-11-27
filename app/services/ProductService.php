<?php
// Everything about products: searching, checking, saving.

class ProductService
{
    public const PER_PAGE = 20;

    // Admin list with search, filters and pagination
    public static function search(string $query, int $categoryId, string $status, int $page): array
    {
        $pdo    = Database::getConnection();
        $where  = [];
        $params = [];

        if ($query !== '') {
            $like           = '%' . addcslashes($query, '%_\\') . '%';
            $where[]        = '(p.title LIKE :q1 OR p.short_description LIKE :q2)';
            $params[':q1']  = $like;
            $params[':q2']  = $like;
        }
        if ($categoryId > 0) {
            $where[]                 = 'p.category_id = :category_id';
            $params[':category_id']  = $categoryId;
        }
        if (in_array($status, ['draft', 'published'], true)) {
            $where[]            = 'p.status = :status';
            $params[':status']  = $status;
        }

        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM products p $whereSql");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $pages  = max(1, (int) ceil($total / self::PER_PAGE));
        $page   = min(max(1, $page), $pages);
        $offset = ($page - 1) * self::PER_PAGE;

        $stmt = $pdo->prepare(
            "SELECT p.id, p.title, p.slug, p.price, p.thumbnail, p.status, p.availability,
                    p.is_featured, p.created_at, c.name AS category_name
             FROM products p
             JOIN categories c ON c.id = p.category_id
             $whereSql
             ORDER BY p.id DESC
             LIMIT " . self::PER_PAGE . " OFFSET " . $offset
        );
        $stmt->execute($params);

        return ['items' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT id, category_id, title, slug, short_description, description, what_you_receive,
                    price, thumbnail, status, availability, is_featured
             FROM products WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    // "1,500.5" becomes "1500.50". Returns null if it is not a valid price (minimum 1.00).
    public static function parsePrice(string $raw): ?string
    {
        $clean = str_replace([',', ' '], '', $raw);

        if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $clean) || (float) $clean < 1) {
            return null;
        }
        return number_format((float) $clean, 2, '.', '');
    }

    // Checks the form on the SERVER. $in holds the raw text values. Returns errors (empty = all good).
    public static function validate(array $in): array
    {
        $errors = [];

        $titleLength = mb_strlen($in['title'], 'UTF-8');
        if ($titleLength < 3 || $titleLength > 150) {
            $errors['title'] = 'The title must be 3 to 150 characters long.';
        } elseif (preg_match('/[<>]/', $in['title'])) {
            $errors['title'] = 'The title cannot contain < or >.';
        }

        $categoryId = ctype_digit($in['category_id']) ? (int) $in['category_id'] : 0;
        $stmt       = Database::getConnection()->prepare('SELECT 1 FROM categories WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $categoryId]);
        if ($categoryId < 1 || !$stmt->fetchColumn()) {
            $errors['category_id'] = 'Please choose a category.';
        }

        $shortLength = mb_strlen($in['short_description'], 'UTF-8');
        if ($shortLength < 10 || $shortLength > 300) {
            $errors['short_description'] = 'The short description must be 10 to 300 characters long.';
        }

        $descLength = mb_strlen($in['description'], 'UTF-8');
        if ($descLength < 20 || $descLength > 10000) {
            $errors['description'] = 'The full description must be 20 to 10,000 characters long.';
        }

        if (mb_strlen($in['what_you_receive'], 'UTF-8') > 1000) {
            $errors['what_you_receive'] = 'This can be at most 1,000 characters.';
        }

        if (self::parsePrice($in['price']) === null) {
            $errors['price'] = 'Enter a valid price of at least 1.00, for example 1500 or 1500.50.';
        }

        if (!in_array($in['availability'], ['available', 'unavailable'], true)) {
            $errors['availability'] = 'Please choose an availability.';
        }

        if (!in_array($in['status'], ['draft', 'published'], true)) {
            $errors['status'] = 'Please choose a status.';
        }

        return $errors;
    }

    private static function makeSlug(string $title): string
    {
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $title) ?? '', '-'));
        $slug = substr($slug, 0, 150);

        if ($slug === '') {
            $slug = 'product';
        }

        $stmt      = Database::getConnection()->prepare('SELECT 1 FROM products WHERE slug = :slug LIMIT 1');
        $candidate = $slug;
        $number    = 2;

        while (true) {
            $stmt->execute([':slug' => $candidate]);
            if (!$stmt->fetchColumn()) {
                return $candidate;
            }
            $candidate = $slug . '-' . $number;
            $number++;
        }
    }

    // $d keys: category_id, title, short_description, description, what_you_receive,
    //          price (already cleaned), availability, status, is_featured
    public static function create(array $d, ?string $thumbnail): int
    {
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare(
            'INSERT INTO products (category_id, title, slug, short_description, description, what_you_receive,
                                   price, thumbnail, status, availability, is_featured)
             VALUES (:category_id, :title, :slug, :short_description, :description, :what_you_receive,
                     :price, :thumbnail, :status, :availability, :is_featured)'
        );
        $stmt->execute([
            ':category_id'       => $d['category_id'],
            ':title'             => $d['title'],
            ':slug'              => self::makeSlug($d['title']),
            ':short_description' => $d['short_description'],
            ':description'       => $d['description'],
            ':what_you_receive'  => $d['what_you_receive'] !== '' ? $d['what_you_receive'] : null,
            ':price'             => $d['price'],
            ':thumbnail'         => $thumbnail,
            ':status'            => $d['status'],
            ':availability'      => $d['availability'],
            ':is_featured'       => $d['is_featured'] ? 1 : 0,
        ]);

        return (int) $pdo->lastInsertId();
    }

    // $thumbnail: null = keep the current image, '' = remove it, 'name.jpg' = use this new one.
    // The slug is NOT changed, so web addresses stay stable.
    public static function update(int $id, array $d, ?string $thumbnail): void
    {
        $sql = 'UPDATE products SET category_id = :category_id, title = :title,
                    short_description = :short_description, description = :description,
                    what_you_receive = :what_you_receive, price = :price,
                    status = :status, availability = :availability, is_featured = :is_featured';

        $params = [
            ':category_id'       => $d['category_id'],
            ':title'             => $d['title'],
            ':short_description' => $d['short_description'],
            ':description'       => $d['description'],
            ':what_you_receive'  => $d['what_you_receive'] !== '' ? $d['what_you_receive'] : null,
            ':price'             => $d['price'],
            ':status'            => $d['status'],
            ':availability'      => $d['availability'],
            ':is_featured'       => $d['is_featured'] ? 1 : 0,
            ':id'                => $id,
        ];

        if ($thumbnail !== null) {
            $sql .= ', thumbnail = :thumbnail';
            $params[':thumbnail'] = $thumbnail === '' ? null : $thumbnail;
        }

        $stmt = Database::getConnection()->prepare($sql . ' WHERE id = :id');
        $stmt->execute($params);
    }

    public static function setStatus(int $id, string $status): void
    {
        $stmt = Database::getConnection()->prepare('UPDATE products SET status = :status WHERE id = :id');
        $stmt->execute([':status' => $status === 'published' ? 'published' : 'draft', ':id' => $id]);
    }

    public static function setFeatured(int $id, bool $featured): void
    {
        $stmt = Database::getConnection()->prepare('UPDATE products SET is_featured = :featured WHERE id = :id');
        $stmt->execute([':featured' => $featured ? 1 : 0, ':id' => $id]);
    }

    public static function delete(int $id): void
    {
        $stmt = Database::getConnection()->prepare('DELETE FROM products WHERE id = :id');
        $stmt->execute([':id' => $id]);
    }
}