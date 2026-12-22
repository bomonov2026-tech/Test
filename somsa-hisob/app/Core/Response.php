<?php
declare(strict_types=1);

namespace Somsa\Core;

final class Response
{
    private function __construct(
        private readonly int $status,
        private readonly mixed $body,
        private readonly array $headers = [],
        private readonly bool $raw = false,
    ) {
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self($status, $data);
    }

    public static function ok(mixed $data = ['ok' => true]): self
    {
        return new self(200, $data);
    }

    public static function created(mixed $data): self
    {
        return new self(201, $data);
    }

    /** Fayl yuklab olish (xlsx, pdf, csv, png). */
    public static function file(string $content, string $mime, string $filename): self
    {
        return new self(200, $content, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="' . str_replace('"', '', $filename) . '"',
            'Content-Length' => (string) strlen($content),
            'Cache-Control' => 'no-store',
        ], true);
    }

    public static function error(HttpException $e): self
    {
        return new self($e->status, [
            'error' => [
                'code' => $e->errorCode,
                'message' => $e->getMessage(),
                'details' => $e->details,
            ],
        ]);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($this->raw) {
            echo $this->body;
            return;
        }
        if (!isset($this->headers['Content-Type'])) {
            header('Content-Type: application/json; charset=utf-8');
        }
        header('Cache-Control: no-store');
        echo json_encode($this->body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
