<?php
declare(strict_types=1);

namespace Somsa\Auth;

use Somsa\Core\Config;
use Somsa\Core\HttpException;

/**
 * Telegram Web App initData tekshiruvi (rasmiy algoritm):
 *   secret_key     = HMAC_SHA256(key="WebAppData", data=bot_token)
 *   data_check     = barcha maydonlar (hash dan tashqari), kalit bo'yicha saralangan, "k=v" "\n" bilan
 *   computed_hash  = HMAC_SHA256(key=secret_key, data=data_check)
 * https://core.telegram.org/bots/webapps#validating-data-received-via-the-mini-app
 */
final class TelegramAuth
{
    /** @return array{id:int|string,first_name?:string,last_name?:string,username?:string,language_code?:string} */
    public static function verify(string $initData, bool $checkFreshness = true): array
    {
        if (trim($initData) === '') {
            throw new HttpException(401, 'Bu ilova faqat Telegram Web App ichida ishlaydi.', 'not_telegram');
        }

        $botToken = (string) Config::get('telegram.bot_token', '');
        if ($botToken === '' || str_starts_with($botToken, 'CHANGE_ME')) {
            throw new \RuntimeException('telegram.bot_token sozlanmagan.');
        }

        $fields = [];
        foreach (explode('&', $initData) as $pair) {
            if ($pair === '') {
                continue;
            }
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $fields[urldecode($key)] = urldecode($value);
        }

        $receivedHash = $fields['hash'] ?? null;
        unset($fields['hash']);
        if (!is_string($receivedHash) || !preg_match('/^[a-f0-9]{64}$/', $receivedHash)) {
            throw new HttpException(401, 'Telegram ma’lumoti noto‘g‘ri.', 'invalid_init_data');
        }

        ksort($fields, SORT_STRING);
        $lines = [];
        foreach ($fields as $key => $value) {
            $lines[] = $key . '=' . $value;
        }
        $dataCheckString = implode("\n", $lines);

        $secretKey = hash_hmac('sha256', $botToken, 'WebAppData', true);
        $computedHash = hash_hmac('sha256', $dataCheckString, $secretKey);

        if (!hash_equals($computedHash, $receivedHash)) {
            throw new HttpException(401, 'Telegram imzosi tasdiqlanmadi.', 'invalid_signature');
        }

        if ($checkFreshness) {
            $maxAge = (int) Config::get('app.initdata_max_age', 86400);
            $authDate = (int) ($fields['auth_date'] ?? 0);
            if ($authDate <= 0 || time() - $authDate > $maxAge) {
                throw new HttpException(401, 'Telegram sessiyasi eskirgan. Ilovani qayta oching.', 'stale_init_data');
            }
        }

        $user = json_decode($fields['user'] ?? '', true);
        if (!is_array($user) || !isset($user['id']) || !is_numeric($user['id'])) {
            throw new HttpException(401, 'Telegram foydalanuvchisi aniqlanmadi.', 'invalid_init_data');
        }

        $user['id'] = (int) $user['id'];
        return $user;
    }
}
