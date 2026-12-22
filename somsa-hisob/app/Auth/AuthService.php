<?php
declare(strict_types=1);

namespace Somsa\Auth;

use Somsa\Core\Config;
use Somsa\Core\Context;
use Somsa\Core\Database;
use Somsa\Core\HttpException;
use Somsa\Core\Logger;
use Somsa\Core\RateLimiter;
use Somsa\Core\Request;
use Somsa\Core\Security;
use Somsa\Services\AuditService;

final class AuthService
{
    /**
     * Birinchi kirish: Telegram initData + kirish kodi -> Telegram ID foydalanuvchiga bog'lanadi.
     * Keyingi kirishlar: Telegram ID bo'yicha (kod talab qilinmaydi), yangi sessiya.
     */
    public static function login(Request $request): array
    {
        $initData = (string) ($request->input('init_data') ?? $request->header('x-init-data') ?? '');
        $tg = TelegramAuth::verify($initData);
        $tgId = (int) $tg['id'];

        $tgKey = 'login:tg:' . $tgId;
        $ipKey = 'login:ip:' . $request->ip;
        RateLimiter::assertNotLocked($tgKey);
        RateLimiter::assertNotLocked($ipKey);

        $user = Database::one('SELECT * FROM users WHERE telegram_id = ?', [$tgId]);

        if ($user !== null) {
            if ($user['status'] !== 'active') {
                throw new HttpException(403, 'Hisobingiz bloklangan. Hisobchi bilan bog‘laning.', 'blocked');
            }
        } else {
            $rawCode = (string) ($request->input('access_code') ?? '');
            if (trim($rawCode) === '') {
                throw new HttpException(422, 'Kirish kodini kiriting.', 'code_required');
            }

            $code = Security::normalizeCode($rawCode);
            $row = Security::isValidCodeFormat($code)
                ? Database::one(
                    'SELECT ac.id AS access_code_id, ac.user_id, ac.code_hash, u.telegram_id, u.status
                       FROM access_codes ac
                       JOIN users u ON u.id = ac.user_id
                      WHERE ac.code_index = ? AND ac.consumed_at IS NULL',
                    [Security::codeIndex($code)]
                )
                : null;

            $valid = $row !== null
                && $row['telegram_id'] === null
                && $row['status'] === 'active'
                && password_verify($code, (string) $row['code_hash']);

            if (!$valid) {
                RateLimiter::registerFailure($tgKey);
                RateLimiter::registerFailure($ipKey);
                Logger::warning('Kirish kodi noto‘g‘ri', ['telegram_id' => $tgId, 'ip' => $request->ip]);
                throw new HttpException(401, 'Kirish kodi noto‘g‘ri yoki allaqachon ishlatilgan.', 'invalid_code');
            }

            Database::tx(function () use ($row, $tgId): void {
                $bound = Database::run(
                    'UPDATE users SET telegram_id = ?, updated_at = NOW() WHERE id = ? AND telegram_id IS NULL',
                    [$tgId, $row['user_id']]
                );
                if ($bound !== 1) {
                    throw new HttpException(409, 'Hisob allaqachon bog‘langan.', 'already_bound');
                }
                Database::run('UPDATE access_codes SET consumed_at = NOW() WHERE id = ?', [$row['access_code_id']]);
            });

            $user = Database::one('SELECT * FROM users WHERE id = ?', [$row['user_id']]);
            AuditService::log((int) $user['id'], 'auth.bind_telegram', 'user', (string) $user['id'], null, ['telegram_id' => $tgId], $request);
        }

        RateLimiter::clear($tgKey);

        return self::createSession($user, $tgId, $request);
    }

    public static function authenticate(Request $request): Context
    {
        $token = $request->bearerToken();
        if ($token === null) {
            throw new HttpException(401, 'Sessiya topilmadi. Qayta kiring.', 'no_session');
        }

        $session = Database::one(
            'SELECT s.id AS session_id, s.telegram_id, s.csrf_token, u.id, u.full_name, u.username, u.role, u.status
               FROM sessions s
               JOIN users u ON u.id = s.user_id
              WHERE s.token_hash = ? AND s.revoked_at IS NULL AND s.expires_at > NOW()',
            [Security::hash($token)]
        );
        if ($session === null) {
            throw new HttpException(401, 'Sessiya muddati tugagan. Qayta kiring.', 'session_expired');
        }

        if ($session['status'] !== 'active') {
            self::revokeSession((int) $session['session_id']);
            throw new HttpException(403, 'Hisobingiz bloklangan.', 'blocked');
        }

        $tg = TelegramAuth::verify((string) $request->header('x-init-data'), false);
        if ((int) $tg['id'] !== (int) $session['telegram_id']) {
            self::revokeSession((int) $session['session_id']);
            throw new HttpException(401, 'Telegram hisobi mos kelmadi. Qayta kiring.', 'identity_mismatch');
        }

        if ($request->method !== 'GET') {
            $csrf = (string) $request->header('x-csrf-token');
            if ($csrf === '' || !hash_equals((string) $session['csrf_token'], $csrf)) {
                throw new HttpException(403, 'CSRF tekshiruvi o‘tmadi. Sahifani yangilang.', 'csrf_failed');
            }
        }

        Database::run('UPDATE sessions SET last_seen_at = NOW() WHERE id = ?', [$session['session_id']]);

        return Context::forUser([
            'id' => (int) $session['id'],
            'role' => (string) $session['role'],
            'full_name' => (string) $session['full_name'],
            'username' => $session['username'],
        ], (int) $session['session_id']);
    }

    public static function logout(Context $context): void
    {
        if ($context->sessionId !== null) {
            self::revokeSession($context->sessionId);
        }
    }

    /** Foydalanuvchini bloklash yoki kodni yangilashda barcha sessiyalarni bekor qiladi. */
    public static function revokeAllForUser(int $userId): void
    {
        Database::run('UPDATE sessions SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL', [$userId]);
    }

    private static function revokeSession(int $sessionId): void
    {
        Database::run('UPDATE sessions SET revoked_at = NOW() WHERE id = ?', [$sessionId]);
    }

    private static function createSession(array $user, int $tgId, Request $request): array
    {
        $ttl = (int) Config::get('app.session_ttl', 43200);
        $token = Security::randomToken(32);
        $csrf = Security::randomToken(32);

        Database::tx(function () use ($user, $tgId, $request, $token, $csrf, $ttl): void {
            // Sessiyani qayta yaratish: eski sessiyalar bekor qilinadi (session regeneration)
            Database::run('UPDATE sessions SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL', [$user['id']]);
            Database::insert(
                'INSERT INTO sessions (user_id, telegram_id, token_hash, csrf_token, ip_address, user_agent, expires_at, last_seen_at)
                 VALUES (?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND), NOW())',
                [$user['id'], $tgId, Security::hash($token), $csrf, $request->ip, $request->userAgent, $ttl]
            );
            Database::run('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$user['id']]);
        });

        AuditService::log((int) $user['id'], 'auth.login', 'user', (string) $user['id'], null, null, $request);

        $fresh = Database::one('SELECT id, full_name, username, role, status FROM users WHERE id = ?', [$user['id']]);
        return [
            'token' => $token,
            'csrf_token' => $csrf,
            'expires_in' => $ttl,
            'user' => [
                'id' => (int) $fresh['id'],
                'full_name' => $fresh['full_name'],
                'username' => $fresh['username'],
                'role' => $fresh['role'],
            ],
        ];
    }
}
