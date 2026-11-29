# KABOB HISOB — bitta faylli versiya (PHP 7.4+)

Butun ilova bitta `index.php` faylida: API, ma'lumotlar bazasi jadvallarini avtomatik yaratish, HTML, CSS va JavaScript (Telegram Wallet uslubidagi Mini App). Funksiyalar ko'p faylli versiya bilan bir xil.

## Talablar
- PHP **7.4** yoki yangiroq (7.4, 8.0–8.3), kengaytmalar: `pdo_mysql`, `mbstring`, `json`
- MySQL 5.7+/8.0 yoki MariaDB 10.3+
- HTTPS (Telegram Mini App talabi)

## O'rnatish (cPanel)
1. cPanel → *MySQL Databases*: baza va foydalanuvchi yarating (ALL PRIVILEGES).
2. `index.php` ni oching va fayl boshidagi **CONFIG** bo'limini to'ldiring:
   - `db` — baza nomi, foydalanuvchi, parol
   - `telegram.bot_token` — BotFather tokeni
   - `telegram.owner_telegram_id` — sizning Telegram ID (birinchi owner shu bilan yaratiladi)
3. Faylni domen papkasiga yuklang, masalan `public_html/index.php` (yoki `public_html/kabob/index.php`).
4. Brauzerda yoki Telegram'da oching — jadvallar va boshlang'ich ma'lumotlar (rollar, ruxsatlar, kabob/somsa, masalliqlar, xarajat kategoriyalari) **birinchi so'rovda avtomatik yaratiladi**.
   SSH bo'lsa, oldindan ham qilish mumkin: `php index.php install`, tekshirish: `php index.php check`.
5. BotFather → *Bot Settings* → *Menu Button*: `https://domeningiz.uz/` (yoki `https://domeningiz.uz/kabob/`).

`.htaccess` kerak emas: API shu faylning o'ziga `index.php?r=/yo'l` ko'rinishida murojaat qiladi.

## Xavfsizlik eslatmasi
Parol va bot token fayl ichida turadi. Fayl PHP sifatida bajarilgani uchun brauzerda ko'rinmaydi, lekin:
- faylni ochiq repoga yoki boshqa joyga nusxalamang;
- `app.env` ni `production`, `app.debug` ni `false` qoldiring;
- `dev_login` faqat lokal test uchun (`app.env = local` bo'lmasa baribir ishlamaydi).

## Yangilash (dasturchilar uchun)
PHP backend `index.php` ichida yoziladi. Sxema, seed, CSS, HTML va JS ko'p faylli loyihadan joylanadi:
```bash
python3 single/build.py      # database/, public/ dan single/index.php ga ko'chiradi
```
Testlar (PHP 7.4 da ham ishlaydi; test bazasi nomi `_test` bilan tugashi shart):
```bash
php tests/run-single.php                                   # 58 ta integratsion test
SINGLE=1 BASE=http://127.0.0.1:8098/ node tests/e2e-smoke.js   # brauzer testi
```
