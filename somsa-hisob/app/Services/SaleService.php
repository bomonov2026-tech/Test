<?php
declare(strict_types=1);

namespace Somsa\Services;

use Somsa\Core\Database;
use Somsa\Core\HttpException;
use Somsa\Core\Request;
use Somsa\Core\Validator;

/**
 * Sotuv: mahsulot qoldig'idan ko'p sotib bo'lmaydi; sotuv bekor qilinsa qoldiq va tannarx qaytariladi.
 * Tannarx: harakatlanuvchi o'rtacha (qoldiq tannarxi / qoldiq soni) bo'yicha sotuv paytida fiksatsiya qilinadi.
 */
final class SaleService
{
    public static function create(array $data, Request $request, ?int $userId): array
    {
        $key = Validator::string($data['idempotency_key'] ?? null, 'idempotency_key', 36, 36);
        $existing = self::findByKey($key);
        if ($existing !== null) {
            return ['sale' => $existing, 'duplicate' => true];
        }

        $date = Validator::date($data['sale_date'] ?? date('Y-m-d'), 'sale_date');
        $note = Validator::string($data['note'] ?? null, 'note', 0, 255, false);
        $items = self::validateItems($data['items'] ?? null);

        try {
            $saleId = Database::tx(function () use ($items, $date, $note, $key, $request, $userId): int {
                $saleId = Database::insert(
                    "INSERT INTO sales (sale_date, status, idempotency_key, note, created_by) VALUES (?, 'active', ?, ?, ?)",
                    [$date, $key, $note, $userId]
                );

                $totalQty = 0;
                $totalAmount = 0.0;
                $totalCost = 0.0;

                foreach ($items as $item) {
                    $product = Database::one('SELECT * FROM products WHERE id = ? AND is_active = 1 FOR UPDATE', [$item['product_id']]);
                    if ($product === null) {
                        throw new HttpException(422, 'Mahsulot topilmadi yoki faol emas.', 'validation_error', ['field' => 'items']);
                    }
                    $stock = (int) $product['stock_qty'];
                    if ($item['qty'] > $stock) {
                        throw new HttpException(409, sprintf(
                            'Yetarli mahsulot yo‘q: %s. Sotuv: %d dona, qoldiq: %d dona.',
                            $product['name'], $item['qty'], $stock
                        ), 'insufficient_stock', ['product_id' => $item['product_id'], 'available' => $stock]);
                    }

                    $avgCost = $stock > 0 ? (float) $product['stock_value'] / $stock : 0.0;
                    $cost = round($avgCost * $item['qty'], 2);
                    $amount = round($item['unit_price'] * $item['qty'], 2);

                    Database::run(
                        'UPDATE products SET stock_qty = stock_qty - ?, stock_value = GREATEST(0, stock_value - ?), updated_at = NOW() WHERE id = ?',
                        [$item['qty'], $cost, $item['product_id']]
                    );
                    Database::run(
                        'INSERT INTO sale_items (sale_id, product_id, qty, unit_price, amount, unit_cost, cost_amount) VALUES (?, ?, ?, ?, ?, ?, ?)',
                        [$saleId, $item['product_id'], $item['qty'], $item['unit_price'], $amount, round($avgCost, 4), $cost]
                    );

                    $totalQty += $item['qty'];
                    $totalAmount += $amount;
                    $totalCost += $cost;
                }

                Database::run(
                    'UPDATE sales SET total_qty = ?, total_amount = ?, total_cost = ? WHERE id = ?',
                    [$totalQty, round($totalAmount, 2), round($totalCost, 2), $saleId]
                );

                AuditService::log($userId, 'sale.create', 'sale', (string) $saleId, null, [
                    'sale_date' => $date, 'total_qty' => $totalQty, 'total_amount' => round($totalAmount, 2),
                ], $request);

                return $saleId;
            });
        } catch (\Throwable $e) {
            if (Database::isDuplicate($e)) {
                $existing = self::findByKey($key);
                if ($existing !== null) {
                    return ['sale' => $existing, 'duplicate' => true];
                }
            }
            throw $e;
        }

        return ['sale' => self::find($saleId), 'duplicate' => false];
    }

