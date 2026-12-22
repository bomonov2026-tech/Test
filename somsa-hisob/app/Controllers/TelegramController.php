<?php
declare(strict_types=1);

namespace Somsa\Controllers;

use Somsa\Core\Context;
use Somsa\Core\Database;
use Somsa\Core\Request;
use Somsa\Core\Response;
use Somsa\Core\Validator;
use Somsa\Services\ReportDeliveryService;

final class TelegramController
{
    public function sendReport(Request $req, Context $ctx, array $p): Response
    {
        $date = Validator::date($req->input('date', date('Y-m-d')), 'date');
        $confirm = (bool) $req->input('confirm_resend', false);
        return Response::ok(ReportDeliveryService::sendDaily($date, $confirm, $req, $ctx->userId()));
    }

    public function logs(Request $req, Context $ctx, array $p): Response
    {
        $rows = Database::all(
            'SELECT t.id, t.report_date, t.status, t.telegram_message_id, t.confirmed_resend, t.error_message, t.created_at, u.full_name AS user_name
               FROM telegram_logs t LEFT JOIN users u ON u.id = t.user_id ORDER BY t.id DESC LIMIT 100'
        );
        return Response::ok(['items' => $rows]);
    }
}
