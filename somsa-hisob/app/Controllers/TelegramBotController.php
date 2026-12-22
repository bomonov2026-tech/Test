<?php
declare(strict_types=1);

namespace Somsa\Controllers;

use Somsa\Core\Config;
use Somsa\Core\Context;
use Somsa\Core\HttpException;
use Somsa\Core\Logger;
use Somsa\Core\Request;
use Somsa\Core\Response;
use Somsa\Services\TelegramService;

/**
 * Telegram bot webhook. Telegram yuborgan xabarlarni qabul qiladi.
 * Himoya: setWebhook da secret_token = sha256(bot_token); so'rovda shu sarlavha bo'lishi shart.
 */
final class TelegramBotController
{
    public function webhook(Request $req, Context $ctx, array $p): Response
    {
        $expected = hash('sha256', (string) Config::get('telegram.bot_token', ''));
        $given = (string) $req->header('x-telegram-bot-api-secret-token');
        if ($given === '' || !hash_equals($expected, $given)) {
            throw new HttpException(403, 'Ruxsat yo‘q.', 'forbidden');
        }

        $message = $req->body()['message'] ?? null;
        $text = is_array($message) ? trim((string) ($message['text'] ?? '')) : '';
        $isPrivate = is_array($message) && (($message['chat']['type'] ?? '') === 'private');

        if ($isPrivate && str_starts_with($text, '/start')) {
            $appUrl = rtrim((string) Config::get('app.url', ''), '/') . '/';
            try {
                TelegramService::sendMessage(
                    (string) $message['chat']['id'],
                    "SOMSA HISOB — ishlab chiqarish va buxgalteriya paneli.\nPanelni ochish uchun tugmani bosing.",
                    ['inline_keyboard' => [[['text' => 'Panelni ochish', 'web_app' => ['url' => $appUrl]]]]]
                );
            } catch (\Throwable $e) {
                // Telegram qayta yubormasligi uchun 200 qaytaramiz; xato logda.
                Logger::error('Webhook javobi yuborilmadi', ['message' => $e->getMessage()]);
            }
        }

        return Response::ok(['ok' => true]);
    }
}
