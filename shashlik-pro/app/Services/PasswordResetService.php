<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;

/**
 * Parolni tiklash: bir martalik, muddatli token (DB da faqat SHA-256 xeshi).
 * Manbalar: 'admin' (foydalanuvchi boshqaruvchisi havola yaratadi), 'self' (email orqali).
 */
final class PasswordResetService
{
    /**
     * Yangi token yaratadi. Shu foydalanuvchining eski ishlatilmagan tokenlari bekor bo‘ladi.
     */
    public static function issue(int $userId, string $source, ?int $requestedBy): string
    {
        $token = Crypto::token(32);
        $now = Clock::now();

        Database::transaction(static function () use ($userId, $token, $source, $requestedBy, $now): void {
            Database::execute(
                'UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL',
                [$now, $userId]
            );
            Database::execute(
                'INSERT INTO password_resets (user_id, token_hash, source, requested_by, expires_at, created_at)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [
                    $userId,
                    Crypto::sha256($token),
                    $source,
                    $requestedBy,
                    Clock::addMinutes((int) Config::get('security.password_reset_ttl_minutes', 60)),
                    $now,
                ]
            );
        });
        return $token;
    }

    public static function linkFor(string $token): string
    {
        return rtrim((string) Config::get('app.base_url', ''), '/') . '/reset?token=' . rawurlencode($token);
    }

    /**
     * “Parolni unutdim”. Javob har doim bir xil; email yuborish faqat mail yoqilgan bo‘lsa.
     */
    public static function forgot(string $identifier, Request $request): void
    {
        $identifier = trim($identifier);
        if ($identifier === '' || !MailService::enabled()) {
            return;
        }
        $key = mb_strtolower($identifier);
        $max = (int) Config::get('security.password_reset_max_requests', 3);
        try {
            RateLimiter::assertAllowed('password_reset', $key, $max, 15);
        } catch (HttpException) {
            return; // jim: foydalanuvchiga bir xil javob
        }
        RateLimiter::recordFailure('password_reset', $key);

        $user = Database::fetchOne(
            'SELECT id, username, full_name, email, is_active FROM users WHERE username = ? OR email = ? LIMIT 1',
            [$identifier, $identifier]
        );
        if ($user === null || !(bool) $user['is_active'] || empty($user['email'])) {
            return;
        }

        $token = self::issue((int) $user['id'], 'self', null);
        $link = self::linkFor($token);
        MailService::send(
            (string) $user['email'],
            'SHASHLIK PRO: parolni tiklash',
            "Assalomu alaykum, {$user['full_name']}.\n\nParolni tiklash havolasi (60 daqiqa amal qiladi):\n{$link}\n\n"
            . "Agar bu so‘rov siz bo‘lmasangiz, xabarni e’tiborsiz qoldiring."
        );
        LoginLogService::record((int) $user['id'], $identifier, 'web', 'password_reset', 'requested', $request);
    }

    /**
     * Tokenni ishlatib yangi parol o‘rnatadi. Barcha sessiyalar bekor qilinadi.
     *
     * @throws HttpException 400 (token yaroqsiz), 422 (parol siyosati)
     */
    public static function reset(string $token, string $newPassword, Request $request): void
    {
        $row = Database::fetchOne(
            'SELECT pr.id, pr.user_id, pr.expires_at, pr.used_at, u.username, u.is_active
               FROM password_resets pr
               JOIN users u ON u.id = pr.user_id
              WHERE pr.token_hash = ?',
            [Crypto::sha256($token)]
        );
        if ($row === null
            || $row['used_at'] !== null
            || Clock::parse((string) $row['expires_at']) <= Clock::timestamp()
            || !(bool) $row['is_active']
        ) {
            throw HttpException::badRequest('Havola yaroqsiz yoki muddati tugagan.', 'RESET_TOKEN_INVALID');
        }
        PasswordService::assertPolicy($newPassword, (string) $row['username']);

        $userId = (int) $row['user_id'];
        Database::transaction(static function () use ($row, $userId, $newPassword): void {
            // Atomik “ishlatildi” belgisi: boshqa so‘rov bir vaqtda ishlatsa, rowCount 0 bo‘ladi.
            $consumed = Database::execute(
                'UPDATE password_resets SET used_at = ? WHERE id = ? AND used_at IS NULL',
                [Clock::now(), (int) $row['id']]
            );
            if ($consumed !== 1) {
                throw HttpException::badRequest('Havola yaroqsiz yoki muddati tugagan.', 'RESET_TOKEN_INVALID');
            }
            Database::execute(
                'UPDATE users SET password_hash = ?, must_change_password = 0, updated_at = ? WHERE id = ?',
                [PasswordService::hash($newPassword), Clock::now(), $userId]
            );
            SessionService::revokeAllForUser($userId, null, 'password_reset');
            AuditService::log('user.password_reset_completed', 'user', $userId, null, null, $userId);
        });

        LoginLogService::record($userId, (string) $row['username'], 'web', 'password_reset', 'completed', $request);
    }
}
