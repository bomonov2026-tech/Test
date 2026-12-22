<?php
/**
 * SOMSA HISOB — konfiguratsiya namunasi.
 *
 * Bu faylni "config/config.php" nomi bilan nusxalang va qiymatlarni to'ldiring.
 * config.php FAYLI HECH QACHON GITGA VA PUBLIC_HTML ICHIGA QO'YILMASIN.
 */
return [
    'app' => [
        'name'             => 'SOMSA HISOB',
        'env'              => 'production',          // production | development
        'url'              => 'https://myxvest.ru',
        // Kalit: openssl rand -hex 32 bilan yarating (kamida 32 belgi). Kodlar indeksi shu kalit bilan hisoblanadi.
        'key'              => 'CHANGE_ME_TO_64_RANDOM_HEX_CHARS',
        'timezone'         => 'Asia/Tashkent',
        'session_ttl'      => 43200,                 // sessiya muddati, sekund (12 soat)
        'initdata_max_age' => 86400,                 // Telegram initData yangiligi (login uchun), sekund
        'base_path'        => '',                    // domen ildizida bo'lsa bo'sh qoldiring
    ],
    'db' => [
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'CHANGE_ME_DB_NAME',
        'user'    => 'CHANGE_ME_DB_USER',
        'pass'    => 'CHANGE_ME_DB_PASSWORD',
        'charset' => 'utf8mb4',
    ],
    'telegram' => [
        'bot_token'  => 'CHANGE_ME_BOT_TOKEN',       // @BotFather dan
        'channel_id' => '@CHANGE_ME_CHANNEL',        // kanal @username yoki -100xxxxxxxxxx ID
        'bot_admin'  => true,                        // bot kanalda admin bo'lishi shart
    ],
    'security' => [
        'login_max_attempts' => 5,                   // noto'g'ri kod urinishlari
        'login_lock_minutes' => 15,                  // bloklash vaqti
        'rate_window_minutes' => 15,
    ],
    'paths' => [
        // Storage papkasi public_html tashqarisida bo'lishi kerak
        'storage' => __DIR__ . '/../storage',
    ],
];
