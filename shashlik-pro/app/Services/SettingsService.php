<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Context;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Validator;

/**
 * Biznes sozlamalari (settings jadvali) va Telegram sozlamalari (telegram_settings, yagona qator).
 * Bot tokeni bu yerda saqlanmaydi va javobda qaytarilmaydi — faqat mavjudligi (bool).
 */
final class SettingsService
{
    private const BUSINESS_KEYS = ['business.name', 'business.address', 'business.phone'];

    public static function get(): array
    {
        $business = [
            'name'    => '',
            'address' => '',
            'phone'   => '',
        ];
        foreach (Database::fetchAll('SELECT k, v FROM settings WHERE k IN (?, ?, ?)', self::BUSINESS_KEYS) as $row) {
            $key = substr((string) $row['k'], strlen('business.'));
            $business[$key] = (string) ($row['v'] ?? '');
        }

        $tg = self::telegramRow();
        return [
            'business' => $business,
            'telegram' => [
                'bot_username'          => $tg['bot_username'],
                'mini_app_url'          => $tg['mini_app_url'],
                'report_chat_id'        => $tg['report_chat_id'],
                'notifications_enabled' => (bool) $tg['notifications_enabled'],
                // Token faqat mavjudligi: qiymat hech qachon chiqmaydi.
                'bot_token_configured'  => (string) Config::get('telegram.bot_token', '') !== '',
            ],
        ];
    }

    /**
     * @param array{business?: array, telegram?: array} $input
     */
    public static function update(array $input): array
    {
        $business = Validator::validatePresent($input['business'] ?? [], [
            'name'    => 'nullable|string|max:150',
            'address' => 'nullable|string|max:255',
            'phone'   => 'nullable|phone',
        ]);
        $telegramInput = $input['telegram'] ?? [];
        $telegram = self::validateTelegram($telegramInput);

        $current = self::get();
        $old = ['business' => $current['business'], 'telegram' => self::telegramSubset($current['telegram'])];
        $newBusiness = array_merge($current['business'], array_filter(
            $business,
            static fn ($v, $k) => array_key_exists($k, $business),
            ARRAY_FILTER_USE_BOTH
        ));
        $new = [
            'business' => $newBusiness,
            'telegram' => array_merge(self::telegramSubset($current['telegram']), $telegram),
        ];

        Database::transaction(static function () use ($old, $new, $business, $telegram): void {
            $now = Clock::now();
            $actor = Context::userId();
            foreach ($business as $field => $value) {
                Database::execute(
                    'INSERT INTO settings (k, v, updated_at, updated_by) VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE v = VALUES(v), updated_at = VALUES(updated_at), updated_by = VALUES(updated_by)',
                    ["business.{$field}", $value, $now, $actor]
                );
            }
            if ($telegram !== []) {
                Database::execute(
                    'UPDATE telegram_settings SET bot_username = ?, mini_app_url = ?, report_chat_id = ?,
                            notifications_enabled = ?, updated_at = ?, updated_by = ?
                      WHERE id = 1',
                    [
                        $new['telegram']['bot_username'],
                        $new['telegram']['mini_app_url'],
                        $new['telegram']['report_chat_id'],
                        (int) $new['telegram']['notifications_enabled'],
                        $now,
                        $actor,
                    ]
                );
            }
            AuditService::log('settings.updated', 'settings', 'system', $old, $new);
        });

        return self::get();
    }

    /** @return array{bot_username: ?string, mini_app_url: ?string, report_chat_id: ?string, notifications_enabled: bool} */
    private static function validateTelegram(array $input): array
    {
        $data = Validator::validatePresent($input, [
            'bot_username'          => 'nullable|string|max:33',
            'mini_app_url'          => 'nullable|string|max:255',
            'report_chat_id'        => 'nullable|string|max:64',
            'notifications_enabled' => 'nullable|bool',
        ]);
        $out = [];
        if (array_key_exists('bot_username', $data)) {
            $username = $data['bot_username'] === null ? null : ltrim((string) $data['bot_username'], '@');
            if ($username !== null && preg_match('/^[A-Za-z][A-Za-z0-9_]{4,31}$/', $username) !== 1) {
                throw HttpException::unprocessable(['bot_username' => 'Bot username 5–32 belgi: lotin harf, raqam, pastki chiziq.']);
            }
            $out['bot_username'] = $username;
        }
        if (array_key_exists('mini_app_url', $data)) {
            $url = $data['mini_app_url'];
            if ($url !== null) {
                $parts = parse_url((string) $url);
                if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
                    throw HttpException::unprocessable(['mini_app_url' => 'Mini App manzili https:// bilan boshlanishi kerak.']);
                }
            }
            $out['mini_app_url'] = $url;
        }
        if (array_key_exists('report_chat_id', $data)) {
            $chat = $data['report_chat_id'];
            if ($chat !== null && preg_match('/^(-?\d{5,20}|@[A-Za-z][A-Za-z0-9_]{4,31})$/', (string) $chat) !== 1) {
                throw HttpException::unprocessable(['report_chat_id' => 'Kanal ID (-100…) yoki @kanal_username kiriting.']);
            }
            $out['report_chat_id'] = $chat;
        }
        if (array_key_exists('notifications_enabled', $data)) {
            $out['notifications_enabled'] = (bool) $data['notifications_enabled'];
        }
        return $out;
    }

    /** @return array{bot_username: ?string, mini_app_url: ?string, report_chat_id: ?string, notifications_enabled: int} */
    private static function telegramRow(): array
    {
        $row = Database::fetchOne('SELECT bot_username, mini_app_url, report_chat_id, notifications_enabled FROM telegram_settings WHERE id = 1');
        if ($row === null) {
            return ['bot_username' => null, 'mini_app_url' => null, 'report_chat_id' => null, 'notifications_enabled' => 0];
        }
        return $row;
    }

    private static function telegramSubset(array $telegram): array
    {
        return [
            'bot_username'          => $telegram['bot_username'],
            'mini_app_url'          => $telegram['mini_app_url'],
            'report_chat_id'        => $telegram['report_chat_id'],
            'notifications_enabled' => $telegram['notifications_enabled'],
        ];
    }
}
