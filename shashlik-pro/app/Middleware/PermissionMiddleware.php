<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Permission;

/**
 * Marshrut darajasidagi ruxsat tekshiruvi (Router ishlatadi).
 * Haqiqiy qoida Permission sinfida.
 */
final class PermissionMiddleware
{
    public static function require(string $permission): void
    {
        Permission::require($permission);
    }
}
