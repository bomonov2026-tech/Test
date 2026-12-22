<?php
declare(strict_types=1);

namespace Somsa\Services;

use Somsa\Core\Database;
use Somsa\Core\HttpException;
use Somsa\Core\Request;

/** Tayyor mahsulot bo'yicha yordamchi amallar (inventarizatsiya). */
final class ProductService
{
    public static function adjust(int $id, int $actual, string $date, ?string $reason, Request $request, ?int $userId): array
    {
        return Database::tx(function () use ($id, $actual, $date, $reason, $userId): array {
            $product = Database::one('SELECT * FROM products WHERE id = ? FOR UPDATE', [$id]);
            if ($product === null) {
                throw new HttpException(404, 'Mahsulot topilmadi.', 'not_found');
            }
            $expected = (int) $product['stock_qty'];
            $diff = $actual - $expected;
            if ($diff === 0) {
                return ['diff' => 0, 'value_diff' => 0.0];
            }

            $avg = $expected > 0 ? (float) $product['stock_value'] / $expected : 0.0;
            $valueDiff = round($diff * $avg, 2);
            $newValue = max(0.0, round((float) $product['stock_value'] + $valueDiff, 2));

            Database::run('UPDATE products SET stock_qty = ?, stock_value = ?, updated_at = NOW() WHERE id = ?', [$actual, $newValue, $id]);
            Database::insert(
                "INSERT INTO inventory_adjustments (item_type, item_id, adjustment_date, expected_qty, actual_qty, diff_qty, value_diff, reason, created_by)
                 VALUES ('product', ?, ?, ?, ?, ?, ?, ?, ?)",
                [$id, $date, $expected, $actual, $diff, $valueDiff, $reason, $userId]
            );
            return ['diff' => $diff, 'value_diff' => $valueDiff];
        });
    }
}
