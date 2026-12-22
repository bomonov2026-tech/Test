<?php
declare(strict_types=1);

namespace Somsa\Controllers;

use Somsa\Core\Context;
use Somsa\Core\Request;
use Somsa\Core\Response;
use Somsa\Services\ReportService;

final class DashboardController
{
    public function show(Request $req, Context $ctx, array $p): Response
    {
        return Response::ok(ReportService::dashboard(date('Y-m-d')));
    }
}
