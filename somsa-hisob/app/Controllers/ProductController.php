<?php
declare(strict_types=1);

namespace Somsa\Controllers;

use Somsa\Core\Context;
use Somsa\Core\Request;
use Somsa\Core\Response;
use Somsa\Core\Validator;
use Somsa\Services\RecipeService;

final class ProductController
{
    public function index(Request $req, Context $ctx, array $p): Response
    {
        return Response::ok(['items' => RecipeService::products()]);
    }

    public function show(Request $req, Context $ctx, array $p): Response
    {
        return Response::ok(RecipeService::product(Validator::int($p['id'], 'id', 1)));
    }

    /** Yangi retsept versiyasi (eski versiyalar saqlanadi). */
    public function createRecipe(Request $req, Context $ctx, array $p): Response
    {
        $productId = Validator::int($p['id'], 'id', 1);
        $recipe = RecipeService::createVersion($productId, $req->body(), $req, $ctx->userId());
        return Response::created(['recipe' => $recipe, 'product' => RecipeService::product($productId)]);
    }
}
