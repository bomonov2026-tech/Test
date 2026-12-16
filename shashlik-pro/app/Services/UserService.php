<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Context;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Pagination;
use App\Core\Validator;
use PDOException;

/**
 * Foydalanuvchilar boshqaruvi (admin). Har o‘zgarish tranzaksiyada va audit bilan.
 * Parol hech qachon audit yoki javobga kirmaydi.
 */
final class UserService
{
    private const SORTABLE = [
        'username'      => 'u.username',
        'full_name'     => 'u.full_name',
        'created_at'    => 'u.created_at',
        'last_login_at' => 'u.last_login_at',
        'role'          => 'r.name',
    ];

    private const SELECT = 'SELECT u.id, u.username, u.full_name, u.email, u.phone, u.role_id, u.is_active,
            u.must_change_password, u.telegram_id, u.telegram_username, u.last_login_at, u.created_at, u.updated_at,
            r.code AS role_code, r.name AS role_name
       FROM users u
       JOIN roles r ON r.id = u.role_id';

    /** @return array{rows: list<array<string, mixed>>, total: int} */
    public static function list(array $filters, int $page, int $perPage, string $sort, string $dir): array
    {
        $clauses = [];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $clauses[] = '(u.username LIKE ? OR u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }
        if (isset($filters['role_id']) && $filters['role_id'] !== '') {
            $clauses[] = 'u.role_id = ?';
            $params[] = (int) $filters['role_id'];
        }
        if (isset($filters['active']) && $filters['active'] !== '') {
            $clauses[] = 'u.is_active = ?';
            $params[] = (int) (bool) $filters['active'];
        }
        $where = $clauses === [] ? '' : 'WHERE ' . implode(' AND ', $clauses);

        $orderColumn = self::SORTABLE[$sort] ?? 'u.full_name';
        $orderDir = strtolower($dir) === 'desc' ? 'DESC' : 'ASC';

        $total = (int) Database::fetchValue("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id {$where}", $params);
        $rows = Database::fetchAll(
            self::SELECT . " {$where} ORDER BY {$orderColumn} {$orderDir}, u.id ASC LIMIT " . $perPage . ' OFFSET ' . Pagination::offset($page, $perPage),
            $params
        );
        return ['rows' => array_map([self::class, 'present'], $rows), 'total' => $total];
    }

