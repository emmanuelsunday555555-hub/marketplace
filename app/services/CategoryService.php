<?php
// Everything about product categories: reading, checking and saving.

class CategoryService
{
    // All categories, in the order the admin chose
    public static function all(): array
    {
        $stmt = Database::getConnection()->query(
            'SELECT id, name, slug, description, sort_order, is_published, created_at
             FROM categories
             ORDER BY sort_order ASC, name ASC'
        );
        return $stmt->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT id, name, slug, description, sort_order, is_published
             FROM categories WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    // Checks the form on the SERVER. $ignoreId is the category being edited (0 when creating).
    public static function validate(string $name, string $description, string $sortOrder, int $ignoreId = 0): array
    {
        $errors = [];

        $nameLength = mb_strlen($name, 'UTF-8');
        if ($nameLength < 2 || $nameLength > 100) {
            $errors['name'] = 'The name must be 2 to 100 characters long.';
        } elseif (!preg_match('/^[\p{L}\p{N}\s&\-\'’.,()\/+]+$/u', $name)) {
            $errors['name'] = 'The name can only contain letters, numbers, spaces and & - \' . , ( ) / +';
        } else {
            $stmt = Database::getConnection()->prepare('SELECT 1 FROM categories WHERE name = :name AND id <> :id LIMIT 1');
            $stmt->execute([':name' => $name, ':id' => $ignoreId]);
            if ($stmt->fetchColumn()) {
                $errors['name'] = 'A category with this name already exists.';
            }
        }

        if (mb_strlen($description, 'UTF-8') > 500) {
            $errors['description'] = 'The description can be at most 500 characters.';
        }

        if ($sortOrder !== '' && (!ctype_digit($sortOrder) || (int) $sortOrder > 9999)) {
            $errors['sort_order'] = 'Sort order must be a whole number from 0 to 9999.';
        }

        return $errors;
    }

    // Makes a URL-friendly, unique slug from a name
    private static function makeSlug(string $name): string
    {
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name) ?? '', '-'));
        $slug = substr($slug, 0, 100);

        if ($slug === '') {
            $slug = 'category';
        }

        $pdo       = Database::getConnection();
        $stmt      = $pdo->prepare('SELECT 1 FROM categories WHERE slug = :slug LIMIT 1');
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

    // Returns the new category's ID
    public static function create(string $name, string $description, int $sortOrder, bool $published): int
    {
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare(
            'INSERT INTO categories (name, slug, description, sort_order, is_published)
             VALUES (:name, :slug, :description, :sort_order, :is_published)'
        );
        $stmt->execute([
            ':name'         => $name,
            ':slug'         => self::makeSlug($name),
            ':description'  => $description !== '' ? $description : null,
            ':sort_order'   => $sortOrder,
            ':is_published' => $published ? 1 : 0,
        ]);

        return (int) $pdo->lastInsertId();
    }

    // The slug is NOT changed when editing, so web addresses stay stable
    public static function update(int $id, string $name, string $description, int $sortOrder): void
    {
        $stmt = Database::getConnection()->prepare(
            'UPDATE categories SET name = :name, description = :description, sort_order = :sort_order
             WHERE id = :id'
        );
        $stmt->execute([
            ':name'        => $name,
            ':description' => $description !== '' ? $description : null,
            ':sort_order'  => $sortOrder,
            ':id'          => $id,
        ]);
    }

    public static function setPublished(int $id, bool $published): void
    {
        $stmt = Database::getConnection()->prepare('UPDATE categories SET is_published = :published WHERE id = :id');
        $stmt->execute([':published' => $published ? 1 : 0, ':id' => $id]);
    }

    public static function delete(int $id): void
    {
        $stmt = Database::getConnection()->prepare('DELETE FROM categories WHERE id = :id');
        $stmt->execute([':id' => $id]);
    }
}