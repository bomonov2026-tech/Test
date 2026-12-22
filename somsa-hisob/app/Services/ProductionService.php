<?php
declare(strict_types=1);

namespace Somsa\Services;

use Somsa\Core\Database;
use Somsa\Core\HttpException;
use Somsa\Core\Request;
use Somsa\Core\Validator;

/**
 * Ishlab chiqarish: faol retsept bo'yicha masalliq sarfi, tannarx, tayyor mahsulot qoldig'i.
 * Har bir saqlash idempotency_key bilan himoyalangan (ikki marta bosilsa ham bitta partiya).
 */
final class ProductionService
{
    public static function create(array $data, Request $request, ?int $userId): array
    {
        $key = Validator::string($data['idempotency_key'] ?? null, 'idempotency_key', 36, 36);
        $existing = self::findByKey($key);
        if ($existing !== null) {
            return ['batch' => $existing, 'duplicate' => true];
        }

        $productId = Validator::int($data['product_id'] ?? null, 'product_id', 1);
        $produced = Validator::int($data['produced_qty'] ?? null, 'produced_qty', 1, 100000);
        $defect = Validator::int($data['defect_qty'] ?? 0, 'defect_qty', 0, 100000);
        $date = Validator::date($data['production_date'] ?? date('Y-m-d'), 'production_date');
        if ($defect > $produced) {
            Validator::fail('defect_qty', 'Brak soni ishlab chiqarilgan sondan katta bo‘lmasin.');
        }

        try {
            $batchId = Database::tx(function () use ($productId, $produced, $defect, $date, $key, $request, $userId): int {
                $product = Database::one('SELECT * FROM products WHERE id = ? AND is_active = 1 FOR UPDATE', [$productId]);
                if ($product === null) {
                    throw new HttpException(404, 'Mahsulot topilmadi.', 'not_found');
                }
                if ($product['active_recipe_id'] === null) {
                    throw new HttpException(422, 'Bu mahsulot uchun retsept yaratilmagan. Avval retsept kiriting.', 'no_recipe');
                }

                $recipe = Database::one('SELECT * FROM recipes WHERE id = ?', [$product['active_recipe_id']]);
                $items = Database::all(
                    'SELECT ri.ingredient_id, ri.qty_per_piece FROM recipe_items ri
                      JOIN ingredients i ON i.id = ri.ingredient_id
                     WHERE ri.recipe_id = ? ORDER BY i.sort_order, i.id',
                    [$recipe['id']]
                );
                if ($items === []) {
                    throw new HttpException(422, 'Retseptda masalliq yo‘q.', 'no_recipe');
                }

                // Partiyani avval yozamiz (ref_id uchun), keyin sarf va summalarni yangilaymiz
                $batchId = Database::insert(
                    'INSERT INTO production_batches (production_date, product_id, recipe_id, produced_qty, defect_qty, good_qty,
                                                     idempotency_key, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$date, $productId, $recipe['id'], $produced, $defect, $produced - $defect, $key, $userId]
                );

                $factor = 1 + ((float) $recipe['loss_percent']) / 100;
                $total = 0.0;
                foreach ($items as $item) {
                    $used = round((float) $item['qty_per_piece'] * $produced * $factor, 4);
                    $consumed = InventoryService::consume((int) $item['ingredient_id'], $used, 'production_batch', $batchId, $date, $userId);
                    Database::run(
                        'INSERT INTO production_items (batch_id, ingredient_id, qty_used, unit_price, amount) VALUES (?, ?, ?, ?, ?)',
                        [$batchId, $item['ingredient_id'], $used, $consumed['unit_price'], $consumed['amount']]
                    );
                    $total += $consumed['amount'];
                }

                $total = round($total, 2);
                $good = $produced - $defect;
                $unitCost = round($total / $produced, 4);
                $goodValue = round($total * $good / $produced, 2);
                $defectValue = round($total - $goodValue, 2);

                Database::run(
                    'UPDATE production_batches SET ingredient_cost = ?, unit_cost = ?, good_value = ?, defect_value = ? WHERE id = ?',
                    [$total, $unitCost, $goodValue, $defectValue, $batchId]
                );
                Database::run(
                    'UPDATE products SET stock_qty = stock_qty + ?, stock_value = stock_value + ?, updated_at = NOW() WHERE id = ?',
                    [$good, $goodValue, $productId]
                );

                AuditService::log($userId, 'production.create', 'production_batch', (string) $batchId, null, [
                    'product_id' => $productId, 'produced_qty' => $produced, 'defect_qty' => $defect, 'ingredient_cost' => $total,
                ], $request);

                return $batchId;
            });
        } catch (\Throwable $e) {
            // Parallel so'rov bir xil kalit bilan yozgan bo'lsa — mavjudini qaytaramiz
            if (Database::isDuplicate($e)) {
                $existing = self::findByKey($key);
                if ($existing !== null) {
                    return ['batch' => $existing, 'duplicate' => true];
                }
            }
            throw $e;
        }

