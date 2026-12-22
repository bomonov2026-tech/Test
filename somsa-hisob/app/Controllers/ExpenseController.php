<?php
declare(strict_types=1);

namespace Somsa\Controllers;

use Somsa\Core\Context;
use Somsa\Core\Request;
use Somsa\Core\Response;
use Somsa\Core\Validator;
use Somsa\Services\ExpenseService;

final class ExpenseController
{
    public function index(Request $req, Context $ctx, array $p): Response
    {
        [$from, $to] = ProductionController::range($req);
        return Response::ok(['items' => ExpenseService::list($from, $to), 'categories' => ExpenseService::CATEGORIES]);
    }

    public function create(Request $req, Context $ctx, array $p): Response
    {
        return Response::created(ExpenseService::create($req->body(), $req, $ctx->userId()));
    }

    public function update(Request $req, Context $ctx, array $p): Response
    {
        return Response::ok(ExpenseService::update(Validator::int($p['id'], 'id', 1), $req->body(), $req, $ctx->userId()));
    }

    public function delete(Request $req, Context $ctx, array $p): Response
    {
        ExpenseService::delete(Validator::int($p['id'], 'id', 1), $req, $ctx->userId());
        return Response::ok(['ok' => true]);
    }
}
