<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Context;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;

/**
 * Telegram Mini App `initData` ni rasmiy algoritm bo‘yicha tekshiradi.
 * https://core.telegram.org/bots/webapps#validating-data-received-via-the-mini-app
 *
 * 1. Har bir key=value (URL-decode) juftligi; `hash` olib tashlanadi.
 * 2. Kalitlar alifbo tartibida, "key=value" ko‘rinishida "\n" bilan birlashtiriladi.
 * 3. secret = HMAC_SHA256(data = bot_token, key = "WebAppData")   (xom bayt)
 * 4. expected = HEX(HMAC_SHA256(data = data_check_string, key = secret))
 * 5. hash_equals(expected, hash) va auth_date muddati.
 */
final class TelegramAuthService
{
    public const MAX_INIT_DATA_BYTES = 4096;

    /**
     * Sof funksiya (tashqi holatsiz) — testlar uchun.
     *
     * @return array{id: int, username: ?string, first_name: ?string}
     * @throws HttpException 401
     */
    public static function verify(string $initData, string $botToken, int $maxAgeSeconds, int $now): array
    {
        if ($initData === '' || strlen($initData) > self::MAX_INIT_DATA_BYTES) {
            throw HttpException::unauthorized('Telegram ma’lumoti noto‘g‘ri.', 'INVALID_INIT_DATA');
        }

        $params = [];
        foreach (explode('&', $initData) as $pair) {
            if ($pair === '') {
                continue;
            }
            [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
            $params[urldecode($k)] = urldecode($v);
        }

        $hash = $params['hash'] ?? null;
        unset($params['hash']);
        if (!is_string($hash) || $hash === '' || $botToken === '') {
            throw HttpException::unauthorized('Telegram ma’lumoti noto‘g‘ri.', 'INVALID_INIT_DATA');
        }

        ksort($params, SORT_STRING);
        $pairs = [];
        foreach ($params as $k => $v) {
            $pairs[] = $k . '=' . $v;
        }
        $dataCheckString = implode("\n", $pairs);

        $secret = hash_hmac('sha256', $botToken, 'WebAppData', true);
        $expected = hash_hmac('sha256', $dataCheckString, $secret);
        if (!hash_equals($expected, strtolower($hash))) {
            throw HttpException::unauthorized('Telegram imzosi noto‘g‘ri.', 'INVALID_INIT_DATA');
        }

        $authDate = (int) ($params['auth_date'] ?? 0);
        if ($authDate <= 0 || $authDate - $now > 60) {
            throw HttpException::unauthorized('Telegram ma’lumoti noto‘g‘ri.', 'INVALID_INIT_DATA');
        }
        if ($now - $authDate > $maxAgeSeconds) {
            throw HttpException::unauthorized('Telegram sessiyasi eskirgan. Mini Appni qayta oching.', 'INIT_DATA_EXPIRED');
        }

        $user = json_decode((string) ($params['user'] ?? ''), true);
        if (!is_array($user) || !isset($user['id']) || !is_int($user['id']) || $user['id'] <= 0) {
            throw HttpException::unauthorized('Telegram foydalanuvchisi aniqlanmadi.', 'INVALID_INIT_DATA');
        }

        return [
            'id'         => $user['id'],
            'username'   => isset($user['username']) ? (string) $user['username'] : null,
            'first_name' => isset($user['first_name']) ? (string) $user['first_name'] : null,
        ];
    }

    /**
     * initData → server sessiyasi. Faqat tizimda ulangan va faol foydalanuvchi o‘tadi.
     *
     * @return array{token: string, user: array, csrf: string}
     */
    public static function authenticate(string $initData, Request $request, ?string $previousToken = null): array
    {
        $botToken = (string) Config::get('telegram.bot_token', '');
        if ($botToken === '') {
            throw new HttpException(503, 'Telegram bot sozlanmagan.', 'TELEGRAM_NOT_CONFIGURED');
        }

        $tg = self::verify(
            $initData,
            $botToken,
            (int) Config::get('telegram.auth_max_age_seconds', 3600),
            Clock::timestamp()
        );

        $user = Database::fetchOne('SELECT id, is_active FROM users WHERE telegram_id = ?', [$tg['id']]);
        if ($user === null) {
            LoginLogService::record(null, null, 'telegram', 'telegram_denied', 'not_linked', $request);
            throw new HttpException(403, 'Bu Telegram hisob tizimga ulanmagan. Administratorga murojaat qiling.', 'TELEGRAM_NOT_LINKED');
        }
        $userId = (int) $user['id'];
        if (!(bool) $user['is_active']) {
            LoginLogService::record($userId, null, 'telegram', 'telegram_denied', 'inactive', $request);
            throw new HttpException(403, 'Hisob faol emas.', 'ACCOUNT_INACTIVE');
        }

        if ($previousToken !== null) {
            SessionService::revokeToken($previousToken, 'replaced');
        }
        $token = SessionService::create($userId, 'telegram', $request);
        Database::execute('UPDATE users SET last_login_at = ? WHERE id = ?', [Clock::now(), $userId]);
        LoginLogService::record($userId, null, 'telegram', 'telegram_login', null, $request);

        return [
            'token' => $token,
            'user'  => Principal::load($userId) ?? throw HttpException::unauthorized(),
            'csrf'  => SessionService::csrfFor($token),
        ];
    }
}
