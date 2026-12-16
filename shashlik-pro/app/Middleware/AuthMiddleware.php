<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Context;
use App\Core\Cookie;
use App\Core\HttpException;
use App\Core\Request;
use App\Services\SessionService;

/**
 * Sessiya cookie’sini tekshiradi va Context::$user ni to‘ldiradi.
 */
final class AuthMiddleware
{
    /**
     * @throws HttpException 401 — sessiya yo‘q/yaroqsiz; 403 — parolni almashtirish talab qilinadi
     */
    public static function authenticate(Request $request, bool $allowMustChangePassword = false): void
    {
        $token = $request->cookie(Cookie::SESSION);
        if ($token === null || preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            throw HttpException::unauthorized();
        }

        $resolved = SessionService::resolve($token, $request);
        if ($resolved === null) {
            throw HttpException::unauthorized('Sessiya tugagan. Qayta kiring.', 'SESSION_EXPIRED');
        }

        Context::$user = $resolved['user'];
        Context::$session = $resolved['session'];

        if (!$allowMustChangePassword && Context::$user['must_change_password']) {
            throw new HttpException(403, 'Davom etishdan oldin parolni almashtiring.', 'PASSWORD_CHANGE_REQUIRED');
        }
    }

    /** Sahifalar uchun: sessiya bo‘lsa true, bo‘lmasa false (istisno tashlamaydi). */
    public static function optional(Request $request): bool
    {
        try {
            self::authenticate($request, true);
            return true;
        } catch (HttpException) {
            return false;
        }
    }
}
