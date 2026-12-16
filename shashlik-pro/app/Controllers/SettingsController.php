<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\SettingsService;

final class SettingsController
{
    public function show(Request $request): Response
    {
        return Response::json(SettingsService::get());
    }

    public function update(Request $request): Response
    {
        $data = Validator::validate($request->json(), [
            'business' => 'nullable|array',
            'telegram' => 'nullable|array',
        ]);
        return Response::json(SettingsService::update([
            'business' => $data['business'] ?? [],
            'telegram' => $data['telegram'] ?? [],
        ]));
    }
}
