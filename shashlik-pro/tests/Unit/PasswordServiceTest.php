<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\HttpException;
use App\Services\PasswordService;
use PHPUnit\Framework\TestCase;

final class PasswordServiceTest extends TestCase
{
    public function test_policy_rejects_short_and_username_based_passwords(): void
    {
        $this->expectException(HttpException::class);
        PasswordService::assertPolicy('abc1', 'alice');
    }

    public function test_policy_rejects_password_containing_username(): void
    {
        $this->expectException(HttpException::class);
        PasswordService::assertPolicy('Alice12345', 'alice');
    }

    public function test_policy_accepts_strong_password_and_hash_verifies(): void
    {
        PasswordService::assertPolicy('Strong-Pass9', 'alice');
        $hash = PasswordService::hash('Strong-Pass9');
        self::assertTrue(PasswordService::verify('Strong-Pass9', $hash));
        self::assertFalse(PasswordService::verify('wrong', $hash));
    }
}
