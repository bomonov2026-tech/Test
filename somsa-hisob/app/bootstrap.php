<?php
declare(strict_types=1);

/**
 * SOMSA HISOB — yuklovchi (bootstrap).
 * Front controller va CLI skriptlar shu faylni chaqiradi.
 */

if (!defined('SOMSA_ROOT')) {
    define('SOMSA_ROOT', dirname(__DIR__));
}

$configFile = getenv('SOMSA_CONFIG') ?: SOMSA_ROOT . '/config/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Sozlama xatosi: config/config.php topilmadi. config.example.php dan nusxa oling.');
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'Somsa\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

\Somsa\Core\Config::load(require $configFile);

date_default_timezone_set((string) \Somsa\Core\Config::get('app.timezone', 'Asia/Tashkent'));

$storage = (string) \Somsa\Core\Config::get('paths.storage');
foreach (['logs', 'tmp'] as $dir) {
    $path = $storage . '/' . $dir;
    if (!is_dir($path)) {
        @mkdir($path, 0750, true);
    }
}

\Somsa\Core\ErrorHandler::register();
