<?php
declare(strict_types=1);

namespace App\Database\Seeders;

use App\Core\Clock;
use App\Core\Database;

/**
 * Ruxsatlar katalogi va standart rollar (config/rbac.php). Idempotent.
 *  - Ruxsatlar: upsert (tavsif yangilanadi).
 *  - Yangi rol: standart ruxsatlar yoziladi. Mavjud rol ruxsatlari o‘zgartirilmaydi.
 *  - super_admin: har safar barcha ruxsatlar bilan sinxronlanadi.
 */
final class RbacSeeder
{
    public static function run(): void
    {
        $config = require SHP_ROOT . '/config/rbac.php';
        $now = Clock::now();

        Database::transaction(static function () use ($config, $now): void {
            foreach ($config['permissions'] as $code => [$module, $description]) {
                Database::execute(
                    'INSERT INTO permissions (code, module, description, created_at) VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE module = VALUES(module), description = VALUES(description)',
                    [$code, $module, $description, $now]
                );
            }
            $allCodes = array_keys($config['permissions']);

            foreach ($config['roles'] as $code => $role) {
                $existing = Database::fetchOne('SELECT id FROM roles WHERE code = ?', [$code]);
                if ($existing === null) {
                    Database::execute(
                        'INSERT INTO roles (code, name, description, is_system, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)',
                        [$code, $role['name'], $role['description'], (int) ($role['system'] ?? false), $now, $now]
                    );
                    $roleId = Database::lastInsertId();
                    $codes = $role['permissions'] === '*' ? $allCodes : $role['permissions'];
                    self::grant($roleId, $codes, $now);
                } else {
                    $roleId = (int) $existing['id'];
                    if ($code === 'super_admin') {
                        Database::execute(
                            'UPDATE roles SET is_system = 1, updated_at = ? WHERE id = ?',
                            [$now, $roleId]
                        );
                        self::grant($roleId, $allCodes, $now);
                    }
                }
            }
        });
    }

    /** @param list<string> $codes */
    private static function grant(int $roleId, array $codes, string $now): void
    {
        if ($codes === []) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($codes), '?'));
        $perms = Database::fetchAll("SELECT id FROM permissions WHERE code IN ({$placeholders})", $codes);
        foreach ($perms as $perm) {
            Database::execute(
                'INSERT IGNORE INTO role_permissions (role_id, permission_id, granted_at, granted_by) VALUES (?, ?, ?, NULL)',
                [$roleId, (int) $perm['id'], $now]
            );
        }
    }
}
