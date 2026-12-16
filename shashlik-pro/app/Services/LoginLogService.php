<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Context;
use App\Core\Database;
use App\Core\Pagination;
use App\Core\Request;

/**
 * Kirish tarixi (login_logs). Faqat qo‘shiladi. Telegram ID yozilmaydi.
 */
final class LoginLogService
{
    public const SUCCESS_EVENTS = ['login_success', 'telegram_login'];
    public const FAILURE_EVENTS = ['login_failed', 'telegram_denied'];

    public static function record(
        ?int $userId,
        ?string $usernameAttempted,
        string $channel,
        string $event,
        ?string $reason = null,
        ?Request $request = null,
    ): void {
        $request ??= Context::$request;
        Database::execute(
            'INSERT INTO login_logs (user_id, username_attempted, channel, event, reason, ip, user_agent, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $userId,
                $usernameAttempted === null ? null : mb_substr($usernameAttempted, 0, 190),
                $channel,
                $event,
                $reason,
                $request?->ip,
                $request?->userAgent,
                Clock::now(),
            ]
        );
    }

    /**
     * @param array{user_id?: int, event?: string, from?: string, to?: string} $filters
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public static function search(array $filters, int $page, int $perPage): array
    {
        [$where, $params] = self::where($filters);
        $total = (int) Database::fetchValue("SELECT COUNT(*) FROM login_logs l {$where}", $params);
        $rows = Database::fetchAll(
            "SELECT l.id, l.created_at, l.event, l.channel, l.reason, l.ip, l.user_agent,
                    l.username_attempted, l.user_id, u.username, u.full_name
               FROM login_logs l
               LEFT JOIN users u ON u.id = l.user_id
             {$where}
              ORDER BY l.id DESC
              LIMIT " . $perPage . ' OFFSET ' . Pagination::offset($page, $perPage),
            $params
        );
        return ['rows' => $rows, 'total' => $total];
    }

    /** @return array{0: string, 1: list<mixed>} */
    private static function where(array $filters): array
    {
        $clauses = [];
        $params = [];
        if (!empty($filters['user_id'])) {
            $clauses[] = 'l.user_id = ?';
            $params[] = (int) $filters['user_id'];
        }
        if (!empty($filters['event'])) {
            $clauses[] = 'l.event = ?';
            $params[] = $filters['event'];
        }
        if (!empty($filters['from'])) {
            $clauses[] = 'l.created_at >= ?';
            $params[] = $filters['from'] . ' 00:00:00';
        }
        if (!empty($filters['to'])) {
            $clauses[] = 'l.created_at < ?';
            $params[] = (new \DateTimeImmutable($filters['to'], Clock::zone()))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
        }
        return [$clauses === [] ? '' : 'WHERE ' . implode(' AND ', $clauses), $params];
    }
}
