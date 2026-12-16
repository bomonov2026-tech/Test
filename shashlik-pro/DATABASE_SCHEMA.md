# SHASHLIK PRO — Ma’lumotlar bazasi sxemasi

**Motor:** InnoDB · **Charset:** utf8mb4 · **Collation:** utf8mb4_unicode_ci
**Vaqt:** `DATETIME` — Asia/Tashkent mahalliy vaqti (PHP yozadi, `NOW()` ishlatilmaydi).
**Pul/miqdor:** `DECIMAL` (Faza 2+). Float yo‘q.
**Migratsiyalar:** `database/migrations/*.sql` — raqam bo‘yicha, bir marta, `schema_migrations` jadvalida qayd etiladi.
Ishga tushirish: `php bin/migrate.php` (`--status` bilan holatni ko‘rish).

## 1. Faza 1 da amalga oshirilgan jadvallar (`001_foundation.sql`)

### 1.1 RBAC

| Jadval | Ustunlar (asosiy) | Cheklovlar / indekslar |
|---|---|---|
| `roles` | id, code, name, description, is_system, created_at, updated_at | UNIQUE(code) |
| `permissions` | id, code, module, description, created_at | UNIQUE(code), INDEX(module) |
| `role_permissions` | role_id, permission_id, granted_at, granted_by | PK(role_id, permission_id); FK → roles CASCADE, permissions CASCADE |

### 1.2 Foydalanuvchilar va sessiyalar

| Jadval | Ustunlar (asosiy) | Cheklovlar / indekslar |
|---|---|---|
| `users` | id, role_id, username, full_name, email, phone, password_hash (NULL = faqat Telegram), telegram_id, telegram_username, is_active, must_change_password, last_login_at, created_by, created_at, updated_at | UNIQUE(username), UNIQUE(email), UNIQUE(telegram_id); INDEX(role_id), INDEX(is_active); FK role_id → roles RESTRICT; created_by → users SET NULL |
| `user_sessions` | id, user_id, token_hash (CHAR 64), channel (`web`/`telegram`), ip, user_agent, created_at, last_seen_at, expires_at, revoked_at, revoke_reason | UNIQUE(token_hash); INDEX(user_id, revoked_at), INDEX(expires_at); FK user_id CASCADE |
| `password_resets` | id, user_id, token_hash, source (`admin`/`self`), requested_by, expires_at, used_at, created_at | UNIQUE(token_hash); INDEX(user_id, used_at); FK user CASCADE, requested_by SET NULL |
| `login_failures` | id, scope (`login_ip`, `login_identity`, `password_reset`), key_hash (HMAC), attempted_at | INDEX(scope, key_hash, attempted_at), INDEX(attempted_at). Rate-limit uchun; eskilari tozalanadi. |

**Maxfiylik:** `login_failures` da IP va login nomlari HMAC bilan xeshlanadi (`app_key`).
Telegram ID’si log’larga yozilmaydi.

### 1.3 Audit va tarix (o‘zgarmas)

| Jadval | Ustunlar | Izoh |
|---|---|---|
| `audit_logs` | id, user_id, channel, action, entity_type, entity_id, old_values (JSON), new_values (JSON), ip, created_at | FK **yo‘q** — foydalanuvchi o‘chirilganda ham yozuv qoladi. INDEX(entity_type, entity_id), INDEX(user_id, created_at), INDEX(action, created_at), INDEX(created_at) |
| `login_logs` | id, user_id, username_attempted, channel, event, reason, ip, user_agent, created_at | FK **yo‘q**. Event: `login_success`, `login_failed`, `telegram_login`, `telegram_denied`, `logout`, `session_expired`, `password_reset`, `rate_limited`. INDEX(user_id, created_at), INDEX(event, created_at), INDEX(created_at) |

Ilovaning o‘zi `audit_logs` va `login_logs` ga UPDATE/DELETE yozmaydi.
DB darajasidagi trigger cheklovi cPanel’da `log_bin_trust_function_creators` talab qilgani uchun
Faza 8 da (hosting ruxsat bersa) qo‘shiladi.

### 1.4 Sozlamalar

