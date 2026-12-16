<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Core\Clock;
use App\Core\Context;
use App\Core\Cookie;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Services\SessionService;
use App\Services\UserService;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase as BaseTestCase;

/**
 * Integratsiya testlari: har test tranzaksiyada, oxirida rollback (izolyatsiya).
 */
abstract class TestCase extends BaseTestCase
{
    public const PASSWORD = 'Password123x';
    protected Router $router;

    public static function at(string $dateTime): int
    {
        return (new DateTimeImmutable($dateTime, new DateTimeZone('Asia/Tashkent')))->getTimestamp();
    }

    protected function setUp(): void
    {
        parent::setUp();
        Context::reset();
        Clock::freeze(self::at('2026-12-16 10:00:00'));
        Database::pdo()->beginTransaction();
        $this->router = TestRouter::build();
    }

    protected function tearDown(): void
    {
        $pdo = Database::pdo();
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        Context::reset();
        Clock::freeze(null);
        parent::tearDown();
    }

    protected function request(string $method, string $path, array $options = []): Response
    {
        return $this->router->handle(Request::make($method, $path, $options));
    }

    /** @return array<string, mixed> */
    protected function body(Response $response): array
    {
        return json_decode($response->body(), true, 64, JSON_THROW_ON_ERROR);
    }

    /** Ruxsat etilgan kontekst (audit va RBAC uchun) bilan foydalanuvchi yaratadi. */
    protected function createUser(string $roleCode, array $overrides = []): array
    {
        $username = $overrides['username'] ?? ('u_' . bin2hex(random_bytes(4)));
        $role = Database::fetchOne('SELECT id FROM roles WHERE code = ?', [$roleCode]);
        return UserService::create(array_merge([
            'username'             => $username,
            'full_name'            => 'Test ' . $username,
            'role_id'              => (int) $role['id'],
            'is_active'            => true,
            'must_change_password' => false,
            'password'             => self::PASSWORD,
        ], $overrides));
    }

    protected function roleId(string $code): int
    {
        return (int) Database::fetchValue('SELECT id FROM roles WHERE code = ?', [$code]);
    }

    /** Login qiladi va sessiya tokenini qaytaradi. */
    protected function login(string $identifier, string $password = self::PASSWORD): string
    {
        $response = $this->request('POST', '/api/auth/login', [
            'json'    => ['identifier' => $identifier, 'password' => $password],
            'headers' => ['Origin' => 'https://test.local'],
        ]);
        self::assertSame(200, $response->status(), $response->body());
        $setCookie = (string) $response->header('Set-Cookie');
        self::assertMatchesRegularExpression('/shp_session=([a-f0-9]{64});/', $setCookie);
        preg_match('/shp_session=([a-f0-9]{64});/', $setCookie, $m);
        return $m[1];
    }

    /**
     * Kirilgan sessiya bilan so‘rov. Xavfli metodlarga CSRF tokeni avtomatik qo‘shiladi.
     */
    protected function as(string $token, string $method, string $path, array $options = []): Response
    {
        $headers = $options['headers'] ?? [];
        $headers['Origin'] = $headers['Origin'] ?? 'https://test.local';
        if ($method !== 'GET') {
            $headers['X-CSRF-Token'] = $headers['X-CSRF-Token'] ?? SessionService::csrfFor($token);
        }
        $options['headers'] = $headers;
        $options['cookies'] = [Cookie::SESSION => $token];
        return $this->request($method, $path, $options);
    }
}
