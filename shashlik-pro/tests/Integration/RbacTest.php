<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use App\Services\SessionService;
use Tests\Support\TestCase;

final class RbacTest extends TestCase
{
    public function test_cashier_cannot_read_roles_or_audit_or_settings(): void
    {
        $this->createUser('cashier', ['username' => 'rb_cash']);
        $token = $this->login('rb_cash');
        self::assertSame(403, $this->as($token, 'GET', '/api/roles')->status());
        self::assertSame(403, $this->as($token, 'GET', '/api/audit-logs')->status());
        self::assertSame(403, $this->as($token, 'GET', '/api/settings')->status());
        self::assertSame(403, $this->as($token, 'GET', '/api/users')->status());
    }

    public function test_chef_cannot_reach_admin_areas(): void
    {
        $this->createUser('chef', ['username' => 'rb_chef']);
        $token = $this->login('rb_chef');
        self::assertSame(403, $this->as($token, 'GET', '/api/audit-logs')->status());
        self::assertSame(403, $this->as($token, 'POST', '/api/users', ['json' => []])->status());
    }

    public function test_forbidden_error_code_is_returned(): void
    {
        $this->createUser('cashier', ['username' => 'rb_cash2']);
        $token = $this->login('rb_cash2');
        $body = $this->body($this->as($token, 'GET', '/api/roles'));
        self::assertSame('FORBIDDEN', $body['error']['code'] ?? $body['code'] ?? null);
    }

    public function test_admin_cannot_grant_permissions_it_does_not_hold(): void
    {
        $role = $this->body($this->as(
            $this->superToken(),
            'POST',
            '/api/roles',
            ['json' => ['code' => 'rb_limited', 'name' => 'Cheklangan', 'permissions' => ['roles.view', 'roles.manage']]]
        ));
        $roleId = (int) ($role['data']['id'] ?? $role['id'] ?? 0);
        self::assertGreaterThan(0, $roleId, json_encode($role));
        $this->createUser('rb_limited', ['username' => 'rb_limited_user']);
        $token = $this->login('rb_limited_user');

        $response = $this->as($token, 'PUT', "/api/roles/{$roleId}/permissions", [
            'json' => ['permissions' => ['roles.view', 'roles.manage', 'settings.manage']],
        ]);
        self::assertSame(403, $response->status(), $response->body());
    }

    public function test_only_super_admin_can_assign_super_admin_role(): void
    {
        $this->createUser('owner', ['username' => 'rb_owner']);
        $token = $this->login('rb_owner');
        $target = $this->createUser('cashier', ['username' => 'rb_target']);
        $response = $this->as($token, 'PATCH', '/api/users/' . $target['id'], [
            'json' => ['role_id' => $this->roleId('super_admin')],
        ]);
        self::assertSame(403, $response->status(), $response->body());
    }

    /** Super admin tokenini (sessiya bilan) yaratadi. */
    private function superToken(): string
    {
        $this->createUser('super_admin', ['username' => 'rb_super']);
        return $this->login('rb_super');
    }
}
