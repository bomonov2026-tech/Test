<?php
declare(strict_types=1);

namespace Kh\Controllers;

use Kh\Core\Auth;
use Kh\Core\HttpException;
use Kh\Core\Request;
use Kh\Core\Validator;
use Kh\Services\RecipeService;

/** Mahsulotlar (kabob/somsa) va retseptlar. */
final class RecipeController
{
    /** GET /products — login bo'lgan barcha foydalanuvchi uchun */
    public function products(): array
    {
        return RecipeService::products();
    }

    /** POST /products */
    public function createProduct(): array
    {
        $d = $this->validProduct(Request::json());
        return ['id' => RecipeService::saveProduct(null, $d)];
    }

    /** PUT /products/{id} */
    public function updateProduct(array $p): array
    {
        $d = $this->validProduct(Request::json());
        return ['id' => RecipeService::saveProduct((int) $p['id'], $d)];
    }

    /** GET /products/{id}/recipe — faol retsept + taxminiy tannarx */
    public function recipe(array $p): array
    {
        $product = RecipeService::findProduct((int) $p['id']);
        $version = RecipeService::activeVersion((int) $product['id']);
        return [
            'product' => ['id' => (int) $product['id'], 'name' => $product['name'], 'product_type' => $product['product_type'], 'sale_price' => (float) $product['sale_price']],
            'version' => $version,
            'estimate' => $version && Auth::can('reports.finance') ? RecipeService::costEstimate($version) : null,
        ];
    }

    /** GET /products/{id}/versions */
    public function versions(array $p): array
    {
        return RecipeService::versions((int) $p['id']);
    }

    /** POST /products/{id}/recipe — yangi versiya (eskisi saqlanadi) */
    public function newVersion(array $p): array
    {
        $body = Request::json();
        $d = Validator::validate($body, [
            'yield_qty' => 'required|number|min:0.001',
            'note' => 'nullable|string|max:255',
            'items' => 'required|array',
        ]);
        $items = [];
        foreach ($body['items'] as $i => $item) {
            if (!is_array($item)) {
                throw new HttpException(422, 'Masalliq qatori noto\'g\'ri');
            }
            $items[] = Validator::validate($item, [
                'ingredient_id' => 'required|id',
                'quantity' => 'required|number|min:0.0001',
            ]);
        }
        $d['items'] = $items;
        $versionId = RecipeService::createVersion((int) $p['id'], $d);
        return ['version_id' => $versionId];
    }

    private function validProduct(array $body): array
    {
        $d = Validator::validate($body, [
            'code' => 'required|string|max:30',
            'name' => 'required|string|max:150',
            'product_type' => 'required|in:kabob,somsa,other',
            'sale_price' => 'required|number|min:0',
            'is_active' => 'nullable|in:0,1',
        ]);
        $d['sale_price'] = round((float) $d['sale_price'], 2);
        $d['is_active'] = (int) ($d['is_active'] ?? 1);
        return $d;
    }
}
