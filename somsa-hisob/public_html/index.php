<?php
declare(strict_types=1);

/**
 * SOMSA HISOB — yagona kirish nuqtasi (front controller).
 *  - /api/* : JSON API
 *  - qolgan : Telegram Web App qobig'i (SPA)
 *
 * Loyiha ildizi (somsa-hisob/) public_html bilan yonma-yon turadi:
 *   /home/USER/public_html/...        <- shu fayl
 *   /home/USER/somsa-hisob/app/...    <- kod (public tashqarisida)
 */

$candidates = [
    dirname(__DIR__) . '/somsa-hisob',
    dirname(__DIR__),
];
$root = null;
foreach ($candidates as $candidate) {
    if (is_file($candidate . '/app/bootstrap.php')) {
        $root = $candidate;
        break;
    }
}
if ($root === null) {
    http_response_code(500);
    exit('Loyiha ildizi topilmadi.');
}
define('SOMSA_ROOT', $root);
require SOMSA_ROOT . '/app/bootstrap.php';

use Somsa\Core\Config;
use Somsa\Core\HttpException;
use Somsa\Core\Request;
use Somsa\Core\Response;
use Somsa\Core\Router;

$isHttps = (($_SERVER['HTTPS'] ?? 'off') === 'on') || (($_SERVER['SERVER_PORT'] ?? '') === '443');
$isLocal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);

// HTTPS majburiy (production)
if (Config::isProduction() && !$isHttps && !$isLocal) {
    $host = $_SERVER['HTTP_HOST'] ?? 'myxvest.ru';
    header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if ($isHttps) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

try {
    $request = Request::capture();

    if (!str_starts_with($request->path, '/api/') && $request->path !== '/api') {
        if (!in_array($request->method, ['GET', 'HEAD'], true)) {
            throw new HttpException(405, 'Bu so‘rov usuli qo‘llab-quvvatlanmaydi.', 'method_not_allowed');
        }
        header("Content-Security-Policy: default-src 'self'; script-src 'self' https://telegram.org; style-src 'self' 'unsafe-inline'; "
            . "img-src 'self' data: blob:; connect-src 'self'; font-src 'self'; object-src 'none'; base-uri 'self'; "
            . "form-action 'self'; frame-ancestors https://web.telegram.org https://*.telegram.org https://telegram.org");
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-cache');
        require SOMSA_ROOT . '/app/views/shell.php';
        exit;
    }

    $router = new Router();
    (require SOMSA_ROOT . '/app/routes.php')($router);
    $response = $router->dispatch($request);
    $response->send();
} catch (HttpException $e) {
    Response::error($e)->send();
}
