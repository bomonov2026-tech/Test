# SHASHLIK PRO — Xavfsizlik modeli

Bu hujjat Faza 1 dagi amalga oshirilgan himoya choralarini va qolgan tavakkallarni sanab o‘tadi.
Har faza oxirida yangilanadi.

## 1. Tahdidlar qisqacha

| Tahdid | Asosiy himoya |
|---|---|
| Parol taxmin qilish / brute-force | `login_failures` bo‘yicha bloklash (login va IP bo‘yicha), parol xeshlash |
| Sessiya o‘g‘irlash | Tasodifiy 256-bit token, DB da faqat SHA-256 hash, HttpOnly+Secure cookie, idle/absolute muddat |
| CSRF | Origin tekshiruvi + sessiyaga bog‘langan `X-CSRF-Token` (xavfli metodlar) |
| XSS | Barcha chiqish `h()` / `textContent` orqali; CSP; `innerHTML` faqat ishonchli shablon bilan |
| SQL injection | PDO prepared statements, `ATTR_EMULATE_PREPARES=false`, ORDER BY uchun whitelist |
| Privilege escalation | RBAC server tomonida; rol/ruxsat berishda “o‘zida yo‘q ruxsatni bera olmaslik” qoidasi |
| Soxta Telegram foydalanuvchi | `initData` HMAC-SHA256 serverda; `auth_date` muddati; frontend `user_id` ishonilmaydi |
| Hisob ma’lumotlarini oshkor qilish | Login xato xabari umumiy; parolni tiklash so‘rovi har doim bir xil javob |
| Sirlarning sizishi | Bot tokeni, `app_key`, DB parol — faqat `config.php`/muhit; log’da maskalash |
| Ma’lumotlar bazasi fayllarini yuklab olish | `.htaccess` lar, `storage/`, `config/` ochiq emas; document root = `public/` |
| Clickjacking | Web: `X-Frame-Options: DENY`, `frame-ancestors 'none'`. Mini App: faqat Telegram domenlari |

## 2. Autentifikatsiya

- **Parol:** `password_hash()` (PHP `PASSWORD_DEFAULT`), `password_verify()`, `needsRehash` bilan yangilanadi.
  Minimum uzunlik 10 (sozlanadi), kamida bitta harf va bitta raqam, login nomini o‘z ichiga olmasin,
  maksimum 72 bayt (bcrypt cheklovi, jimgina kesilmasin deb).
- **Foydalanuvchi yo‘q bo‘lsa ham** parol tekshiruvi bajariladi (vaqt bo‘yicha foydalanuvchi mavjudligini bilish qiyin).
- **Xato xabari:** “Login yoki parol noto‘g‘ri” — mavjudlik va faollik oshkor qilinmaydi (sabab faqat `login_logs` da).
- **Rate-limit:** `login_failures` da 15 daqiqada: login bo‘yicha 5 ta, IP bo‘yicha 30 ta muvaffaqiyatsiz urinish.
  Bloklangan javob `429` + `Retry-After`. Muvaffaqiyatli kirishda login bo‘yicha hisoblagich tozalanadi.
- **Parolni tiklash:**
  - Admin `users.manage` bilan bir martalik havola yaratadi (60 daqiqa, faqat bir marta ko‘rsatiladi).
  - O‘z-o‘zidan tiklash: email yoqilgan bo‘lsa. Javob har doim bir xil; token 32 bayt, DB da hash.
  - Token ishlatilgach yoki yangi token berilganda eski tokenlar bekor qilinadi.
  - Tiklashdan keyin barcha sessiyalar bekor qilinadi.
- **Parolni o‘zgartirish:** joriy parol talab qilinadi; boshqa sessiyalar bekor qilinadi.
- **`must_change_password`:** serverda majburlanadi (faqat `me`, `password`, `logout` ruxsat).

## 3. Sessiyalar

- Token: `random_bytes(32)` → hex (64 belgi). Cookie: `shp_session`.
- DB da: `token_hash = SHA-256(token)`, `channel`, `ip`, `user_agent`, `created_at`, `last_seen_at`, `expires_at`, `revoked_at`.
- Yangi login har doim **yangi** token beradi; oldingi cookie bo‘lsa bekor qilinadi (session fixation oldi olinadi).
- Muddat: absolyut `session_ttl_minutes` (480), bo‘sh turish `session_idle_minutes` (120). `last_seen_at` har 60 soniyada yangilanadi (DB yuklamasini kamaytirish).
- Foydalanuvchi o‘chirilsa yoki bloklansa — sessiyalar keyingi so‘rovda rad etiladi.
- Cookie atributlari: `HttpOnly`, `Secure`, `Path=/`; web uchun `SameSite=Strict`; Telegram Mini App uchun `SameSite=None` (iframe uchun zarur, CSRF token bilan kompensatsiyalanadi).

## 4. CSRF

- Xavfli metodlarda (`POST`, `PUT`, `PATCH`, `DELETE`):
  1. `Origin` sarlavhasi bo‘lsa, `app.base_url` bilan mos kelishi shart.
  2. Sessiya bo‘lsa, `X-CSRF-Token` sessiyaga bog‘langan HMAC bilan mos kelishi shart (`hash_equals`).
- Token cookie’da emas — brauzer avtomatik yubormaydi, shu sababli cross-site so‘rov uni olmaydi.
- Login oldidan ham `Origin` tekshiriladi.

## 5. Telegram autentifikatsiyasi

Rasmiy algoritm (Telegram WebApp):

