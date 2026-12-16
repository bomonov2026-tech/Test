<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\HttpException;
use App\Services\TelegramAuthService;
use PHPUnit\Framework\TestCase;

final class TelegramAuthServiceTest extends TestCase
{
    private const BOT_TOKEN = '123456:TEST-ONLY-BOT-TOKEN';
    private const NOW = 1800000000;

    /** Rasmiy Telegram WebApp algoritmi bo‘yicha initData yaratadi. */
    private function signed(array $fields, string $token = self::BOT_TOKEN): string
    {
        ksort($fields);
        $check = implode("\n", array_map(
            static fn ($k, $v) => $k . '=' . $v,
            array_keys($fields),
            array_values($fields)
        ));
        $secret = hash_hmac('sha256', $token, 'WebAppData', true);
        $fields['hash'] = hash_hmac('sha256', $check, $secret);
        return http_build_query($fields);
    }

    public function test_valid_signature_is_accepted(): void
    {
        $init = $this->signed([
            'auth_date' => (string) (self::NOW - 60),
            'user'      => '{"id":42,"first_name":"Ali"}',
        ]);
        $data = TelegramAuthService::verify($init, self::BOT_TOKEN, 3600, self::NOW);
        self::assertSame(42, $data['id']);
    }

    public function test_tampered_payload_is_rejected(): void
    {
        $init = $this->signed([
            'auth_date' => (string) (self::NOW - 60),
            'user'      => '{"id":42}',
        ]);
        $tampered = str_replace('42', '43', $init);
        $this->expectException(HttpException::class);
        TelegramAuthService::verify($tampered, self::BOT_TOKEN, 3600, self::NOW);
    }

    public function test_wrong_bot_token_is_rejected(): void
    {
        $init = $this->signed(['auth_date' => (string) (self::NOW - 60), 'user' => '{"id":42}'], '999999:OTHER');
        $this->expectException(HttpException::class);
        TelegramAuthService::verify($init, self::BOT_TOKEN, 3600, self::NOW);
    }

    public function test_expired_auth_date_is_rejected(): void
    {
        $init = $this->signed(['auth_date' => (string) (self::NOW - 7200), 'user' => '{"id":42}']);
        $this->expectException(HttpException::class);
        TelegramAuthService::verify($init, self::BOT_TOKEN, 3600, self::NOW);
    }
}
