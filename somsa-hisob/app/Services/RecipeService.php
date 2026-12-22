<?php
declare(strict_types=1);

namespace Somsa\Services;

use Somsa\Core\Database;
use Somsa\Core\HttpException;
use Somsa\Core\Request;
use Somsa\Core\Validator;

/**
 * Mahsulotlar va retseptlar. Retsept o'zgarsa YANGI VERSIYA yaratiladi;
 * eski ishlab chiqarish partiyalari o'z recipe_id ga bog'langan va o'zgarmaydi.
 */
final class RecipeService
{
    public static function products(): array
    {
        $rows = Database::all(
            "SELECT p.id, p.code, p.name, p.category, p.filling, p.stock_qty, p.stock_value, p.active_recipe_id,
                    r.version, r.name AS recipe_name, r.loss_percent, r.sale_price
               FROM products p
          LEFT JOIN recipes r ON r.id = p.active_recipe_id
              WHERE p.is_active = 1
              ORDER BY p.sort_order, p.id"
        );
        $result = [];
        foreach ($rows as $row) {
            $item = self::castProduct($row);
            $item['recipe'] = $row['active_recipe_id'] !== null ? self::activeRecipe((int) $row['id']) : null;
            $item['unit_cost'] = $item['recipe']['cost_per_piece'] ?? null;
            $result[] = $item;
        }
        return $result;
    }

    public static function product(int $productId): array
    {
        $row = Database::one('SELECT * FROM products WHERE id = ?', [$productId]);
        if ($row === null) {
            throw new HttpException(404, 'Mahsulot topilmadi.', 'not_found');
        }
        $item = self::castProduct($row);
        $item['recipe'] = $row['active_recipe_id'] !== null ? self::activeRecipe($productId) : null;
        $item['history'] = self::history($productId);
        return $item;
    }

    /** Faol retsept, tarkibi va JONLI tannarx (joriy o'rtacha narxlar bo'yicha). */
    public static function activeRecipe(int $productId): ?array
    {
        $recipe = Database::one(
            'SELECT r.* FROM recipes r JOIN products p ON p.active_recipe_id = r.id WHERE p.id = ?',
            [$productId]
        );
        return $recipe === null ? null : self::withItems($recipe);
    }

    public static function history(int $productId): array
    {
        $rows = Database::all(
            'SELECT r.id, r.version, r.name, r.loss_percent, r.sale_price, r.created_at, u.full_name AS created_by_name
               FROM recipes r LEFT JOIN users u ON u.id = r.created_by
              WHERE r.product_id = ? ORDER BY r.version DESC',
            [$productId]
        );
        return array_map(static fn(array $r): array => [
            'id' => (int) $r['id'],
            'version' => (int) $r['version'],
            'name' => $r['name'],
            'loss_percent' => (float) $r['loss_percent'],
            'sale_price' => (float) $r['sale_price'],
            'created_at' => $r['created_at'],
            'created_by_name' => $r['created_by_name'],
        ], $rows);
    }

    /**
     * Yangi retsept versiyasi. $data: name, loss_percent, sale_price, note, items[{ingredient_id, qty_per_piece}]
     */
    public static function createVersion(int $productId, array $data, Request $request, ?int $userId): array
    {
        $validated = self::validate($data);

        return Database::tx(function () use ($productId, $validated, $request, $userId): array {
            $product = Database::one('SELECT * FROM products WHERE id = ? FOR UPDATE', [$productId]);
            if ($product === null) {
                throw new HttpException(404, 'Mahsulot topilmadi.', 'not_found');
            }

            $version = (int) Database::value('SELECT COALESCE(MAX(version), 0) + 1 FROM recipes WHERE product_id = ?', [$productId]);
            $recipeId = Database::insert(
                'INSERT INTO recipes (product_id, version, name, loss_percent, sale_price, note, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$productId, $version, $validated['name'], $validated['loss_percent'], $validated['sale_price'], $validated['note'], $userId]
            );

            foreach ($validated['items'] as $item) {
                $ingredient = Database::one('SELECT id, unit FROM ingredients WHERE id = ? AND is_active = 1', [$item['ingredient_id']]);
                if ($ingredient === null) {
                    throw new HttpException(422, 'Masalliq topilmadi yoki faol emas.', 'validation_error', ['field' => 'items']);
                }
                Database::run(
                    'INSERT INTO recipe_items (recipe_id, ingredient_id, unit, qty_per_piece) VALUES (?, ?, ?, ?)',
                    [$recipeId, $item['ingredient_id'], $ingredient['unit'], $item['qty_per_piece']]
                );
            }

            Database::run('UPDATE products SET active_recipe_id = ?, updated_at = NOW() WHERE id = ?', [$recipeId, $productId]);

            AuditService::log($userId, 'recipe.create_version', 'recipe', (string) $recipeId, $product['active_recipe_id'] ? ['previous_recipe_id' => (int) $product['active_recipe_id']] : null, ['product_id' => $productId, 'version' => $version], $request);

            return self::activeRecipe($productId);
        });
    }

