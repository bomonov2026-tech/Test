<?php
declare(strict_types=1);

namespace Kh\Controllers;

use Kh\Core\Audit;
use Kh\Core\Auth;
use Kh\Core\Config;
use Kh\Core\Database;
use Kh\Core\HttpException;
use Kh\Core\Request;
use Kh\Core\Validator;

final class AuthController
{
    /** POST /auth/telegram — Telegram Mini App initData orqali kirish. */
    public function telegram(): array
    {
        $body = Validator::validate(Request::json(), ['initData' => 'required|string']);
        $verified = Auth::verifyInitData(
            $body['initData'],
            (string) Config::get('telegram.bot_token', ''),
            (int) Config::get('telegram.max_auth_age', 86400)
        );
        $tg = $verified['user'];
        $telegramId = (int) $tg['id'];

        $user = Database::one('SELECT id, is_active FROM users WHERE telegram_id = ?', [$telegramId]);
        if ($user === null) {
            $ownerId = (int) Config::get('telegram.owner_telegram_id', 0);
            if ($ownerId === 0 || $telegramId !== $ownerId) {
                throw new HttpException(403, 'Sizga ruxsat berilmagan. Administrator bilan bog\'laning.');
            }
            // Birinchi egasi (owner) — config dagi owner_telegram_id bilan avtomatik yaratiladi.
            $newId = Database::insert(
                'INSERT INTO users (telegram_id, full_name, username, role_code, is_active, created_at)
                 VALUES (?, ?, ?, \'owner\', 1, NOW())',
                [$telegramId, self::fullName($tg), $tg['username'] ?? null]
            );
            $user = ['id' => $newId, 'is_active' => 1];
        }
        if (!(bool) $user['is_active']) {
            throw new HttpException(403, 'Hisobingiz faol emas');
        }

        Database::exec(
            'UPDATE users SET full_name = ?, username = ?, updated_at = NOW() WHERE id = ?',
            [self::fullName($tg), $tg['username'] ?? null, $user['id']]
        );
        $me = Auth::login(['id' => $user['id']]);
        Audit::log('auth.login', 'user', (int) $user['id'], ['method' => 'telegram']);
        return self::shape($me);
    }

    /** POST /auth/dev-login — faqat lokal test rejimida (app.env=local va auth.dev_login=true). */
    public function devLogin(): array
    {
        if (Config::get('app.env') !== 'local' || !Config::get('auth.dev_login', false)) {
            throw new HttpException(404, 'Manzil topilmadi');
        }
        $body = Validator::validate(Request::json(), ['telegram_id' => 'required|id']);
        $user = Database::one('SELECT id, is_active FROM users WHERE telegram_id = ?', [$body['telegram_id']]);
        if ($user === null || !(bool) $user['is_active']) {
            throw new HttpException(403, 'Test foydalanuvchi topilmadi yoki faol emas');
        }
        $me = Auth::login(['id' => $user['id']]);
        Audit::log('auth.login', 'user', (int) $user['id'], ['method' => 'dev']);
        return self::shape($me);
    }

    /** GET /auth/me */
    public function me(): array
    {
        $user = Auth::user();
        return $user ? self::shape($user) : ['user' => null];
    }

    /** POST /auth/logout */
    public function logout(): array
    {
        Audit::log('auth.logout', 'user', Auth::id());
        Auth::logout();
        return ['loggedOut' => true];
    }

    private static function fullName(array $tg): string
    {
        $name = trim(($tg['first_name'] ?? '') . ' ' . ($tg['last_name'] ?? ''));
        return mb_substr($name !== '' ? $name : 'Foydalanuvchi', 0, 120);
    }

    private static function shape(array $u): array
    {
        return [
            'user' => [
                'id' => (int) $u['id'],
                'full_name' => $u['full_name'],
                'username' => $u['username'] ?? null,
                'role_code' => $u['role_code'],
                'role_name' => $u['role_name'],
                'permissions' => $u['permissions'],
                'finance' => in_array('reports.finance', $u['permissions'], true),
            ],
            'csrf' => $u['csrf'],
        ];
    }
}
