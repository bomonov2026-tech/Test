# SHASHLIK PRO — Arxitektura

Bu hujjat loyihaning tuzilmasi, qatlamlari va asosiy qarorlarini tavsiflaydi.
Amaldagi bosqich: **Faza 1** (poydevor). Qolgan fazalar `DEVELOPMENT_PLAN.md` da.

## 1. Asosiy qaror: bitta backend, ikkita interfeys

```
 Web Admin Panel (brauzer, /)          Telegram Mini App (/tg)
        │  fetch + JSON (cookie)              │  fetch + JSON (cookie, SameSite=None)
        └──────────────┬──────────────────────┘
                       ▼
            REST-uslubidagi API  (/api/...)
                       ▼
     Middleware: Auth → CSRF → Permission
                       ▼
          Controllers  (HTTP ↔ servis, faqat kirish/chiqish)
                       ▼
          Services     (biznes-mantiq, tranzaksiya, audit)
                       ▼
     MySQL 8 / MariaDB  (InnoDB, utf8mb4, DECIMAL, FK)
```

- Web va Telegram **bir xil** API, servislar va bazadan foydalanadi. Hisob-kitob
  alohida joyda yo‘q — buxgalteriya tizimi ikki marta yozilmaydi.
- Frontend bitta (`public/assets/js`). `data-mode="web" | "tg"` ga qarab
  navigatsiya (yon panel yoki pastki menyu) va autentifikatsiya oqimi tanlanadi.
- Telegram autentifikatsiyasi **serverda** tekshiriladi (`initData` HMAC-SHA256).
  Frontend yuborgan `user_id` hech qachon ishonchli deb qabul qilinmaydi.

## 2. Texnologiyalar

| Qatlam | Tanlov | Sabab |
|---|---|---|
| Backend | PHP 8.2+ (8.3 tavsiya), `declare(strict_types=1)` | cPanel mosligi |
| Ma’lumotlar bazasi | MySQL 8 / MariaDB 10.6+, InnoDB, utf8mb4 | Hosting standarti, tranzaksiya va FK |
| DB kirish | PDO, prepared statements, `ATTR_EMULATE_PREPARES=false` | SQL injection oldini olish |
| Frontend | Vanilla JS (ES2019+), CSS3, Fetch API | Build-tool talab qilinmaydi |
| Autoload | Ichki PSR-4 autoloader (`app/bootstrap.php`) | Composer kerak emas (ishlab chiqarishda) |
| Testlar | PHPUnit (faqat dev, `composer.json`) | Standart, CI ga mos |

**Composer ishlab chiqarishda shart emas.** Ishlab chiqarish runtime’da tashqi
kutubxona yo‘q. Composer faqat testlar uchun.

## 3. Katalog tuzilmasi

```
shashlik-pro/
├── PROJECT_ARCHITECTURE.md   ← shu hujjat
├── DATABASE_SCHEMA.md        ← jadvallar, indekslar, qoidalar
├── DEVELOPMENT_PLAN.md       ← fazalar va holat
├── SECURITY.md               ← xavfsizlik modeli
├── README.md
├── composer.json             ← faqat dev (PHPUnit)
├── phpunit.xml.dist
├── .htaccess                 ← public/ dan tashqarini bloklaydi
├── config/
│   ├── config.example.php    ← nusxa oling → config.php (git’da yo‘q)
│   ├── rbac.php              ← ruxsatlar katalogi va standart rollar
│   └── modules.php           ← dashboard uchun modul yo‘l xaritasi
├── app/
│   ├── bootstrap.php         ← autoloader, konfiguratsiya, xato boshqaruvi
│   ├── Core/                 ← Config, Database, Router, Request, Response, Validator, Context, Permission, Logger, Crypto, Clock, View, Cookie, HttpException
│   ├── Middleware/           ← AuthMiddleware, CsrfMiddleware, PermissionMiddleware
│   ├── Controllers/          ← PageController, AuthController, DashboardController, UserController, RoleController, AuditController, SettingsController
│   ├── Services/             ← SessionService, AuthService, TelegramAuthService, PasswordService, PasswordResetService, RateLimiter, UserService, RoleService, AuditService, LoginLogService, SettingsService, DashboardService, MailService
│   ├── Database/             ← Migrator, Seeders/ (RbacSeeder, SettingsSeeder)
│   └── Views/                ← layout.php, app.php, login.php, reset.php, telegram.php, error.php
├── routes/
│   ├── api.php               ← /api/* marshrutlari
│   └── web.php               ← sahifa marshrutlari
├── database/
│   └── migrations/           ← 001_foundation.sql, … (tartib bo‘yicha, bir marta)
├── bin/                      ← CLI: migrate.php, create-admin.php, doctor.php
├── public/                   ← Hujjat ildizi (document root). Faqat shu papka ochiq.
│   ├── index.php             ← front controller
│   ├── .htaccess
│   └── assets/{css,js}/
├── storage/                  ← logs/, uploads/, exports/, backups/ (ochiq emas)
├── tests/                    ← Unit/, Integration/
└── docs/DEPLOYMENT.md        ← o‘rnatish, cPanel, Telegram bot, cron, backup
```

