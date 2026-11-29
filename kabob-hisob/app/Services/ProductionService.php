<?php
declare(strict_types=1);

namespace Kh\Services;

use Kh\Core\Audit;
use Kh\Core\Auth;
use Kh\Core\Database;
use Kh\Core\HttpException;
use Kh\Core\ValidationException;

/**
 * Kabob va somsa ishlab chiqarish.
 *
 * Jarayon:
 *  1. Aktiv retsept versiyasi olinadi. Reja = yield_qty * portions.
 *  2. Har bir masalliq FIFO bo'yicha ombordan chiqariladi (tannarx aniq).
 *  3. Tayyor mahsulot = produced - defect - waste. Tannarx shu tayyor donalarga bo'linadi.
 *  4. Tayyor donalar product_batches ga tushadi (omborda tayyor qoldiq).
 */
final class ProductionService
{
    public static function list(array $f): array
    {
        $where = ['pb.production_date BETWEEN ? AND ?'];
        $params = [$f['from'], $f['to']];
        if (!empty($f['product_id'])) {
            $where[] = 'pb.product_id = ?';
            $params[] = (int) $f['product_id'];
        }
        $rows = Database::all(
            'SELECT pb.*, p.name AS product_name, p.product_type, rv.version_no, u.full_name AS created_by_name
               FROM production_batches pb
               JOIN products p ON p.id = pb.product_id
               JOIN recipe_versions rv ON rv.id = pb.recipe_version_id
          LEFT JOIN users u ON u.id = pb.created_by
              WHERE ' . implode(' AND ', $where) . '
              ORDER BY pb.production_date DESC, pb.id DESC LIMIT 300',
            $params
        );
        return array_map([self::class, 'shape'], $rows);
    }

    /**
     * @param array{product_id:int, production_date:string, portions:float, produced_qty:int, defect_qty?:int, waste_qty?:int, note?:?string} $d
     */
    public static function create(array $d): array
    {
        $userId = Auth::id();
        $defect = (int) ($d['defect_qty'] ?? 0);
        $waste = (int) ($d['waste_qty'] ?? 0);
        $produced = (int) $d['produced_qty'];

        if ($defect + $waste > $produced) {
            throw new ValidationException(['produced_qty' => 'Brak va chiqindi ishlab chiqarilgandan ko\'p bo\'lolmaydi']);
        }
        $finished = $produced - $defect - $waste;
        if ($finished <= 0) {
            throw new ValidationException(['produced_qty' => 'Tayyor mahsulot 0 dan katta bo\'lishi kerak']);
        }

        return Database::transaction(function () use ($d, $userId, $defect, $waste, $produced, $finished) {
            $product = RecipeService::findProduct((int) $d['product_id']);
            if (!(bool) $product['is_active']) {
                throw new ValidationException(['product_id' => 'Mahsulot faol emas']);
            }
            $version = RecipeService::activeVersion((int) $product['id']);
            if ($version === null) {
                throw new ValidationException(['product_id' => 'Bu mahsulot uchun faol retsept yo\'q']);
            }

            $portions = round((float) $d['portions'], 3);
            $planned = (int) round((float) $version['yield_qty'] * $portions);

            $prodId = Database::insert(
                'INSERT INTO production_batches
                   (product_id, recipe_version_id, production_date, portions, planned_qty, produced_qty,
                    defect_qty, waste_qty, finished_qty, input_cost, unit_cost, note, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?, ?, NOW())',
                [
                    $product['id'], $version['id'], $d['production_date'], $portions, $planned,
                    $produced, $defect, $waste, $finished, $d['note'] ?? null, $userId,
                ]
            );

            $inputCost = 0.0;
            foreach ($version['items'] as $item) {
                $need = (float) $item['quantity'] * $portions;
                $inputCost += InventoryService::consumeFifo(
                    (int) $item['ingredient_id'],
                    $need,
                    'production',
                    $prodId,
                    $userId
                );
            }
            $inputCost = round($inputCost, 2);
            $unitCost = round($inputCost / $finished, 4);

            Database::exec(
                'UPDATE production_batches SET input_cost = ?, unit_cost = ? WHERE id = ?',
                [$inputCost, $unitCost, $prodId]
            );
            Database::insert(
                'INSERT INTO product_batches (product_id, production_id, initial_qty, remaining_qty, remaining_cost, produced_at)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [$product['id'], $prodId, $finished, $finished, $inputCost, $d['production_date'] . ' ' . date('H:i:s')]
            );

            Audit::log('production.create', 'production', $prodId, [
                'product' => $product['name'], 'produced' => $produced, 'finished' => $finished, 'input_cost' => $inputCost,
            ]);

            return self::shape(Database::one(
                'SELECT pb.*, p.name AS product_name, p.product_type, rv.version_no, NULL AS created_by_name
                   FROM production_batches pb
                   JOIN products p ON p.id = pb.product_id
                   JOIN recipe_versions rv ON rv.id = pb.recipe_version_id
                  WHERE pb.id = ?',
                [$prodId]
            ));
        });
    }

    private static function shape(array $r): array
    {
        foreach (['id', 'product_id', 'recipe_version_id', 'planned_qty', 'produced_qty', 'defect_qty', 'waste_qty', 'finished_qty'] as $k) {
            if (isset($r[$k])) {
                $r[$k] = (int) $r[$k];
            }
        }
        $r['portions'] = (float) $r['portions'];
        $r['input_cost'] = (float) $r['input_cost'];
        $r['unit_cost'] = (float) $r['unit_cost'];
        $r['plan_diff'] = $r['produced_qty'] - $r['planned_qty'];
        return $r;
    }
}
