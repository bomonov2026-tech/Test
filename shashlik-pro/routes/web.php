<?php
declare(strict_types=1);

/*
 * HTML sahifa marshrutlari. Autentifikatsiyani sahifaning o‘zi tekshiradi (auth=false).
 */

use App\Controllers\PageController;
use App\Core\Router;

return static function (Router $r): void {
    $r->get('/', [PageController::class, 'app'], ['auth' => false]);
    $r->get('/login', [PageController::class, 'login'], ['auth' => false]);
    $r->get('/reset', [PageController::class, 'reset'], ['auth' => false]);
    $r->get('/tg', [PageController::class, 'telegram'], ['auth' => false]);
};
