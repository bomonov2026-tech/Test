<?php
declare(strict_types=1);

namespace Somsa\Services;

use Somsa\Core\Config;
use Somsa\Core\Database;
use Somsa\Core\HttpException;
use Somsa\Core\Logger;
use Somsa\Core\Request;
use Somsa\Core\Validator;

/**
 * Telegram kanalga kunlik hisobot. Faqat hisobchi tugmani bosganda ishlaydi (avtomatik yuborish YO'Q).
 * Shu sana allaqachon yuborilgan bo'lsa, confirm_resend=true bo'lmaguncha qayta yubormaydi.
 */
final class ReportDeliveryService
{
    public static function sendDaily(string $date, bool $confirmResend, Request $request, ?int $userId): array
    {
        $date = Validator::date($date, 'date');

        $previous = Database::one(
            "SELECT id, created_at FROM telegram_logs WHERE report_date = ? AND action = 'send_report' AND status = 'sent' ORDER BY id DESC LIMIT 1",
            [$date]
        );
        if ($previous !== null && !$confirmResend) {
            throw new HttpException(409,
                'Bu sananing hisoboti ' . $previous['created_at'] . ' da kanalga yuborilgan. Qayta yuborish uchun tasdiqlang.',
                'resend_confirmation_required', ['sent_at' => $previous['created_at']]);
        }

        $summary = ReportService::summary($date, $date);
        $settings = SettingsService::map();
        $company = (string) ($settings['company_name'] ?? 'SOMSA HISOB');
        $subtitle = (string) ($settings['report_subtitle'] ?? 'Kunlik hisobot');
        $currency = (string) ($settings['currency'] ?? 'so‘m');

        try {
            $png = ReportImageService::render($summary, $company, $subtitle, $currency);
        } catch (\Throwable $e) {
            Logger::error('Hisobot rasmi yaratilmadi', ['message' => $e->getMessage()]);
            self::logFailure($date, 'Rasm yaratishda xatolik', $userId, $previous !== null);
            throw new HttpException(500, 'Hisobot rasmini yaratib bo‘lmadi. Logni tekshiring.', 'image_failed');
        }

        $t = $summary['totals'];
        $caption = $company . ' — ' . (new \DateTimeImmutable($date))->format('d.m.Y') . "\n"
            . 'Ishlab chiqarildi: ' . $t['produced'] . ' dona · Sotildi: ' . $t['sold'] . " dona\n"
            . 'Tushum: ' . number_format($t['revenue'], 0, '.', ' ') . ' ' . $currency . "\n"
            . 'Sof foyda: ' . number_format($t['net_profit'], 0, '.', ' ') . ' ' . $currency;

        try {
            $sent = TelegramService::sendPhoto($png, $caption);
        } catch (\Throwable $e) {
            Logger::error('Telegram yuborish xatosi', ['date' => $date, 'message' => $e->getMessage()]);
            self::logFailure($date, $e->getMessage(), $userId, $previous !== null);
            throw new HttpException(502, 'Telegram kanalga yuborib bo‘lmadi: ' . $e->getMessage(), 'telegram_failed');
        } finally {
            if (is_file($png)) {
                @unlink($png);
            }
        }

        Database::run(
            "INSERT INTO telegram_logs (report_date, action, status, chat_id, telegram_message_id, image_bytes, confirmed_resend, user_id)
             VALUES (?, 'send_report', 'sent', ?, ?, ?, ?, ?)",
            [$date, $sent['chat_id'], $sent['message_id'], 0, $previous !== null && $confirmResend ? 1 : 0, $userId]
        );
        ReportService::saveDaily($date, $summary);
        AuditService::log($userId, 'telegram.send_report', 'daily_report', $date, null, ['message_id' => $sent['message_id']], $request);

        return ['message_id' => $sent['message_id'], 'sent_at' => date('Y-m-d H:i:s'), 'report_date' => $date];
    }

    private static function logFailure(string $date, string $message, ?int $userId, bool $confirmed): void
    {
        Database::run(
            "INSERT INTO telegram_logs (report_date, action, status, chat_id, confirmed_resend, error_message, user_id)
             VALUES (?, 'send_report', 'failed', ?, ?, ?, ?)",
            [$date, (string) Config::get('telegram.channel_id', ''), $confirmed ? 1 : 0, mb_substr($message, 0, 500, 'UTF-8'), $userId]
        );
    }
}
