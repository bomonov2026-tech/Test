<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Context;
use App\Core\Database;
use App\Core\Pagination;

/**
 * Audit jurnali. Faqat qo‘shiladi (INSERT): bu sinfda UPDATE/DELETE yo‘q.
 * Parol, token va xesh maydonlari yozilmaydi.
 */
final class AuditService
{
    private const SECRET_KEY = '/pass|token|hash|secret|init_?data|bot_?token/i';

    /**
     * @param array<string, mixed>|null $old
     * @param array<string, mixed>|null $new
     */
    public static function log(
        string $action,
        string $entityType,
        string|int|null $entityId,
        ?array $old = null,
        ?array $new = null,
        ?int $actorId = null,
    ): void {
        Database::execute(
            'INSERT INTO audit_logs (user_id, channel, action, entity_type, entity_id, old_values, new_values, ip, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $actorId ?? Context::userId(),
                Context::channel(),
                $action,
                $entityType,
                $entityId === null ? null : (string) $entityId,
                $old === null ? null : self::encode($old),
                $new === null ? null : self::encode($new),
                Context::ip(),
                Clock::now(),
            ]
        );
    }

    /**
     * @param array{entity_type?: string, action_prefix?: string, user_id?: int, from?: string, to?: string} $filters
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public static function search(array $filters, int $page, int $perPage): array
    {
        [$where, $params] = self::where($filters);
        $total = (int) Database::fetchValue("SELECT COUNT(*) FROM audit_logs a {$where}", $params);
        $rows = Database::fetchAll(
            "SELECT a.id, a.created_at, a.action, a.entity_type, a.entity_id, a.old_values, a.new_values,
                    a.ip, a.channel, a.user_id, u.username, u.full_name
               FROM audit_logs a
               LEFT JOIN users u ON u.id = a.user_id
             {$where}
              ORDER BY a.id DESC
              LIMIT " . $perPage . ' OFFSET ' . Pagination::offset($page, $perPage),
            $params
        );
        foreach ($rows as &$row) {
            $row['old_values'] = $row['old_values'] === null ? null : json_decode((string) $row['old_values'], true);
            $row['new_values'] = $row['new_values'] === null ? null : json_decode((string) $row['new_values'], true);
        }
        unset($row);
        return ['rows' => $rows, 'total' => $total];
    }

    /** @return array{0: string, 1: list<mixed>} */
    private static function where(array $filters): array
    {
        $clauses = [];
        $params = [];
        if (!empty($filters['entity_type'])) {
            $clauses[] = 'a.entity_type = ?';
            $params[] = $filters['entity_type'];
        }
        if (!empty($filters['action_prefix'])) {
            $clauses[] = 'a.action LIKE ?';
            $params[] = addcslashes($filters['action_prefix'], '%_\\') . '%';
        }
        if (!empty($filters['user_id'])) {
            $clauses[] = 'a.user_id = ?';
            $params[] = (int) $filters['user_id'];
        }
        if (!empty($filters['from'])) {
            $clauses[] = 'a.created_at >= ?';
            $params[] = $filters['from'] . ' 00:00:00';
        }
        if (!empty($filters['to'])) {
            $clauses[] = 'a.created_at < ?';
            $params[] = (new \DateTimeImmutable($filters['to'], Clock::zone()))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
        }
        return [$clauses === [] ? '' : 'WHERE ' . implode(' AND ', $clauses), $params];
    }

    /** @param array<string, mixed> $data */
    public static function encode(array $data): string
    {
        return json_encode(self::scrub($data), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $data */
    public static function scrub(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEY, $key) === 1) {
                continue;
            }
            $out[$key] = is_array($value) ? self::scrub($value) : $value;
        }
        return $out;
    }
}
