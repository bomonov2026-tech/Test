<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Context;
use App\Core\Cookie;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuthService;
use App\Services\PasswordResetService;
use App\Services\SessionService;
use App\Services\TelegramAuthService;

final class AuthController
{
    public function login(Request $request): Response
    {
        $input = $request->json();
        $data = Validator::validate($input, ['identifier' => 'required|string|max:190']);
        $password = $input['password'] ?? null;
        if (!is_string($password) || $password === '' || strlen($password) > 1024) {
            throw HttpException::unprocessable(['password' => 'Parol kiritilishi kerak.']);
        }

        $result = AuthService::login(
            (string) $data['identifier'],
            $password,
            $request,
            'web',
            $request->cookie(Cookie::SESSION)
        );

        return Response::json([
            'user'       => $result['user'],
            'csrf_token' => $result['csrf'],
            'channel'    => 'web',
        ])->withCookie(AuthService::cookieFor($result['token'], 'web'));
    }

    /** Telegram Mini App: initData serverda tekshiriladi, sessiya telegram kanali bilan yaratiladi. */
    public function telegram(Request $request): Response
    {
        $input = $request->json();
        $data = Validator::validate($input, ['init_data' => 'required|string|max:4096']);

        $result = TelegramAuthService::authenticate(
            (string) $data['init_data'],
            $request,
            $request->cookie(Cookie::SESSION)
        );

        return Response::json([
            'user'       => $result['user'],
            'csrf_token' => $result['csrf'],
            'channel'    => 'telegram',
        ])->withCookie(AuthService::cookieFor($result['token'], 'telegram'));
    }

    public function logout(Request $request): Response
    {
        $token = (string) $request->cookie(Cookie::SESSION);
        if ($token !== '') {
            AuthService::logout($token);
        }
        return Response::json(['message' => 'Tizimdan chiqildi.'])
            ->withCookie(Cookie::forget((bool) \App\Core\Config::get('security.cookie_secure', true)));
    }

    public function me(Request $request): Response
    {
        $token = (string) $request->cookie(Cookie::SESSION);
        return Response::json([
            'user'       => Context::$user,
            'channel'    => Context::channel(),
            'csrf_token' => SessionService::csrfFor($token),
        ]);
    }

    public function forgot(Request $request): Response
    {
        $data = Validator::validate($request->json(), ['identifier' => 'required|string|max:190']);
        PasswordResetService::forgot((string) $data['identifier'], $request);
        // Javob har doim bir xil — hisob mavjudligini oshkor qilmaydi.
        return Response::json(['message' => 'Agar hisob mavjud bo‘lsa, tiklash havolasi yuboriladi.']);
    }

    public function resetPassword(Request $request): Response
    {
        $input = $request->json();
        $data = Validator::validate($input, ['token' => 'required|string|max:200']);
        $password = $input['password'] ?? null;
        if (!is_string($password) || $password === '') {
            throw HttpException::unprocessable(['password' => 'Yangi parol kiritilishi kerak.']);
        }
        PasswordResetService::reset((string) $data['token'], $password, $request);
        return Response::json(['message' => 'Parol yangilandi. Endi tizimga kiring.']);
    }

    public function changePassword(Request $request): Response
    {
        $input = $request->json();
        $current = $input['current_password'] ?? null;
        $new = $input['new_password'] ?? null;
        if (!is_string($current) || $current === '') {
            throw HttpException::unprocessable(['current_password' => 'Joriy parol kiritilishi kerak.']);
        }
        if (!is_string($new) || $new === '') {
            throw HttpException::unprocessable(['new_password' => 'Yangi parol kiritilishi kerak.']);
        }

        AuthService::changePassword(
            (int) Context::userId(),
            $current,
            $new,
            (string) $request->cookie(Cookie::SESSION)
        );
        return Response::json(['message' => 'Parol yangilandi.']);
    }
}
