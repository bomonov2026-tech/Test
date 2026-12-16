# SHASHLIK PRO — o‘rnatish (cPanel / shared hosting)

## 1. Fayllar
- Hosting papkasiga loyiha fayllarini joylang. Veb-ildiz (document root) **`public/`** bo‘lishi kerak
  (domen → `public/`). Agar hosting faqat `public_html` ni ishlatsa, `public/` ichidagi fayllarni
  `public_html` ga, qolganlarini esa undan yuqoriroq papkaga qo‘ying va `SHP_ROOT` yo‘lini moslang.
- Ildizdagi va `app/`, `config/`, `database/`, `routes/`, `storage/`, `bin/`, `tests/` uchun `.htaccess`
  (“Require all denied”) fayllari o‘chirilmasin.

## 2. PHP
- PHP 8.2 yoki yuqori; `pdo_mysql`, `mbstring`, `json`, `openssl` yoqilgan.
- cPanel → MultiPHP: domen uchun PHP 8.2+ tanlang.

## 3. Ma’lumotlar bazasi
- cPanel → MySQL Databases: baza, foydalanuvchi va to‘liq huquq (ALL PRIVILEGES) yarating.
- Bazaning kodlashi: `utf8mb4_unicode_ci`.

## 4. Sozlamalar
```bash
cp config/config.example.php config/config.php
```
`config/config.php` da to‘ldiring: `app.base_url` (https://...), `db.*`, `security.app_key`
(kamida 32 belgi, tasodifiy: `php -r "echo bin2hex(random_bytes(32));"`), `telegram.bot_token`.
Fayl ruxsati: `chmod 600 config/config.php`.

Muhit o‘zgaruvchilari ham ishlaydi: `SHP_DB_HOST`, `SHP_DB_NAME`, `SHP_DB_USER`, `SHP_DB_PASS`,
`SHP_APP_KEY`, `SHP_BASE_URL`, `SHP_BOT_TOKEN`.

## 5. Tekshiruv va migratsiya
```bash
php bin/doctor.php          # barcha FAIL lar tuzatilmaguncha davom etmang
php bin/migrate.php         # jadvallar va rollar/ruxsatlar
php bin/migrate.php --status
php bin/create-admin.php --username=admin --name="Ism Familiya" --email=admin@example.com
```
`create-admin` parolni yashirin so‘raydi (argumentda bermang). Birinchi kirishda parol almashtirish
talab qilinadi.

## 6. HTTPS
- SSL sertifikatni (Let’s Encrypt / cPanel AutoSSL) yoqing. Ilova HTTP ni HTTPS ga yo‘naltiradi,
  session cookie faqat `Secure` bilan yuboriladi.

## 7. Telegram Mini App
- @BotFather da bot yarating, tokenni `telegram.bot_token` ga qo‘ying.
- Mini App URL: `https://<domen>/tg`. Sozlamalar sahifasida `bot_username`, `mini_app_url` ni kiriting.
- Foydalanuvchi Telegram ID sini admin panelda foydalanuvchi profiliga ulaydi; ulanmagan Telegram
  hisoblar kira olmaydi (`TELEGRAM_NOT_LINKED`).
- Webhook va bot buyruqlari: **Phase 7 (hali yo‘q)**.

## 8. Cron va backup
- Hisobot/eslatma cron va avtomatik backup: **Phase 8 (hali yo‘q)**. Hozircha `bin/` skriptlari
  qo‘lda ishlatiladi.

## 9. Yangilash
1. Zaxira: baza eksporti (cPanel → phpMyAdmin) va `config/config.php` nusxasi.
2. Yangi fayllarni yuklang (`config/config.php` va `storage/` ga tegmang).
3. `php bin/migrate.php` (yangi migratsiyalar avtomatik qo‘llanadi, takror ishga tushirish xavfsiz).
4. `php bin/doctor.php`.

## Ma’lum cheklovlar
Batafsil: `SECURITY.md` va `DEVELOPMENT_PLAN.md`.