    /** Retseptning joriy o'rtacha narxlar bo'yicha 1 dona tannarxi. */
    public static function costPerPiece(array $items, float $lossPercent): float
    {
        $raw = 0.0;
        foreach ($items as $item) {
            $raw += (float) $item['qty_per_piece'] * (float) $item['avg_price'];
        }
        return round($raw * (1 + $lossPercent / 100), 4);
    }

    private static function withItems(array $recipe): array
    {
        $items = Database::all(
            'SELECT ri.ingredient_id, ri.unit, ri.qty_per_piece, i.name, i.avg_price
               FROM recipe_items ri JOIN ingredients i ON i.id = ri.ingredient_id
              WHERE ri.recipe_id = ? ORDER BY i.sort_order, i.id',
            [$recipe['id']]
        );
        $lossPercent = (float) $recipe['loss_percent'];
        $outItems = [];
        foreach ($items as $it) {
            $qty = (float) $it['qty_per_piece'];
            $price = (float) $it['avg_price'];
            $outItems[] = [
                'ingredient_id' => (int) $it['ingredient_id'],
                'name' => $it['name'],
                'unit' => $it['unit'],
                'qty_per_piece' => $qty,
                'qty_with_loss' => round($qty * (1 + $lossPercent / 100), 4),
                'avg_price' => $price,
                'cost_per_piece' => round($qty * (1 + $lossPercent / 100) * $price, 4),
            ];
        }
        return [
            'id' => (int) $recipe['id'],
            'product_id' => (int) $recipe['product_id'],
            'version' => (int) $recipe['version'],
            'name' => $recipe['name'],
            'loss_percent' => $lossPercent,
            'sale_price' => (float) $recipe['sale_price'],
            'items' => $outItems,
            'cost_per_piece' => self::costPerPiece($items, $lossPercent),
            'created_at' => $recipe['created_at'],
        ];
    }

    private static function validate(array $data): array
    {
        $items = $data['items'] ?? [];
        if (!is_array($items) || count($items) === 0) {
            Validator::fail('items', 'Kamida bitta masalliq qo‘shing.');
        }

        $seen = [];
        $clean = [];
        foreach ($items as $idx => $item) {
            if (!is_array($item)) {
                Validator::fail('items', 'Noto‘g‘ri masalliq qatori.');
            }
            $ingredientId = Validator::int($item['ingredient_id'] ?? null, "items[$idx].ingredient_id", 1);
            if (isset($seen[$ingredientId])) {
                Validator::fail('items', 'Bir masalliq ikki marta kiritilgan.');
            }
            $seen[$ingredientId] = true;
            $clean[] = [
                'ingredient_id' => $ingredientId,
                'qty_per_piece' => Validator::decimal($item['qty_per_piece'] ?? null, "items[$idx].qty_per_piece", 0.0001, 100000),
            ];
        }

        return [
            'name' => Validator::string($data['name'] ?? null, 'name', 2, 160),
            'loss_percent' => Validator::decimal($data['loss_percent'] ?? 0, 'loss_percent', 0, 99.99),
            'sale_price' => Validator::decimal($data['sale_price'] ?? null, 'sale_price', 0, 1e9),
            'note' => Validator::string($data['note'] ?? null, 'note', 0, 255, false),
            'items' => $clean,
        ];
    }

    private static function castProduct(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'code' => $r['code'] ?? null,
            'name' => $r['name'],
            'category' => $r['category'],
            'filling' => $r['filling'],
            'stock_qty' => (int) $r['stock_qty'],
            'stock_value' => (float) $r['stock_value'],
            'avg_cost' => (int) $r['stock_qty'] > 0 ? round((float) $r['stock_value'] / (int) $r['stock_qty'], 2) : 0.0,
            'active_recipe_id' => $r['active_recipe_id'] !== null ? (int) $r['active_recipe_id'] : null,
            'sale_price' => isset($r['sale_price']) ? (float) $r['sale_price'] : null,
        ];
    }
}
