<?php
declare(strict_types=1);

namespace Kh\Services;

use Kh\Core\Audit;
use Kh\Core\Database;
use Kh\Core\HttpException;
use Kh\Core\ValidationException;

/**
 * Mahsulotlar (kabob, somsa) va retsept versiyalari.
 *
 * Versiya bir marta yaratilgach o'zgarmaydi. Yangi retsept = yangi versiya,
 * eski ishlab chiqarish yozuvlari o'zining input_cost snapshot'ini saqlaydi.
 */
final class RecipeService
{
    public static function products(bool $activeOnly = false): array
    {
        $rows = Database::all(
            'SELECT p.id, p.code, p.name, p.product_type, p.sale_price, p.is_active,
                    rv.id AS version_id, rv.version_no, rv.yield_qty,
                    (SELECT COALESCE(SUM(remaining_qty), 0) FROM product_batches pb WHERE pb.product_id = p.id) AS finished_stock
               FROM products p
          LEFT JOIN recipe_versions rv ON rv.product_id = p.id AND rv.is_active = 1
              ' . ($activeOnly ? 'WHERE p.is_active = 1' : '') . '
              ORDER BY p.product_type, p.name'
        );
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['sale_price'] = (float) $r['sale_price'];
            $r['is_active'] = (bool) $r['is_active'];
            $r['finished_stock'] = (int) $r['finished_stock'];
            $r['has_recipe'] = $r['version_id'] !== null;
        }
        return $rows;
    }

    public static function findProduct(int $id): array
    {
        $p = Database::one('SELECT * FROM products WHERE id = ?', [$id]);
        if ($p === null) {
            throw new HttpException(404, 'Mahsulot topilmadi');
        }
        return $p;
    }

    public static function saveProduct(?int $id, array $d): int
    {
        $dup = Database::value('SELECT id FROM products WHERE code = ?', [$d['code']]);
        if ($dup && (int) $dup !== (int) $id) {
            throw new ValidationException(['code' => 'Bu kod band']);
        }
        if ($id === null) {
            $newId = Database::insert(
                'INSERT INTO products (code, name, product_type, sale_price, is_active, created_at)
                 VALUES (?, ?, ?, ?, ?, NOW())',
                [$d['code'], $d['name'], $d['product_type'], $d['sale_price'], $d['is_active'] ?? 1]
            );
            Audit::log('product.create', 'product', $newId, $d);
            return $newId;
        }
        self::findProduct($id);
        Database::exec(
            'UPDATE products SET code = ?, name = ?, product_type = ?, sale_price = ?, is_active = ? WHERE id = ?',
            [$d['code'], $d['name'], $d['product_type'], $d['sale_price'], $d['is_active'] ?? 1, $id]
        );
        Audit::log('product.update', 'product', $id, $d);
        return $id;
    }

    /** Faol retsept (items bilan) yoki null. */
    public static function activeVersion(int $productId): ?array
    {
        $v = Database::one(
            'SELECT * FROM recipe_versions WHERE product_id = ? AND is_active = 1 LIMIT 1',
            [$productId]
        );
        return $v === null ? null : self::withItems($v);
    }

    public static function versions(int $productId): array
    {
        $rows = Database::all(
            'SELECT rv.*, u.full_name AS created_by_name
               FROM recipe_versions rv
          LEFT JOIN users u ON u.id = rv.created_by
              WHERE rv.product_id = ? ORDER BY rv.version_no DESC',
            [$productId]
        );
        return array_map(static fn($v) => self::withItems($v), $rows);
    }

    /**
     * Yangi retsept versiyasi.
     * @param array{yield_qty:float, note?:?string, items:array<int,array{ingredient_id:int, quantity:float}>} $d
     */
    public static function createVersion(int $productId, array $d): int
    {
        $userId = \Kh\Core\Auth::id();
        self::findProduct($productId);

        return Database::transaction(function () use ($productId, $d, $userId) {
            $seen = [];
            foreach ($d['items'] as $i => $item) {
                if (isset($seen[$item['ingredient_id']])) {
                    throw new ValidationException(["items.$i.ingredient_id" => 'Bir masalliq ikki marta kiritilgan']);
                }
                $seen[$item['ingredient_id']] = true;
                $ing = Database::value('SELECT is_active FROM ingredients WHERE id = ?', [$item['ingredient_id']]);
                if ($ing === null || !(bool) $ing) {
                    throw new ValidationException(["items.$i.ingredient_id" => 'Masalliq topilmadi yoki faol emas']);
                }
            }
            if (!$d['items']) {
                throw new ValidationException(['items' => 'Retseptda kamida bitta masalliq bo\'lishi kerak']);
            }

            $next = (int) Database::value(
                'SELECT COALESCE(MAX(version_no), 0) + 1 FROM recipe_versions WHERE product_id = ?',
                [$productId]
            );
            Database::exec('UPDATE recipe_versions SET is_active = 0 WHERE product_id = ?', [$productId]);

            $versionId = Database::insert(
                'INSERT INTO recipe_versions (product_id, version_no, yield_qty, note, is_active, created_by, created_at)
                 VALUES (?, ?, ?, ?, 1, ?, NOW())',
                [$productId, $next, $d['yield_qty'], $d['note'] ?? null, $userId]
            );
            foreach ($d['items'] as $item) {
                Database::insert(
                    'INSERT INTO recipe_items (recipe_version_id, ingredient_id, quantity) VALUES (?, ?, ?)',
                    [$versionId, $item['ingredient_id'], $item['quantity']]
                );
            }
            Audit::log('recipe.version', 'recipe_version', $versionId, ['product_id' => $productId, 'version_no' => $next]);
            return $versionId;
        });
    }

    /**
     * Retsept tannarxi (taxminiy): oxirgi kirim narxlari bo'yicha.
     * Haqiqiy tannarx ishlab chiqarishda FIFO bilan hisoblanadi.
     */
    public static function costEstimate(array $version): array
    {
        $total = 0.0;
        $items = [];
        foreach ($version['items'] as $item) {
            $price = (float) Database::value(
                'SELECT pi.unit_price FROM purchase_items pi
                   JOIN purchases p ON p.id = pi.purchase_id
                  WHERE pi.ingredient_id = ?
                  ORDER BY p.purchase_date DESC, pi.id DESC LIMIT 1',
                [$item['ingredient_id']]
            );
            $lineCost = round($price * (float) $item['quantity'], 2);
            $total += $lineCost;
            $items[] = $item + ['unit_price' => $price, 'line_cost' => $lineCost];
        }
        $yield = (float) $version['yield_qty'];
        return [
            'items' => $items,
            'batch_cost' => round($total, 2),
            'unit_cost' => $yield > 0 ? round($total / $yield, 4) : 0.0,
        ];
    }

    private static function withItems(array $v): array
    {
        $v['id'] = (int) $v['id'];
        $v['product_id'] = (int) $v['product_id'];
        $v['version_no'] = (int) $v['version_no'];
        $v['yield_qty'] = (float) $v['yield_qty'];
        $v['is_active'] = (bool) $v['is_active'];
        $v['items'] = array_map(static function ($i) {
            $i['ingredient_id'] = (int) $i['ingredient_id'];
            $i['quantity'] = (float) $i['quantity'];
            return $i;
        }, Database::all(
            'SELECT ri.ingredient_id, ri.quantity, i.name AS ingredient_name, i.unit, i.category
               FROM recipe_items ri JOIN ingredients i ON i.id = ri.ingredient_id
              WHERE ri.recipe_version_id = ? ORDER BY i.category, i.name',
            [$v['id']]
        ));
        return $v;
    }
}
