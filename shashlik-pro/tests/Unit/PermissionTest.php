<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Context;
use App\Core\Permission;
use PHPUnit\Framework\TestCase;

final class PermissionTest extends TestCase
{
    protected function tearDown(): void
    {
        Context::reset();
    }

    public function test_super_admin_bypasses_any_permission(): void
    {
        Context::$user = ['role_code' => 'super_admin', 'permissions' => []];
        self::assertTrue(Permission::can('roles.manage'));
    }

    public function test_regular_role_needs_explicit_permission(): void
    {
        Context::$user = ['role_code' => 'cashier', 'permissions' => ['sales.create']];
        self::assertTrue(Permission::can('sales.create'));
        self::assertFalse(Permission::can('roles.manage'));
    }
}
