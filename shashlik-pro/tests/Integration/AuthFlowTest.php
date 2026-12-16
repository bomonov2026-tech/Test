<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use App\Services\PasswordService;
use Tests\Support\TestCase;

final class AuthFlowTest extends TestCase
{
    public function test_login_success_sets_cookie_and_me_returns_user(): void
    {
        $this->createUser('cashier', ['username' => 'cash1']);
        $token = $this->login('cash1');
        $me = $this->body($this->as($token, 'GET', '/api/auth/me'));
        self::assertSame(200, $this->as($token, 'GET', '/api/auth/me')->status());
        self::assertSame('cash1', $me['data']['user']['username'] ?? $me['data']['username'] ?? null);
    }

    public function test_wrong_password_returns_401_and_logs_failure(): void
    {
        $this->createUser('cashier', ['username' => 'cash2']);
        $response = $this->request('POST', '/api/auth/login', [
            'json' => ['identifier' => 'cash2', 'password' => 'Wrong12345'],
            'headers' => ['Origin' => 'https://test.local'],
        ]);
        self::assertSame(401, $response->status());
        self::assertSame(1, (int) Database::fetchValue(
            "SELECT COUNT(*) FROM login_logs WHERE event = 'login_failed'"
        ));
    }

    public function test_repeated_failures_trigger_rate_limit(): void
    {
        $this->createUser('cashier', ['username' => 'cash3']);
        $last = null;
        for ($i = 0; $i < 12; $i++) {
            $last = $this->request('POST', '/api/auth/login', [
                'json' => ['identifier' => 'cash3', 'password' => 'Wrong12345'],
                'headers' => ['Origin' => 'https://test.local'],
            ]);
        }
        self::assertSame(429, $last->status());
        self::assertNotNull($last->header('Retry-After'));
    }

    public function test_logout_revokes_session(): void
    {
        $this->createUser('cashier', ['username' => 'cash4']);
        $token = $this->login('cash4');
        self::assertSame(200, $this->as($token, 'GET', '/api/auth/me')->status());
        self::assertSame(200, $this->as($token, 'POST', '/api/auth/logout')->status());
        self::assertSame(401, $this->as($token, 'GET', '/api/auth/me')->status());
    }

    public function test_must_change_password_blocks_api_until_changed(): void
    {
        $this->createUser('cashier', ['username' => 'cash5', 'must_change_password' => true]);
        $token = $this->login('cash5');
        self::assertSame(403, $this->as($token, 'GET', '/api/dashboard')->status());
        $change = $this->as($token, 'POST', '/api/me/password', ['json' => [
            'current_password' => self::PASSWORD,
            'new_password'     => 'Brand-New-Pass7',
        ]]);
        self::assertSame(200, $change->status(), $change->body());
        self::assertSame(200, $this->as($token, 'GET', '/api/dashboard')->status());
    }

    public function test_passwords_are_stored_as_hashes(): void
    {
        $user = $this->createUser('cashier', ['username' => 'cash6']);
        $hash = Database::fetchValue('SELECT password_hash FROM users WHERE id = ?', [$user['id']]);
        self::assertTrue(PasswordService::verify(self::PASSWORD, (string) $hash));
        self::assertStringNotContainsString(self::PASSWORD, (string) $hash);
    }
}
