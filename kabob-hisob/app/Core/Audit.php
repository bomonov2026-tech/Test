<?php
declare(strict_types=1);

namespace Kh\Core;

/** Audit jurnali: kim, qachon, nimani o'zgartirdi. */
final class Audit
{
    public static function log(string $action, string $entity, ?int $entityId = null, array $details = []): void
    {
        Database::insert(
            'INSERT INTO audit_logs (user_id, action, entity, entity_id, details, ip, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())',
            [
                Auth::id(),
                $action,
                $entity,
                $entityId,
                $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
                Request::ip(),
            ]
        );
    }
}
