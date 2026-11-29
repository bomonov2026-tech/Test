<?php
declare(strict_types=1);

namespace Kh\Controllers;

use Kh\Core\Audit;
use Kh\Core\Database;
use Kh\Core\HttpException;
use Kh\Core\Request;
use Kh\Core\Validator;
use Kh\Services\InventoryService;

/** Ombor: ingredientlar, ta'minotchilar, kirimlar, go'sht tozalash, inventarizatsiya. */
final class InventoryController
{
    private const CATEGORIES = 'meat,flour,fat,vegetable,spice,fuel,packaging,other';
    private const UNITS = 'kg,litr,dona';

    /** GET /inventory — qoldiqlar va minimal ogohlantirish */
    public function overview(): array
    {
        $rows = InventoryService::overview();
        return [
            'items' => $rows,
            'low_count' => count(array_filter($rows, static fn($r) => $r['is_low'])),
        ];
    }

    /** GET /inventory/batches?ingredient_id=&meat=1&open=0 */
    public function batches(): array
    {
        $ing = Request::query('ingredient_id');
        return InventoryService::batches(
            $ing !== null && $ing !== '' ? (int) $ing : null,
            (bool) Request::query('meat', 0),
            (bool) Request::query('open', 1)
        );
    }

    /** GET /ingredients — barcha (faol) masalliqlar ro'yxati, dropdownlar uchun */
    public function ingredients(): array
    {
        $rows = Database::all(
            'SELECT id, name, category, unit, min_stock, is_active FROM ingredients ORDER BY category, name'
        );
        return array_map(static fn($r) => [...$r, 'id' => (int) $r['id'], 'min_stock' => (float) $r['min_stock'], 'is_active' => (bool) $r['is_active']], $rows);
    }

    /** POST /ingredients */
    public function createIngredient(): array
    {
        $d = $this->validIngredient(Request::json());
        $id = Database::insert(
            'INSERT INTO ingredients (name, category, unit, min_stock, is_active, created_at) VALUES (?, ?, ?, ?, 1, NOW())',
            [$d['name'], $d['category'], $d['unit'], $d['min_stock']]
        );
        Audit::log('ingredient.create', 'ingredient', $id, $d);
        return ['id' => $id];
    }

    /** PUT /ingredients/{id} */
    public function updateIngredient(array $p): array
    {
        $id = (int) $p['id'];
        $d = $this->validIngredient(Request::json());
        $exists = Database::value('SELECT id FROM ingredients WHERE id = ?', [$id]);
        if ($exists === null) {
            throw new HttpException(404, 'Masalliq topilmadi');
        }
        // Birlik va kategoriya o'zgarsa, mavjud partiyalar buzilmasligi uchun faqat qoldiq bo'lmasa ruxsat
        $hasStock = (float) Database::value('SELECT COALESCE(SUM(remaining_qty),0) FROM inventory_batches WHERE ingredient_id = ?', [$id]) > 0;
        if ($hasStock) {
            $current = Database::one('SELECT category, unit FROM ingredients WHERE id = ?', [$id]);
            if ($current['unit'] !== $d['unit'] || $current['category'] !== $d['category']) {
                throw new HttpException(422, 'Qoldig\'i bor masalliqning birligi yoki kategoriyasini o\'zgartirib bo\'lmaydi');
            }
        }
        Database::exec(
            'UPDATE ingredients SET name = ?, category = ?, unit = ?, min_stock = ?, is_active = ? WHERE id = ?',
            [$d['name'], $d['category'], $d['unit'], $d['min_stock'], (int) (Request::json()['is_active'] ?? 1), $id]
        );
        Audit::log('ingredient.update', 'ingredient', $id, $d);
        return ['id' => $id];
    }

    /** GET /suppliers */
    public function suppliers(): array
    {
        return array_map(static fn($r) => [...$r, 'id' => (int) $r['id'], 'is_active' => (bool) $r['is_active']],
            Database::all('SELECT id, name, phone, note, is_active FROM suppliers ORDER BY name'));
    }

