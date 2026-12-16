<?php
declare(strict_types=1);

namespace App\Core;

use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\PermissionMiddleware;
use LogicException;
use Throwable;

/**
 * Marshrutlash va so‘rov quvuri: auth → csrf → permission → kontroller.
 *
 * Marshrut parametrlari: ['auth' => bool, 'perm' => ?string, 'allow_must_change' => bool]
 * Standart: auth = true (API uchun). Sahifalar auth=false qilib, o‘zi tekshiradi.
 */
final class Router
{
    /** @var list<array{method: string, path: string, regex: string, handler: array{0: class-string, 1: string}, auth: bool, perm: ?string, allow_must_change: bool}> */
    private array $routes = [];

    /** @param array{auth?: bool, perm?: ?string, allow_must_change?: bool} $options */
    public function add(string $method, string $path, array $handler, array $options = []): void
    {
        $this->routes[] = [
            'method'             => strtoupper($method),
            'path'               => $path,
            'regex'              => self::compile($path),
            'handler'            => $handler,
            'auth'               => $options['auth'] ?? true,
            'perm'               => $options['perm'] ?? null,
            'allow_must_change'  => $options['allow_must_change'] ?? false,
        ];
    }

    public function get(string $path, array $handler, array $options = []): void
    {
        $this->add('GET', $path, $handler, $options);
    }

    public function post(string $path, array $handler, array $options = []): void
    {
        $this->add('POST', $path, $handler, $options);
    }

    public function put(string $path, array $handler, array $options = []): void
    {
        $this->add('PUT', $path, $handler, $options);
    }

    public function patch(string $path, array $handler, array $options = []): void
    {
        $this->add('PATCH', $path, $handler, $options);
    }

    public function delete(string $path, array $handler, array $options = []): void
    {
        $this->add('DELETE', $path, $handler, $options);
    }

    public function handle(Request $request): Response
    {
        Context::reset();
        Context::$request = $request;

        try {
            [$route, $params] = $this->match($request);

            if ($route['auth']) {
                AuthMiddleware::authenticate($request, $route['allow_must_change']);
            }
            if (!in_array($request->method, ['GET', 'HEAD', 'OPTIONS'], true)) {
                CsrfMiddleware::verify($request, (bool) $route['auth']);
            }
            if ($route['perm'] !== null) {
                PermissionMiddleware::require($route['perm']);
            }

            [$class, $method] = $route['handler'];
            $response = (new $class())->{$method}($request, $params);
            if (!$response instanceof Response) {
                throw new LogicException("{$class}::{$method} Response qaytarishi kerak.");
            }
            return $this->finalize($request, $response);
        } catch (HttpException $e) {
            return $this->finalize($request, $this->errorResponse($request, $e->status, $e->errorCode, $e->getMessage(), $e->fields, $e->headers));
        } catch (Throwable $e) {
            Logger::exception($e);
            $message = Config::get('app.debug') ? $e->getMessage() : 'Ichki server xatosi. Keyinroq urinib ko‘ring.';
            return $this->finalize($request, $this->errorResponse($request, 500, 'INTERNAL_ERROR', $message));
        } finally {
            Context::reset();
        }
    }

    /**
     * @return array{0: array, 1: array<string, string>}
     */
    private function match(Request $request): array
    {
        $allowed = [];
        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $request->path, $m) !== 1) {
                continue;
            }
            if ($route['method'] !== $request->method) {
                $allowed[] = $route['method'];
                continue;
            }
            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            return [$route, $params];
        }
        if ($allowed !== []) {
            throw new HttpException(405, 'Bu metod qo‘llab-quvvatlanmaydi.', 'METHOD_NOT_ALLOWED', [], ['Allow' => implode(', ', array_unique($allowed))]);
        }
        throw HttpException::notFound($request->isApi() ? 'Endpoint topilmadi.' : 'Sahifa topilmadi.', 'ROUTE_NOT_FOUND');
    }

    private function errorResponse(Request $request, int $status, string $code, string $message, array $fields = [], array $headers = []): Response
    {
        if ($request->isApi()) {
            return Response::error($code, $message, $status, $fields, $headers);
        }
        $response = Response::html(View::page('error', 'web', 'Xato — SHASHLIK PRO', [
            'status'  => $status,
            'message' => $message,
        ]), $status);
        foreach ($headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }
        return $response;
    }

    private function finalize(Request $request, Response $response): Response
    {
        $isTelegramPage = str_starts_with($request->path, '/tg');
        $response = $response
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Referrer-Policy', 'no-referrer')
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if (!$request->isApi() && $response->header('Content-Type') !== null && str_starts_with((string) $response->header('Content-Type'), 'text/html')) {
            $response = $response->withHeader('Content-Security-Policy', self::csp($isTelegramPage));
            if (!$isTelegramPage) {
                $response = $response->withHeader('X-Frame-Options', 'DENY');
            }
        }
        return $response;
    }

    private static function csp(bool $telegram): string
    {
        $frame = $telegram ? "frame-ancestors 'self' https://web.telegram.org https://*.telegram.org" : "frame-ancestors 'none'";
        $script = $telegram ? "script-src 'self' https://telegram.org" : "script-src 'self'";
        return implode('; ', [
            "default-src 'self'",
            $script,
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data:",
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            $frame,
        ]);
    }

    /** `/users/{id}` → `#^/users/(?P<id>[^/]+)$#` */
    private static function compile(string $path): string
    {
        $parts = preg_split('/\{(\w+)\}/', $path, -1, PREG_SPLIT_DELIM_CAPTURE);
        $regex = '';
        foreach ($parts as $i => $part) {
            $regex .= $i % 2 === 0 ? preg_quote($part, '#') : '(?P<' . $part . '>[^/]+)';
        }
        return '#^' . $regex . '$#';
    }
}
