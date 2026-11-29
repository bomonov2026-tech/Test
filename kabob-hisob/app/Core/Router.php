<?php
declare(strict_types=1);

namespace Kh\Core;

/**
 * Oddiy marshrutizator. Pattern: "/sales/{id}".
 * Handler: [ControllerClass::class, 'method'] — method(array $params): mixed
 */
final class Router
{
    /** @var array<int, array{method:string, regex:string, handler:array, permission:?string, public:bool}> */
    private array $routes = [];

    public function add(string $method, string $pattern, array $handler, ?string $permission = null, bool $public = false): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
        $this->routes[] = [
            'method' => strtoupper($method),
            'regex' => $regex,
            'handler' => $handler,
            'permission' => $permission,
            'public' => $public,
        ];
    }

    public function get(string $p, array $h, ?string $perm = null, bool $public = false): void
    {
        $this->add('GET', $p, $h, $perm, $public);
    }

    public function post(string $p, array $h, ?string $perm = null, bool $public = false): void
    {
        $this->add('POST', $p, $h, $perm, $public);
    }

    public function put(string $p, array $h, ?string $perm = null): void
    {
        $this->add('PUT', $p, $h, $perm);
    }

    public function delete(string $p, array $h, ?string $perm = null): void
    {
        $this->add('DELETE', $p, $h, $perm);
    }

    public function dispatch(string $method, string $path): void
    {
        $pathMatched = false;
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $m)) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $method) {
                continue;
            }

            if (!$route['public']) {
                Auth::require();
                if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    Auth::assertCsrf();
                }
                if ($route['permission'] !== null && !Auth::can($route['permission'])) {
                    throw new HttpException(403, 'Bu amal uchun ruxsatingiz yo\'q');
                }
            }

            $params = array_filter($m, static fn($k) => is_string($k), ARRAY_FILTER_USE_KEY);
            $handler = $route['handler'];
            $data = (new $handler[0]())->{$handler[1]}($params);
            if ($data instanceof RawResponse) {
                $data->send();
                return;
            }
            Response::json(['ok' => true, 'data' => $data]);
            return;
        }
        if ($pathMatched) {
            throw new HttpException(405, 'Metod ruxsat etilmagan');
        }
        throw new HttpException(404, 'Manzil topilmadi');
    }
}
