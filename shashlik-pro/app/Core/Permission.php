<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Ruxsat tekshiruvi. Manba: Context::$user['permissions'] (rol orqali, bazadan yuklanadi).
 * super_admin — bypass.
 */
final class Permission
{
    public static function can(string $code): bool
    {
        $user = Context::$user;
        if ($user === null) {
            return false;
        }
        if ($user['role_code'] === 'super_admin') {
            return true;
        }
        return in_array($code, $user['permissions'], true);
    }

    public static function require(string $code): void
    {
        if (!self::can($code)) {
            throw HttpException::forbidden('Bu amal uchun ruxsat yo‘q.', 'FORBIDDEN');
        }
    }
}
