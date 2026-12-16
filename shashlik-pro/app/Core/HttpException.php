<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Kutilgan HTTP xatosi. Router uni yagona xato javobiga aylantiradi.
 */
final class HttpException extends RuntimeException
{
    /**
     * @param array<string, string> $fields  maydon bo‘yicha xatolar (422)
     * @param array<string, string> $headers qo‘shimcha sarlavhalar (masalan Retry-After)
     */
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly string $errorCode = 'ERROR',
        public readonly array $fields = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }

    public static function badRequest(string $message = 'Noto‘g‘ri so‘rov.', string $code = 'BAD_REQUEST'): self
    {
        return new self(400, $message, $code);
    }

    public static function unauthorized(string $message = 'Avval tizimga kiring.', string $code = 'UNAUTHORIZED'): self
    {
        return new self(401, $message, $code);
    }

    public static function forbidden(string $message = 'Bu amal uchun ruxsat yo‘q.', string $code = 'FORBIDDEN'): self
    {
        return new self(403, $message, $code);
    }

    public static function notFound(string $message = 'Topilmadi.', string $code = 'NOT_FOUND'): self
    {
        return new self(404, $message, $code);
    }

    public static function conflict(string $message, string $code = 'CONFLICT', array $fields = []): self
    {
        return new self(409, $message, $code, $fields);
    }

    public static function unprocessable(array $fields, string $message = 'Ma’lumotlar noto‘g‘ri.'): self
    {
        return new self(422, $message, 'VALIDATION_FAILED', $fields);
    }

    public static function tooManyRequests(string $message, int $retryAfterSeconds, string $code = 'RATE_LIMITED'): self
    {
        return new self(429, $message, $code, [], ['Retry-After' => (string) max(1, $retryAfterSeconds)]);
    }
}
