<?php
declare(strict_types=1);

namespace Kh\Core;

/**
 * Autentifikatsiya va avtorizatsiya.
 *
 * 1) Telegram WebApp initData serverda HMAC-SHA256 bilan tekshiriladi.
 * 2) Tekshiruvdan o'tgan foydalanuvchi PHP session'ga yoziladi (HttpOnly cookie).
 * 3) Har bir o'zgartiruvchi so'rov CSRF token (X-CSRF-Token sarlavhasi) talab qiladi.
 * 4) Har bir amal permission kodi bilan tekshiriladi (role_permissions jadvali).
 */
final class Auth
{
    private static ?array $current = null;
    private static bool $loaded = false;

    public static function startSession(): void
    {
        if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $lifetime = (int) Config::get('auth.session_lifetime', 43200);

        session_name((string) Config::get('auth.session_name', 'KHSESS'));
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', (string) $lifetime);
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $https,
            'httponly' => true,
            // Telegram WebView ichida cookie ishlashi uchun (faqat HTTPS bilan).
            'samesite' => $https ? 'None' : 'Lax',
        ]);
        session_start();
    }

    /**
     * initData tekshiruvi (Telegram Web Apps dokumentatsiyasi bo'yicha).
     *
     * secret = HMAC_SHA256(key="WebAppData", data=bot_token)
     * hash   = HEX(HMAC_SHA256(key=secret, data=data_check_string))
     *
     * @return array{user: array, auth_date: int}
     */
    public static function verifyInitData(string $initData, string $botToken, int $maxAge, ?int $now = null): array
    {
        if ($initData === '' || $botToken === '') {
            throw new HttpException(401, 'Telegram initData yo\'q');
        }

        $pairs = [];
        foreach (explode('&', $initData) as $part) {
            if ($part === '') {
                continue;
            }
            [$k, $v] = array_pad(explode('=', $part, 2), 2, '');
            $pairs[urldecode($k)] = urldecode($v);
        }

        $hash = $pairs['hash'] ?? null;
        unset($pairs['hash']);
        if (!$hash) {
            throw new HttpException(401, 'initData imzosi topilmadi');
        }

        ksort($pairs);
        $lines = [];
        foreach ($pairs as $k => $v) {
            $lines[] = $k . '=' . $v;
        }
        $dataCheckString = implode("\n", $lines);

        $secret = hash_hmac('sha256', $botToken, 'WebAppData', true);
        $calculated = hash_hmac('sha256', $dataCheckString, $secret);

        if (!hash_equals($calculated, strtolower($hash))) {
            throw new HttpException(401, 'initData imzosi noto\'g\'ri');
        }

        $authDate = (int) ($pairs['auth_date'] ?? 0);
        $now ??= time();
        if ($authDate <= 0 || ($now - $authDate) > $maxAge) {
            throw new HttpException(401, 'initData muddati tugagan. Ilovani qayta oching.');
        }

        $user = json_decode($pairs['user'] ?? 'null', true);
        if (!is_array($user) || !isset($user['id'])) {
            throw new HttpException(401, 'Telegram foydalanuvchisi aniqlanmadi');
        }

        return ['user' => $user, 'auth_date' => $authDate];
    }

    /** Foydalanuvchini sessiyaga kiritadi va yangi CSRF token yaratadi. */
    public static function login(array $user): array
    {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $user['id'];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        self::$current = null;
        self::$loaded = false;
        Database::exec('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$user['id']]);
        return self::user() ?? throw new HttpException(401, 'Sessiya xatosi');
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        self::$current = null;
        self::$loaded = false;
    }

    /** Joriy foydalanuvchi (permissions bilan) yoki null. */
    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$current;
        }
        self::$loaded = true;
        $uid = $_SESSION['uid'] ?? null;
        if (!$uid) {
            return null;
        }
        $row = Database::one(
            'SELECT u.id, u.telegram_id, u.full_name, u.username, u.role_code, u.is_active, r.name AS role_name
               FROM users u JOIN roles r ON r.code = u.role_code
              WHERE u.id = ? AND u.is_active = 1',
            [(int) $uid]
        );
        if ($row === null) {
            return null;
        }
        $perms = Database::all(
            'SELECT permission_code FROM role_permissions WHERE role_code = ?',
            [$row['role_code']]
        );
        $row['permissions'] = array_column($perms, 'permission_code');
        $row['csrf'] = $_SESSION['csrf'] ?? '';
        self::$current = $row;
        return $row;
    }

    public static function require(): array
    {
        $user = self::user();
        if ($user === null) {
            throw new HttpException(401, 'Avval tizimga kiring');
        }
        return $user;
    }

    public static function can(string $permission): bool
    {
        $user = self::user();
        return $user !== null && in_array($permission, $user['permissions'], true);
    }

    public static function assertCsrf(): void
    {
        $sent = Request::header('X-CSRF-Token') ?? '';
        $expected = $_SESSION['csrf'] ?? '';
        if ($expected === '' || $sent === '' || !hash_equals($expected, $sent)) {
            throw new HttpException(419, 'CSRF token noto\'g\'ri yoki eskirgan. Sahifani yangilang.');
        }
    }

    public static function id(): ?int
    {
        return self::user()['id'] ?? null;
    }

    /** Test uchun keshni tozalash. */
    public static function resetCache(): void
    {
        self::$current = null;
        self::$loaded = false;
    }
}