### Qatlam qoidalari
- **Controller** faqat: so‘rovni validatsiya qiladi (`Validator`), servisni chaqiradi,
  `Response` qaytaradi. SQL yozmaydi.
- **Service** biznes-qoidalar, tranzaksiya, qulflar (`SELECT … FOR UPDATE`) va
  audit yozuvini bajaradi.
- **Middleware** autentifikatsiya, CSRF va ruxsatni marshrutdan oldin tekshiradi.
- **Models**: Faza 1 da alohida Model klasslari yo‘q — o‘qish/yozish servislarda
  parametrlangan SQL orqali. Murakkablik oshgach (Faza 2+) `Models/` qo‘shiladi.
  Bu og‘ish shu hujjatda qayd etilgan.
- **Views** faqat HTML skeleton; ma’lumotlar JS orqali API dan keladi.

## 4. So‘rov oqimi

1. `public/index.php` → `shp_boot()` (config, timezone, logger).
2. `Request::capture()` — metod, yo‘l (base path olib tashlangan), sarlavhalar, cookie, IP.
3. `Router::handle()`:
   1. Marshrut mosligini topish (topilmasa `404`, metod noto‘g‘ri bo‘lsa `405`).
   2. `auth=true` bo‘lsa `AuthMiddleware` — cookie → sessiya → foydalanuvchi.
      `must_change_password` bo‘lsa faqat parol o‘zgartirish va chiqish ruxsat etiladi.
   3. Xavfli metodlarda (`POST/PUT/PATCH/DELETE`) `CsrfMiddleware`:
      `Origin` tekshiruvi + sessiyaga bog‘langan `X-CSRF-Token`.
   4. `perm` bo‘lsa `PermissionMiddleware` — `403`.
   5. Kontroller metodi `Response` qaytaradi.
4. Istisnolar: `HttpException` → JSON/HTML xato; boshqa xatolar → log + umumiy `500`.
5. `Response::send()` — sarlavhalar, cookie, body.

## 5. Vaqt va valyuta

- **Vaqt zonasi:** `Asia/Tashkent` (PHP `date_default_timezone_set`, MySQL session `+05:00`).
  Barcha `DATETIME` qiymatlari PHP tomonidan Toshkent vaqti bilan yoziladi (`Clock::now()`).
  Solishtirishlar ham PHP vaqti bilan. `NOW()` ishlatilmaydi — shunda test’da vaqtni “muzlatish” mumkin.
- **Valyuta:** UZS, butun so‘m. Pul va miqdorlar `DECIMAL` (Faza 2+). Float ishlatilmaydi.
- **Til:** O‘zbek lotin (default). Xato matnlari va UI shu tilda.

## 6. Sessiya va autentifikatsiya modeli

