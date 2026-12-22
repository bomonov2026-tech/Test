<?php
declare(strict_types=1);

namespace Somsa\Controllers;

use Somsa\Core\Context;
use Somsa\Core\Database;
use Somsa\Core\Request;
use Somsa\Core\Response;

final class AuditController
{
    public function index(Request $req, Context $ctx, array $p): Response
    {
        $rows = Database::all(
            'SELECT a.id, a.action, a.entity_type, a.entity_id, a.old_values, a.new_values, a.ip_address, a.created_at, u.full_name AS user_name
               FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 200'
        );
        return Response::ok(['items' => array_map(static function (array $r): array {
            $r['old_values'] = $r['old_values'] ? json_decode((string) $r['old_values'], true) : null;
            $r['new_values'] = $r['new_values'] ? json_decode((string) $r['new_values'], true) : null;
            return $r;
        }, $rows)]);
    }
}
