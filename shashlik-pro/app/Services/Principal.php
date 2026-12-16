<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Autentifikatsiyalangan foydalanuvchi (rol va ruxsatlar bilan).
 * Context::$user shu shaklda to‘ldiriladi.
 */
final class Principal
{
    /** @return array<string, mixed>|null  nofaol yoki topilmagan bo‘lsa null */
    public static function load(int $userId): ?array
    {
        $row = Database::fetchOne(
            'SELECT u.id, u.username, u.full_name, u.email, u.role_id, u.is_active, u.must_change_password,
                    u.telegram_id, u.telegram_username, u.last_login_at,
                    r.code AS role_code, r.name AS role_name
               FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE u.id = ?',
            [$userId]
        );
        if ($row === null || !(bool) $row['is_active']) {
            return null;
        }

        $codes = Database::fetchAll(
            'SELECT p.code FROM role_permissions rp
               JOIN permissions p ON p.id = rp.permission_id
              WHERE rp.role_id = ?
              ORDER BY p.code',
            [(int) $row['role_id']]
        );

        return [
            'id'                   => (int) $row['id'],
            'username'             => (string) $row['username'],
            'full_name'            => (string) $row['full_name'],
            'email'                => $row['email'],
            'role_id'              => (int) $row['role_id'],
            'role_code'            => (string) $row['role_code'],
            'role_name'            => (string) $row['role_name'],
            'is_active'            => true,
            'must_change_password' => (bool) $row['must_change_password'],
            'telegram_id'          => $row['telegram_id'] === null ? null : (int) $row['telegram_id'],
            'telegram_username'    => $row['telegram_username'],
            'last_login_at'        => $row['last_login_at'],
            'permissions'          => array_map(static fn (array $r): string => (string) $r['code'], $codes),
        ];
    }
}