- Login muvaffaqiyatli bo‘lganda: 256-bit tasodifiy token yaratiladi, cookie’ga yoziladi,
  bazada faqat `SHA-256(token)` saqlanadi (`user_sessions.token_hash`).
- CSRF tokeni saqlanmaydi: `HMAC(app_key, "csrf|" . sha256(token))`. Shu tufayli
  `/api/auth/me` da qayta chiqarish mumkin.
- Cookie: `shp_session`, `HttpOnly`, `Secure`.
  - Web: `SameSite=Strict`.
  - Telegram Mini App: `SameSite=None` (iframe ichida ishlashi uchun), CSRF token majburiy.
- Idle va absolyut muddat (`security.session_idle_minutes`, `session_ttl_minutes`).
- Parol o‘zgarganda yoki tiklanganda boshqa barcha sessiyalar bekor qilinadi.

Batafsil: `SECURITY.md`.

## 7. Ruxsatlar (RBAC)

- Ruxsat kodlari: `modul.amal` (masalan `users.manage`, `reports.financial`).
- Katalog va standart rollar: `config/rbac.php`. Seeder ularni bazaga yozadi.
- Rollar va ruxsatlar **admin panel orqali** o‘zgartiriladi (`roles.manage`). Standart qiymatlar
  faqat yangi rol yaratilganda qo‘llanadi — admin o‘zgartirgan matritsa qayta seed’da bekor bo‘lmaydi.
- `super_admin` tizim roli: barcha ruxsatlar, tahrirlab bo‘lmaydi, o‘chirib bo‘lmaydi.
- **Ruxsat berish cheklovi:** rol yoki ruxsat berayotgan foydalanuvchi o‘zida bo‘lmagan
  ruxsatni boshqaga bera olmaydi (`super_admin` bundan mustasno). Shu bilan privilege escalation oldi olinadi.

## 8. Audit va tarix

- `audit_logs` — har muhim o‘zgarish (kim, qachon, nima, eski/yangi qiymat, IP, kanal).
  Yozuvlar servis darajasida o‘zgartirilmaydi/o‘chirilmaydi (`AuditService` da UPDATE/DELETE yo‘q).
- `login_logs` — muvaffaqiyatli/muvaffaqiyatsiz kirishlar, chiqishlar, bloklashlar.
  Foydalanuvchi o‘chirilsa ham tarix saqlanadi (FK yo‘q).
- Moliyaviy/inventar tranzaksiyalar (Faza 2+) hech qachon o‘chirilmaydi — bekor qilish **teskari yozuv** orqali.

## 9. Konfiguratsiya va sirlar

- Sirlar (`bot_token`, `app_key`, DB parol) faqat `config/config.php` yoki server muhit o‘zgaruvchilari
  (`SHP_*`) orqali. Git’ga kirmaydi. Brauzerga hech qachon yuborilmaydi.
- `config/config.php` hujjat ildizidan tashqarida ham, `public/.htaccess` va
  `app/.htaccess`-ga o‘xshash qoidalar bilan ham himoyalangan.

## 10. Xatolar va loglar

- API xatolari yagona shaklda: `{"error": {"code", "message", "fields"}}`.
- Muvaffaqiyatli javob: `{"data": …, "meta": …}`.
- Loglar: `storage/logs/app-YYYY-MM-DD.log`. Parol, token, `initData`, bot tokeni
  kalit nomlari bo‘yicha avtomatik maskalanadi (`Logger`).
- `app.debug=false` (production) — xato matni foydalanuvchiga umumiy ko‘rinishda chiqadi.

## 11. Hozirgi holat (Faza 1)

Amalga oshirilgan: poydevor, migratsiyalar, autentifikatsiya (web + Telegram), sessiyalar,
CSRF, login rate-limit, parolni tiklash, foydalanuvchi/rol/ruxsat boshqaruvi, audit va kirish tarixi,
sozlamalar, dashboard (faqat xavfsizlik va foydalanuvchi ko‘rsatkichlari), web admin shell,
Telegram Mini App shell. Qolgan modullar — `DEVELOPMENT_PLAN.md`.
