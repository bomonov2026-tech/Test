<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Context;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Permission;

/**
 * Rollar va ruxsatlar. Qoidalar:
 *  - super_admin tahrirlanmaydi va o‘chirilmaydi.
 *  - Foydalanuvchi o‘zida bo‘lmagan ruxsatni bera olmaydi (super_admin bundan mustasno).
 *  - O‘z rolidan roles.manage ni olib tashlab bo‘lmaydi.
 *  - Foydalanuvchilar biriktirilgan rolni o‘chirib bo‘lmaydi.
 */
final class RoleService
{
    public static function list(): array
    {
        return Database::fetchAll(
            'SELECT r.id, r.code, r.name, r.description, r.is_system,
                    (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id) AS users_count,
                    (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS permissions_count
               FROM roles r
              ORDER BY r.id'
        );
    }

    /** @return array<string, mixed> */
    public static function find(int $id): array
    {
        $role = Database::fetchOne(
            'SELECT id, code, name, description, is_system FROM roles WHERE id = ?',
            [$id]
        ) ?? throw HttpException::notFound('Rol topilmadi.', 'ROLE_NOT_FOUND');

        $role['permissions'] = self::permissionCodes($id);
        $role['users_count'] = (int) Database::fetchValue('SELECT COUNT(*) FROM users WHERE role_id = ?', [$id]);
        $role['id'] = (int) $role['id'];
        $role['is_system'] = (bool) $role['is_system'];
        return $role;
    }

    /** Ruxsatlar katalogi, modul bo‘yicha guruhlangan. */
    public static function catalog(): array
    {
        $rows = Database::fetchAll('SELECT code, module, description FROM permissions ORDER BY module, code');
        $groups = [];
        foreach ($rows as $row) {
            $groups[$row['module']][] = ['code' => $row['code'], 'description' => $row['description']];
        }
        $out = [];
        foreach ($groups as $module => $items) {
            $out[] = ['module' => $module, 'items' => $items];
        }
        return $out;
    }

    /** @return list<string> */
    public static function permissionCodes(int $roleId): array
    {
        return array_map(
            static fn (array $r): string => (string) $r['code'],
            Database::fetchAll(
                'SELECT p.code FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id
                  WHERE rp.role_id = ? ORDER BY p.code',
                [$roleId]
            )
        );
    }

    /**
     * @param array{code: string, name: string, description?: ?string, permissions?: list<string>} $data
     */
    public static function create(array $data): array
    {
        $codes = array_values(array_unique($data['permissions'] ?? []));
        self::assertKnownPermissions($codes);
        self::assertCanGrant($codes);

        if (Database::fetchValue('SELECT id FROM roles WHERE code = ?', [$data['code']]) !== null) {
            throw HttpException::conflict('Bu rol kodi band.', 'ROLE_CODE_EXISTS', ['code' => 'Bu kod band.']);
        }

        $now = Clock::now();
        $id = Database::transaction(static function () use ($data, $codes, $now): int {
            Database::execute(
                'INSERT INTO roles (code, name, description, is_system, created_at, updated_at) VALUES (?, ?, ?, 0, ?, ?)',
                [$data['code'], $data['name'], $data['description'] ?? null, $now, $now]
            );
            $roleId = Database::lastInsertId();
            self::writePermissions($roleId, $codes);
            AuditService::log('role.created', 'role', $roleId, null, [
                'code' => $data['code'], 'name' => $data['name'], 'permissions' => $codes,
            ]);
            return $roleId;
        });
        return self::find($id);
    }

    /** @param array{name?: string, description?: ?string} $data */
    public static function updateMeta(int $id, array $data): array
    {
        $role = self::find($id);
        self::assertEditable($role);

        $new = [];
        $old = [];
        foreach (['name', 'description'] as $field) {
            if ($field === 'name' && array_key_exists('name', $data) && $data['name'] === null) {
                throw HttpException::unprocessable(['name' => 'Rol nomi bo‘sh bo‘lishi mumkin emas.']);
            }
            if (array_key_exists($field, $data) && $data[$field] !== $role[$field]) {
                $old[$field] = $role[$field];
                $new[$field] = $data[$field];
            }
        }
        if ($new === []) {
            return $role;
        }
        Database::transaction(static function () use ($id, $new, $old): void {
            Database::execute(
                'UPDATE roles SET ' . implode(', ', array_map(static fn ($k) => "{$k} = ?", array_keys($new))) . ', updated_at = ? WHERE id = ?',
                [...array_values($new), Clock::now(), $id]
            );
            AuditService::log('role.updated', 'role', $id, $old, $new);
        });
        return self::find($id);
    }

    /** @param list<string> $codes */
    public static function setPermissions(int $id, array $codes): array
    {
        $role = self::find($id);
        self::assertEditable($role);

        $codes = array_values(array_unique($codes));
        self::assertKnownPermissions($codes);
        self::assertCanGrant($codes);

        $actorRoleId = Context::$user['role_id'] ?? null;
        if ($actorRoleId === $id && !in_array('roles.manage', $codes, true) && Context::$user['role_code'] !== 'super_admin') {
            throw HttpException::unprocessable(['permissions' => 'O‘z rolingizdan “roles.manage” ruxsatini olib tashlay olmaysiz.']);
        }

        $before = $role['permissions'];
        $added = array_values(array_diff($codes, $before));
        $removed = array_values(array_diff($before, $codes));
        if ($added === [] && $removed === []) {
            return $role;
        }

        Database::transaction(static function () use ($id, $codes, $added, $removed): void {
            Database::execute('DELETE FROM role_permissions WHERE role_id = ?', [$id]);
            self::writePermissions($id, $codes);
            AuditService::log('role.permissions_changed', 'role', $id, ['removed' => $removed], ['added' => $added]);
        });
        return self::find($id);
    }

    public static function delete(int $id): void
    {
        $role = self::find($id);
        self::assertEditable($role);
        if ($role['users_count'] > 0) {
            throw HttpException::conflict('Bu rolga biriktirilgan foydalanuvchilar bor. Avval ularni boshqa rolga o‘tkazing.', 'ROLE_IN_USE');
        }
        Database::transaction(static function () use ($id, $role): void {
            Database::execute('DELETE FROM roles WHERE id = ?', [$id]);
            AuditService::log('role.deleted', 'role', $id, ['code' => $role['code'], 'name' => $role['name'], 'permissions' => $role['permissions']], null);
        });
    }

    /** Ruxsat kodlari katalogda borligini tekshiradi. */
    public static function assertKnownPermissions(array $codes): void
    {
        if ($codes === []) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($codes), '?'));
        $known = array_map(
            static fn (array $r): string => (string) $r['code'],
            Database::fetchAll("SELECT code FROM permissions WHERE code IN ({$placeholders})", $codes)
        );
        $unknown = array_values(array_diff($codes, $known));
        if ($unknown !== []) {
            throw HttpException::unprocessable(['permissions' => 'Noma’lum ruxsatlar: ' . implode(', ', $unknown)]);
        }
    }

    /**
     * Anti-escalation: joriy foydalanuvchi o‘zida bo‘lmagan ruxsatni bera olmaydi.
     *
     * @param list<string> $codes
     */
    public static function assertCanGrant(array $codes): void
    {
        if (Context::$user === null || Context::$user['role_code'] === 'super_admin') {
            return;
        }
        $missing = array_values(array_filter($codes, static fn (string $c): bool => !Permission::can($c)));
        if ($missing !== []) {
            throw HttpException::forbidden('Siz o‘zingizda bo‘lmagan ruxsatlarni bera olmaysiz: ' . implode(', ', $missing), 'PRIVILEGE_ESCALATION');
        }
    }

    /** @param list<string> $codes */
    /** @param list<string> $codes  (oldindan tekshirilgan, katalogda mavjud kodlar) */
    private static function writePermissions(int $roleId, array $codes): void
    {
        if ($codes === []) {
            return;
        }
        $perms = Database::fetchAll(
            'SELECT id FROM permissions WHERE code IN (' . implode(',', array_fill(0, count($codes), '?')) . ')',
            $codes
        );
        if ($perms === []) {
            return;
        }
        $now = Clock::now();
        $grantedBy = Context::userId();
        $params = [];
        foreach ($perms as $perm) {
            array_push($params, $roleId, (int) $perm['id'], $now, $grantedBy);
        }
        Database::execute(
            'INSERT INTO role_permissions (role_id, permission_id, granted_at, granted_by) VALUES '
            . implode(',', array_fill(0, count($perms), '(?, ?, ?, ?)')),
            $params
        );
    }

    private static function assertEditable(array $role): void
    {
        if ($role['is_system'] && $role['code'] === 'super_admin') {
            throw HttpException::forbidden('Super Admin roli tahrirlanmaydi.', 'SYSTEM_ROLE');
        }
    }
}
