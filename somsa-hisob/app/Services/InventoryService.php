<?php
declare(strict_types=1);

namespace Somsa\Services;

use Somsa\Core\Database;
use Somsa\Core\HttpException;
use Somsa\Core\Validator;

/**
 * Masalliqlar ombori: kirim (o'rtacha tannarx bilan), sarf, inventarizatsiya, qoldiq yuritish.
 * Barcha o'zgarishlar tranzaksiyada va ombor harakati jurnalida.
 */
final class InventoryService
{
    public static function list(): array
    {
        $rows = Database::all(
            "SELECT i.id, i.name, i.unit, i.opening_qty, i.stock_qty, i.min_qty, i.avg_price, i.is_active,
                    ROUND(i.stock_qty * i.avg_price, 2) AS stock_value,
                    COALESCE(SUM(CASE WHEN m.movement_type = 'purchase' THEN m.qty END), 0) AS in_qty,
                    COALESCE(SUM(CASE WHEN m.movement_type = 'purchase' THEN m.amount END), 0) AS in_amount,
                    COALESCE(-SUM(CASE WHEN m.movement_type IN ('production','production_void') THEN m.qty END), 0) AS out_qty,
                    (i.min_qty > 0 AND i.stock_qty <= i.min_qty) AS is_low
               FROM ingredients i
          LEFT JOIN ingredient_movements m ON m.ingredient_id = i.id
              GROUP BY i.id
              ORDER BY i.sort_order, i.id"
        );
        return array_map(static fn(array $r): array => self::cast($r), $rows);
    }

    public static function find(int $id): array
    {
        $row = Database::one('SELECT * FROM ingredients WHERE id = ?', [$id]);
        if ($row === null) {
            throw new HttpException(404, 'Masalliq topilmadi.', 'not_found');
        }
        return self::cast($row);
    }

    public static function create(array $data, ?int $userId): array
    {
        return Database::tx(function () use ($data, $userId): array {
            $opening = (float) ($data['opening_qty'] ?? 0);
            $price = (float) ($data['opening_price'] ?? 0);
            $id = Database::insert(
                'INSERT INTO ingredients (name, unit, opening_qty, stock_qty, min_qty, avg_price, sort_order)
                 VALUES (?, ?, ?, ?, ?, ?, (SELECT COALESCE(MAX(x.sort_order), 0) + 1 FROM ingredients x))',
                [$data['name'], $data['unit'], $opening, $opening, $data['min_qty'], $opening > 0 ? $price : 0]
            );
            if ($opening > 0) {
                self::movement($id, 'opening', $opening, $price, $opening, null, null, date('Y-m-d'), 'Boshlang‘ich qoldiq', $userId);
            }
            return self::find($id);
        });
    }

    public static function update(int $id, array $data): array
    {
        return Database::tx(function () use ($id, $data): array {
            $current = self::lockOne($id);
            Database::run(
                'UPDATE ingredients SET name = ?, min_qty = ?, is_active = ?, updated_at = NOW() WHERE id = ?',
                [$data['name'] ?? $current['name'], $data['min_qty'] ?? $current['min_qty'], $data['is_active'] ?? $current['is_active'], $id]
            );
            return self::find($id);
        });
    }

    /** Kirim: o'rtacha tannarx qayta hisoblanadi. */
    public static function purchase(int $id, float $qty, float $price, string $date, ?string $note, ?int $userId): array
    {
        return Database::tx(function () use ($id, $qty, $price, $date, $note, $userId): array {
            $row = self::lockOne($id);
            $stock = (float) $row['stock_qty'];
            $avg = (float) $row['avg_price'];
            $newStock = round($stock + $qty, 4);
            $newAvg = $newStock > 0 ? round(($stock * $avg + $qty * $price) / $newStock, 4) : $price;

            Database::run('UPDATE ingredients SET stock_qty = ?, avg_price = ?, updated_at = NOW() WHERE id = ?', [$newStock, $newAvg, $id]);
            self::movement($id, 'purchase', $qty, $price, round($qty * $price, 2), null, null, $date, $note, $userId);
            return self::find($id);
        });
    }

    /**
     * Ishlab chiqarish sarfi. Yetarli bo'lmasa 409. Qaytaradi: ['qty','unit_price','amount','name'].
     */
    public static function consume(int $ingredientId, float $qty, string $refType, int $refId, string $date, ?int $userId): array
    {
        $row = self::lockOne($ingredientId);
        $stock = (float) $row['stock_qty'];
        if ($stock + 0.00005 < $qty) {
            throw new HttpException(409, sprintf(
                'Masalliq yetarli emas: %s. Kerak: %s %s, qoldiq: %s %s.',
                $row['name'], self::num($qty), $row['unit'], self::num($stock), $row['unit']
            ), 'insufficient_stock', ['ingredient_id' => $ingredientId]);
        }

        $price = (float) $row['avg_price'];
        $newStock = round($stock - $qty, 4);
        $amount = round($qty * $price, 2);

        Database::run('UPDATE ingredients SET stock_qty = ?, updated_at = NOW() WHERE id = ?', [$newStock, $ingredientId]);
        self::movement($ingredientId, 'production', -$qty, $price, -$amount, $refType, $refId, $date, null, $userId);

        return ['name' => $row['name'], 'unit' => $row['unit'], 'qty' => $qty, 'unit_price' => $price, 'amount' => $amount];
    }

