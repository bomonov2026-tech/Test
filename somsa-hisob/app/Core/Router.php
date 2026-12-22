<?php
declare(strict_types=1);

namespace Somsa\Core;

use Somsa\Auth\AuthService;

/**
 * Marshrutlash va middleware:
 *  - auth: true (standart) -> Bearer sessiya + X-Init-Data + (yozish uchun) X-CSRF-Token
 *  - role: 'admin' -> faqat hisobchi; null -> barcha faol foydalanuvchilar
 */
final class Router
{
    /** @var array<int,array{method:string,regex:string,handler:mixed,options:array}> */
    private array $routes = [];

    public function add(string $method, string $pattern, mixed $handler, array $options = []): void
    {
        $regex = '#^' . preg_replace('#\{([a-zA-Z_]+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
        $this->routes[] = [
            'method' => strtoupper($method),
            'regex' => $regex,
            'handler' => $handler,
            'options' => $options + ['auth' => true, 'role' => null],
        ];
    }

    public function dispatch(Request $request): Response
    {
        $pathMatched = false;
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $request->path, $m)) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $request->method) {
                continue;
            }

            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            $context = Context::guest();

            if ($route['options']['auth']) {
                $context = AuthService::authenticate($request);
                if ($route['options']['role'] === 'admin' && !$context->isAdmin()) {
                    throw new HttpException(403, 'Bu amal faqat hisobchi (admin) uchun.', 'forbidden');
                }
            }

            $result = $this->invoke($route['handler'], $request, $context, $params);
            return $result instanceof Response ? $result : Response::ok($result ?? ['ok' => true]);
        }

        if ($pathMatched) {
            throw new HttpException(405, 'Bu so‘rov usuli qo‘llab-quvvatlanmaydi.', 'method_not_allowed');
        }
        throw new HttpException(404, 'Manzil topilmadi.', 'not_found');
    }

    private function invoke(mixed $handler, Request $request, Context $context, array $params): mixed
    {
        if (is_array($handler)) {
            [$class, $method] = $handler;
            $instance = new $class();
            return $instance->{$method}($request, $context, $params);
        }
        return $handler($request, $context, $params);
    }
}
