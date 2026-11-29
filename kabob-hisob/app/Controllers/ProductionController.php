<?php
declare(strict_types=1);

namespace Kh\Controllers;

use Kh\Core\Auth;
use Kh\Core\Database;
use Kh\Core\HttpException;
use Kh\Core\Request;
use Kh\Core\Validator;
use Kh\Services\InventoryService;
use Kh\Services\ProductionService;
use Kh\Services\RecipeService;

/** Ishlab chiqarish: ro'yxat, reja-kalkulyatsiya, yangi partiya. */
final class ProductionController
{
    /** GET /production?from=&to=&product_id= */
    public function list(): array
    {
        $from = Request::query('from', date('Y-m-01'));
        $to = Request::query('to', date('Y-m-d'));
        Validator::validate(['from' => $from, 'to' => $to], ['from' => 'required|date', 'to' => 'required|date']);
        $rows = ProductionService::list([
            'from' => $from,
            'to' => $to,
            'product_id' => Request::query('product_id'),
        ]);
        return $this->hideCost($rows);
    }

    /** Tannarx faqat reports.finance huquqi bor foydalanuvchilarga ko'rsatiladi. */
    private function hideCost(array $row): array
    {
        if (Auth::can('reports.finance')) {
            return $row;
        }
        $strip = static fn(array $r) => array_diff_key($r, ['input_cost' => 1, 'unit_cost' => 1]);
        return array_is_list($row) ? array_map($strip, $row) : $strip($row);
    }

    /**
     * GET /production/plan?product_id=&portions=
     * Reja: nech dona chiqadi, qancha masalliq kerak, omborda yetadimi.
     */
    public function plan(): array
    {
        $d = Validator::validate([
            'product_id' => Request::query('product_id'),
            'portions' => Request::query('portions', 1),
        ], ['product_id' => 'required|id', 'portions' => 'required|number|min:0.001']);

        $product = RecipeService::findProduct((int) $d['product_id']);
        $version = RecipeService::activeVersion((int) $product['id']);
        if ($version === null) {
            throw new HttpException(422, 'Bu mahsulot uchun faol retsept yo\'q');
        }
        $portions = (float) $d['portions'];
        $needs = [];
        $ok = true;
        foreach ($version['items'] as $item) {
            $need = round((float) $item['quantity'] * $portions, 3);
            $stock = InventoryService::stockOf((int) $item['ingredient_id']);
            $enough = $stock + InventoryService::EPS >= $need;
            $ok = $ok && $enough;
            $needs[] = [
                'ingredient_id' => (int) $item['ingredient_id'],
                'ingredient_name' => $item['ingredient_name'],
                'unit' => $item['unit'],
                'need_qty' => $need,
                'stock_qty' => $stock,
                'enough' => $enough,
            ];
        }
        return [
            'product' => ['id' => (int) $product['id'], 'name' => $product['name']],
            'version_no' => $version['version_no'],
            'portions' => $portions,
            'planned_qty' => (int) round((float) $version['yield_qty'] * $portions),
            'needs' => $needs,
            'can_produce' => $ok,
        ];
    }

    /** POST /production */
    public function create(): array
    {
        $d = Validator::validate(Request::json(), [
            'product_id' => 'required|id',
            'production_date' => 'required|date',
            'portions' => 'required|number|min:0.001',
            'produced_qty' => 'required|int|min:1',
            'defect_qty' => 'nullable|int|min:0',
            'waste_qty' => 'nullable|int|min:0',
            'note' => 'nullable|string|max:255',
        ]);
        return $this->hideCost(ProductionService::create($d));
    }
}
