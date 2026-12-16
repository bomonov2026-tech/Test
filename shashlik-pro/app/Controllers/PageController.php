<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Middleware\AuthMiddleware;

/**
 * HTML sahifalar: web admin shell, kirish, parolni tiklash, Telegram Mini App.
 * Ma’lumotlar JS orqali /api dan keladi — sahifalar faqat qobiq.
 */
final class PageController
{
    public function app(Request $request): Response
    {
        if (!AuthMiddleware::optional($request)) {
            return Response::redirect(View::basePath() . '/login');
        }
        return Response::html(View::page('app', 'web', 'SHASHLIK PRO', [
            'scripts' => ['core.js', 'pages.js', 'app.js'],
        ]));
    }

    public function login(Request $request): Response
    {
        if (AuthMiddleware::optional($request)) {
            return Response::redirect(View::basePath() . '/');
        }
        return Response::html(View::page('login', 'web', 'Kirish — SHASHLIK PRO', [
            'scripts' => ['core.js', 'auth.js'],
        ]));
    }

    public function reset(Request $request): Response
    {
        $token = (string) ($request->query['token'] ?? '');
        return Response::html(View::page('reset', 'web', 'Parolni tiklash — SHASHLIK PRO', [
            'token'   => $token,
            'scripts' => ['core.js', 'auth.js'],
        ]));
    }

    /** Telegram Mini App: Telegram ichida ochiladi; autentifikatsiya JS da initData bilan. */
    public function telegram(Request $request): Response
    {
        return Response::html(View::page('app', 'tg', 'SHASHLIK PRO', [
            'scripts' => ['core.js', 'pages.js', 'app.js'],
        ]));
    }
}
