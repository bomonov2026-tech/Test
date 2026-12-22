<?php
declare(strict_types=1);

namespace Somsa\Controllers;

use Somsa\Core\Context;
use Somsa\Core\Request;
use Somsa\Core\Response;
use Somsa\Core\Validator;
use Somsa\Services\SaleService;

final class SaleController
{
    public function index(Request $req, Context $ctx, array $p): Response
    {
        $date = Validator::date($req->query('date', date('Y-m-d')), 'date');
        return Response::ok(['items' => SaleService::list($date), 'date' => $date]);
    }

    public function create(Request $req, Context $ctx, array $p): Response
    {
        $result = SaleService::create($req->body(), $req, $ctx->userId());
        return $result['duplicate'] ? Response::ok($result) : Response::created($result);
    }

    public function cancel(Request $req, Context $ctx, array $p): Response
    {
        $id = Validator::int($p['id'], 'id', 1);
        $reason = Validator::string($req->input('reason'), 'reason', 3, 255);
        return Response::ok(['sale' => SaleService::cancel($id, $reason, $req, $ctx->userId())]);
    }
}
