<?php
declare(strict_types=1);

namespace Kh\Services;

use Kh\Core\Audit;
use Kh\Core\Auth;
use Kh\Core\Database;
use Kh\Core\HttpException;
use Kh\Core\ValidationException;

/**
 * Xom ashyo ombori: kirim, FIFO chiqim, go'sht tozalash, inventarizatsiya.
 *
 * Qoidalar:
 *  - Har bir kirim qatori alohida partiya (inventory_batches).
 *  - Chiqim eng eski partiyadan boshlanadi (FIFO); partiya qiymati aniq hisoblanadi.
 *  - Go'sht tozalash faqat partiyadan hech narsa sarf qilinmagan bo'lsa mumkin.
 *    Suyak/yog'/chiqindi omborga qaytmaydi; qolgan sof go'sht tannarxini oshiradi.
 *  - consume* metodlari tranzaksiya ichida chaqirilishi kerak.
 */
final class InventoryService
{
    public const EPS = 0.0005;

    /** Barcha ingredientlar qoldig'i, qiymati va minimal qoldiq holati. */
    public static function overview(): array
    {
        $rows = Database::all(
            'SELECT i.id, i.name, i.category, i.unit, i.min_stock, i.is_active,
                    COALESCE(SUM(b.remaining_qty), 0) AS stock,
                    COALESCE(SUM(b.remaining_cost), 0) AS stock_value
               FROM ingredients i
          LEFT JOIN inventory_batches b ON b.ingredient_id = i.id
              GROUP BY i.id, i.name, i.category, i.unit, i.min_stock, i.is_active
              ORDER BY i.category, i.name'
        );
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['min_stock'] = (float) $r['min_stock'];
            $r['stock'] = (float) $r['stock'];
            $r['stock_value'] = round((float) $r['stock_value'], 2);
            $r['avg_unit_cost'] = $r['stock'] > self::EPS ? round($r['stock_value'] / $r['stock'], 4) : 0.0;
            $r['is_low'] = $r['min_stock'] > 0 && $r['stock'] <= $r['min_stock'];
            $r['is_active'] = (bool) $r['is_active'];
        }
        return $rows;
    }

    public static function lowStock(): array
    {
        return array_values(array_filter(self::overview(), static fn($r) => $r['is_low']));
    }

    public static function stockOf(int $ingredientId): float
    {
        return round((float) Database::value(
            'SELECT COALESCE(SUM(remaining_qty), 0) FROM inventory_batches WHERE ingredient_id = ?',
            [$ingredientId]
        ), 3);
    }

    /** Oxirgi kirim birlik narxi (inventarizatsiya ortiqcha qismini baholash uchun). */
    public static function lastUnitCost(int $ingredientId): float
    {
        $price = Database::value(
            'SELECT pi.unit_price FROM inventory_batches b
               JOIN purchase_items pi ON pi.id = b.purchase_item_id
              WHERE b.ingredient_id = ?
              ORDER BY b.received_at DESC, b.id DESC LIMIT 1',
            [$ingredientId]
        );
        return $price === null ? 0.0 : (float) $price;
    }

    /**
     * Kirim (xarid) yaratish. Har bir qator uchun partiya ochiladi.
     *
     * @param array{supplier_id?:?int, purchase_date:string, note?:?string, items:array} $d
     */
    public static function addPurchase(array $d): array
    {
        $userId = Auth::id();
        return Database::transaction(function () use ($d, $userId) {
            $total = 0.0;
            $prepared = [];
            foreach ($d['items'] as $i => $item) {
                $ing = Database::one('SELECT id, name, is_active FROM ingredients WHERE id = ? FOR UPDATE', [$item['ingredient_id']]);
                if ($ing === null || !(bool) $ing['is_active']) {
                    throw new ValidationException(["items.$i.ingredient_id" => 'Ingredient topilmadi yoki faol emas']);
                }
                $lineTotal = round($item['quantity'] * $item['unit_price'], 2);
                $total += $lineTotal;
                $prepared[] = ['ing' => $ing, 'qty' => $item['quantity'], 'price' => $item['unit_price'], 'total' => $lineTotal];
            }
            if (!$prepared) {
                throw new ValidationException(['items' => 'Kamida bitta qator kerak']);
            }

            $purchaseId = Database::insert(
                'INSERT INTO purchases (supplier_id, purchase_date, total_amount, note, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, NOW())',
                [$d['supplier_id'] ?? null, $d['purchase_date'], round($total, 2), $d['note'] ?? null, $userId]
            );

            $receivedAt = $d['purchase_date'] . ' ' . date('H:i:s');
            foreach ($prepared as $p) {
                $itemId = Database::insert(
                    'INSERT INTO purchase_items (purchase_id, ingredient_id, quantity, unit_price, line_total)
                     VALUES (?, ?, ?, ?, ?)',
                    [$purchaseId, $p['ing']['id'], $p['qty'], $p['price'], $p['total']]
                );
                $batchId = Database::insert(
                    'INSERT INTO inventory_batches (ingredient_id, purchase_item_id, source, initial_qty, remaining_qty, remaining_cost, received_at, created_at)
                     VALUES (?, ?, \'purchase\', ?, ?, ?, ?, NOW())',
                    [$p['ing']['id'], $itemId, $p['qty'], $p['qty'], $p['total'], $receivedAt]
                );
                Database::insert(
                    'INSERT INTO inventory_movements (ingredient_id, batch_id, movement_type, qty, amount, ref_type, ref_id, created_by, created_at)
                     VALUES (?, ?, \'purchase\', ?, ?, \'purchase\', ?, ?, NOW())',
                    [$p['ing']['id'], $batchId, $p['qty'], $p['total'], $purchaseId, $userId]
                );
            }

            Audit::log('purchase.create', 'purchase', $purchaseId, ['total' => round($total, 2), 'lines' => count($prepared)]);
            return ['id' => $purchaseId, 'total_amount' => round($total, 2)];
        });
    }

    /**
     * FIFO chiqim. Tranzaksiya ichida chaqirilishi kerak.
     * Qaytaradi: sarflangan masalliqning jami tannarxi (UZS).
     */
    public static function consumeFifo(
        int $ingredientId,
        float $qty,
        string $refType,
        int $refId,
        ?int $userId,
        string $movementType = 'consumption'
    ): float {
        $qty = round($qty, 3);
        if ($qty <= self::EPS) {
            return 0.0;
        }

        $ing = Database::one('SELECT name, unit FROM ingredients WHERE id = ? FOR UPDATE', [$ingredientId]);
        if ($ing === null) {
            throw new HttpException(422, 'Ingredient topilmadi');
        }

        $batches = Database::all(
            'SELECT id, remaining_qty, remaining_cost FROM inventory_batches
              WHERE ingredient_id = ? AND remaining_qty > 0
              ORDER BY received_at ASC, id ASC FOR UPDATE',
            [$ingredientId]
        );

        $need = $qty;
        $total = 0.0;
        foreach ($batches as $b) {
            if ($need <= self::EPS) {
                break;
            }
            $available = (float) $b['remaining_qty'];
            $availableCost = (float) $b['remaining_cost'];
            $take = min($available, $need);
            $cost = ($take >= $available - self::EPS) ? $availableCost : round($take * $availableCost / $available, 2);

            Database::exec(
                'UPDATE inventory_batches SET remaining_qty = remaining_qty - ?, remaining_cost = remaining_cost - ? WHERE id = ?',
                [self::fmt($take), $cost, $b['id']]
            );
            Database::insert(
                'INSERT INTO inventory_movements (ingredient_id, batch_id, movement_type, qty, amount, ref_type, ref_id, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())',
                [$ingredientId, $b['id'], $movementType, -self::fmt($take), -$cost, $refType, $refId, $userId]
            );
            $total += $cost;
            $need = round($need - $take, 3);
        }

        if ($need > self::EPS) {
            $short = round($need, 3);
            throw new ValidationException(
                ['qty' => "Omborda yetarli emas: {$ing['name']} (yetishmaydi: $short {$ing['unit']})"],
                "Omborda yetarli emas: {$ing['name']}"
            );
        }
        return round($total, 2);
    }

    /**
     * Go'sht tozalash: yalpi partiyadan suyak, yog' va chiqindi ajratiladi.
     * Sof go'sht = yalpi - (suyak + yog' + chiqindi). Tannarx sof go'shtga o'tadi.
     */
    public static function trimMeat(int $batchId, array $d): array
    {
        $userId = Auth::id();
        return Database::transaction(function () use ($batchId, $d, $userId) {
            $batch = Database::one(
                'SELECT b.*, i.category, i.name FROM inventory_batches b
                   JOIN ingredients i ON i.id = b.ingredient_id
                  WHERE b.id = ? FOR UPDATE',
                [$batchId]
            );
            if ($batch === null) {
                throw new HttpException(404, 'Partiya topilmadi');
            }
            if ($batch['category'] !== 'meat') {
                throw new ValidationException(['batch_id' => 'Faqat go\'sht partiyasini tozalash mumkin']);
            }
            if (Database::value('SELECT id FROM meat_trimmings WHERE batch_id = ?', [$batchId])) {
                throw new ValidationException(['batch_id' => 'Bu partiya allaqachon tozalangan']);
            }
            if (abs((float) $batch['remaining_qty'] - (float) $batch['initial_qty']) > self::EPS) {
                throw new ValidationException(['batch_id' => 'Partiyadan sarf boshlangan — avval tozalash kerak edi']);
            }

            $gross = (float) $batch['initial_qty'];
            $bone = round((float) ($d['bone_qty'] ?? 0), 3);
            $fat = round((float) ($d['fat_qty'] ?? 0), 3);
            $waste = round((float) ($d['waste_qty'] ?? 0), 3);
            $net = round($gross - $bone - $fat - $waste, 3);
            if ($bone < 0 || $fat < 0 || $waste < 0) {
                throw new ValidationException(['bone_qty' => 'Miqdor manfiy bo\'lishi mumkin emas']);
            }
            if ($net <= 0) {
                throw new ValidationException(['net_qty' => 'Sof go\'sht miqdori 0 dan katta bo\'lishi kerak']);
            }

            $cost = (float) $batch['remaining_cost'];
            $unitCost = $cost / $gross;

            Database::insert(
                'INSERT INTO meat_trimmings (batch_id, gross_qty, bone_qty, fat_qty, waste_qty, net_qty, note, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())',
                [$batchId, $gross, $bone, $fat, $waste, $net, $d['note'] ?? null, $userId]
            );
            Database::exec('UPDATE inventory_batches SET remaining_qty = ? WHERE id = ?', [$net, $batchId]);

            foreach (['bone' => $bone, 'fat' => $fat, 'waste' => $waste] as $part => $qty) {
                if ($qty <= 0) {
                    continue;
                }
                Database::insert(
                    'INSERT INTO inventory_movements (ingredient_id, batch_id, movement_type, qty, amount, ref_type, ref_id, created_by, created_at)
                     VALUES (?, ?, \'trim_loss\', ?, ?, \'trim\', ?, ?, NOW())',
                    [$batch['ingredient_id'], $batchId, -$qty, -round($qty * $unitCost, 2), $batchId, $userId]
                );
            }

            Audit::log('meat.trim', 'inventory_batch', $batchId, compact('gross', 'bone', 'fat', 'waste', 'net'));
            return [
                'batch_id' => $batchId,
                'gross_qty' => $gross,
                'bone_qty' => $bone,
                'fat_qty' => $fat,
                'waste_qty' => $waste,
                'net_qty' => $net,
                'net_unit_cost' => round($cost / $net, 4),
            ];
        });
    }

    /** Inventarizatsiya: sanalgan qoldiq tizimdagi qoldiqdan farq qilsa, tuzatish yoziladi. */
    public static function stocktake(array $d): array
    {
        $userId = Auth::id();
        return Database::transaction(function () use ($d, $userId) {
            $stId = Database::insert(
                'INSERT INTO stocktakes (stocktake_date, note, created_by, created_at) VALUES (?, ?, ?, NOW())',
                [$d['stocktake_date'], $d['note'] ?? null, $userId]
            );
            $results = [];
            foreach ($d['items'] as $item) {
                $ing = Database::one('SELECT id, name FROM ingredients WHERE id = ? FOR UPDATE', [$item['ingredient_id']]);
                if ($ing === null) {
                    throw new ValidationException(['items' => 'Ingredient topilmadi']);
                }
                $system = self::stockOf((int) $ing['id']);
                $counted = round((float) $item['counted_qty'], 3);
                $diff = round($counted - $system, 3);
                $amount = 0.0;

                if ($diff < -self::EPS) {
                    $amount = -self::consumeFifo((int) $ing['id'], -$diff, 'stocktake', $stId, $userId, 'stocktake_out');
                } elseif ($diff > self::EPS) {
                    $unit = self::lastUnitCost((int) $ing['id']);
                    $amount = round($diff * $unit, 2);
                    $batchId = Database::insert(
                        'INSERT INTO inventory_batches (ingredient_id, source, initial_qty, remaining_qty, remaining_cost, received_at, created_at)
                         VALUES (?, \'stocktake\', ?, ?, ?, NOW(), NOW())',
                        [$ing['id'], $diff, $diff, $amount]
                    );
                    Database::insert(
                        'INSERT INTO inventory_movements (ingredient_id, batch_id, movement_type, qty, amount, ref_type, ref_id, created_by, created_at)
                         VALUES (?, ?, \'stocktake_in\', ?, ?, \'stocktake\', ?, ?, NOW())',
                        [$ing['id'], $batchId, $diff, $amount, $stId, $userId]
                    );
                }

                Database::insert(
                    'INSERT INTO stocktake_items (stocktake_id, ingredient_id, system_qty, counted_qty, diff_qty, amount)
                     VALUES (?, ?, ?, ?, ?, ?)',
                    [$stId, $ing['id'], $system, $counted, $diff, $amount]
                );
                $results[] = ['ingredient' => $ing['name'], 'system_qty' => $system, 'counted_qty' => $counted, 'diff_qty' => $diff];
            }
            Audit::log('stocktake.create', 'stocktake', $stId, ['items' => count($results)]);
            return ['id' => $stId, 'items' => $results];
        });
    }

    /**
     * Partiyalar ro'yxati (qoldig'i bor yoki tozalash uchun).
     * $onlyMeat=true — faqat go'sht partiyalari (tozalash ekrani).
     */
    public static function batches(?int $ingredientId = null, bool $onlyMeat = false, bool $onlyOpen = true): array
    {
        $where = [];
        $params = [];
        if ($ingredientId) {
            $where[] = 'b.ingredient_id = ?';
            $params[] = $ingredientId;
        }
        if ($onlyMeat) {
            $where[] = "i.category = 'meat'";
        }
        if ($onlyOpen) {
            $where[] = 'b.remaining_qty > 0';
        }
        $sql = 'SELECT b.id, b.ingredient_id, b.source, b.initial_qty, b.remaining_qty, b.remaining_cost,
                       b.received_at, i.name AS ingredient_name, i.category, i.unit,
                       t.id AS trimming_id, t.bone_qty, t.fat_qty, t.waste_qty, t.net_qty
                  FROM inventory_batches b
                  JOIN ingredients i ON i.id = b.ingredient_id
             LEFT JOIN meat_trimmings t ON t.batch_id = b.id'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY b.received_at DESC, b.id DESC LIMIT 300';

        $rows = Database::all($sql, $params);
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['initial_qty'] = (float) $r['initial_qty'];
            $r['remaining_qty'] = (float) $r['remaining_qty'];
            $r['remaining_cost'] = (float) $r['remaining_cost'];
            $r['unit_cost'] = $r['remaining_qty'] > self::EPS ? round($r['remaining_cost'] / $r['remaining_qty'], 4) : 0.0;
            $r['can_trim'] = $r['category'] === 'meat' && $r['trimming_id'] === null
                && abs($r['remaining_qty'] - $r['initial_qty']) <= self::EPS;
        }
        return $rows;
    }

    private static function fmt(float $v): string
    {
        return number_format($v, 3, '.', '');
    }
}
