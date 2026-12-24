# SHASHLIK HISOB — mavjud kodni tahlili va yangi tizim rejasi

Manba: `275621fa-index1.php` (2 059 345 bayt, 1 698 qator).
Ulushi: ~1,96 MB — ikkita base64 shrift (`FONT_REG_B64`, `FONT_BOLD_B64`, 26–27-qatorlar). Haqiqiy kod ~101 KB.
`php -l` (PHP 8.3): sintaksis xatosiz.

---

## 1. Umumiy arxitektura

| Qism | Qayerda | Izoh |
|---|---|---|
| Bitta fayl | `index.php` | Backend, HTML, CSS (`css()`), JS (inline) — hammasi bitta faylda |
| Ma’lumotlar bazasi | `data/shashlik.sqlite` (PDO SQLite) | Avtomatik yaratiladi, `.htaccess` bilan himoyalangan |
| Autentifikatsiya | Telegram `initData` (HMAC-SHA256) + admin ID ro‘yxati; ko‘ruvchi uchun umumiy parol (`view_hash`) | `tg_init_user()` 162–176-qatorlar |
| Hisobot | `render_day_png()` GD orqali PNG → Telegram `sendPhoto` | Shrift: DejaVu yoki o‘rnatilgan base64 |
| Marshrutlash | `handle_post()` bitta `switch ($a)` (POST), `render_app()` / `render_login()` (GET) | Har POST: CSRF tekshiruvi (323–328) |
| UI | Bitta sahifa, bo‘limlar `#hash` bilan almashadi (`.view`, drawer menyu) | `body.viewer` / `body.adm` klasslari bilan yashirish |

### Funksiyalar (asosiylari)
- **Sotuv:** `day_report()`, `day_figures()`, `handle_post` → `stock` (chiqdi / qaytgan, sotildi = chiqdi − qaytgan)
- **Ishlab chiqarish:** `prod` → `need_for()`, `ing_stock()`, `ing_mass_per_kg()`, `piece_g()`
- **Tannarx:** `type_unit_cost()`, `recipe_cost_kg()`, `meat_price()`
- **Ombor:** `buy`, `ing_edit`, `ing_off`, `ing`; qoldiq = xarid − sarflangan
- **Retsept:** `recipe` (10 kg go‘sht uchun, `RECIPE_BASE_KG = 10`)
- **Moliya:** `pay` (naqd/karta), nasiya avtomatik (`debts`, `debt_payments`), `exp` (xarajat)
- **Kun yopish:** `close_day` → PNG + Telegram kanal
- **Sozlamalar:** adminlar ro‘yxati, ko‘ruvchi paroli, bot tokeni, kanal ID, go‘sht narxi

---

## 2. Mavjud ma’lumotlar bazasi (SQLite, `SCHEMA`, 65–76-qatorlar)

| Jadval | Ustunlar (qisqa) | Vazifa |
|---|---|---|
| `settings` | k, v | Global kalit/qiymat (tg_token, tg_chat, admin_ids, view_hash, meat_price, …) |
| `types` | id, name, emoji, price, pieces_per_kg, packaging, active | Shashlik turlari |
| `ingredients` | id, name, unit (g/ml/dona), price, active | Masalliqlar |
| `recipe` | (type_id, ingredient_id) PK, qty | 10 kg go‘sht uchun masalliq |
| `purchases` | id, date, ingredient_id, qty, cost | Xaridlar |
| `productions` | id, date, type_id, meat_kg, pieces, cost, created | Tayyorlash |
| `daystock` | (date, type_id) PK, out_qty, left_qty | Kunlik chiqdi/qaytgan (`left_qty = -1` → yopilmagan) |
| `daypay` | date PK, naqd, karta | Kunlik to‘lov taqsimoti |
| `dayclose` | date PK, closed_at, sent | Kun yopilgani va Telegramga yuborilgani |
| `debts` / `debt_payments` | nasiya va to‘lovlari | Qarzdorlar |
| `expenses` | id, date, title, amount, created | Kunlik xarajatlar |

**Muhim:** jadvallarda `department_id` yo‘q — hammasi bitta “bo‘lim”. Somsa bo‘limi uchun kod ham, ma’lumot ham **mavjud emas** (fayl bo‘yicha “somsa” so‘zi 0 marta uchraydi).

---

## 3. Xavfsizlik tahlili

Belgilash: **K** = kritik, **Y** = yuqori, **O** = o‘rta, **P** = past.

