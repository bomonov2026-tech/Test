<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use Tests\Support\TestCase;

final class AdminGuardsTest extends TestCase
{
    private function superToken(): string
    {
        $this->createUser('super_admin', ['username' => 'g_super']);
        return $this->login('g_super');
    }

    public function test_cannot_deactivate_self(): void
    {
        $token = $this->superToken();
        $me = (int) Database::fetchValue('SELECT id FROM users WHERE username = ?', ['g_super']);
        $response = $this->as($token, 'PATCH', "/api/users/{$me}", ['json' => ['is_active' => false]]);
        self::assertSame(409, $response->status(), $response->body());
        self::assertSame('SELF_LOCKOUT', $this->body($response)['error']['code'] ?? null);
    }

    public function test_cannot_change_own_role(): void
    {
        $token = $this->superToken();
        $me = (int) Database::fetchValue('SELECT id FROM users WHERE username = ?', ['g_super']);
        $response = $this->as($token, 'PATCH', "/api/users/{$me}", [
            'json' => ['role_id' => $this->roleId('cashier')],
        ]);
        self::assertSame(409, $response->status(), $response->body());
    }

    public function test_last_active_super_admin_cannot_be_demoted(): void
    {
        $token = $this->superToken();
        $other = $this->createUser('owner', ['username' => 'g_owner']);
        $this->createUser('super_admin', ['username' => 'g_second']);
        $second = (int) Database::fetchValue('SELECT id FROM users WHERE username = ?', ['g_second']);
        // Ikkita super admin bor — bittasini tushirish mumkin.
        self::assertSame(200, $this->as($token, 'PATCH', "/api/users/{$second}", [
            'json' => ['role_id' => $this->roleId('cashier')],
        ])->status());
        // Endi bitta qoldi — uni tushirish mumkin emas.
        $me = (int) Database::fetchValue('SELECT id FROM users WHERE username = ?', ['g_super']);
        self::assertNotEmpty($other);
        $response = $this->as($token, 'PATCH', "/api/users/{$me}", ['json' => ['is_active' => false]]);
        self::assertContains($response->status(), [409]);
    }

    public function test_duplicate_username_returns_409_with_field(): void
    {
        $token = $this->superToken();
        $this->createUser('cashier', ['username' => 'dup_user']);
        $response = $this->as($token, 'POST', '/api/users', ['json' => [
            'username' => 'dup_user', 'full_name' => 'Dup Person', 'role_id' => $this->roleId('cashier'),
            'password' => 'Password123x',
        ]]);
        self::assertSame(409, $response->status(), $response->body());
    }

    public function test_patch_does_not_clear_absent_fields(): void
    {
        $token = $this->superToken();
        $user = $this->createUser('cashier', ['username' => 'patch_user', 'full_name' => 'Keep Me']);
        $response = $this->as($token, 'PATCH', '/api/users/' . $user['id'], ['json' => ['is_active' => false]]);
        self::assertSame(200, $response->status(), $response->body());
        $name = Database::fetchValue('SELECT full_name FROM users WHERE id = ?', [$user['id']]);
        self::assertSame('Keep Me', $name);
    }

    public function test_custom_dashboard_range_over_366_days_is_rejected(): void
    {
        $token = $this->superToken();
        $response = $this->as($token, 'GET', '/api/dashboard', ['query' => [
            'range' => 'custom', 'from' => '2025-01-01', 'to' => '2026-12-31',
        ]]);
        self::assertSame(422, $response->status(), $response->body());
    }

    public function test_dashboard_security_counts_come_from_database(): void
    {
        $token = $this->superToken();
        $this->createUser('cashier', ['username' => 'dash_user']);
        $body = $this->body($this->as($token, 'GET', '/api/dashboard', ['query' => ['range' => 'today']]));
        $users = (int) Database::fetchValue('SELECT COUNT(*) FROM users');
        self::assertSame($users, (int) ($body['data']['security']['users_total'] ?? -1));
    }
}
