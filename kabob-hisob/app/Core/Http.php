<?php
declare(strict_types=1);

namespace Kh\Core;

class HttpException extends \RuntimeException
{
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly array $errors = []
    ) {
        parent::__construct($message);
    }
}

final class ValidationException extends HttpException
{
    public function __construct(array $errors, string $message = 'Ma\'lumotlar noto\'g\'ri kiritilgan')
    {
        parent::__construct(422, $message, $errors);
    }
}

final class Request
{
    private static ?array $json = null;

    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    /** /api dan keyingi qism: "/sales/12" */
    public static function path(): string
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $uri = preg_replace('#^.*?/api#', '', $uri, 1);
        return '/' . trim((string) $uri, '/');
    }

    public static function json(): array
    {
        if (self::$json === null) {
            $raw = file_get_contents('php://input');
            $decoded = $raw === '' || $raw === false ? [] : json_decode($raw, true);
            if (!is_array($decoded)) {
                throw new HttpException(400, 'JSON formati noto\'g\'ri');
            }
            self::$json = $decoded;
        }
        return self::$json;
    }

    /** Test uchun: JSON body ni qo'lda o'rnatish. */
    public static function setJson(?array $data): void
    {
        self::$json = $data;
    }

    public static function query(string $key, mixed $default = null): mixed
    {
        return $_GET[$key] ?? $default;
    }

    public static function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return isset($_SERVER[$key]) ? (string) $_SERVER[$key] : null;
    }

    public static function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    }
}

/** JSON bo'lmagan javob (CSV yuklab olish, chop etish uchun HTML). */
final class RawResponse
{
    public function __construct(
        private readonly string $body,
        private readonly string $contentType,
        private readonly ?string $filename = null
    ) {
    }

    public function send(): void
    {
        if (!headers_sent()) {
            header('Content-Type: ' . $this->contentType);
            header('Cache-Control: no-store');
            if ($this->filename !== null) {
                header('Content-Disposition: attachment; filename="' . $this->filename . '"');
            }
        }
        echo $this->body;
    }
}

final class Response
{
    public static function json(mixed $data, int $status = 200): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store');
        }
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function error(HttpException $e): void
    {
        $payload = ['ok' => false, 'message' => $e->getMessage()];
        if ($e->errors) {
            $payload['errors'] = $e->errors;
        }
        self::json($payload, $e->status);
    }
}
