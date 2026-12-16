<?php
declare(strict_types=1);

/*
 * Test yuklagichi. Konfiguratsiya: config/config.example.php + phpunit.xml.dist dagi SHP_* muhit o‘zgaruvchilari.
 * DIQQAT: baza har ishga tushirishda QAYTA QURILADI. Faqat nomi “test” bo‘lgan bazaga ruxsat beriladi.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Config;
use Tests\Support\TestDatabase;

Config::load(SHP_ROOT . '/config/config.example.php');
date_default_timezone_set((string) Config::get('app.timezone', 'Asia/Tashkent'));
TestDatabase::rebuild();
