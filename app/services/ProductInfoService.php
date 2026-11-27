<?php
// "Additional information" rows for a product (label + value pairs the admin defines).

class ProductInfoService
{
    public const MAX_ROWS = 10;

    public static function all(int $productId): array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT label, info_value FROM product_info WHERE product_id = :product_id ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute([':product_id' => $productId]);

        return $stmt->fetchAll();
    }

    private static function clean($value): string
    {
        if (!is_string($value)) {
            return '';
        }
        $value = preg_replace('/[^\P{C}\t]/u', '', trim($value)) ?? '';

        return trim($value);
    }

    // Reads the posted rows. Returns ['rows' => [['label' => ..., 'value' => ...]], 'errors' => [strings]].
    // Completely empty rows are skipped.
    public static function parse($labels, $values): array
    {
        $labels = is_array($labels) ? array_values($labels) : [];
        $values = is_array($values) ? array_values($values) : [];
        $count  = min(self::MAX_ROWS, max(count($labels), count($values)));

        $rows   = [];
        $errors = [];

        for ($i = 0; $i < $count; $i++) {
            $label = self::clean($labels[$i] ?? '');
            $value = self::clean($values[$i] ?? '');

            if ($label === '' && $value === '') {
                continue;
            }

            $rows[] = ['label' => $label, 'value' => $value];
            $number = $i + 1;

            if ($label === '' || $value === '') {
                $errors[] = "Row {$number}: please fill in both the label and the value, or clear both.";
            } elseif (mb_strlen($label, 'UTF-8') < 2 || mb_strlen($label, 'UTF-8') > 80) {
                $errors[] = "Row {$number}: the label must be 2 to 80 characters.";
            } elseif (mb_strlen($value, 'UTF-8') > 500) {
                $errors[] = "Row {$number}: the value can be at most 500 characters.";
            }
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    // Replaces ALL rows of a product in one safe step (all or nothing)
    public static function replaceAll(int $productId, array $rows): void
    {
        $pdo = Database::getConnection();
        $pdo->beginTransaction();

        try {
            $pdo->prepare('DELETE FROM product_info WHERE product_id = :product_id')
                ->execute([':product_id' => $productId]);

            $insert = $pdo->prepare(
                'INSERT INTO product_info (product_id, label, info_value, sort_order)
                 VALUES (:product_id, :label, :info_value, :sort_order)'
            );

            foreach (array_values($rows) as $index => $row) {
                $insert->execute([
                    ':product_id' => $productId,
                    ':label'      => $row['label'],
                    ':info_value' => $row['value'],
                    ':sort_order' => $index + 1,
                ]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}