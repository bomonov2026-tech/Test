<?php
declare(strict_types=1);

namespace Somsa\Core;

/**
 * Noto'g'ri urinishlarga limit. Kalit: "login:tg:<id>" yoki "login:ip:<ip>".
 */
final class RateLimiter
{
    public static function assertNotLocked(string $key): void
    {
        $row = Database::one('SELECT locked_until FROM rate_limits WHERE rate_key = ?', [$key]);
        if ($row !== null && $row['locked_until'] !== null && strtotime((string) $row['locked_until']) > time()) {
            throw new HttpException(429, 'Juda ko‘p urinish. Bir necha daqiqadan so‘ng qayta urinib ko‘ring.', 'rate_limited');
        }
    }

    public static function registerFailure(string $key): void
    {
        // IP bo'yicha limit kengroq: bitta NAT orqasida ko'p foydalanuvchi bo'lishi mumkin
        $base = (int) Config::get('security.login_max_attempts', 5);
        $max = str_starts_with($key, 'login:ip:') ? $base * 4 : $base;
        $window = (int) Config::get('security.rate_window_minutes', 15);
        $lock = (int) Config::get('security.login_lock_minutes', 15);

        Database::tx(function () use ($key, $max, $window, $lock): void {
            $row = Database::one('SELECT * FROM rate_limits WHERE rate_key = ? FOR UPDATE', [$key]);
            $expired = $row === null
                || strtotime((string) $row['window_started_at']) < time() - $window * 60;

            $hits = $expired ? 1 : ((int) $row['hits'] + 1);
            $lockedUntil = null;
            $windowStart = $expired ? date('Y-m-d H:i:s') : (string) $row['window_started_at'];

            if ($hits >= $max) {
                $lockedUntil = date('Y-m-d H:i:s', time() + $lock * 60);
                $hits = 0;
                $windowStart = date('Y-m-d H:i:s');
            }

            Database::run(
                'INSERT INTO rate_limits (rate_key, hits, window_started_at, locked_until)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE hits = VALUES(hits), window_started_at = VALUES(window_started_at), locked_until = VALUES(locked_until)',
                [$key, $hits, $windowStart, $lockedUntil]
            );
        });
    }

    public static function clear(string $key): void
    {
        Database::run('DELETE FROM rate_limits WHERE rate_key = ?', [$key]);
    }
}