1. `initData` ni `&` bo‘yicha bo‘lib, har bir `key=value` ni URL-decode qilish.
2. `hash` ni olib tashlash; qolganlarini kalit bo‘yicha alfavit tartibida `key=value` qilib `\n` bilan birlashtirish (`data_check_string`).
3. `secret_key = HMAC_SHA256(key="WebAppData", data=bot_token)` (raw bayt).
4. `expected = HEX(HMAC_SHA256(key=secret_key, data=data_check_string))`; `hash_equals` bilan solishtirish.
5. `auth_date` ni tekshirish: `now − auth_date ≤ telegram.auth_max_age_seconds` (standart 3600 s) va kelajakda emas (≤ 60 s farq).
6. `user.id` bo‘yicha `users.telegram_id` dan foydalanuvchi topiladi. Topilmasa yoki nofaol bo‘lsa — `403`, `login_logs` ga `telegram_denied` (Telegram ID yozilmaydi).

Frontend `user_id` ni hech qachon yubormaydi; faqat `initData` xom matni. Bot tokeni brauzerga chiqmaydi.

## 6. Ruxsatlar (RBAC)

- Har marshrut `perm` bilan belgilanadi; tekshiruv **serverda**. Frontend’dagi menyu yashirish — faqat UX.
- `super_admin` — bypass. Uni faqat `super_admin` boshqaradi.
- Rol yoki ruxsat berishda: foydalanuvchi o‘zida bo‘lmagan ruxsatni bera olmaydi.
- Foydalanuvchi o‘zini blokdan chiqara olmaydi / o‘z rolini tushira olmaydi (last-admin himoyasi bilan birga).
- Rol matritsasidan o‘zining `roles.manage` ruxsatini olib tashlash taqiqlangan (o‘zini qulflamaslik uchun).

## 7. Kiritish va chiqish

- Barcha kiritish `Validator` orqali: tur, uzunlik, format, ruxsat etilgan qiymatlar ro‘yxati.
- JSON hajmi cheklangan (256 KB). Noto‘g‘ri JSON → `400`.
- Chiqish: JSON `Content-Type: application/json; charset=utf-8`, `X-Content-Type-Options: nosniff`.
- Saralash va sahifalash: ustun nomlari whitelist orqali; `per_page` ≤ 100.

## 8. Audit va loglar

- Audit: kim (user_id, channel), nima (action, entity), eski/yangi qiymat (parol va tokenlar **yozilmaydi**), IP, vaqt.
- Login hodisalari: `login_logs`.
- Ilova logi: `storage/logs/app-*.log` — kalit nomida `pass`, `token`, `secret`, `init_data`, `hash`, `bot` bo‘lgan maydonlar maskalanadi.
- Ilova xatolari (500) foydalanuvchiga batafsil ko‘rsatilmaydi (`app.debug=false`).

## 9. HTTP sarlavhalar va CSP

- `X-Content-Type-Options: nosniff`, `Referrer-Policy: no-referrer`.
- Web: `X-Frame-Options: DENY`; CSP: `default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; object-src 'none'; base-uri 'self'; form-action 'self'`.
- Telegram Mini App (`/tg`): `script-src 'self' https://telegram.org`, `frame-ancestors https://web.telegram.org https://*.telegram.org 'self'`.
- Inline `<script>` yo‘q (barcha JS — tashqi fayl).

## 10. Fayl tizimi va maxfiy fayllar

- Hujjat ildizi: `shashlik-pro/public/`. `config/`, `app/`, `storage/`, `database/`, `tests/`, `bin/` — ochiq emas.
- Hujjat ildizi noto‘g‘ri sozlansa ham ikki qatlam himoya: `.htaccess` (Apache) va `storage/.htaccess`, `config/.htaccess` (`Require all denied`).
- Yuklash (upload) Faza 2+ da: MIME/magic-bytes tekshiruvi, nomi random, `storage/uploads/` da ochiq emas.

## 11. Ma’lum cheklovlar (Faza 1)

- Audit va login jadvallari **ilova darajasida** immutable; DB trigger yo‘q (cPanel ruxsatiga bog‘liq). Faza 8 da.
- Ikki faktorli autentifikatsiya yo‘q. Admin hisoblari uchun kuchli parol va `Origin`-ga ishonish kerak.
- IP manzili faqat `REMOTE_ADDR` dan olinadi. Reverse proxy/Cloudflare ortida bo‘lsa, rate-limit barcha foydalanuvchilarni bir IP deb hisoblaydi — `security.trusted_proxies` Faza 8 da.
- `initData` replay: `auth_date` muddati bilan cheklangan (1 soat). Har bir init’ni bir martalik qilish Faza 7 da ko‘rib chiqiladi.
- Telegram Mini App’dagi `SameSite=None` cookie brauzer sozlamalariga (third-party cookie cheklovi) bog‘liq; bunday holatda sessiya qayta tiklanadi (Mini App qayta ochilganda `initData` bilan qayta kiradi).

## 12. Xavfsizlik bo‘yicha operatsion tavsiyalar

- `config/config.php` faqat `root:www-data`, `640` ruxsat bilan.
- `app_key` — 64 belgili tasodifiy hex; uni o‘zgartirish barcha sessiyalar va tiklash tokenlarini bekor qiladi.
- Bot tokeni tasodifan oshkor bo‘lsa — BotFather’da `/revoke` qiling va `config.php` ni yangilang.
- Birinchi super admin’dan keyin uning parolini darhol almashtiring; `create-admin` buyrug‘i faqat serverda ishlatiladi.
