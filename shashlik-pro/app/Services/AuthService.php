<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Context;
use App\Core\Cookie;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;

/**
 * Web login/logout, parolni o‘zgartirish.
 * Login oqimi: rate-limit → foydalanuvchi → parol (vaqt-doimiy) → sessiya → log.
 */
final class AuthService
{
    /**
     * @return array{token: string, user: array, csrf: string}
     * @throws HttpException 401 (noto‘g‘ri ma’lumot), 429 (bloklangan)
     */
    public static function login(
        string $identifier,
        string $password,
        Request $request,
        string $channel = 'web',
        ?string $previousToken = null,
    ): array {
        $identifier = trim($identifier);
        $idKey = mb_strtolower($identifier);
        $maxIdentity = (int) Config::get('security.login_max_attempts', 5);
        $maxIp = (int) Config::get('security.login_max_attempts_ip', 30);
        $window = (int) Config::get('security.login_window_minutes', 15);

        RateLimiter::assertAllowed('login_ip', $request->ip, $maxIp, $window);
        RateLimiter::assertAllowed('login_identity', $idKey, $maxIdentity, $window);

        $user = Database::fetchOne(
            'SELECT id, username, password_hash, is_active FROM users WHERE username = ? OR email = ? LIMIT 1',
            [$identifier, $identifier]
        );

        $hash = $user['password_hash'] ?? null;
        // Foydalanuvchi bo‘lmasa ham xeshlash bajariladi (vaqt orqali mavjudlikni aniqlab bo‘lmasin).
        $passwordOk = PasswordService::verify($password, $hash ?? PasswordService::dummyHash());

        $reason = match (true) {
            $user === null     => 'unknown_user',
            $hash === null     => 'no_password_set',
            !$passwordOk       => 'bad_password',
            !$user['is_active'] => 'inactive',
            default            => null,
        };

        if ($reason !== null) {
            RateLimiter::recordFailure('login_ip', $request->ip);
            RateLimiter::recordFailure('login_identity', $idKey);
            LoginLogService::record($user['id'] ?? null, $identifier, $channel, 'login_failed', $reason, $request);
            // Mavjudlik va faollik haqida ma’lumot bermaymiz.
            throw HttpException::unauthorized('Login yoki parol noto‘g‘ri.', 'INVALID_CREDENTIALS');
        }

        $userId = (int) $user['id'];
        if (PasswordService::needsRehash($hash)) {
            Database::execute('UPDATE users SET password_hash = ? WHERE id = ?', [PasswordService::hash($password), $userId]);
        }

        if ($previousToken !== null) {
            SessionService::revokeToken($previousToken, 'replaced');
        }

        $token = SessionService::create($userId, $channel, $request);
        Database::execute('UPDATE users SET last_login_at = ? WHERE id = ?', [Clock::now(), $userId]);
        RateLimiter::clear('login_identity', $idKey);
        LoginLogService::record(
            $userId,
            $identifier,
            $channel,
            $channel === 'telegram' ? 'telegram_login' : 'login_success',
            null,
            $request
        );

        return [
            'token' => $token,
            'user'  => Principal::load($userId) ?? throw HttpException::unauthorized(),
            'csrf'  => SessionService::csrfFor($token),
        ];
    }

    public static function logout(string $token): void
    {
        SessionService::revokeToken($token, 'logout');
        LoginLogService::record(Context::userId(), null, Context::channel() ?? 'web', 'logout', null, Context::$request);
    }

    /**
     * Joriy foydalanuvchi parolini o‘zgartiradi. Boshqa sessiyalar bekor qilinadi.
     *
     * @throws HttpException 422 (joriy parol noto‘g‘ri yoki yangi parol siyosatga mos emas)
     */
    public static function changePassword(int $userId, string $currentPassword, string $newPassword, string $currentToken): void
    {
        $row = Database::fetchOne('SELECT username, password_hash FROM users WHERE id = ?', [$userId]);
        if ($row === null) {
            throw HttpException::unauthorized();
        }
        if ($row['password_hash'] === null || !PasswordService::verify($currentPassword, (string) $row['password_hash'])) {
            throw HttpException::unprocessable(['current_password' => 'Joriy parol noto‘g‘ri.']);
        }
        if (PasswordService::verify($newPassword, (string) $row['password_hash'])) {
            throw HttpException::unprocessable(['new_password' => 'Yangi parol eski paroldan farq qilishi kerak.']);
        }
        PasswordService::assertPolicy($newPassword, (string) $row['username']);

        Database::transaction(static function () use ($userId, $newPassword, $currentToken): void {
            Database::execute(
                'UPDATE users SET password_hash = ?, must_change_password = 0, updated_at = ? WHERE id = ?',
                [PasswordService::hash($newPassword), Clock::now(), $userId]
            );
            SessionService::revokeAllForUser($userId, Crypto::sha256($currentToken), 'password_changed');
            AuditService::log('user.password_changed', 'user', $userId);
        });
    }

    public static function cookieFor(string $token, string $channel): string
    {
        return Cookie::session($token, SessionService::ttlSeconds(), $channel, (bool) Config::get('security.cookie_secure', true));
    }
}
