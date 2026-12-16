<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Joriy so‘rov konteksti: foydalanuvchi, sessiya, kanal.
 * Router har so‘rovda tozalaydi. Audit va ruxsat tekshiruvi shu yerdan o‘qiydi.
 */
final class Context
{
    public static ?Request $request = null;

    /**
     * @var array{id:int, username:string, full_name:string, role_id:int, role_code:string, role_name:string,
     *            must_change_password:bool, permissions:list<string>}|null
     */
    public static ?array $user = null;

    /** @var array{id:int, channel:string, token_hash:string}|null */
    public static ?array $session = null;

    public static function reset(): void
    {
        self::$request = null;
        self::$user = null;
        self::$session = null;
    }

    public static function userId(): ?int
    {
        return self::$user['id'] ?? null;
    }

    public static function channel(): ?string
    {
        return self::$session['channel'] ?? null;
    }

    public static function ip(): ?string
    {
        return self::$request?->ip;
    }
}