| # | Daraja | Qator | Muammo | Tavsiya |
|---|---|---|---|---|
| 1 | **K** | 323, 361–369 | `tg_setup` CSRF’siz va autentifikatsiyasiz. Yangi o‘rnatishda kimdir o‘z bot tokenini yuborib, o‘zini admin qilishi mumkin (u o‘z tokeni bilan imzolangan `initData` yuboradi). | Birinchi sozlash faqat CLI/skript orqali yoki bir martalik kod bilan; yangi tizimda Super Admin qo‘lda yaratiladi (`001_mysql_schema.sql`, 9-bo‘lim). |
| 2 | **Y** | 178–186 | Admin ro‘yxati bo‘sh bo‘lsa, **birinchi kirgan** odam admin bo‘ladi. Fayl ochiq turgan paytda begona odam birinchi bo‘lishi mumkin. | Yangi tizimda avtomatik admin yo‘q. |
| 3 | **Y** | 335–346 | Ko‘ruvchi paroli uchun rate limiting yo‘q, faqat `sleep(1)`. Brute-force mumkin. | `login_attempts` + IP va foydalanuvchi bo‘yicha bloklash; PIN uchun `failed_pin_count` / `locked_until`. |
| 4 | **Y** | 128 | `.htaccess` bilan DB himoyasi. Repodagi deploy **nginx**da — `.htaccess` ishlamaydi, `data/shashlik.sqlite` ochiq yuklab olinishi mumkin. | DB webroot’dan tashqarida; yangi tizimda MySQL — fayl yo‘q. |
| 5 | **O** | 1–15, 190–193 | Sessiya cookie sozlanmagan (HttpOnly/Secure/SameSite), idle timeout va mutlaq muddat yo‘q. | `session_set_cookie_params`, `user_sessions.expires_at`, `last_seen_at` bo‘yicha tekshiruv. |
| 6 | **O** | 1698 / 149–150 | Kuzatuvchi — umumiy parol (`view_hash`), shaxsiy login yo‘q. Ko‘ruvchi kim ekanligi noma’lum. | Har xodimga alohida PIN; `observer` roli. |
| 7 | **O** | 1198–1226 | UI yashirish CSS (`body.viewer`) orqali. Server tomonda POST gating bor (333-qator) — bu yaxshi, lekin GET ma’lumotlari hammaga ochiq. | Har API’da rol + bo‘lim tekshiruvi, javobda faqat ruxsat etilgan maydonlar. |
| 8 | **O** | 302, 367, 612 | Bot tokeni DB’da ochiq matnda. | Yangi tizimda `app_settings`da, fayl huquqi 600; tokenni UI’da qayta ko‘rsatmaslik (hozir ham ko‘rsatilmaydi — yaxshi). |
| 9 | **P** | 340–341 | Xato xabari parol mavjudligini bildirmaydi — yaxshi. Lekin `view_hash` bo‘sh bo‘lsa, ko‘ruvchi kirishi yopiq — bu aniq. | — |
| 10 | **P** | 415 | `foreach` ichida `$a = trim(...)` — tashqi `$a` (amal nomi) ustiga yoziladi. Hozir zararsiz, lekin xavfli. | Yangi kodda o‘zgaruvchi nomi `$qty`/`$sold` kabi aniq bo‘lsin. |
| 11 | **P** | 1656 | `ico('rows')` — `ICONS`da yo‘q, “utensils” ikonasi chiqadi. | Ikonka qo‘shish yoki o‘zgartirish. |

**Yaxshi tomonlar (saqlash kerak):**
- `tg_init_user()` Telegram rasmiy algoritmiga to‘g‘ri mos: `secret = HMAC('WebAppData', token)`, `hash_equals`, `auth_date` 24 soat tekshiruvi (162–176).
- Barcha SQL — PDO prepared statements (`q()`, `all()`, `one()`).
- `h()` va `htmlspecialchars` XSS’ga qarshi keng qo‘llangan; JSON `JSON_HEX_*` bilan.
- `handle_post()`da rol tekshiruvi serverda (333-qator) — UI emas.
- `session_regenerate_id(true)` kirishda (190, 343).
- `del` amalida jadval nomi oq ro‘yxat bilan tekshiriladi (604).
- `ini_set('display_errors', '0')` (14-qator).

---

## 4. Talablar bilan farqlar

