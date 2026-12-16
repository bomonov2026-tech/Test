<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Set-Cookie qiymatlarini yaratish. Sessiya cookie’si doim HttpOnly.
 */
final class Cookie
{
    public const SESSION = 'shp_session';

    /** Web: SameSite=Strict. Telegram Mini App (iframe): SameSite=None, Secure majburiy. */
    public static function session(string $token, int $ttlSeconds, string $channel, bool $secure = true): string
    {
        $sameSite = $channel === 'telegram' ? 'None' : 'Strict';
        // Mini App uchun Secure majburiy; web uchun konfiguratsiyaga qarab.
        $secure = $channel === 'telegram' ? true : $secure;
        return self::build(self::SESSION, $token, $ttlSeconds, $sameSite, $secure);
    }

    public static function forget(bool $secure = true): string
    {
        return self::build(self::SESSION, '', 0, 'Strict', $secure);
    }

    private static function build(string $name, string $value, int $ttl, string $sameSite, bool $secure): string
    {
        $expires = $ttl > 0
            ? gmdate('D, d M Y H:i:s', time() + $ttl) . ' GMT'
            : 'Thu, 01 Jan 1970 00:00:01 GMT';
        $parts = [
            "{$name}={$value}",
            "Expires={$expires}",
            'Max-Age=' . max(0, $ttl),
            'Path=/',
            'HttpOnly',
            "SameSite={$sameSite}",
        ];
        if ($secure) {
            $parts[] = 'Secure';
        }
        return implode('; ', $parts);
    }
}
