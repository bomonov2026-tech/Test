<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Ilova logi: storage/logs/app-YYYY-MM-DD.log.
 * Maxfiy kalitlar (parol, token, initData, bot tokeni) avtomatik maskalanadi.
 */
final class Logger
{
    private const SECRET_KEY_PATTERN = '/pass|token|secret|init_?data|hash|bot_?token|app_?key|cookie/i';

    private static string $directory = '';

    public static function setDirectory(string $directory): void
    {
        self::$directory = $directory;
    }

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

    public static function exception(Throwable $e): void
    {
        self::write('ERROR', $e::class . ': ' . $e->getMessage(), [
            'file' => $e->getFile() . ':' . $e->getLine(),
        ]);
    }

    private static function write(string $level, string $message, array $context): void
    {
        if (self::$directory === '' || !is_dir(self::$directory)) {
            return;
        }
        $line = sprintf(
            "[%s] %s: %s%s\n",
            Clock::now(),
            $level,
            mb_substr($message, 0, 1000),
            $context === [] ? '' : ' ' . json_encode(self::redact($context), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
        @file_put_contents(
            self::$directory . '/app-' . date('Y-m-d') . '.log',
            $line,
            FILE_APPEND | LOCK_EX
        );
    }

    private static function redact(array $context): array
    {
        $out = [];
        foreach ($context as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEY_PATTERN, $key)) {
                $out[$key] = '***';
            } elseif (is_array($value)) {
                $out[$key] = self::redact($value);
            } else {
                $out[$key] = $value;
            }
        }
        return $out;
    }
}
