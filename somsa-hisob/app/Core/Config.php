<?php
declare(strict_types=1);

namespace Somsa\Core;

final class Config
{
    private static array $items = [];

    public static function load(array $items): void
    {
        self::$items = $items;
    }

    /** Nuqtali kalit: Config::get('db.host') */
    public static function get(string $key, mixed $default = null): mixed
    {
        $current = self::$items;
        foreach (explode('.', $key) as $part) {
            if (!is_array($current) || !array_key_exists($part, $current)) {
                return $default;
            }
            $current = $current[$part];
        }
        return $current;
    }

    public static function isProduction(): bool
    {
        return (string) self::get('app.env', 'production') !== 'development';
    }
}