    /** Sotuvni bekor qilish: barcha qoldiq va tannarx qaytariladi. */
    public static function cancel(int $saleId, string $reason, Request $request, ?int $userId): array
    {
        Database::tx(function () use ($saleId, $reason, $request, $userId): void {
            $sale = Database::one('SELECT * FROM sales WHERE id = ? FOR UPDATE', [$saleId]);
            if ($sale === null) {
                throw new HttpException(404, 'Sotuv topilmadi.', 'not_found');
            }
            if ($sale['status'] !== 'active') {
                throw new HttpException(409, 'Bu sotuv allaqachon bekor qilingan.', 'already_cancelled');
            }

            $items = Database::all('SELECT * FROM sale_items WHERE sale_id = ?', [$saleId]);
            foreach ($items as $item) {
                Database::run(
                    'UPDATE products SET stock_qty = stock_qty + ?, stock_value = stock_value + ?, updated_at = NOW() WHERE id = ?',
                    [(int) $item['qty'], (float) $item['cost_amount'], (int) $item['product_id']]
                );
            }

            Database::run(
                "UPDATE sales SET status = 'cancelled', cancelled_at = NOW(), cancelled_by = ?, cancel_reason = ? WHERE id = ?",
                [$userId, $reason, $saleId]
            );

            AuditService::log($userId, 'sale.cancel', 'sale', (string) $saleId,
                ['status' => 'active', 'total_amount' => (float) $sale['total_amount']],
                ['status' => 'cancelled', 'reason' => $reason], $request);
        });

        return self::find($saleId);
    }

    public static function list(string $date): array
    {
        $rows = Database::all(
            'SELECT s.*, u.full_name AS created_by_name
               FROM sales s LEFT JOIN users u ON u.id = s.created_by
              WHERE s.sale_date = ? ORDER BY s.id DESC LIMIT 300',
            [$date]
        );
        return array_map(static function (array $r): array {
            return self::cast($r) + ['items' => self::items((int) $r['id'])];
        }, $rows);
    }

    public static function find(int $id): ?array
    {
        $row = Database::one('SELECT s.*, u.full_name AS created_by_name FROM sales s LEFT JOIN users u ON u.id = s.created_by WHERE s.id = ?', [$id]);
        return $row === null ? null : self::cast($row) + ['items' => self::items($id)];
    }

    private static function items(int $saleId): array
    {
        return array_map(static fn(array $r): array => [
            'product_id' => (int) $r['product_id'],
            'product_name' => $r['product_name'],
            'qty' => (int) $r['qty'],
            'unit_price' => (float) $r['unit_price'],
            'amount' => (float) $r['amount'],
            'cost_amount' => (float) $r['cost_amount'],
        ], Database::all(
            'SELECT si.*, p.name AS product_name FROM sale_items si JOIN products p ON p.id = si.product_id WHERE si.sale_id = ? ORDER BY p.sort_order',
            [$saleId]
        ));
    }

    private static function findByKey(string $key): ?array
    {
        $row = Database::one('SELECT id FROM sales WHERE idempotency_key = ?', [$key]);
        return $row === null ? null : self::find((int) $row['id']);
    }

    private static function validateItems(mixed $items): array
    {
        if (!is_array($items) || $items === []) {
            Validator::fail('items', 'Kamida bitta mahsulot kiriting.');
        }
        $clean = [];
        $seen = [];
        foreach ($items as $idx => $item) {
            if (!is_array($item)) {
                Validator::fail('items', 'Noto‘g‘ri qator.');
            }
            $qty = Validator::int($item['qty'] ?? 0, "items[$idx].qty", 0, 100000, false) ?? 0;
            if ($qty === 0) {
                continue; // bo'sh qatorlar e'tiborga olinmaydi
            }
            $productId = Validator::int($item['product_id'] ?? null, "items[$idx].product_id", 1);
            if (isset($seen[$productId])) {
                Validator::fail('items', 'Bir mahsulot ikki qatorda kiritilgan.');
            }
            $seen[$productId] = true;
            $clean[] = [
                'product_id' => $productId,
                'qty' => $qty,
                'unit_price' => round(Validator::decimal($item['unit_price'] ?? null, "items[$idx].unit_price", 0, 1e9), 2),
            ];
        }
        if ($clean === []) {
            Validator::fail('items', 'Kamida bitta mahsulot sonini kiriting.');
        }
        usort($clean, static fn(array $a, array $b): int => $a['product_id'] <=> $b['product_id']);
        return $clean;
    }

    private static function cast(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'sale_date' => $r['sale_date'],
            'total_qty' => (int) $r['total_qty'],
            'total_amount' => (float) $r['total_amount'],
            'total_cost' => (float) $r['total_cost'],
            'status' => $r['status'],
            'note' => $r['note'] ?? null,
            'cancel_reason' => $r['cancel_reason'] ?? null,
            'created_by_name' => $r['created_by_name'] ?? null,
            'created_at' => $r['created_at'],
        ];
    }
}
