<?php
declare(strict_types=1);

/**
 * Front controller. cPanel'da document root = kabob-hisob/public.
 * /api/... so'rovlari shu yerga keladi; boshqa barcha so'rovlar index.html ga (.htaccess).
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use Kh\Core\Auth;
use Kh\Core\HttpException;
use Kh\Core\Request;
use Kh\Core\Response;
use Kh\Core\Router;

// Xavfsizlik sarlavhasi (API javobi uchun)
header('Referrer-Policy: strict-origin-when-cross-origin');

Auth::startSession();

$r = new Router();
require dirname(__DIR__) . '/app/routes.php';

try {
    $r->dispatch(Request::method(), Request::path());
} catch (HttpException $e) {
    Response::error($e);
} catch (\JsonException $e) {
    Response::error(new HttpException(400, 'JSON o\'qib bo\'lmadi'));
} catch (\PDOException $e) {
    error_log('[KABOB][PDO] ' . $e->getMessage());
    Response::error(new HttpException(500, 'Ma\'lumotlar bazasi xatosi. Qayta urinib ko\'ring.'));
}
