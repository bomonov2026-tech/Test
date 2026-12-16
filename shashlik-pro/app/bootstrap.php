<?php
declare(strict_types=1);

/*
 * SHASHLIK PRO — yuklash (bootstrap).
 * Composer runtime talab qilmaydi: PSR-4 autoloader shu yerda.
 */

if (!defined('SHP_ROOT')) {
    define('SHP_ROOT', dirname(__DIR__));
}

spl_autoload_register(static function (string $class): void {
    $map = [
        'App\\'   => SHP_ROOT . '/app/',
        'Tests\\' => SHP_ROOT . '/tests/',
    ];
    foreach ($map as $prefix => $dir) {
        if (strncmp($class, $prefix, strlen($prefix)) === 0) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

/** HTML chiqishi uchun escape (shablonlarda). */
function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Ilovani sozlaydi: konfiguratsiya, vaqt zonasi, loglar.
 */
function shp_boot(string $configFile): void
{
    if (PHP_VERSION_ID < 80200) {
        throw new RuntimeException('SHASHLIK PRO uchun PHP 8.2 yoki yuqori kerak.');
    }
    \App\Core\Config::load($configFile);
    date_default_timezone_set((string) \App\Core\Config::get('app.timezone', 'Asia/Tashkent'));
    \App\Core\Logger::setDirectory(SHP_ROOT . '/storage/logs');
    mb_internal_encoding('UTF-8');
}