    /** Ishlab chiqarish bekor qilinganda masalliqni qaytarish (tannarx snapshot bo'yicha). */
    public static function restore(int $ingredientId, float $qty, float $unitPrice, string $refType, int $refId, string $date, ?int $userId): void
    {
        $row = self::lockOne($ingredientId);
        $stock = (float) $row['stock_qty'];
        $avg = (float) $row['avg_price'];
        $newStock = round($stock + $qty, 4);
        $newAvg = $newStock > 0 ? round(($stock * $avg + $qty * $unitPrice) / $newStock, 4) : $avg;

        Database::run('UPDATE ingredients SET stock_qty = ?, avg_price = ?, updated_at = NOW() WHERE id = ?', [$newStock, $newAvg, $ingredientId]);
        self::movement($ingredientId, 'production_void', $qty, $unitPrice, round($qty * $unitPrice, 2), $refType, $refId, $date, 'Bekor qilish', $userId);
    }

    /** Inventarizatsiya: haqiqiy qoldiq kiritiladi, farq harakat sifatida yoziladi. */
    public static function adjust(int $id, float $actual, string $date, ?string $reason, ?int $userId): array
    {
        return Database::tx(function () use ($id, $actual, $date, $reason, $userId): array {
            $row = self::lockOne($id);
            $expected = (float) $row['stock_qty'];
            $avg = (float) $row['avg_price'];
            $diff = round($actual - $expected, 4);
            if (abs($diff) < 0.00005) {
                return ['diff' => 0.0, 'value_diff' => 0.0];
            }

            Database::run('UPDATE ingredients SET stock_qty = ?, updated_at = NOW() WHERE id = ?', [$actual, $id]);
            $valueDiff = round($diff * $avg, 2);
            self::movement($id, 'adjustment', $diff, $avg, $valueDiff, 'inventory', $id, $date, $reason, $userId);
            Database::insert(
                "INSERT INTO inventory_adjustments (item_type, item_id, adjustment_date, expected_qty, actual_qty, diff_qty, value_diff, reason, created_by)
                 VALUES ('ingredient', ?, ?, ?, ?, ?, ?, ?, ?)",
                [$id, $date, $expected, $actual, $diff, $valueDiff, $reason, $userId]
            );
            return ['diff' => $diff, 'value_diff' => $valueDiff];
        });
    }

    public static function movements(int $ingredientId, int $limit = 100): array
    {
        $limit = Validator::int($limit, 'limit', 1, 500);
        $rows = Database::all(
            "SELECT m.id, m.movement_type, m.qty, m.unit_price, m.amount, m.balance_after, m.movement_date, m.note,
                    m.ref_type, m.ref_id, m.created_at, u.full_name AS created_by_name
               FROM ingredient_movements m
          LEFT JOIN users u ON u.id = m.created_by
              WHERE m.ingredient_id = ?
              ORDER BY m.id DESC
              LIMIT {$limit}",
            [$ingredientId]
        );
        return array_map(static function (array $r): array {
            foreach (['qty', 'unit_price', 'amount', 'balance_after'] as $k) {
                $r[$k] = (float) $r[$k];
            }
            $r['id'] = (int) $r['id'];
            return $r;
        }, $rows);
    }

    private static function lockOne(int $id): array
    {
        $row = Database::one('SELECT * FROM ingredients WHERE id = ? FOR UPDATE', [$id]);
        if ($row === null) {
            throw new HttpException(404, 'Masalliq topilmadi.', 'not_found');
        }
        return $row;
    }

    private static function movement(
        int $ingredientId,
        string $type,
        float $qty,
        float $price,
        float $amount,
        ?string $refType,
        ?int $refId,
        string $date,
        ?string $note,
        ?int $userId,
    ): void {
        $balance = (float) Database::value('SELECT stock_qty FROM ingredients WHERE id = ?', [$ingredientId]);
        Database::run(
            'INSERT INTO ingredient_movements (ingredient_id, movement_type, qty, unit_price, amount, balance_after, ref_type, ref_id, movement_date, note, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$ingredientId, $type, $qty, $price, $amount, $balance, $refType, $refId, $date, $note, $userId]
        );
    }

    private static function cast(array $r): array
    {
        $r['id'] = (int) $r['id'];
        foreach (['opening_qty', 'stock_qty', 'min_qty', 'avg_price', 'stock_value', 'in_qty', 'in_amount', 'out_qty'] as $k) {
            if (array_key_exists($k, $r)) {
                $r[$k] = (float) $r[$k];
            }
        }
        if (array_key_exists('is_low', $r)) {
            $r['is_low'] = (bool) $r['is_low'];
        }
        if (array_key_exists('is_active', $r)) {
            $r['is_active'] = (bool) $r['is_active'];
        }
        return $r;
    }

    public static function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 4, '.', ' '), '0'), '.');
    }
}
