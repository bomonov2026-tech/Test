<?php
declare(strict_types=1);

namespace Somsa\Services;

use Somsa\Core\Config;
use Somsa\Core\Logger;

/** Telegram Bot API: sendPhoto. Bot tokeni faqat serverda; xatolik matnidan tozalanadi. */
final class TelegramService
{
    /** @return array{message_id:int,chat_id:string} */
    public static function sendPhoto(string $photoPath, string $caption): array
    {
        $token = (string) Config::get('telegram.bot_token', '');
        $chatId = (string) Config::get('telegram.channel_id', '');
        if ($token === '' || str_starts_with($token, 'CHANGE_ME') || $chatId === '' || str_starts_with($chatId, '@CHANGE_ME')) {
            throw new \RuntimeException('Telegram bot tokeni yoki kanal ID si sozlanmagan.');
        }
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('PHP cURL kengaytmasi o‘rnatilmagan.');
        }

        $ch = curl_init('https://api.telegram.org/bot' . $token . '/sendPhoto');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => [
                'chat_id' => $chatId,
                'caption' => mb_substr($caption, 0, 1000, 'UTF-8'),
                'photo' => new \CURLFile($photoPath, 'image/png', 'somsa-hisobot.png'),
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($body === false) {
            throw new \RuntimeException('Telegram ulanish xatosi: ' . str_replace($token, '***', $error));
        }

        $json = json_decode((string) $body, true);
        if (!is_array($json) || !($json['ok'] ?? false)) {
            $description = is_array($json) ? (string) ($json['description'] ?? 'noma‘lum xato') : 'javob o‘qilmadi';
            Logger::error('Telegram sendPhoto rad etdi', ['http_status' => $status, 'description' => $description]);
            throw new \RuntimeException('Telegram xatosi: ' . str_replace($token, '***', $description));
        }

        return [
            'message_id' => (int) $json['result']['message_id'],
            'chat_id' => $chatId,
        ];
    }

    /** Bot API ga JSON so'rov. Natija "result" qismini qaytaradi. */
    public static function call(string $method, array $params): mixed
    {
        $token = (string) Config::get('telegram.bot_token', '');
        if ($token === '' || str_starts_with($token, 'CHANGE_ME')) {
            throw new \RuntimeException('Telegram bot tokeni sozlanmagan.');
        }
        $ch = curl_init('https://api.telegram.org/bot' . $token . '/' . $method);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            throw new \RuntimeException('Telegram ulanish xatosi: ' . str_replace($token, '***', $error));
        }
        $json = json_decode((string) $body, true);
        if (!is_array($json) || !($json['ok'] ?? false)) {
            $description = is_array($json) ? (string) ($json['description'] ?? 'noma‘lum xato') : 'javob o‘qilmadi';
            Logger::error('Telegram ' . $method . ' rad etdi', ['description' => $description]);
            throw new \RuntimeException('Telegram xatosi: ' . str_replace($token, '***', $description));
        }
        return $json['result'] ?? null;
    }

    /** Shaxsiy chatga matn yuborish. $markup — inline_keyboard va boshqalar. */
    public static function sendMessage(string $chatId, string $text, ?array $markup = null): void
    {
        $params = ['chat_id' => $chatId, 'text' => $text];
        if ($markup !== null) {
            $params['reply_markup'] = $markup;
        }
        self::call('sendMessage', $params);
    }
}
