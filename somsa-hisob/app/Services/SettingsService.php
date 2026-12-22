<?php
declare(strict_types=1);

namespace Somsa\Services;

use Somsa\Core\Database;

final class SettingsService
{
    public static function map(): array
    {
        $rows = Database::all('SELECT setting_key, setting_value FROM settings');
        $map = [];
        foreach ($rows as $r) {
            $map[$r['setting_key']] = $r['setting_value'];
        }
        return $map;
    }
}
