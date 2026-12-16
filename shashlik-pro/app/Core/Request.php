<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Kiruvchi HTTP so‘rov. Superglobal’lar faqat capture() da o‘qiladi;
 * qolgan kod bu obyektdan foydalanadi (testlarda make() bilan yaratiladi).
 */
final class Request
{
    public const MAX_BODY_BYTES = 262144; // 256 KB

    /**
     * @param array<string, string> $query
     * @param array<string, string> $headers kalitlari kichik harfda, '-' bilan
     * @param array<string, string> $cookies
     */
    private function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly array $headers,
        public readonly array $cookies,
        private readonly string $body,
        public readonly string $ip,
        public readonly string $userAgent,
        public readonly bool $secure,
    ) {
    }

    public static function capture(): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $uri    = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path   = (string) (parse_url($uri, PHP_URL_PATH) ?? '/');

        // Ilova kichik papkada joylashgan bo‘lsa, base path ni olib tashlaymiz.
        $base = self::basePath();
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base)) ?: '/';
        }

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with((string) $key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr((string) $key, 5)))] = (string) $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }

        $body = '';
        if ($method !== 'GET' && $method !== 'HEAD') {
            $body = (string) file_get_contents('php://input', false, null, 0, self::MAX_BODY_BYTES + 1);
        }

        $secure = (($_SERVER['HTTPS'] ?? '') !== '' && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';

        return new self(
            method: $method,
            path: self::normalizePath($path),
            query: array_map('strval', $_GET),
            headers: $headers,
            cookies: array_map('strval', $_COOKIE),
            body: $body,
            ip: (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'),
            userAgent: mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            secure: $secure,
        );
    }

    /**
     * Testlar va ichki chaqiruvlar uchun.
     *
     * @param array{json?: array, query?: array, headers?: array, cookies?: array, ip?: string, ua?: string, secure?: bool, body?: string} $options
     */
    public static function make(string $method, string $path, array $options = []): self
    {
        $body = $options['body'] ?? (isset($options['json']) ? json_encode($options['json'], JSON_UNESCAPED_UNICODE) : '');
        $headers = [];
        foreach ($options['headers'] ?? [] as $k => $v) {
            $headers[strtolower((string) $k)] = (string) $v;
        }
        if (isset($options['json']) && !isset($headers['content-type'])) {
            $headers['content-type'] = 'application/json';
        }
        return new self(
            method: strtoupper($method),
            path: self::normalizePath($path),
            query: array_map('strval', $options['query'] ?? []),
            headers: $headers,
            cookies: array_map('strval', $options['cookies'] ?? []),
            body: (string) $body,
            ip: $options['ip'] ?? '127.0.0.1',
            userAgent: $options['ua'] ?? 'test',
            secure: $options['secure'] ?? true,
        );
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function cookie(string $name): ?string
    {
        return $this->cookies[$name] ?? null;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->json()[$key] ?? $default;
    }

    /** JSON tanasini massiv sifatida qaytaradi. Bo‘sh tana — []. */
    public function json(): array
    {
        if ($this->body === '') {
            return [];
        }
        if (strlen($this->body) > self::MAX_BODY_BYTES) {
            throw new HttpException(413, 'So‘rov juda katta.', 'PAYLOAD_TOO_LARGE');
        }
        try {
            $data = json_decode($this->body, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw HttpException::badRequest('JSON formati noto‘g‘ri.', 'INVALID_JSON');
        }
        if (!is_array($data)) {
            throw HttpException::badRequest('JSON obyekt bo‘lishi kerak.', 'INVALID_JSON');
        }
        return $data;
    }

    public function isApi(): bool
    {
        return str_starts_with($this->path, '/api/') || $this->path === '/api';
    }

    /**
     * Front controller (index.php) joylashgan papka: masalan '' yoki '/shashlik/public'.
     * Faqat SCRIPT_NAME ning index.php ga tegishli qismi olinadi (ichki server xatti-harakatlari ta’sir qilmasin).
     */
    public static function basePath(): string
    {
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if (!str_ends_with($script, '/index.php')) {
            return '';
        }
        return rtrim(substr($script, 0, -strlen('/index.php')), '/');
    }

    private static function normalizePath(string $path): string
    {
        $path = '/' . ltrim($path, '/');
        return strlen($path) > 1 ? rtrim($path, '/') : '/';
    }
}
