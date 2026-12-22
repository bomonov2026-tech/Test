<?php
declare(strict_types=1);

namespace Somsa\Controllers;

use Somsa\Auth\AuthService;
use Somsa\Core\Context;
use Somsa\Core\Database;
use Somsa\Core\Request;
use Somsa\Core\Response;

final class AuthController
{
    public function login(Request $req, Context $ctx, array $p): Response
    {
        return Response::ok(AuthService::login($req));
    }

    public function logout(Request $req, Context $ctx, array $p): Response
    {
        AuthService::logout($ctx);
        return Response::ok(['ok' => true]);
    }

    public function me(Request $req, Context $ctx, array $p): Response
    {
        $settings = SettingsController::publicMap();
        return Response::ok(['user' => $ctx->user, 'settings' => $settings]);
    }
}
