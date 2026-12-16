<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Logger;

/**
 * Oddiy matnli email (hosting mail() funksiyasi). Yoqilmagan bo‘lsa hech narsa qilmaydi.
 */
final class MailService
{
    public static function enabled(): bool
    {
        return (bool) Config::get('mail.enabled', false);
    }

    public static function send(string $to, string $subject, string $body): bool
    {
        if (!self::enabled()) {
            return false;
        }
        $fromAddress = (string) Config::get('mail.from', 'no-reply@localhost');
        $fromName = (string) Config::get('mail.from_name', 'SHASHLIK PRO');
        $headers = implode("\r\n", [
            'From: =?UTF-8?B?' . base64_encode($fromName) . '?= <' . $fromAddress . '>',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            'MIME-Version: 1.0',
        ]);
        $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
        if (!$ok) {
            Logger::warning('Email yuborilmadi (mail()).');
        }
        return $ok;
    }
}
