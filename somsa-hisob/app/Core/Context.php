<?php
declare(strict_types=1);

namespace Somsa\Core;

/** Joriy so'rov konteksti: autentifikatsiya qilingan foydalanuvchi va sessiya. */
final class Context
{
    /** @param array{id:int,role:string,full_name:string,username:?string}|null $user */
    private function __construct(
        public readonly ?array $user,
        public readonly ?int $sessionId,
    ) {
    }

    public static function guest(): self
    {
        return new self(null, null);
    }

    public static function forUser(array $user, ?int $sessionId): self
    {
        return new self($user, $sessionId);
    }

    public function userId(): ?int
    {
        return $this->user === null ? null : (int) $this->user['id'];
    }

    public function isAdmin(): bool
    {
        return ($this->user['role'] ?? null) === 'admin';
    }
}
