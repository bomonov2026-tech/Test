<?php
/*
 * Modullar yo‘l xaritasi. Dashboard “Modul holati” kartasi shu ro‘yxatdan o‘qiydi.
 * status: 'ready' (ishlaydi) | 'phase' (rejalashtirilgan, hali yo‘q)
 * Ishlab chiqish tugagach status 'ready' ga o‘tkaziladi va tegishli API ulanadi.
 */
return [
    ['key' => 'auth',        'name' => 'Kirish va foydalanuvchilar',  'phase' => 1, 'status' => 'ready'],
    ['key' => 'telegram',    'name' => 'Telegram Mini App',            'phase' => 1, 'status' => 'ready'],
    ['key' => 'products',    'name' => 'Mahsulotlar va ta’minotchilar', 'phase' => 2, 'status' => 'phase'],
    ['key' => 'inventory',   'name' => 'Ombor va xarid (WAC)',          'phase' => 2, 'status' => 'phase'],
    ['key' => 'production',  'name' => 'Retsept va ishlab chiqarish',   'phase' => 3, 'status' => 'phase'],
    ['key' => 'sales',       'name' => 'POS va sotuv',                  'phase' => 4, 'status' => 'phase'],
    ['key' => 'cash',        'name' => 'Kassa va xarajatlar',           'phase' => 5, 'status' => 'phase'],
    ['key' => 'reports',     'name' => 'Hisobotlar va eksport',         'phase' => 6, 'status' => 'phase'],
];
