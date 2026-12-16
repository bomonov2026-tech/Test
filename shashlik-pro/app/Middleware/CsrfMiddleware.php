<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Config;
use App\Core\Context;
use App\Core\Cookie;
use App\Core\HttpException;
use App\Core\Request;
use App\Services\SessionService;

/**
 * CSRF himoyasi (xavfli metodlar: POST, PUT, PATCH, DELETE).
 *  1. Origin sarlavhasi bo‘lsa — app.base_url bilan mos kelishi shart.
 *  2. Sessiya bo‘lsa — X-CSRF-Token sessiyaga bog‘langan HMAC bilan teng bo‘lishi shart.
 */
final class CsrfMiddleware
{
    public static function verify(Request $request, bool $authenticated): void
    {
        $origin = $request->header('origin');
        if ($origin !== null && !self::sameOrigin($origin, $request)) {
            throw HttpException::forbidden('So‘rov manbasi ruxsat etilmagan.', 'CSRF_ORIGIN_MISMATCH');
        }

        if (!$authenticated) {
            return;
        }

        $sent = $request->header('x-csrf-token');
        $token = $request->cookie(Cookie::SESSION);
        if ($sent === null || $token === null || !hash_equals(SessionService::csrfFor($token), $sent)) {
            throw HttpException::forbidden('CSRF tokeni noto‘g‘ri yoki eskirgan. Sahifani yangilang.', 'CSRF_TOKEN_INVALID');
        }
    }

    private static function sameOrigin(string $origin, Request $request): bool
    {
        $expected = (string) Config::get('app.base_url', '');
        if ($expected === '') {
            $host = $request->header('host') ?? '';
            $expected = ($request->secure ? 'https' : 'http') . '://' . $host;
        }
        $a = parse_url($origin);
        $b = parse_url($expected);
        if (!is_array($a) || !is_array($b)) {
            return false;
        }
        return strtolower((string) ($a['scheme'] ?? '')) === strtolower((string) ($b['scheme'] ?? ''))
            && strtolower((string) ($a['host'] ?? '')) === strtolower((string) ($b['host'] ?? ''))
            && (int) ($a['port'] ?? 0) === (int) ($b['port'] ?? 0);
    }
}
