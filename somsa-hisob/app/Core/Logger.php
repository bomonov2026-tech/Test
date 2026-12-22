<?php
declare(strict_types=1);

namespace Somsa\Core;

/**
 * Fayl asosidagi jurnal. Maxfiy ma'lumotlar (token, kod, bot tokeni) yozilmaydi.
 */
final class Logger
{
    public static function info(string $message, array $context = []): void
    {
        self::write('INFO', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::write('WARNING', $message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        self::write('ERROR', $message, $context);
    }

    private static function write(string $level, string $message, array $context): void
    {
        $context = self::scrub($context);
        $dir = (string) Config::get('paths.storage') . '/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $line = sprintf(
            "[%s] %s: %s %s\n",
            date('Y-m-d H:i:s'),
            $level,
            $message,
            $context ? json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ''
        );
        @file_put_contents($dir . '/app-' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    }

    private static function scrub(array $context): array
    {
        $secretKeys = ['token', 'password', 'code', 'access_code', 'init_data', 'bot_token', 'authorization'];
        foreach ($context as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), $secretKeys, true)) {
                $context[$key] = '***';
            } elseif (is_array($value)) {
                $context[$key] = self::scrub($value);
            }
        }
        return $context;
    }
}
