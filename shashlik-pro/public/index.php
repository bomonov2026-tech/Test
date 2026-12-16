<?php
declare(strict_types=1);

/*
 * SHASHLIK PRO — front controller. Hujjat ildizi: shashlik-pro/public/
 * Barcha so‘rovlar shu yerga keladi (statik fayllardan tashqari, .htaccess orqali).
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Request;
use App\Core\Router;

$configFile = (string) (getenv('SHP_CONFIG') ?: SHP_ROOT . '/config/config.php');

try {
    shp_boot($configFile);
} catch (Throwable $e) {
    // Sozlash xatosi: tafsilot brauzerga chiqmaydi, faqat server logida.
    error_log('SHASHLIK PRO boot xatosi: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "SHASHLIK PRO sozlanmagan. Administrator config/config.php faylini tekshirishi kerak.\n";
    exit;
}

$router = new Router();
(require SHP_ROOT . '/routes/web.php')($router);
(require SHP_ROOT . '/routes/api.php')($router);

$router->handle(Request::capture())->send();
