<?php
/*
 * SHASHLIK PRO — konfiguratsiya namunasi.
 *
 * 1. Nusxa oling:   cp config/config.example.php config/config.php
 * 2. Qiymatlarni to‘ldiring. config.php GIT’GA KIRMAYDI (.gitignore).
 * 3. Sirlarni fayl o‘rniga server muhit o‘zgaruvchilari orqali ham berish mumkin:
 *    SHP_DB_NAME, SHP_DB_USER, SHP_DB_PASS, SHP_DB_HOST, SHP_DB_PORT,
 *    SHP_APP_KEY, SHP_BOT_TOKEN, SHP_BASE_URL
 *
 * Bu faylda HAQIQIY SIRLAR BO‘LMASIN.
 */
return [
    'app' => [
        'name'        => 'SHASHLIK PRO',
        'env'         => 'production',               // production | local
        'debug'       => false,                      // production’da doim false
        'timezone'    => 'Asia/Tashkent',
        'currency'    => 'UZS',
        'locale'      => 'uz',
        // Hujjat ildizi bilan bir xil bo‘lishi shart (CSRF Origin tekshiruvi va parolni tiklash havolalari uchun).
        'base_url'    => 'https://myxvest.ru',
        // Kamida 32 belgi. Yaratish: php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
        // O‘zgartirilsa: barcha sessiyalar va tiklash havolalari bekor bo‘ladi.
        'app_key'     => '',
    ],

    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'shashlik_pro',
        'user'    => '',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],

    'security' => [
        'cookie_secure'              => true,   // faqat local HTTP ishlatsangiz false
        'session_ttl_minutes'        => 480,    // absolyut muddat
        'session_idle_minutes'       => 120,    // bo‘sh turish chegarasi
        'login_max_attempts'         => 5,      // bitta login uchun, oyna ichida
        'login_max_attempts_ip'      => 30,     // bitta IP uchun, oyna ichida
        'login_window_minutes'       => 15,
        'password_reset_ttl_minutes' => 60,
        'password_reset_max_requests'=> 3,      // bitta foydalanuvchi uchun, 15 daqiqada
        'min_password_length'        => 10,
    ],

    'telegram' => [
        // BotFather tokeni. Faqat serverda. Brauzerga hech qachon chiqmaydi.
        'bot_token'            => '',
        // Standart bot username (admin paneldagi “Sozlamalar” ustun turadi).
        'bot_username'         => '',
        // initData ning maksimal yoshi (soniya). Telegram tavsiyasi: kamroq.
        'auth_max_age_seconds' => 3600,
    ],

    'mail' => [
        // Parolni tiklash havolasini email orqali yuborish. Hosting mail() ni qo‘llasa yoqing.
        'enabled'   => false,
        'from'      => 'no-reply@myxvest.ru',
        'from_name' => 'SHASHLIK PRO',
    ],
];
