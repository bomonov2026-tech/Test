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
}
