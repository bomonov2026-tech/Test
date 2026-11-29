<?php
declare(strict_types=1);

namespace Kh\Controllers;

use Kh\Core\Auth;
use Kh\Core\Request;
use Kh\Core\Validator;
use Kh\Services\SalesService;

/** Savdo: sotuv, qaytarish, bekor qilish, tayyor qoldiq. */
final class SalesController
{
    /** GET /sales?from=&to= */
    public function list(): array
    {
        $from = Request::query('from', date('Y-m-d'));
        $to = Request::query('to', date('Y-m-d'));
        Validator::validate(['from' => $from, 'to' => $to], ['from' => 'required|date', 'to' => 'required|date']);
        $rows = SalesService::list(['from' => $from, 'to' => $to]);
        return Auth::can('reports.finance') ? $rows : array_map(
            static fn(array $r) => array_diff_key($r, ['cost_amount' => 1]), $rows
        );
    }

    /** GET /sales/{id} */
    public function show(array $p): array
    {
        $sale = SalesService::get((int) $p['id']);
        if (Auth::can('reports.finance')) {
            return $sale;
        }
        unset($sale['cost_amount']);
        foreach ($sale['items'] as &$it) {
            unset($it['cost_amount'], $it['returned_cost']);
        }
        return $sale;
    }

    /** GET /sales/stock — tayyor mahsulot qoldig'i */
    public function stock(): array
    {
        return SalesService::finishedStock();
    }

    /** POST /sales */
    public function create(): array
    {
        $body = Request::json();
        Validator::validate($body, [
            'sold_at' => 'nullable|datetime',
            'note' => 'nullable|string|max:255',
            'items' => 'required|array',
        ]);
        $items = [];
        foreach ($body['items'] as $i => $item) {
            if (!is_array($item)) {
                throw new \Kh\Core\ValidationException(["items.$i" => 'Qator noto\'g\'ri']);
            }
            $items[] = Validator::validate($item, [
                'product_id' => 'required|id',
                'quantity' => 'required|int|min:1',
                'unit_price' => 'nullable|number|min:0',
                'discount_amount' => 'nullable|number|min:0',
            ]);
        }
        if (!$items) {
            throw new \Kh\Core\ValidationException(['items' => 'Kamida bitta mahsulot tanlang']);
        }
        $soldAt = !empty($body['sold_at']) ? date('Y-m-d H:i:s', strtotime((string) $body['sold_at'])) : null;
        return SalesService::create([
            'sold_at' => $soldAt,
            'note' => $body['note'] ?? null,
            'items' => $items,
        ]);
    }

    /** POST /sales/{id}/returns — qisman qaytarish */
    public function returnItem(array $p): array
    {
        $d = Validator::validate(Request::json(), [
            'sale_item_id' => 'required|id',
            'quantity' => 'required|int|min:1',
            'reason' => 'required|string|max:255',
        ]);
        return SalesService::returnItem((int) $p['id'], $d['sale_item_id'], $d['quantity'], $d['reason']);
    }

    /** POST /sales/{id}/cancel */
    public function cancel(array $p): array
    {
        $d = Validator::validate(Request::json(), ['reason' => 'required|string|max:255']);
        return SalesService::cancel((int) $p['id'], $d['reason']);
    }
}
