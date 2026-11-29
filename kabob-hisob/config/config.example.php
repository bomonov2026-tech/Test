<?php
/**
 * KABOB HISOB — namuna konfiguratsiya.
 *
 * Bu faylni "config.php" nomi bilan nusxalang va qiymatlarni to'ldiring.
 * config.php gitga kirmaydi va public papkadan TASHQARIDA turishi kerak.
 */
return [
    'app' => [
        'name'     => 'KABOB HISOB',
        // local = lokal test (dev-login yoqilishi mumkin), production = cPanel
        'env'      => 'production',
        'debug'    => false,
        'timezone' => 'Asia/Tashkent',
        'currency' => 'UZS',
    ],

    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'cpanel_kabob',
        'user' => 'cpanel_kabob_user',
        'pass' => 'CHANGE_ME',
    ],

    'telegram' => [
        // BotFather'dan olingan token. initData imzosini tekshirish uchun kerak.
        'bot_token' => 'CHANGE_ME:BOT_TOKEN',
        // Birinchi "owner" hisobi shu Telegram ID bilan avtomatik yaratiladi.
        'owner_telegram_id' => 0,
        // initData qancha vaqt amal qiladi (sekund).
        'max_auth_age' => 86400,
    ],

    'auth' => [
        'session_name'     => 'KHSESS',
        'session_lifetime' => 43200,   // 12 soat
        // Faqat app.env = local bo'lganda ishlaydi: Telegram'siz test login.
        'dev_login'        => false,
    ],
];
