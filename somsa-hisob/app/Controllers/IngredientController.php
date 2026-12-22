<?php
declare(strict_types=1);

namespace Somsa\Controllers;

use Somsa\Core\Context;
use Somsa\Core\Request;
use Somsa\Core\Response;
use Somsa\Core\Validator;
use Somsa\Services\AuditService;
use Somsa\Services\InventoryService;
use Somsa\Services\ProductService;

final class IngredientController
{
    public function index(Request $req, Context $ctx, array $p): Response
    {
        return Response::ok(['items' => InventoryService::list()]);
    }

    public function create(Request $req, Context $ctx, array $p): Response
    {
        $data = [
            'name' => Validator::string($req->input('name'), 'name', 2, 120),
            'unit' => Validator::enum($req->input('unit', 'kg'), 'unit', ['kg', 'dona']),
            'opening_qty' => Validator::decimal($req->input('opening_qty', 0), 'opening_qty', 0, 1e9),
            'opening_price' => Validator::decimal($req->input('opening_price', 0), 'opening_price', 0, 1e9),
            'min_qty' => Validator::decimal($req->input('min_qty', 0), 'min_qty', 0, 1e9),
        ];
        $item = InventoryService::create($data, $ctx->userId());
        AuditService::log($ctx->userId(), 'ingredient.create', 'ingredient', (string) $item['id'], null, $data, $req);
        return Response::created($item);
    }

    public function update(Request $req, Context $ctx, array $p): Response
    {
        $id = Validator::int($p['id'], 'id', 1);
        $before = InventoryService::find($id);
        $data = [];
        if ($req->input('name') !== null) {
            $data['name'] = Validator::string($req->input('name'), 'name', 2, 120);
        }
        if ($req->input('min_qty') !== null) {
            $data['min_qty'] = Validator::decimal($req->input('min_qty'), 'min_qty', 0, 1e9);
        }
        if ($req->input('is_active') !== null) {
            $data['is_active'] = (bool) $req->input('is_active') ? 1 : 0;
        }
        $after = InventoryService::update($id, $data);
        AuditService::log($ctx->userId(), 'ingredient.update', 'ingredient', (string) $id,
            array_intersect_key($before, $data), $data, $req);
        return Response::ok($after);
    }

    public function purchase(Request $req, Context $ctx, array $p): Response
    {
        $id = Validator::int($p['id'], 'id', 1);
        $qty = Validator::decimal($req->input('qty'), 'qty', 0.0001, 1e9);
        $price = Validator::decimal($req->input('unit_price'), 'unit_price', 0, 1e9);
        $date = Validator::date($req->input('purchase_date', date('Y-m-d')), 'purchase_date');
        $note = Validator::string($req->input('note'), 'note', 0, 255, false);
        $item = InventoryService::purchase($id, round($qty, 4), round($price, 4), $date, $note, $ctx->userId());
        AuditService::log($ctx->userId(), 'ingredient.purchase', 'ingredient', (string) $id, null,
            ['qty' => $qty, 'unit_price' => $price, 'purchase_date' => $date], $req);
        return Response::created($item);
    }

    public function movements(Request $req, Context $ctx, array $p): Response
    {
        $id = Validator::int($p['id'], 'id', 1);
        return Response::ok(['items' => InventoryService::movements($id, (int) ($req->query('limit') ?? 100))]);
    }

    public function adjust(Request $req, Context $ctx, array $p): Response
    {
        $type = Validator::enum($req->input('item_type'), 'item_type', ['ingredient', 'product']);
        $id = Validator::int($req->input('item_id'), 'item_id', 1);
        $actual = Validator::decimal($req->input('actual_qty'), 'actual_qty', 0, 1e9);
        $date = Validator::date($req->input('adjustment_date', date('Y-m-d')), 'adjustment_date');
        $reason = Validator::string($req->input('reason'), 'reason', 0, 255, false);

        if ($type === 'ingredient') {
            $result = InventoryService::adjust($id, round($actual, 4), $date, $reason, $ctx->userId());
        } else {
            $result = ProductService::adjust($id, (int) round($actual), $date, $reason, $req, $ctx->userId());
        }
        AuditService::log($ctx->userId(), 'inventory.adjust', $type, (string) $id, null, $result + ['actual_qty' => $actual], $req);
        return Response::ok($result);
    }
}