        return ['batch' => self::find($batchId), 'duplicate' => false];
    }

    /** Partiyani bekor qilish: masalliq va tayyor mahsulot qoldig'i to'liq qaytariladi. */
    public static function void(int $batchId, string $reason, Request $request, ?int $userId): array
    {
        Database::tx(function () use ($batchId, $reason, $request, $userId): void {
            $batch = Database::one('SELECT * FROM production_batches WHERE id = ? FOR UPDATE', [$batchId]);
            if ($batch === null) {
                throw new HttpException(404, 'Partiya topilmadi.', 'not_found');
            }
            if ($batch['status'] !== 'active') {
                throw new HttpException(409, 'Bu partiya allaqachon bekor qilingan.', 'already_voided');
            }

            $product = Database::one('SELECT * FROM products WHERE id = ? FOR UPDATE', [$batch['product_id']]);
            if ((int) $product['stock_qty'] < (int) $batch['good_qty']) {
                throw new HttpException(409, 'Bu partiyadan mahsulot sotilgan. Avval tegishli sotuvni bekor qiling.', 'already_sold');
            }

            $items = Database::all('SELECT * FROM production_items WHERE batch_id = ?', [$batchId]);
            foreach ($items as $item) {
                InventoryService::restore(
                    (int) $item['ingredient_id'], (float) $item['qty_used'], (float) $item['unit_price'],
                    'production_batch', $batchId, date('Y-m-d'), $userId
                );
            }

            Database::run(
                'UPDATE products SET stock_qty = stock_qty - ?, stock_value = GREATEST(0, stock_value - ?), updated_at = NOW() WHERE id = ?',
                [(int) $batch['good_qty'], (float) $batch['good_value'], $batch['product_id']]
            );
            Database::run(
                "UPDATE production_batches SET status = 'voided', voided_at = NOW(), void_reason = ? WHERE id = ?",
                [$reason, $batchId]
            );

            AuditService::log($userId, 'production.void', 'production_batch', (string) $batchId,
                ['status' => 'active'], ['status' => 'voided', 'reason' => $reason], $request);
        });

        return self::find($batchId);
    }

    public static function list(string $from, string $to): array
    {
        $rows = Database::all(
            "SELECT b.id, b.production_date, b.produced_qty, b.defect_qty, b.good_qty, b.ingredient_cost, b.unit_cost,
                    b.good_value, b.defect_value, b.status, b.void_reason, b.created_at,
                    p.id AS product_id, p.name AS product_name, p.category, p.filling,
                    u.full_name AS created_by_name
               FROM production_batches b
               JOIN products p ON p.id = b.product_id
          LEFT JOIN users u ON u.id = b.created_by
              WHERE b.production_date BETWEEN ? AND ?
              ORDER BY b.production_date DESC, b.id DESC
              LIMIT 500",
            [$from, $to]
        );
        return array_map([self::class, 'cast'], $rows);
    }

    public static function find(int $id): ?array
    {
        $row = Database::one(
            "SELECT b.*, p.name AS product_name, p.category, p.filling, u.full_name AS created_by_name
               FROM production_batches b JOIN products p ON p.id = b.product_id
          LEFT JOIN users u ON u.id = b.created_by WHERE b.id = ?",
            [$id]
        );
        if ($row === null) {
            return null;
        }
        $batch = self::cast($row);
        $batch['items'] = array_map(static fn(array $r): array => [
            'ingredient_id' => (int) $r['ingredient_id'],
            'name' => $r['name'],
            'unit' => $r['unit'],
            'qty_used' => (float) $r['qty_used'],
            'unit_price' => (float) $r['unit_price'],
            'amount' => (float) $r['amount'],
        ], Database::all(
            'SELECT pi.*, i.name, i.unit FROM production_items pi JOIN ingredients i ON i.id = pi.ingredient_id WHERE pi.batch_id = ? ORDER BY i.sort_order',
            [$id]
        ));
        return $batch;
    }

    private static function findByKey(string $key): ?array
    {
        $row = Database::one('SELECT id FROM production_batches WHERE idempotency_key = ?', [$key]);
        return $row === null ? null : self::find((int) $row['id']);
    }

    private static function cast(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'production_date' => $r['production_date'],
            'product_id' => (int) ($r['product_id'] ?? 0),
            'product_name' => $r['product_name'] ?? null,
            'category' => $r['category'] ?? null,
            'filling' => $r['filling'] ?? null,
            'produced_qty' => (int) $r['produced_qty'],
            'defect_qty' => (int) $r['defect_qty'],
            'good_qty' => (int) $r['good_qty'],
            'ingredient_cost' => (float) $r['ingredient_cost'],
            'unit_cost' => (float) $r['unit_cost'],
            'good_value' => (float) ($r['good_value'] ?? 0),
            'defect_value' => (float) ($r['defect_value'] ?? 0),
            'status' => $r['status'],
            'void_reason' => $r['void_reason'] ?? null,
            'created_by_name' => $r['created_by_name'] ?? null,
            'created_at' => $r['created_at'],
        ];
    }
}