    public static function find(int $id): array
    {
        $row = Database::fetchOne(self::SELECT . ' WHERE u.id = ?', [$id])
            ?? throw HttpException::notFound('Foydalanuvchi topilmadi.', 'USER_NOT_FOUND');
        return self::present($row);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function create(array $input): array
    {
        $data = Validator::validate($input, [
            'username'             => 'required|username',
            'full_name'            => 'required|string|min:2|max:150',
            'email'                => 'nullable|email|max:190',
            'phone'                => 'nullable|phone',
            'role_id'              => 'required|int',
            'is_active'            => 'nullable|bool',
            'must_change_password' => 'nullable|bool',
            'telegram_id'          => 'nullable|int',
            'telegram_username'    => 'nullable|string|max:64',
        ]);

        $password = $input['password'] ?? null;
        if (!is_string($password) || $password === '') {
            throw HttpException::unprocessable(['password' => 'Majburiy maydon.']);
        }
        PasswordService::assertPolicy($password, (string) $data['username']);

        $role = self::roleOrFail((int) $data['role_id']);
        self::assertCanAssignRole((int) $role['id']);
        self::assertTelegramIdValid($data['telegram_id'] ?? null);

        $now = Clock::now();
        $row = [
            'username'             => $data['username'],
            'full_name'            => $data['full_name'],
            'email'                => $data['email'] ?? null,
            'phone'                => $data['phone'] ?? null,
            'role_id'              => (int) $role['id'],
            'is_active'            => (int) ($data['is_active'] ?? true),
            'must_change_password' => (int) ($data['must_change_password'] ?? true),
            'telegram_id'          => $data['telegram_id'] ?? null,
            'telegram_username'    => self::normalizeTelegramUsername($data['telegram_username'] ?? null),
        ];

        try {
            $id = Database::transaction(static function () use ($row, $password, $now): int {
                Database::execute(
                    'INSERT INTO users (role_id, username, full_name, email, phone, password_hash, telegram_id, telegram_username,
                                        is_active, must_change_password, created_by, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $row['role_id'], $row['username'], $row['full_name'], $row['email'], $row['phone'],
                        PasswordService::hash($password), $row['telegram_id'], $row['telegram_username'],
                        $row['is_active'], $row['must_change_password'], Context::userId(), $now, $now,
                    ]
                );
                $id = Database::lastInsertId();
                AuditService::log('user.created', 'user', $id, null, self::auditView($row));
                return $id;
            });
        } catch (PDOException $e) {
            throw self::duplicateOrRethrow($e);
        }
        return self::find($id);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function update(int $id, array $input): array
    {
        $allRules = [
            'username'             => 'required|username',
            'full_name'            => 'required|string|min:2|max:150',
            'email'                => 'nullable|email|max:190',
            'phone'                => 'nullable|phone',
            'role_id'              => 'required|int',
            'is_active'            => 'required|bool',
            'must_change_password' => 'required|bool',
            'telegram_id'          => 'nullable|int',
            'telegram_username'    => 'nullable|string|max:64',
        ];
        $data = Validator::validatePresent($input, $allRules);
        if ($data === []) {
            return self::find($id);
        }

        try {
            Database::transaction(function () use ($id, $data): void {
                $current = Database::fetchOne(
                    'SELECT u.*, r.code AS role_code FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? FOR UPDATE',
                    [$id]
                ) ?? throw HttpException::notFound('Foydalanuvchi topilmadi.', 'USER_NOT_FOUND');

                self::assertManageable((string) $current['role_code']);

                $actorId = Context::userId();
                $isSelf = $actorId === $id;
                $newRoleId = array_key_exists('role_id', $data) ? (int) $data['role_id'] : (int) $current['role_id'];
                $newActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : (bool) $current['is_active'];

                if ($isSelf && !$newActive) {
                    throw HttpException::conflict('O‘zingizni bloklay olmaysiz.', 'SELF_LOCKOUT');
                }
                if ($isSelf && $newRoleId !== (int) $current['role_id']) {
                    throw HttpException::conflict('O‘z rolingizni o‘zgartira olmaysiz.', 'SELF_ROLE_CHANGE');
                }
                if ($newRoleId !== (int) $current['role_id']) {
                    $role = self::roleOrFail($newRoleId);
                    self::assertCanAssignRole((int) $role['id']);
                }
                if (array_key_exists('telegram_id', $data)) {
                    self::assertTelegramIdValid($data['telegram_id']);
                }

                // Oxirgi faol super_admin ni yo‘qotishga yo‘l qo‘ymaymiz.
                $losesAdminStatus = $current['role_code'] === 'super_admin'
                    && (!$newActive || $newRoleId !== (int) $current['role_id']);
                if ($losesAdminStatus && self::activeSuperAdminsExcluding($id) === 0) {
                    throw HttpException::conflict('Tizimda kamida bitta faol Super Admin qolishi kerak.', 'LAST_SUPER_ADMIN');
                }

                $map = [
                    'username'             => 'username',
                    'full_name'            => 'full_name',
                    'email'                => 'email',
                    'phone'                => 'phone',
                    'role_id'              => 'role_id',
                    'is_active'            => 'is_active',
                    'must_change_password' => 'must_change_password',
                    'telegram_id'          => 'telegram_id',
                    'telegram_username'    => 'telegram_username',
                ];
                $old = [];
                $new = [];
                $set = [];
                $params = [];
                foreach ($data as $key => $value) {
                    $column = $map[$key];
                    if ($column === 'telegram_username') {
                        $value = self::normalizeTelegramUsername($value);
                    }
                    if (in_array($column, ['is_active', 'must_change_password'], true)) {
                        $value = (int) (bool) $value;
                    }
                    $currentValue = $current[$column];
                    if ((string) $currentValue === (string) $value) {
                        continue;
                    }
                    $old[$key] = in_array($column, ['is_active', 'must_change_password'], true) ? (bool) $currentValue : $currentValue;
                    $new[$key] = $value;
                    $set[] = "{$column} = ?";
                    $params[] = $value;
                }

                if ($set === []) {
                    return;
                }
                $set[] = 'updated_at = ?';
                $params[] = Clock::now();
                $params[] = $id;
                Database::execute('UPDATE users SET ' . implode(', ', $set) . ' WHERE id = ?', $params);

                if (array_key_exists('is_active', $new) && $new['is_active'] === 0) {
                    SessionService::revokeAllForUser($id, null, 'deactivated');
                }
                if (array_key_exists('role_id', $new) || array_key_exists('is_active', $new)) {
                    SessionService::revokeAllForUser($id, null, 'access_changed');
                }
                AuditService::log('user.updated', 'user', $id, $old, $new);
            });
        } catch (PDOException $e) {
            throw self::duplicateOrRethrow($e);
        }
        return self::find($id);
    }

    /**
     * Admin tomonidan bir martalik parol tiklash havolasi. Havola faqat shu javobda ko‘rsatiladi.
     *
     * @return array{link: string, expires_at: string}
     */
    public static function issueResetLink(int $id): array
    {
        $target = self::find($id);
        self::assertManageable($target['role']['code']);

        $token = PasswordResetService::issue($id, 'admin', Context::userId());
        AuditService::log('user.password_reset_issued', 'user', $id);

        return [
            'link'       => PasswordResetService::linkFor($token),
            'expires_at' => Clock::addMinutes((int) Config::get('security.password_reset_ttl_minutes', 60)),
        ];
    }

    /** Joriy foydalanuvchi o‘z profilini ko‘radi. */
    public static function present(array $row): array
    {
        return [
            'id'                   => (int) $row['id'],
            'username'             => (string) $row['username'],
            'full_name'            => (string) $row['full_name'],
            'email'                => $row['email'],
            'phone'                => $row['phone'],
            'is_active'            => (bool) $row['is_active'],
            'must_change_password' => (bool) $row['must_change_password'],
            'role'                 => [
                'id'   => (int) $row['role_id'],
                'code' => (string) $row['role_code'],
                'name' => (string) $row['role_name'],
            ],
            'telegram_id'          => $row['telegram_id'] === null ? null : (int) $row['telegram_id'],
            'telegram_username'    => $row['telegram_username'],
            'last_login_at'        => $row['last_login_at'],
            'created_at'           => $row['created_at'] ?? null,
            'updated_at'           => $row['updated_at'] ?? null,
        ];
    }

    private static function roleOrFail(int $roleId): array
    {
        return Database::fetchOne('SELECT id, code FROM roles WHERE id = ?', [$roleId])
            ?? throw HttpException::unprocessable(['role_id' => 'Rol topilmadi.']);
    }

    /** Super Admin’ni faqat Super Admin tayinlaydi; boshqa rol ruxsatlari joriy foydalanuvchida bo‘lishi shart. */
    private static function assertCanAssignRole(int $roleId): void
    {
        if (Context::$user === null || Context::$user['role_code'] === 'super_admin') {
            return;
        }
        $role = Database::fetchOne('SELECT code FROM roles WHERE id = ?', [$roleId]);
        if ($role !== null && $role['code'] === 'super_admin') {
            throw HttpException::forbidden('Super Admin rolini faqat Super Admin tayinlay oladi.', 'PRIVILEGE_ESCALATION');
        }
        RoleService::assertCanGrant(RoleService::permissionCodes($roleId));
    }

    /** Super Admin hisoblarini faqat Super Admin boshqaradi. */
    private static function assertManageable(string $targetRoleCode): void
    {
        if ($targetRoleCode === 'super_admin' && Context::$user !== null && Context::$user['role_code'] !== 'super_admin') {
            throw HttpException::forbidden('Super Admin hisobini faqat Super Admin boshqaradi.', 'FORBIDDEN');
        }
    }

    private static function activeSuperAdminsExcluding(int $userId): int
    {
        return (int) Database::fetchValue(
            'SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id
              WHERE r.code = ? AND u.is_active = 1 AND u.id <> ?',
            ['super_admin', $userId]
        );
    }

    private static function assertTelegramIdValid(mixed $telegramId): void
    {
        if ($telegramId !== null && (int) $telegramId <= 0) {
            throw HttpException::unprocessable(['telegram_id' => 'Telegram ID musbat son bo‘lishi kerak.']);
        }
    }

    private static function normalizeTelegramUsername(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        return ltrim((string) $value, '@');
    }

    /** @return array<string, mixed> */
    private static function auditView(array $row): array
    {
        return array_diff_key($row, ['password_hash' => true]);
    }

    private static function duplicateOrRethrow(PDOException $e): \Throwable
    {
        if (!Database::isDuplicateKey($e)) {
            return $e;
        }
        $message = $e->getMessage();
        if (str_contains($message, 'uq_users_username')) {
            return HttpException::conflict('Bu login band.', 'DUPLICATE_USERNAME', ['username' => 'Bu login band.']);
        }
        if (str_contains($message, 'uq_users_email')) {
            return HttpException::conflict('Bu email band.', 'DUPLICATE_EMAIL', ['email' => 'Bu email band.']);
        }
        if (str_contains($message, 'uq_users_telegram')) {
            return HttpException::conflict('Bu Telegram ID boshqa foydalanuvchiga ulangan.', 'DUPLICATE_TELEGRAM', ['telegram_id' => 'Bu Telegram ID band.']);
        }
        return HttpException::conflict('Ma’lumot allaqachon mavjud.', 'DUPLICATE');
    }
}
