<?php
declare(strict_types=1);

/**
 * Bootstrap: autoload, konfiguratsiya, xato boshqaruvi.
 * Namespace "Kh\" -> app/ papkasi (PSR-4 ga o'xshash).
 */

define('APP_ROOT', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    $prefix = 'Kh\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = APP_ROOT . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

// Bir nechta klass saqlaydigan fayllar (autoloader bitta klass = bitta fayl qoidasiga mos emas)
require APP_ROOT . '/app/Core/Http.php';

$configFile = APP_ROOT . '/config/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('config/config.php topilmadi. config.example.php dan nusxa oling.');
}

Kh\Core\Config::load(require $configFile);

date_default_timezone_set(Kh\Core\Config::get('app.timezone', 'Asia/Tashkent'));

$isDebug = (bool) Kh\Core\Config::get('app.debug', false);
ini_set('display_errors', $isDebug ? '1' : '0');
error_reporting(E_ALL);

set_exception_handler(static function (\Throwable $e) use ($isDebug): void {
    error_log('[KABOB] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (PHP_SAPI !== 'cli') {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(500);
        }
        $payload = ['ok' => false, 'message' => 'Ichki server xatosi. Qayta urinib ko\'ring.'];
        if ($isDebug) {
            $payload['debug'] = $e->getMessage();
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    } else {
        fwrite(STDERR, $e->getMessage() . PHP_EOL);
        exit(1);
    }
});
