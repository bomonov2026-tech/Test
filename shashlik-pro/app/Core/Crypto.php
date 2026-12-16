<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Kriptografik yordamchilar. Sirli kalit: app.app_key (kamida 32 belgi).
 */
final class Crypto
{
    public static function token(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }

    public static function sha256(string $data): string
    {
        return hash('sha256', $data);
    }

    /** HMAC bilan xeshlash (IP, login va CSRF uchun). Kalit bo‘lmasa ishlamaydi. */
    public static function mac(string $data): string
    {
        return hash_hmac('sha256', $data, self::appKey());
    }

    public static function appKey(): string
    {
        $key = (string) Config::get('app.app_key', '');
        if (strlen($key) < 32) {
            throw new RuntimeException('app.app_key sozlanmagan yoki juda qisqa (kamida 32 belgi).');
        }
        return $key;
    }
}
