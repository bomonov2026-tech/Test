<?php
declare(strict_types=1);

namespace Somsa\Controllers;

use Somsa\Core\Context;
use Somsa\Core\Request;
use Somsa\Core\Response;
use Somsa\Core\Validator;
use Somsa\Services\ProductionService;

final class ProductionController
{
    public function index(Request $req, Context $ctx, array $p): Response
    {
        [$from, $to] = self::range($req);
        return Response::ok(['items' => ProductionService::list($from, $to), 'from' => $from, 'to' => $to]);
    }

    public function create(Request $req, Context $ctx, array $p): Response
    {
        $result = ProductionService::create($req->body(), $req, $ctx->userId());
        return $result['duplicate'] ? Response::ok($result) : Response::created($result);
    }

    public function void(Request $req, Context $ctx, array $p): Response
    {
        $id = Validator::int($p['id'], 'id', 1);
        $reason = Validator::string($req->input('reason'), 'reason', 3, 255);
        return Response::ok(['batch' => ProductionService::void($id, $reason, $req, $ctx->userId())]);
    }

    public static function range(Request $req): array
    {
        $from = Validator::date($req->query('from', date('Y-m-d')), 'from');
        $to = Validator::date($req->query('to', $from), 'to');
        if ($from > $to) {
            Validator::fail('to', 'Tugash sanasi boshlanishdan oldin bo‘lmasin.');
        }
        return [$from, $to];
    }
}