| Talab (sizning topshiriq) | Mavjud kod | Qaror |
|---|---|---|
| MySQL, cPanel, PHP 8.2 | SQLite, PHP 7.4+ | MySQL sxemasi tayyor (`db/001_mysql_schema.sql`). Ma’lumot ko‘chirish skripti kerak (2-bosqich). |
| Ikki bo‘lim: Somsa + Shashlik | Faqat shashlik | Somsa Shashlik modeli asosida qo‘shiladi (`department_id = 2`). Somsa retsept/ishlab chiqarish farqlari bo‘lsa, aytib bering. |
| Super Admin / Bo‘lim admini / Kuzatuvchi | Telegram ID admin + umumiy ko‘ruvchi paroli | Yangi rollar va `users` jadvali. |
| Har bir foydalanuvchiga PIN | Yo‘q | `users.pin_hash` (`password_hash`), `failed_pin_count`, `locked_until`. |
| Sessiya, qayta autentifikatsiya | Doimiy sessiya | `user_sessions` (token xeshi), muddat va bekor qilish. |
| Harakatlar tarixi | Yo‘q | `activity_logs` (JSON `details`). |
| Hisobotlar: bo‘lim + umumiy (super admin) | Bitta hisobot | Har so‘rovda `department_id` filtri; super admin uchun `UNION`/yig‘ma. |
| “Hech qanday soxta demo yo‘q” | — | Har bir tugma haqiqiy API’ga ulanadi. |
| Dizayn saqlansin | Telegram Wallet uslubi, ko‘k aksent | Saqlanadi; bo‘lim rangi (somsa — to‘q sariq, shashlik — yashil) faqat aksent o‘zgaruvchisi. |

---

## 5. Yaratildi (bu bosqich)

| Fayl | Holat |
|---|---|
| `hisob-v2/db/001_mysql_schema.sql` | Yozildi. 21 ta so‘rov sqlglot (MySQL dialekti) bilan sintaktik tekshirildi. **Haqiqiy MySQL serverda sinovdan o‘tmagan.** |
| `hisob-v2/docs/TAHLIL.md` | Shu hujjat |

Jadvallar: `departments`, `app_settings`, `users`, `user_permissions`, `user_sessions`, `login_attempts`, `activity_logs`, `types`, `ingredients`, `recipe`, `purchases`, `productions`, `daystock`, `daypay`, `dayclose`, `debts`, `debt_payments`, `expenses`.

Muhim qoidalar sxemada:
- Har bir bo‘lim jadvalida `department_id` (NOT NULL, FK).
- `users`: `CHECK` — super_admin uchun `department_id IS NULL`, boshqalar uchun majburiy.
- Har bo‘limda faqat bitta faol admin — `active_dept_admin` (generated column) + `UNIQUE`.
- Bo‘limlar: `shashlik` (id=1, yashil), `somsa` (id=2, to‘q sariq) — `INSERT IGNORE`.

---

## 6. Qolgan ishlar (ketma-ketlik)

1. **Ma’lumot ko‘chirish:** `002_import_sqlite.php` — `data/shashlik.sqlite` → MySQL, barcha qatorlar `department_id = 1`; `admin_ids` → `users` (dept_admin, shashlik). Eski fayl o‘chirilmaydi.
2. **PHP yadro:** `app/bootstrap.php` (PDO, `.env`/`config.php` dan parollar), `app/auth.php` (initData, PIN, sessiya, rate limit), `app/rbac.php` (rol va ruxsat matritsasi), `app/csrf.php`, `app/audit.php`.
3. **API:** `public/api.php` — har so‘rovda: Telegram/sessiya → faollik → rol → bo‘lim → amal ruxsati.
4. **Super Admin paneli:** foydalanuvchi yaratish, PIN berish/almashtirish, bloklash, bo‘lim/rol, kirishlar va harakatlar tarixi.
5. **Bo‘lim moduli:** ikkala bo‘lim uchun bir xil `app/Modules/Sales` kodi, `department_id` bilan.
6. **UI:** bo‘lim tanlash ekrani, PIN ekrani, kuzatuvchi banner “FAQAT KUZATISH”, mobil moslashuv.
7. **Testlar:** rate limit, IDOR (boshqa bo‘lim ID’sini almashtirish), kuzatuvchi POST, CSRF, initData soxta imzo.

---

## 7. Ochiq savollar (javob bersangiz, ishni aniq davom ettiraman)

1. **MySQL** — cPanel’dagi MySQL/MariaDB versiyasi qanday (8.0 yoki 10.6+)? `GENERATED` ustun va `CHECK` ishlashi shunga bog‘liq.
2. **Somsa** — retsept, tayyorlash va hisoblash Shashlik kabi bo‘ladimi (kg go‘sht → dona, masalliq 10 kg uchun)? Yoki hamir/qiyma/dona-asosidagi boshqa model?
3. **Repo** — `/home/user/Test` dagi TG Menejer loyihasi emas, balki shu `index.php` (shashlik) ustida ishlaymizmi? Yangi kod `hisob-v2/` papkasida turibdi, hech narsa commit qilinmagan.
4. **Birinchi super admin** — Telegram ID va PIN ni qanday beramiz (qo‘lda SQL yoki CLI skript)?
