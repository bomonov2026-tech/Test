<?php
/**
 * Lokal HTTP test uchun router (PHP built-in server):
 *   php -S 127.0.0.1:8099 -t public tests/http-router.php
 * /api/... -> index.php (API); "/" -> index.html (production'da .htaccess shuni qiladi);
 * qolgan statik fayllar built-in server tomonidan beriladi.
 */
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/api')) {
    require __DIR__ . '/../public/index.php';
    return true;
}
if ($path === '/' || $path === '/index.html') {
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__ . '/../public/index.html');
    return true;
}
return false;
