<?php
declare(strict_types=1);

namespace App\Database\Seeders;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Database;

/**
 * Standart sozlamalar. Mavjud qiymatlarni o‘chirmaydi (INSERT IGNORE).
 */
final class SettingsSeeder
{
    public static function run(): void
    {
        $now = Clock::now();
        Database::execute(
            'INSERT IGNORE INTO settings (k, v, updated_at, updated_by) VALUES (?, ?, ?, NULL), (?, ?, ?, NULL), (?, ?, ?, NULL)',
            [
                'business.name', 'SHASHLIK PRO', $now,
                'business.address', '', $now,
                'business.phone', '', $now,
            ]
        );
        Database::execute(
            'INSERT IGNORE INTO telegram_settings (id, bot_username, mini_app_url, report_chat_id, notifications_enabled, updated_at, updated_by)
             VALUES (1, ?, ?, NULL, 0, ?, NULL)',
            [
                ltrim((string) Config::get('telegram.bot_username', ''), '@') ?: null,
                (string) Config::get('app.base_url', '') !== '' ? rtrim((string) Config::get('app.base_url'), '/') . '/tg' : null,
                $now,
            ]
        );
    }
}
