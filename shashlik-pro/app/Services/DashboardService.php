<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Database;
use App\Core\HttpException;
use DateInterval;
use DateTimeImmutable;

/**
 * Dashboard: faqat real DB yozuvlaridan hisoblanadi. Mock/qattiq qiymat yo‘q.
 * Moliyaviy va ishlab chiqarish ko‘rsatkichlari 2–5 fazalarda qo‘shiladi (modullar ro‘yxatida belgilangan).
 */
final class DashboardService
{
    private const MAX_CUSTOM_DAYS = 366;

    /**
     * @return array{range: array, security: array, chart: array, modules: array, generated_at: string}
     */
    public static function summary(string $rangeKey, ?string $from = null, ?string $to = null): array
    {
        $range = self::resolveRange($rangeKey, $from, $to);
        $start = $range['start'];
        $end = $range['end'];

        $security = [
            'users_total'     => (int) Database::fetchValue('SELECT COUNT(*) FROM users'),
            'users_active'    => (int) Database::fetchValue('SELECT COUNT(*) FROM users WHERE is_active = 1'),
            'active_sessions' => (int) Database::fetchValue(
                'SELECT COUNT(*) FROM user_sessions WHERE revoked_at IS NULL AND expires_at > ?',
                [Clock::now()]
            ),
            'logins_success'  => self::countEvents($start, $end, LoginLogService::SUCCESS_EVENTS),
            'logins_failed'   => self::countEvents($start, $end, LoginLogService::FAILURE_EVENTS),
            'audit_events'    => (int) Database::fetchValue(
                'SELECT COUNT(*) FROM audit_logs WHERE created_at >= ? AND created_at < ?',
                [$start, $end]
            ),
        ];

        return [
            'range'        => [
                'key'   => $range['key'],
                'label' => $range['label'],
                'from'  => $range['from'],
                'to'    => $range['to'],
            ],
            'security'     => $security,
            'chart'        => self::loginChart($range['from'], $range['to'], $start, $end),
            'modules'      => self::modules(),
            'generated_at' => Clock::now(),
        ];
    }

    /**
     * @return array{key: string, label: string, from: string, to: string, start: string, end: string}
     */
    public static function resolveRange(string $key, ?string $from = null, ?string $to = null): array
    {
        $zone = Clock::zone();
        $today = (new DateTimeImmutable('@' . Clock::timestamp()))->setTimezone($zone)->setTime(0, 0);
        $one = new DateInterval('P1D');

        switch ($key) {
            case 'yesterday':
                $fromDate = $today->sub($one);
                $toDate = $fromDate;
                $label = 'Kecha';
                break;
            case 'week':
                $weekday = (int) $today->format('N'); // 1 = Dushanba
                $fromDate = $today->sub(new DateInterval('P' . ($weekday - 1) . 'D'));
                $toDate = $today;
                $label = 'Bu hafta';
                break;
            case 'month':
                $fromDate = $today->modify('first day of this month')->setTime(0, 0);
                $toDate = $today;
                $label = 'Bu oy';
                break;
            case 'custom':
                if ($from === null || $to === null) {
                    throw HttpException::unprocessable(['from' => 'Boshlanish va tugash sanasi kerak.']);
                }
                $fromDate = self::parseDate($from, 'from');
                $toDate = self::parseDate($to, 'to');
                if ($fromDate > $toDate) {
                    throw HttpException::unprocessable(['from' => 'Boshlanish sanasi tugashdan oldin bo‘lishi kerak.']);
                }
                if ($fromDate->diff($toDate)->days > self::MAX_CUSTOM_DAYS) {
                    throw HttpException::unprocessable(['to' => 'Oraliq 366 kundan oshmasin.']);
                }
                $label = 'Tanlangan oraliq';
                break;
            case 'today':
                $fromDate = $today;
                $toDate = $today;
                $label = 'Bugun';
                break;
            default:
                throw HttpException::unprocessable(['range' => 'Noma’lum sana oralig‘i.']);
        }

        return [
            'key'   => $key,
            'label' => $label,
            'from'  => $fromDate->format('Y-m-d'),
            'to'    => $toDate->format('Y-m-d'),
            'start' => $fromDate->format('Y-m-d 00:00:00'),
            'end'   => $toDate->add($one)->format('Y-m-d 00:00:00'),
        ];
    }

    /** @param list<string> $events */
    private static function countEvents(string $start, string $end, array $events): int
    {
        $placeholders = implode(',', array_fill(0, count($events), '?'));
        return (int) Database::fetchValue(
            "SELECT COUNT(*) FROM login_logs WHERE created_at >= ? AND created_at < ? AND event IN ({$placeholders})",
            [$start, $end, ...$events]
        );
    }

    /** Kunlik kirishlar: muvaffaqiyatli va muvaffaqiyatsiz (bo‘sh kunlar 0). */
    private static function loginChart(string $from, string $to, string $start, string $end): array
    {
        $ok = implode(',', array_fill(0, count(LoginLogService::SUCCESS_EVENTS), '?'));
        $bad = implode(',', array_fill(0, count(LoginLogService::FAILURE_EVENTS), '?'));
        $rows = Database::fetchAll(
            "SELECT DATE(created_at) AS d,
                    SUM(CASE WHEN event IN ({$ok}) THEN 1 ELSE 0 END) AS success_count,
                    SUM(CASE WHEN event IN ({$bad}) THEN 1 ELSE 0 END) AS failed_count
               FROM login_logs
              WHERE created_at >= ? AND created_at < ?
              GROUP BY DATE(created_at)",
            [...LoginLogService::SUCCESS_EVENTS, ...LoginLogService::FAILURE_EVENTS, $start, $end]
        );
        $byDay = [];
        foreach ($rows as $row) {
            $byDay[(string) $row['d']] = ['success' => (int) $row['success_count'], 'failed' => (int) $row['failed_count']];
        }

        $labels = [];
        $success = [];
        $failed = [];
        $cursor = new DateTimeImmutable($from, Clock::zone());
        $last = new DateTimeImmutable($to, Clock::zone());
        while ($cursor <= $last) {
            $d = $cursor->format('Y-m-d');
            $labels[] = $d;
            $success[] = $byDay[$d]['success'] ?? 0;
            $failed[] = $byDay[$d]['failed'] ?? 0;
            $cursor = $cursor->modify('+1 day');
        }
        return ['labels' => $labels, 'success' => $success, 'failed' => $failed];
    }

    /** @return list<array{key: string, name: string, phase: int, status: string}> */
    private static function modules(): array
    {
        return array_values(require SHP_ROOT . '/config/modules.php');
    }

    private static function parseDate(string $value, string $field): DateTimeImmutable
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value, Clock::zone());
        if ($d === false || $d->format('Y-m-d') !== $value) {
            throw HttpException::unprocessable([$field => 'Sana formati: YYYY-MM-DD.']);
        }
        return $d;
    }
}
