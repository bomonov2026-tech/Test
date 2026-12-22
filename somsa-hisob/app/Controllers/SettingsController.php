<?php
declare(strict_types=1);

namespace Somsa\Controllers;

use Somsa\Core\Context;
use Somsa\Core\Database;
use Somsa\Core\Request;
use Somsa\Core\Response;
use Somsa\Core\Validator;
use Somsa\Services\AuditService;
use Somsa\Services\SettingsService;

final class SettingsController
{
    private const EDITABLE = ['company_name', 'currency', 'report_subtitle'];

    public function show(Request $req, Context $ctx, array $p): Response
    {
        return Response::ok(['settings' => self::publicMap()]);
    }

    public function update(Request $req, Context $ctx, array $p): Response
    {
        $before = self::publicMap();
        $changes = [];
        foreach (self::EDITABLE as $key) {
            if ($req->input($key) !== null) {
                $changes[$key] = Validator::string($req->input($key), $key, 1, 120);
            }
        }
        Database::tx(function () use ($changes): void {
            foreach ($changes as $key => $value) {
                Database::run(
                    'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
                    [$key, $value]
                );
            }
        });
        AuditService::log($ctx->userId(), 'settings.update', 'settings', null, array_intersect_key($before, $changes), $changes, $req);
        return Response::ok(['settings' => self::publicMap()]);
    }

    /** Maxfiy bo'lmagan sozlamalar (bot tokeni va DB parollari bu yerda HECH QACHON yo'q). */
    public static function publicMap(): array
    {
        $map = SettingsService::map();
        return [
            'company_name' => $map['company_name'] ?? 'SOMSA HISOB',
            'currency' => $map['currency'] ?? 'so‘m',
            'report_subtitle' => $map['report_subtitle'] ?? 'Kunlik hisobot',
        ];
    }
}