    /** POST /suppliers */
    public function createSupplier(): array
    {
        $d = Validator::validate(Request::json(), [
            'name' => 'required|string|max:150',
            'phone' => 'nullable|string|max:40',
            'note' => 'nullable|string|max:255',
        ]);
        $id = Database::insert(
            'INSERT INTO suppliers (name, phone, note, is_active, created_at) VALUES (?, ?, ?, 1, NOW())',
            [$d['name'], $d['phone'], $d['note']]
        );
        Audit::log('supplier.create', 'supplier', $id, ['name' => $d['name']]);
        return ['id' => $id];
    }

    /** GET /purchases?from=&to= */
    public function purchases(): array
    {
        [$from, $to] = $this->range();
        $rows = Database::all(
            'SELECT p.id, p.purchase_date, p.total_amount, p.note, s.name AS supplier_name,
                    COUNT(pi.id) AS line_count, u.full_name AS created_by_name
               FROM purchases p
          LEFT JOIN suppliers s ON s.id = p.supplier_id
          LEFT JOIN purchase_items pi ON pi.purchase_id = p.id
          LEFT JOIN users u ON u.id = p.created_by
              WHERE p.purchase_date BETWEEN ? AND ?
              GROUP BY p.id, p.purchase_date, p.total_amount, p.note, s.name, u.full_name
              ORDER BY p.purchase_date DESC, p.id DESC LIMIT 300',
            [$from, $to]
        );
        return array_map(static fn($r) => [...$r, 
            'id' => (int) $r['id'], 'total_amount' => (float) $r['total_amount'], 'lines' => (int) $r['line_count'],
        ], $rows);
    }

    /** POST /purchases — go'sht va boshqa masalliq kirimi */
    public function createPurchase(): array
    {
        $body = Request::json();
        $d = Validator::validate($body, [
            'supplier_id' => 'nullable|id',
            'purchase_date' => 'required|date',
            'note' => 'nullable|string|max:255',
            'items' => 'required|array',
        ]);
        if (count($d['items']) > 100) {
            throw new HttpException(422, 'Bir kirimda 100 tadan ko\'p qator bo\'lolmaydi');
        }
        $items = [];
        foreach ($d['items'] as $i => $item) {
            if (!is_array($item)) {
                throw new HttpException(422, 'Qator noto\'g\'ri', ["items.$i" => 'Qator noto\'g\'ri']);
            }
            $items[] = Validator::validate($item, [
                'ingredient_id' => 'required|id',
                'quantity' => 'required|number|min:0.001',
                'unit_price' => 'required|number|min:0',
            ]);
        }
        $d['items'] = $items;
        return InventoryService::addPurchase($d);
    }

    /** POST /batches/{id}/trim — go'sht tozalash */
    public function trim(array $p): array
    {
        $d = Validator::validate(Request::json(), [
            'bone_qty' => 'nullable|number|min:0',
            'fat_qty' => 'nullable|number|min:0',
            'waste_qty' => 'nullable|number|min:0',
            'note' => 'nullable|string|max:255',
        ]);
        return InventoryService::trimMeat((int) $p['id'], $d);
    }

    /** POST /stocktakes — inventarizatsiya */
    public function stocktake(): array
    {
        $body = Validator::validate(Request::json(), [
            'stocktake_date' => 'required|date',
            'note' => 'nullable|string|max:255',
            'items' => 'required|array',
        ]);
        $items = [];
        foreach ($body['items'] as $i => $item) {
            $items[] = Validator::validate((array) $item, [
                'ingredient_id' => 'required|id',
                'counted_qty' => 'required|number|min:0',
            ]);
        }
        if (!$items) {
            throw new HttpException(422, 'Kamida bitta masalliq kiriting');
        }
        $body['items'] = $items;
        return InventoryService::stocktake($body);
    }

    private function validIngredient(array $body): array
    {
        $clean = Validator::validate($body, [
            'name' => 'required|string|max:150',
            'category' => 'required|in:' . self::CATEGORIES,
            'unit' => 'required|in:' . self::UNITS,
            'min_stock' => 'nullable|number|min:0',
        ]);
        $clean['min_stock'] = (float) ($clean['min_stock'] ?? 0);
        return $clean;
    }

    private function range(): array
    {
        $from = Request::query('from', date('Y-m-01'));
        $to = Request::query('to', date('Y-m-d'));
        Validator::validate(['from' => $from, 'to' => $to], ['from' => 'required|date', 'to' => 'required|date']);
        return [$from, $to];
    }
}
