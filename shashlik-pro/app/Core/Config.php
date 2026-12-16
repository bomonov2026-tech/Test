<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Konfiguratsiya o‘qish. Nuqta bilan kalit: Config::get('db.name').
 * Sirlar server muhit o‘zgaruvchilari orqali ham berilishi mumkin (SHP_* ustunlari).
 */
final class Config
{
    /** SHP_* muhit o‘zgaruvchisi => konfiguratsiya kaliti */
    private const ENV_MAP = [
        'SHP_DB_HOST'   => 'db.host',
        'SHP_DB_PORT'   => 'db.port',
        'SHP_DB_NAME'   => 'db.name',
        'SHP_DB_USER'   => 'db.user',
        'SHP_DB_PASS'   => 'db.pass',
        'SHP_APP_KEY'   => 'app.app_key',
        'SHP_BASE_URL'  => 'app.base_url',
        'SHP_BOT_TOKEN' => 'telegram.bot_token',
    ];

    private static array $items = [];

    public static function load(string $file): void
    {
        if (!is_file($file)) {
            throw new RuntimeException(
                "Konfiguratsiya fayli topilmadi: {$file}. config/config.example.php dan nusxa oling."
            );
        }
        $data = require $file;
        if (!is_array($data)) {
            throw new RuntimeException('config fayli massiv qaytarishi kerak.');
        }
        self::$items = $data;
        self::applyEnvironment();
    }

    public static function setItems(array $items): void
    {
        self::$items = $items;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $node = self::$items;
        foreach (explode('.', $key) as $part) {
            if (!is_array($node) || !array_key_exists($part, $node)) {
                return $default;
            }
            $node = $node[$part];
        }
        return $node;
    }

    public static function set(string $key, mixed $value): void
    {
        $ref = &self::$items;
        foreach (explode('.', $key) as $part) {
            if (!isset($ref[$part]) || !is_array($ref[$part])) {
                $ref[$part] = [];
            }
            $ref = &$ref[$part];
        }
        $ref = $value;
    }

    private static function applyEnvironment(): void
    {
        foreach (self::ENV_MAP as $env => $key) {
            $value = getenv($env);
            if ($value !== false && $value !== '') {
                self::set($key, is_numeric($value) && str_ends_with($key, 'port') ? (int) $value : $value);
            }
        }
    }
}
