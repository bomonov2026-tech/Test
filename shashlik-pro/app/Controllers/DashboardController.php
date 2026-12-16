<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\DashboardService;

final class DashboardController
{
    public function index(Request $request): Response
    {
        $range = (string) ($request->query['range'] ?? 'today');
        $from = isset($request->query['from']) ? (string) $request->query['from'] : null;
        $to = isset($request->query['to']) ? (string) $request->query['to'] : null;

        return Response::json(DashboardService::summary($range, $from, $to));
    }
}
