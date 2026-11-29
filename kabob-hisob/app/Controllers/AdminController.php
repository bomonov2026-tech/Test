<?php
declare(strict_types=1);

namespace Kh\Controllers;

use Kh\Core\Audit;
use Kh\Core\Auth;
use Kh\Core\Database;
use Kh\Core\HttpException;
use Kh\Core\Request;
use Kh\Core\Validator;

/** Admin panel: xodimlar, rollar, tizim sozlamalari, audit jurnali. Faqat owner. */
final class AdminController
{
    private const SETTING_KEYS = ['company_name', 'address', 'phone'];

    /** GET /admin/users */
    public function users(): array
    {
        $rows = Database::all(
            'SELECT u.id, u.telegram_id, u.full_name, u.username, u.role_code, r.name AS role_name,
                    u.is_active, u.last_login_at
               FROM users u JOIN roles r ON r.code = u.role_code ORDER BY u.id'
        );
        return array_map(static fn($r) => [...$r, 
            'id' => (int) $r['id'],
            'telegram_id' => (int) $r['telegram_id'],
            'is_active' => (bool) $r['is_active'],
        ], $rows);
    }

    /** POST /admin/users */
    public function createUser(): array
    {
        $d = $this->validUser(Request::json(), true);
        if (Database::value('SELECT id FROM users WHERE telegram_id = ?', [$d['telegram_id']])) {
            throw new HttpException(422, 'Bu Telegram ID allaqachon ro\'yxatda');
        }
        $id = Database::insert(
            'INSERT INTO users (telegram_id, full_name, username, role_code, is_active, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())',
            [$d['telegram_id'], $d['full_name'], $d['username'], $d['role_code'], $d['is_active']]
        );
        Audit::log('user.create', 'user', $id, ['role' => $d['role_code'], 'telegram_id' => $d['telegram_id']]);
        return ['id' => $id];
    }

    /** PUT /admin/users/{id} */
    public function updateUser(array $p): array
    {
        $id = (int) $p['id'];
        $current = Database::one('SELECT id, role_code, is_active FROM users WHERE id = ?', [$id]);
        if ($current === null) {
            throw new HttpException(404, 'Foydalanuvchi topilmadi');
        }
        $d = $this->validUser(Request::json(), false);
        if ($id === Auth::id() && ($d['role_code'] !== 'owner' || !$d['is_active'])) {
            throw new HttpException(422, 'O\'zingizning owner huquqingizni yoki faolligingizni o\'chira olmaysiz');
        }
        if ($current['role_code'] === 'owner' && $d['role_code'] !== 'owner') {
            $owners = (int) Database::value("SELECT COUNT(*) FROM users WHERE role_code = 'owner' AND is_active = 1");
            if ($owners <= 1) {
                throw new HttpException(422, 'Kamida bitta owner qolishi kerak');
            }
        }
        Database::exec(
            'UPDATE users SET full_name = ?, username = ?, role_code = ?, is_active = ?, updated_at = NOW() WHERE id = ?',
            [$d['full_name'], $d['username'], $d['role_code'], $d['is_active'], $id]
        );
        Audit::log('user.update', 'user', $id, ['role' => $d['role_code'], 'active' => $d['is_active']]);
        return ['id' => $id];
    }

    /** GET /admin/roles — rollar va ularning ruxsatlari */
    public function roles(): array
    {
        $roles = Database::all('SELECT code, name FROM roles ORDER BY code');
        $perms = Database::all('SELECT code, label FROM permissions ORDER BY code');
        $map = Database::all('SELECT role_code, permission_code FROM role_permissions');
        $grouped = [];
        foreach ($map as $m) {
            $grouped[$m['role_code']][] = $m['permission_code'];
        }
        foreach ($roles as &$r) {
            $r['permissions'] = $grouped[$r['code']] ?? [];
        }
        return ['roles' => $roles, 'permissions' => $perms];
    }

    /** GET /admin/settings */
    public function settings(): array
    {
        $rows = Database::all('SELECT k, v FROM settings WHERE k IN (\'company_name\',\'address\',\'phone\')');
        $out = ['company_name' => '', 'address' => '', 'phone' => ''];
        foreach ($rows as $r) {
            $out[$r['k']] = (string) $r['v'];
        }
        return $out;
    }

    /** PUT /admin/settings */
    public function saveSettings(): array
    {
        $body = Request::json();
        $d = Validator::validate($body, [
            'company_name' => 'nullable|string|max:150',
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:40',
        ]);
        foreach (self::SETTING_KEYS as $k) {
            Database::exec(
                'INSERT INTO settings (k, v, updated_at) VALUES (?, ?, NOW())
                 ON DUPLICATE KEY UPDATE v = VALUES(v), updated_at = NOW()',
                [$k, $d[$k] ?? '']
            );
        }
        Audit::log('settings.update', 'settings', null, array_intersect_key($d, array_flip(self::SETTING_KEYS)));
        return $this->settings();
    }

    /** GET /admin/audit?limit=100 */
    public function audit(): array
    {
        $limit = min(500, max(1, (int) Request::query('limit', 100)));
        $rows = Database::all(
            "SELECT a.id, a.action, a.entity, a.entity_id, a.details, a.ip, a.created_at, u.full_name AS user_name
               FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
              ORDER BY a.id DESC LIMIT $limit"
        );
        return array_map(static function ($r) {
            $r['id'] = (int) $r['id'];
            $r['details'] = $r['details'] ? json_decode($r['details'], true) : null;
            return $r;
        }, $rows);
    }

    private function validUser(array $body, bool $creating): array
    {
        $d = Validator::validate($body, [
            'telegram_id' => $creating ? 'required|id' : 'nullable|id',
            'full_name' => 'required|string|max:120',
            'username' => 'nullable|string|max:64',
            'role_code' => 'required|in:owner,manager,cook,accountant',
            'is_active' => 'nullable|in:0,1,true,false',
        ]);
        $d['username'] = $d['username'] ?? null;
        $d['is_active'] = isset($d['is_active']) ? (int) filter_var($d['is_active'], FILTER_VALIDATE_BOOLEAN) : 1;
        if ($creating) {
            $d['telegram_id'] = (int) $d['telegram_id'];
        }
        return $d;
    }
}
