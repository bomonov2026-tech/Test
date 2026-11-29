# KABOB HISOB — Telegram Mini App (oshxona ichki hisob-kitobi)

Kabob va somsa oshxonasining **ichki** hisob-kitobi, ombori, ishlab chiqarishi, savdosi, xarajatlari va hisobotlari uchun Telegram Mini App.

> **Bitta faylli versiya (PHP 7.4+):** [`single/index.php`](single/index.php) — butun ilova bitta faylda, `.htaccess` va migratsiya buyrug'isiz. Yo'riqnoma: [`single/README.md`](single/README.md).

> To'lov integratsiyasi yo'q (Click, Payme, Stripe, bank API va boshqalar). Ilova kassadagi to'lovni qayta ishlamaydi — faqat ichki hisob-kitob va boshqaruv uchun.

## Texnologiyalar

- **Backend:** PHP 8.2+ (framework yo'q, MVC'ga yaqin modulli arxitektura), PDO prepared statements
- **Ma'lumotlar bazasi:** MySQL 8.0+ (`utf8mb4`, InnoDB, DECIMAL pul/miqdor maydonlari, FK, indekslar)
- **Frontend:** HTML5, CSS3, JavaScript ES6 (framework yo'q), Telegram Web Apps SDK
- **Hosting:** cPanel (Apache/LiteSpeed + PHP-FPM), HTTPS majburiy

## Papka tuzilmasi

```
kabob-hisob/
├── public/                     ← cPanel Document Root shu yerga ko'rsatiladi
│   ├── index.html              Mini App (SPA)
│   ├── index.php               API front controller (/api/*)
│   ├── .htaccess               /api → index.php, xavfsizlik sarlavhalari
│   └── assets/{css/app.css, js/app.js}
├── app/                        ← public'dan TASHQARIDA (web orqali ochilmaydi)
│   ├── bootstrap.php           autoload, xato boshqaruvi, konfiguratsiya
│   ├── routes.php              barcha API marshrutlari va ruxsatlar
│   ├── Core/                   Config, Database (PDO), Router, Auth (initData HMAC),
│   │                           Validator, Audit, Request/Response, RawResponse
│   ├── Controllers/            Auth, Inventory, Recipe, Production, Sales, Finance, Report, Admin
│   └── Services/               InventoryService (FIFO, tozalash, inventarizatsiya),
│                               RecipeService (versiyalar), ProductionService,
│                               SalesService (FIFO savdo, qaytarish, bekor qilish),
│                               ReportService (dashboard, hisobot, CSV), FinanceService
├── config/
│   └── config.example.php      namuna — config.php ga nusxalanadi (gitga kirmaydi)
├── database/
│   ├── migrations/001_init.sql schema (barcha jadvallar)
│   ├── migrate.php             migratsiya runner (CLI)
│   ├── seed.php                boshlang'ich ma'lumotlar (CLI)
│   └── seed.sql                seed'ning SQL varianti (phpMyAdmin uchun)
└── tests/
    ├── run.php                 integratsion testlar (58 ta, haqiqiy DB)
    ├── e2e-smoke.js            brauzer smoke-testi (Playwright)
    └── http-router.php         lokal dev server uchun router
```

## Ma'lumotlar bazasi (ERD)

```mermaid
erDiagram
    roles ||--o{ users : "role_code"
    roles ||--o{ role_permissions : ""
    permissions ||--o{ role_permissions : ""
    users ||--o{ audit_logs : ""
    suppliers ||--o{ purchases : ""
    purchases ||--|{ purchase_items : ""
    ingredients ||--o{ purchase_items : ""
    purchase_items ||--o| inventory_batches : "kirim → partiya"
    ingredients ||--o{ inventory_batches : ""
    inventory_batches ||--o| meat_trimmings : "go'sht tozalash"
    ingredients ||--o{ inventory_movements : ""
    stocktakes ||--o{ stocktake_items : ""
    products ||--o{ recipe_versions : ""
    recipe_versions ||--|{ recipe_items : ""
    ingredients ||--o{ recipe_items : ""
    recipe_versions ||--o{ production_batches : "snapshot"
    products ||--o{ production_batches : ""
    production_batches ||--|| product_batches : "tayyor partiya"
    products ||--o{ product_batches : ""
    sales ||--|{ sale_items : ""
    sale_items ||--o{ sale_item_costs : "FIFO iz"
    product_batches ||--o{ sale_item_costs : ""
    sale_items ||--o{ sale_returns : ""
    expense_categories ||--o{ expenses : ""
```

Asosiy jadvallar: `users, roles, permissions, role_permissions, settings, audit_logs, suppliers, ingredients, purchases, purchase_items, inventory_batches, meat_trimmings, inventory_movements, stocktakes, stocktake_items, products, recipe_versions, recipe_items, production_batches, product_batches, sales, sale_items, sale_item_costs, sale_returns, expense_categories, expenses`.

Pul: `DECIMAL(14,2)`. Miqdor (kg/litr): `DECIMAL(14,3)`. Birlik narxi: `DECIMAL(14,4)`.

## Rollar va ruxsatlar

| Ruxsat | Owner | Menejer | Oshpaz | Buxgalter |
|---|:-:|:-:|:-:|:-:|
| Bosh sahifa | ✅ | ✅ | ✅ | ✅ |
| Bosh sahifada foyda | ✅ | ❌ | ❌ | ❌ |
| Ombor ko'rish | ✅ | ✅ | ✅ | ✅ |
| Kirim, go'sht tozalash, inventarizatsiya | ✅ | ✅ | ❌ | ❌ |
| Retsept ko'rish / o'zgartirish | ✅ / ✅ | ✅ / ✅ | ✅ / ❌ | ❌ / ❌ |
| Ishlab chiqarish ko'rish / yozish | ✅ / ✅ | ✅ / ✅ | ✅ / ✅ | ❌ / ❌ |
| Savdo ko'rish / yaratish | ✅ / ✅ | ✅ / ✅ | ❌ / ❌ | ✅ / ❌ |
| Chegirma, qaytarish, bekor qilish | ✅ | ✅ | ❌ | ❌ |
| Xarajatlar | ✅ | ✅ | ❌ | ✅ (to'liq) |
| Hisobot (savdo, xarajat) | ✅ | ✅ | ❌ | ✅ |
| Hisobotda tannarx va **foyda** | ✅ | ❌ | ❌ | ❌ |
| Admin panel (xodimlar, rollar, audit) | ✅ | ❌ | ❌ | ❌ |
| Tizim sozlamalari | ✅ | ❌ | ❌ | ❌ |

Rol ruxsatlari `database/seed.php` (yoki `seed.sql`) da `role_permissions` jadvaliga yoziladi. Xodimning rolini va faolligini Admin panelda o'zgartirish mumkin; rol ruxsatlarini o'zgartirish uchun seed faylini tahrirlab qayta ishga tushiring.

## Hisoblash qoidalari

- **FIFO ombor:** har kirim alohida partiya. Chiqim eng eski partiyadan olinadi, qiymati aniq hisoblanadi.
- **Go'sht tozalash:** yalpi kirim − (suyak + yog' + chiqindi) = sof go'sht. Suyak/yog'/chiqindi omborga qaytmaydi, tannarx sof go'shtga o'tadi (birlik narx avtomatik oshadi). Tozalash faqat partiyadan hech narsa sarf qilinmagan bo'lsa mumkin va bir marta.
- **Retsept versiyalari:** versiya saqlangach o'zgarmaydi. Yangi retsept = yangi versiya. Ishlab chiqarish yozuvi `input_cost` ni snapshot sifatida saqlaydi — retsept keyin o'zgarsa ham eski tannarx o'zgarmaydi.
- **Ishlab chiqarish:** masalliqlar = retsept × porsiya (FIFO). Tayyor = ishlab chiqarildi − brak − chiqindi. Tannarx tayyor donalarga bo'linadi (`unit_cost`).
- **Savdo tannarxi:** sotilgan donalar tayyor partiyalardan FIFO bilan chiqariladi. Qaytarish xuddi o'sha partiyaga tannarxi bilan qaytadi.
- **Yalpi foyda** = sof savdo − sotilgan tannarx. **Sof foyda** = yalpi foyda − davr xarajatlari.
- **Tayyor, lekin sotilmagan** mahsulot tannarxi foydaga kirmaydi — u omborda tayyor qoldiq sifatida turadi.
- **Chegirma, qaytarish, bekor qilish** — har biri audit jurnaliga yoziladi. Bekor qilingan savdo hisobdan chiqariladi.

## cPanel'ga o'rnatish

### 1. Talablar
- PHP **8.2+** (cPanel → *MultiPHP Manager*): `pdo_mysql`, `mbstring`, `json` yoqilgan bo'lsin
- MySQL **8.0+** (yoki MariaDB 10.5+)
- **HTTPS** (AutoSSL / Let's Encrypt) — Telegram Mini App faqat HTTPS bilan ishlaydi

### 2. Ma'lumotlar bazasi
cPanel → *MySQL Databases*:
1. Baza yarating, masalan `cpanel_kabob`
2. Foydalanuvchi yarating, masalan `cpanel_kabob_user`, kuchli parol bilan
3. Foydalanuvchini bazaga qo'shing — **ALL PRIVILEGES**

### 3. Fayllarni yuklash
Terminal (SSH) yoki *File Manager* orqali `kabob-hisob/` papkasini home katalogiga joylang, masalan `/home/USER/kabob-hisob`.

### 4. Document Root
cPanel → *Domains* (yoki *Subdomains*) → domeningiz uchun **Document Root** = `kabob-hisob/public`.

`app/`, `config/`, `database/` papkalari web orqali ochilmasligi uchun Document Root ularning **ichida** bo'lmasligi kerak (shunday tuzilgan).

### 5. Konfiguratsiya
```bash
cd ~/kabob-hisob
cp config/config.example.php config/config.php
nano config/config.php
```
To'ldiring:
- `app.env` = `production`, `app.debug` = `false`
- `db.name`, `db.user`, `db.pass` — 2-bosqichdagi ma'lumotlar
- `telegram.bot_token` — BotFather'dan
- `telegram.owner_telegram_id` — sizning Telegram ID'ingiz (ID ni @userinfobot dan bilib oling). Birinchi kirishda owner hisobi shu ID bilan avtomatik yaratiladi.

### 6. Migratsiya va boshlang'ich ma'lumotlar
**Variant A — Terminal (tavsiya etiladi):**
```bash
php database/migrate.php            # schema (001_init.sql)
php database/migrate.php --status   # holat
php database/seed.php               # rollar, ruxsatlar, kategoriyalar, mahsulotlar, masalliqlar
```

**Variant B — phpMyAdmin (Terminal yo'q bo'lsa):**
1. Bazani tanlang → *Import* → `database/migrations/001_init.sql`
2. Keyin *Import* → `database/seed.sql`

Ikkala variant ham qayta ishga tushirilsa xavfsiz (idempotent).

### 7. BotFather
1. `@BotFather` → `/mybots` → botingiz → *Bot Settings* → *Menu Button* (yoki *Configure Mini App*)
2. URL: `https://domeningiz.uz/` (Document Root'dagi `index.html`)
3. Botni oching va Mini App'ni ishga tushiring — owner sifatida kiradi.

### 8. Birinchi sozlash (ilova ichida)
1. Owner: *Bosh sahifa* → Ombor → **Masalliqlar** qo'shing (go'sht, un, ko'mir, gaz, sixi...)
2. Mahsulotlar sahifasida (Bosh sahifadagi **Kabob** / **Somsa** bo'limi) — *Tahrirlash*: sotuv narxini kiriting
3. Kabob/somsa uchun **Yangi retsept versiyasi** yarating (1 porsiya uchun masalliq miqdori, kg/litr/dona)
4. Xodimlarni Admin paneldan qo'shing (Telegram ID bilan) va rol bering
5. Kirim → go'sht kirimi → Go'sht tozalash → Ishlab chiqarish → Savdo

## Lokal test (Telegram'siz)

`config/config.php` da:
```php
'app' => ['env' => 'local', 'debug' => true, ...],
'auth' => ['dev_login' => true, ...],
```
Test bazasi nomi `_test` bilan tugasin (masalan `kabob_test`). Keyin:
```bash
php database/migrate.php && php database/seed.php
php -S 127.0.0.1:8099 -t public tests/http-router.php
# brauzerda http://127.0.0.1:8099/ → "Test rejimi" → Telegram ID (owner uchun config dagi ID)
```
`dev_login` faqat `app.env = local` bo'lganda ishlaydi; productionda 404 qaytaradi.

## Testlar

```bash
php tests/run.php                 # 58 ta integratsion test (haqiqiy DB)
```
`tests/run.php` faqat `app.env=local` **va** DB nomi `_test` bilan tugagan bo'lsagina ishlaydi — production bazani tozalamaydi.

Brauzer smoke-testi (Playwright, Chromium):
```bash
php tests/run.php
php -S 127.0.0.1:8099 -t public tests/http-router.php &
node tests/e2e-smoke.js           # owner va oshpaz oqimi
```

Tekshirilgan: Telegram initData HMAC (to'g'ri/noto'g'ri/eskirgan), FIFO, go'sht tozalash, retsept versiyalari, ishlab chiqarish, savdo/qaytarish/bekor qilish, inventarizatsiya, moliyaviy ruxsatlar, CSRF (419), rol bo'yicha 403, validatsiya (422), UI oqimlari.

## Xavfsizlik

- Telegram **initData** serverda HMAC-SHA256 bilan tekshiriladi (`secret = HMAC(key="WebAppData", bot_token)`), `auth_date` muddati tekshiriladi.
- Sessiya: HttpOnly, `Secure` (HTTPS), `SameSite=None`, `session.use_strict_mode`. Login'da session ID yangilanadi.
- Har bir o'zgartiruvchi so'rov **CSRF token** (`X-CSRF-Token`) talab qiladi.
- Barcha SQL — PDO prepared statements. Kiritilgan ma'lumot server tomonida validatsiyadan o'tadi.
- Chiqish: frontend'da `esc()` orqali escape; print sahifada `htmlspecialchars`.
- Tranzaksiyalar: pul va ombor amallari `Database::transaction` ichida; xato bo'lsa to'liq rollback.
- `config/` va `app/` public'dan tashqarida; `config.php` gitga kirmaydi.
- Ruxsatlar har bir API marshrutida tekshiriladi; UI faqat ko'rsatadi, server baribir rad etadi.

## API qisqacha

| Metod | Yo'l | Ruxsat |
|---|---|---|
| POST | `/api/auth/telegram` | (initData) |
| GET | `/api/dashboard?period=day\|week\|month` | `dashboard.view` |
| GET/POST | `/api/inventory`, `/api/purchases`, `/api/batches/{id}/trim`, `/api/stocktakes` | `inventory.*` |
| GET/POST/PUT | `/api/products`, `/api/products/{id}/recipe` | `recipes.*` |
| GET/POST | `/api/production`, `/api/production/plan` | `production.*` |
| GET/POST | `/api/sales`, `/api/sales/{id}/returns`, `/api/sales/{id}/cancel` | `sales.*` |
| GET/POST/DELETE | `/api/expenses`, `/api/expense-categories` | `expenses.*` |
| GET | `/api/reports`, `/api/reports/export` (CSV), `/api/reports/print` (HTML→PDF) | `reports.view` |
| GET/POST/PUT | `/api/admin/users`, `/api/admin/roles`, `/api/admin/settings`, `/api/admin/audit` | `users.manage` / `settings.manage` |

Javob formati: `{"ok": true, "data": ...}` yoki `{"ok": false, "message": "...", "errors": {...}}`.

## Ma'lum cheklovlar

- **Excel:** hozircha CSV (UTF-8 BOM, `;` ajratgich) — Excel'da to'g'ridan-to'g'ri ochiladi. Haqiqiy `.xlsx` kerak bo'lsa, PhpSpreadsheet qo'shish mumkin.
- **PDF:** server tomonida PDF generatsiya qilinmaydi (kutubxonasiz). "PDF / chop" tugmasi hisobotni ochadi; brauzerda **Chop etish → PDF ga saqlash**.
- Qaytarishlar sotuv sanasi bo'yicha hisobga olinadi (qaytarilgan kun emas).
- Tozalash bekor qilinmaydi (qaytarib bo'lmaydi) — ehtiyot bo'ling.
- Pul hisoblari PHP float bilan 2 xonagacha yaxlitlanadi (bcmath talab qilinmaydi); juda katta hajmlarda bcmath ga o'tish tavsiya etiladi.
- Testlar MariaDB 10.11 da (`ONLY_FULL_GROUP_BY` va MySQL 8 `sql_mode` yoqilgan holda) o'tkazildi. MySQL 8.0 da ham shu sxema ishlashi kerak, lekin production'dan oldin `php tests/run.php` ni MySQL 8 da ham ishga tushiring.

## Yangilash

```bash
cd ~/kabob-hisob && git pull
php database/migrate.php        # yangi migratsiyalar bo'lsa
```
