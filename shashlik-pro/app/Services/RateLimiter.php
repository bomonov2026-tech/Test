<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\HttpException;

/**
 * Muvaffaqiyatsiz urinishlar bo‘yicha cheklov (login_failures jadvali).
 * Kalitlar HMAC bilan xeshlanadi — IP va login matni bazada ochiq saqlanmaydi.
 */
final class RateLimiter
{
    public static function assertAllowed(string $scope, string $key, int $max, int $windowMinutes): void
    {
        $hash = self::hash($scope, $key);
        $since = Clock::minutesAgo($windowMinutes);

        $count = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM login_failures WHERE scope = ? AND key_hash = ? AND attempted_at >= ?',
            [$scope, $hash, $since]
        );
        if ($count < $max) {
            return;
        }

        $oldest = (string) Database::fetchValue(
            'SELECT MIN(attempted_at) FROM login_failures WHERE scope = ? AND key_hash = ? AND attempted_at >= ?',
            [$scope, $hash, $since]
        );
        $retryAfter = Clock::parse($oldest) + $windowMinutes * 60 - Clock::timestamp();

        throw HttpException::tooManyRequests(
            'Juda ko‘p muvaffaqiyatsiz urinish. Birozdan keyin qayta urining.',
            $retryAfter
        );
    }

    public static function recordFailure(string $scope, string $key): void
    {
        Database::execute(
            'INSERT INTO login_failures (scope, key_hash, attempted_at) VALUES (?, ?, ?)',
            [$scope, self::hash($scope, $key), Clock::now()]
        );
        // Eski yozuvlarni arzon usulda tozalash (taxminan 1 marta 50 ta so‘rovda).
        if (random_int(1, 50) === 1) {
            Database::execute('DELETE FROM login_failures WHERE attempted_at < ?', [Clock::minutesAgo(24 * 60)]);
        }
    }

    public static function clear(string $scope, string $key): void
    {
        Database::execute(
            'DELETE FROM login_failures WHERE scope = ? AND key_hash = ?',
            [$scope, self::hash($scope, $key)]
        );
    }

    private static function hash(string $scope, string $key): string
    {
        return Crypto::mac($scope . '|' . $key);
    }
}
