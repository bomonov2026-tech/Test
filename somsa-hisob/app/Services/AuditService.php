<?php
declare(strict_types=1);

namespace Somsa\Services;

use Somsa\Core\Database;
use Somsa\Core\Request;

final class AuditService
{
    public static function log(
        ?int $userId,
        string $action,
        string $entityType,
        ?string $entityId,
        ?array $oldValues,
        ?array $newValues,
        ?Request $request = null,
    ): void {
        Database::run(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_values, new_values, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $userId,
                $action,
                $entityType,
                $entityId,
                $oldValues === null ? null : json_encode($oldValues, JSON_UNESCAPED_UNICODE),
                $newValues === null ? null : json_encode($newValues, JSON_UNESCAPED_UNICODE),
                $request?->ip,
                $request?->userAgent,
            ]
        );
    }
}
