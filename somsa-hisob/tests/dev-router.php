<?php
/**
 * Lokal ishga tushirish uchun router (faqat dev/test):
 *   php -S 127.0.0.1:8099 -t public_html tests/dev-router.php
 * Production'da Apache .htaccess shu vazifani bajaradi.
 */
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$file = dirname(__DIR__) . '/public_html' . $path;
if ($path !== '/' && is_file($file) && !str_ends_with($file, '.php')) {
    return false; // statik fayl (css, js, img)
}
require dirname(__DIR__) . '/public_html/index.php';
