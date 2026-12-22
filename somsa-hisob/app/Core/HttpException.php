<?php
declare(strict_types=1);

namespace Somsa\Core;

use RuntimeException;

/** Foydalanuvchiga ko'rsatiladigan xato (HTTP status + xabar). */
final class HttpException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly string $errorCode = 'error',
        public readonly array $details = [],
    ) {
        parent::__construct($message, $status);
    }
}
