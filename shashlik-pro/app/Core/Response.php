<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Chiquvchi javob. Obyekt o‘zgarmas: with*() yangi nusxa qaytaradi.
 * send() faqat front controller’da chaqiriladi (testlarda emas).
 */
final class Response
{
    /** @param list<array{0: string, 1: string}> $headers */
    private function __construct(
        private readonly int $status,
        private readonly string $body,
        private readonly array $headers,
    ) {
    }

    public static function json(mixed $data, int $status = 200, array $meta = []): self
    {
        $payload = ['data' => $data];
        if ($meta !== []) {
            $payload['meta'] = $meta;
        }
        return new self(
            $status,
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            [['Content-Type', 'application/json; charset=utf-8'], ['Cache-Control', 'no-store']],
        );
    }

    public static function error(string $code, string $message, int $status, array $fields = [], array $headers = []): self
    {
        $error = ['code' => $code, 'message' => $message];
        if ($fields !== []) {
            $error['fields'] = $fields;
        }
        $response = new self(
            $status,
            json_encode(['error' => $error], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            [['Content-Type', 'application/json; charset=utf-8'], ['Cache-Control', 'no-store']],
        );
        foreach ($headers as $name => $value) {
            $response = $response->withHeader((string) $name, (string) $value);
        }
        return $response;
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($status, $html, [
            ['Content-Type', 'text/html; charset=utf-8'],
            ['Cache-Control', 'no-store'],
        ]);
    }

    public static function redirect(string $location, int $status = 302): self
    {
        return new self($status, '', [['Location', $location], ['Cache-Control', 'no-store']]);
    }

    public function withHeader(string $name, string $value): self
    {
        $headers = array_values(array_filter(
            $this->headers,
            static fn (array $h): bool => strcasecmp($h[0], $name) !== 0 || $name === 'Set-Cookie'
        ));
        $headers[] = [$name, $value];
        return new self($this->status, $this->body, $headers);
    }

    /** Set-Cookie qo‘shadi (bir nechta cookie bo‘lishi mumkin). */
    public function withCookie(string $setCookieValue): self
    {
        $headers = $this->headers;
        $headers[] = ['Set-Cookie', $setCookieValue];
        return new self($this->status, $this->body, $headers);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    /** @return list<array{0: string, 1: string}> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function header(string $name): ?string
    {
        foreach ($this->headers as [$n, $v]) {
            if (strcasecmp($n, $name) === 0) {
                return $v;
            }
        }
        return null;
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as [$name, $value]) {
            header($name . ': ' . $value, false);
        }
        echo $this->body;
    }
}