| Jadval | Ustunlar | Izoh |
|---|---|---|
| `settings` | k (PK), v (TEXT), updated_at, updated_by | Biznes sozlamalari: `business.name`, `business.address`, `business.phone` |
| `telegram_settings` | id (faqat 1), bot_username, mini_app_url, report_chat_id, notifications_enabled, updated_at, updated_by | CHECK(id = 1) — yagona qator. **Bot tokeni bu yerda yo‘q** (faqat `config.php`/`SHP_BOT_TOKEN`). |

### 1.5 Migratsiya jadvali (runner tomonidan yaratiladi)

`schema_migrations(id, name UNIQUE, checksum CHAR(64), applied_at)` — checksum o‘zgargan fayl ishga tushmaydi (xavfsizlik).

## 2. Standart ma’lumotlar (seeder)

`app/Database/Seeders/RbacSeeder.php` idempotent:
- `config/rbac.php` dagi ruxsatlar `permissions` ga upsert qilinadi.
- Standart rollar yo‘q bo‘lsa yaratiladi va ularning standart ruxsatlari yoziladi.
- `super_admin` har safar **barcha** ruxsatlar bilan sinxronlanadi.
- Mavjud rolning ruxsatlari seeder tomonidan **o‘zgartirilmaydi** (admin o‘zgartirgan bo‘lishi mumkin).

`SettingsSeeder` — `business.*` standart qiymatlar va `telegram_settings` yagona qatori (faqat yo‘q bo‘lsa).

## 3. Keyingi fazalarda qo‘shiladigan jadvallar (rejа)

Quyidagilar `DEVELOPMENT_PLAN.md` dagi tartibda migratsiya sifatida qo‘shiladi.
Har biri hozirdan loyihalashtirilgan: FK, indekslar, `DECIMAL` aniqligi.

| Faza | Jadvallar |
|---|---|
| 2 | `categories`, `units`, `products` (type: raw_material/finished_product/supply; selling_price DECIMAL(14,2); min_stock DECIMAL(14,3)), `warehouses`, `suppliers`, `stock_balances` (qty DECIMAL(14,3), avg_cost DECIMAL(14,2), UNIQUE(product_id, warehouse_id)), `stock_movements` (immutable ledger), `purchases`, `purchase_items`, `stocktakes`, `stocktake_items`, `waste_records`, `document_sequences` |
| 3 | `recipes`, `recipe_versions` (immutable snapshot), `recipe_items`, `production_batches`, `production_inputs`, `production_outputs`, `production_waste` |
| 4 | `sales`, `sale_items` (unit_cost snapshot), `sale_payments`, `sale_returns`, `sale_return_items` |
| 5 | `cash_registers`, `cash_shifts`, `cash_transactions`, `expense_categories`, `expenses`, `employee_salaries`, `financial_transactions` |
| 6–8 | `report_logs`, `notifications`, `backups` |

### Asosiy hisob qoidalari (sxemaga kiritiladi)
- Har stok o‘zgarishi `stock_movements` da **bitta** yozuv (ledger). `stock_balances` — keshlangan qoldiq, shu yozuv bilan **bir tranzaksiyada** yangilanadi, `FOR UPDATE` qulfi bilan.
- Sotuv qatoriga `unit_cost` tarixiy tannarx sifatida **nusxalanadi** — keyingi xarid bu raqamni o‘zgartirmaydi.
- Retsept o‘zgarganda eski `recipe_versions` qatori o‘zgarmaydi; ishlab chiqarish `recipe_version_id` ga bog‘lanadi.
- Qaytarish (return) va bekor qilish (cancel) — yangi teskari yozuv, eski yozuv o‘chirilmaydi.

## 4. Konventsiyalar

- Jadval nomi: ko‘plik, `snake_case`. PK: `id` (`BIGINT UNSIGNED` katta jadvallar uchun, `INT UNSIGNED` master ma’lumotlar uchun).
- Vaqt ustunlari: `created_at`, `updated_at` (va kerak bo‘lsa `*_at`). Mahalliy vaqt.
- Soft-delete faqat master ma’lumotlarda (mahsulot, kontragent). Moliyaviy/inventar yozuvlari o‘chirilmaydi.
- Tashqi kalitlar `ON DELETE` harakati har jadvalda aniq ko‘rsatilgan.
- Barcha so‘rovlar PDO prepared statement orqali.
