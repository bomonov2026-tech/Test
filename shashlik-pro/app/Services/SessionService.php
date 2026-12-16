<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\Request;

/**
 * Server tomonidagi sessiyalar. DB da faqat token xeshi (SHA-256) saqlanadi.
 * CSRF tokeni saqlanmaydi: HMAC(app_key, "csrf|" . sha256(token)).
 */
final class SessionService
{
    /** Bo‘sh turish bo‘yicha “last_seen” ni yangilash oralig‘i (soniya). */
    private const TOUCH_INTERVAL = 60;

    public static function create(int $userId, string $channel, Request $request): string
    {
        $token = Crypto::token(32);
        $now = Clock::now();
        $expires = Clock::addMinutes((int) Config::get('security.session_ttl_minutes', 480));

        Database::execute(
            'INSERT INTO user_sessions (user_id, token_hash, channel, ip, user_agent, created_at, last_seen_at, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$userId, Crypto::sha256($token), $channel, $request->ip, $request->userAgent, $now, $now, $expires]
        );
        return $token;
    }

    /**
     * Cookie tokenini tekshiradi. Yaroqsiz bo‘lsa null.
     *
     * @return array{session: array{id: int, channel: string, token_hash: string}, user: array}|null
     */
    public static function resolve(string $token, Request $request): ?array
    {
        $hash = Crypto::sha256($token);
        $row = Database::fetchOne(
            'SELECT id, user_id, channel, token_hash, last_seen_at, expires_at
               FROM user_sessions
              WHERE token_hash = ? AND revoked_at IS NULL',
            [$hash]
        );
        if ($row === null) {
            return null;
        }

        $now = Clock::timestamp();
        if (Clock::parse((string) $row['expires_at']) <= $now) {
            self::revokeRow((int) $row['id'], 'expired');
            return null;
        }

        $idleSeconds = (int) Config::get('security.session_idle_minutes', 120) * 60;
        $lastSeen = Clock::parse((string) $row['last_seen_at']);
        if ($now - $lastSeen >= $idleSeconds) {
            self::revokeRow((int) $row['id'], 'idle');
            LoginLogService::record((int) $row['user_id'], null, (string) $row['channel'], 'session_expired', 'idle', $request);
            return null;
        }

        $user = Principal::load((int) $row['user_id']);
        if ($user === null) {
            self::revokeRow((int) $row['id'], 'inactive_user');
            return null;
        }

        if ($now - $lastSeen >= self::TOUCH_INTERVAL) {
            Database::execute('UPDATE user_sessions SET last_seen_at = ? WHERE id = ?', [Clock::now(), (int) $row['id']]);
        }

        return [
            'session' => [
                'id'         => (int) $row['id'],
                'channel'    => (string) $row['channel'],
                'token_hash' => (string) $row['token_hash'],
            ],
            'user' => $user,
        ];
    }

    public static function revokeToken(string $token, string $reason): void
    {
        Database::execute(
            'UPDATE user_sessions SET revoked_at = ?, revoke_reason = ? WHERE token_hash = ? AND revoked_at IS NULL',
            [Clock::now(), $reason, Crypto::sha256($token)]
        );
    }

    /**
     * Foydalanuvchining barcha sessiyalarini bekor qiladi (joriy sessiyadan tashqari, agar berilsa).
     */
    public static function revokeAllForUser(int $userId, ?string $exceptTokenHash, string $reason): int
    {
        $sql = 'UPDATE user_sessions SET revoked_at = ?, revoke_reason = ? WHERE user_id = ? AND revoked_at IS NULL';
        $params = [Clock::now(), $reason, $userId];
        if ($exceptTokenHash !== null) {
            $sql .= ' AND token_hash <> ?';
            $params[] = $exceptTokenHash;
        }
        return Database::execute($sql, $params);
    }

    public static function csrfFor(string $token): string
    {
        return Crypto::mac('csrf|' . Crypto::sha256($token));
    }

    public static function ttlSeconds(): int
    {
        return (int) Config::get('security.session_ttl_minutes', 480) * 60;
    }

    private static function revokeRow(int $id, string $reason): void
    {
        Database::execute(
            'UPDATE user_sessions SET revoked_at = ?, revoke_reason = ? WHERE id = ? AND revoked_at IS NULL',
            [Clock::now(), $reason, $id]
        );
    }
}
