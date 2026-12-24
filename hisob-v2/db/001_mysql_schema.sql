-- ============================================================================
-- SHASHLIK + SOMSA — 001: MySQL sxemasi (MySQL 8.0+ yoki MariaDB 10.6+, cPanel)
--
-- Maqsad:
--   * Bitta bot, bitta Web App, ikkita mustaqil bo‘lim (departments).
--   * Har bir ma’lumot jadvali department_id bilan bog‘langan.
--   * Foydalanuvchilar, rollar, sessiyalar, kirish urinishlari, harakatlar tarixi.
--   * Parollar faqat password_hash() ko‘rinishida saqlanadi (ochiq matn yo‘q).
--
-- Qoidalar:
--   * Bu fayl faqat CREATE ... IF NOT EXISTS va INSERT IGNORE ishlatadi.
--     Hech narsa o‘chirilmaydi.
--   * SQLite’dagi eski ma’lumotlar (data/shashlik.sqlite) bu faylga KIRMAYDI —
--     ularni 002_import_sqlite.php skripti department_id = 1 (SHASHLIK) ga
--     ko‘chiradi. Eski SQLite fayl o‘zgartirilmasdan qoldiriladi.
--   * Vaqt zonasi: Asia/Tashkent (PHP tomonida o‘rnatiladi).
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+05:00';

-- ---------------------------------------------------------------------------
-- 1. Bo‘limlar
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS departments (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code          VARCHAR(20)  NOT NULL,                 -- 'shashlik' | 'somsa'
  name          VARCHAR(100) NOT NULL,
  emoji         VARCHAR(16)  NOT NULL DEFAULT '🍢',
  accent_color  CHAR(7)      NOT NULL DEFAULT '#1E9E4A', -- shashlik: yashil, somsa: to‘q sariq
  meat_price    DECIMAL(14,2) NOT NULL DEFAULT 0,      -- so‘m/kg (bo‘lim o‘z narxi)
  tg_chat       VARCHAR(64)  NULL,                     -- bo‘lim kanali: @kanal yoki -100...
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_departments_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO departments (id, code, name, emoji, accent_color) VALUES
  (1, 'shashlik', 'SHASHLIK HISOB', '🍢', '#1E9E4A'),
  (2, 'somsa',    'SOMSA HISOB',    '🥟', '#E8731A');

-- ---------------------------------------------------------------------------
-- 2. Global sozlamalar (bitta bot tokeni va hokazo). Bo‘limga tegishli emas.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS app_settings (
  k          VARCHAR(64)  NOT NULL,
  v          TEXT         NULL,
  updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (k)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 3. Foydalanuvchilar
--    role: super_admin  — bosh rahbar, department_id = NULL
--          dept_admin   — bo‘lim admini (har bo‘limda faqat bitta faol)
--          observer     — kuzatuvchi (bo‘limga biriktiriladi)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tg_id              BIGINT UNSIGNED NULL,               -- Telegram foydalanuvchi ID
  full_name          VARCHAR(120) NOT NULL,
  phone              VARCHAR(32)  NULL,
  role               ENUM('super_admin','dept_admin','observer') NOT NULL,
  department_id      INT UNSIGNED NULL,                  -- super_admin uchun NULL
  pin_hash           VARCHAR(255) NULL,                  -- password_hash() natijasi
  pin_changed_at     DATETIME     NULL,
  is_active          TINYINT(1)   NOT NULL DEFAULT 1,
  failed_pin_count   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until       DATETIME     NULL,                  -- PIN noto‘g‘ri kiritilganda vaqtinchalik blok
  last_login_at      DATETIME     NULL,
  created_by         INT UNSIGNED NULL,
  created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  -- Har bo‘limda faqat bitta FAOL dept_admin: faol dept_admin bo‘lsa department_id, aks holda NULL.
  -- UNIQUE indeks NULL qiymatlarni cheklamaydi, shuning uchun bu ishlaydi.
  active_dept_admin  INT UNSIGNED GENERATED ALWAYS AS
                       (CASE WHEN role = 'dept_admin' AND is_active = 1 THEN department_id ELSE NULL END) STORED,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_tg (tg_id),
  UNIQUE KEY uq_one_active_dept_admin (active_dept_admin),
  KEY idx_users_dept (department_id, role),
  CONSTRAINT fk_users_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
  CONSTRAINT fk_users_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_users_scope CHECK (
    (role = 'super_admin' AND department_id IS NULL) OR
    (role <> 'super_admin' AND department_id IS NOT NULL)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 4. Foydalanuvchi huquqlari (standart rolga qo‘shimcha ruxsat yoki taqiq)
--    allowed = 1 → ruxsat, 0 → taqiq. Standart qiymatlar kodda (roles.php).
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS user_permissions (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NOT NULL,
  department_id INT UNSIGNED NOT NULL,
  permission    VARCHAR(64)  NOT NULL,
  allowed       TINYINT(1)   NOT NULL DEFAULT 1,
  granted_by    INT UNSIGNED NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_user_perm (user_id, department_id, permission),
  CONSTRAINT fk_perm_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_perm_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE,
  CONSTRAINT fk_perm_granted FOREIGN KEY (granted_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 5. Sessiyalar. id = session tokenining SHA-256 xeshi (ochiq token saqlanmaydi).
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS user_sessions (
  id              CHAR(64)     NOT NULL,                 -- hash('sha256', token)
  user_id         INT UNSIGNED NOT NULL,
  department_id   INT UNSIGNED NULL,                     -- super_admin: tanlangan bo‘lim yoki NULL
  ip              VARCHAR(45)  NOT NULL DEFAULT '',
  user_agent_hash CHAR(64)     NOT NULL DEFAULT '',      -- User-Agent xeshi (ochiq saqlanmaydi)
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_seen_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at      DATETIME     NOT NULL,                 -- mutlaq muddat (masalan 30 kun)
  revoked_at      DATETIME     NULL,                     -- admin bloklasa yoki chiqsa
  PRIMARY KEY (id),
  KEY idx_sess_user (user_id, revoked_at),
  KEY idx_sess_expires (expires_at),
  CONSTRAINT fk_sess_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_sess_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 6. Kirish urinishlari (rate limiting va audit)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS login_attempts (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NULL,
  tg_id       BIGINT UNSIGNED NULL,
  ip          VARCHAR(45)  NOT NULL,
  method      ENUM('telegram','pin') NOT NULL,
  success     TINYINT(1)   NOT NULL DEFAULT 0,
  reason      VARCHAR(64)  NULL,                         -- 'bad_pin' | 'locked' | 'inactive' | 'not_found' ...
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_la_ip (ip, created_at),
  KEY idx_la_user (user_id, created_at),
  CONSTRAINT fk_la_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 7. Harakatlar tarixi (kim, qachon, qayerda, nimani o‘zgartirdi)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS activity_logs (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NULL,
  department_id INT UNSIGNED NULL,
  action        VARCHAR(64)  NOT NULL,                   -- 'sale.save', 'user.create', 'pin.reset' ...
  entity        VARCHAR(64)  NULL,
  entity_id     BIGINT UNSIGNED NULL,
  details       JSON         NULL,
  ip            VARCHAR(45)  NOT NULL DEFAULT '',
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_al_dept (department_id, created_at),
  KEY idx_al_user (user_id, created_at),
  CONSTRAINT fk_al_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_al_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===========================================================================
-- 8. BO‘LIM MA’LUMOTLARI — hammasida department_id majburiy.
--    Jadval nomlari SQLite’dagi nomlar bilan bir xil (kodni ko‘chirish oson).
-- ===========================================================================

-- 8.1 Mahsulot turlari (shashlik turlari / somsa turlari)
CREATE TABLE IF NOT EXISTS types (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  department_id  INT UNSIGNED NOT NULL,
  name           VARCHAR(120) NOT NULL,
  emoji          VARCHAR(16)  NOT NULL DEFAULT '🍢',
  price          DECIMAL(14,2) NOT NULL DEFAULT 0,       -- sotuv narxi, so‘m/dona
  pieces_per_kg  DECIMAL(12,4) NOT NULL DEFAULT 10,      -- 1 kg go‘shtdan necha dona
  packaging      DECIMAL(14,2) NOT NULL DEFAULT 0,       -- qadoq, so‘m/dona
  is_active      TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  KEY idx_types_dept (department_id, is_active),
  CONSTRAINT fk_types_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8.2 Masalliqlar (ombor)
CREATE TABLE IF NOT EXISTS ingredients (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  department_id  INT UNSIGNED NOT NULL,
  name           VARCHAR(120) NOT NULL,
  unit           ENUM('g','ml','dona') NOT NULL DEFAULT 'g',
  price          DECIMAL(14,2) NOT NULL DEFAULT 0,       -- birlik narxi (xariddan hisoblanadi)
  is_active      TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  KEY idx_ing_dept (department_id, is_active),
  CONSTRAINT fk_ing_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8.3 Retsept (10 kg go‘sht uchun masalliq miqdori, gramm/ml/dona)
CREATE TABLE IF NOT EXISTS recipe (
  department_id  INT UNSIGNED NOT NULL,
  type_id        INT UNSIGNED NOT NULL,
  ingredient_id  INT UNSIGNED NOT NULL,
  qty            DECIMAL(12,3) NOT NULL,
  PRIMARY KEY (department_id, type_id, ingredient_id),
  KEY idx_recipe_ing (ingredient_id),
  CONSTRAINT fk_recipe_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE,
  CONSTRAINT fk_recipe_type FOREIGN KEY (type_id) REFERENCES types(id) ON DELETE CASCADE,
  CONSTRAINT fk_recipe_ing  FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8.4 Masalliq xaridi
CREATE TABLE IF NOT EXISTS purchases (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  department_id  INT UNSIGNED NOT NULL,
  date           DATE         NOT NULL,
  ingredient_id  INT UNSIGNED NOT NULL,
  qty            DECIMAL(12,3) NOT NULL,
  cost           DECIMAL(14,2) NOT NULL,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_purch_dept_date (department_id, date),
  KEY idx_purch_ing (ingredient_id),
  CONSTRAINT fk_purch_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
  CONSTRAINT fk_purch_ing  FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE RESTRICT,
  CONSTRAINT fk_purch_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8.5 Tayyorlash (ishlab chiqarish)
CREATE TABLE IF NOT EXISTS productions (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  department_id  INT UNSIGNED NOT NULL,
  date           DATE         NOT NULL,
  type_id        INT UNSIGNED NOT NULL,
  meat_kg        DECIMAL(12,3) NOT NULL,
  pieces         INT UNSIGNED NOT NULL,
  cost           DECIMAL(14,2) NOT NULL,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_prod_dept_date (department_id, date),
  KEY idx_prod_type (type_id),
  CONSTRAINT fk_prod_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
  CONSTRAINT fk_prod_type FOREIGN KEY (type_id) REFERENCES types(id) ON DELETE RESTRICT,
  CONSTRAINT fk_prod_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8.6 Kun bo‘yicha sotuv: chiqdi (out_qty) va qaytgan (left_qty). left_qty = -1 → hali yopilmagan.
CREATE TABLE IF NOT EXISTS daystock (
  department_id  INT UNSIGNED NOT NULL,
  date           DATE         NOT NULL,
  type_id        INT UNSIGNED NOT NULL,
  out_qty        INT NOT NULL DEFAULT 0,
  left_qty       INT NOT NULL DEFAULT -1,
  updated_by     INT UNSIGNED NULL,
  PRIMARY KEY (department_id, date, type_id),
  KEY idx_ds_type (type_id),
  CONSTRAINT fk_ds_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
  CONSTRAINT fk_ds_type FOREIGN KEY (type_id) REFERENCES types(id) ON DELETE CASCADE,
  CONSTRAINT fk_ds_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8.7 Kun bo‘yicha to‘lov taqsimoti (naqd / karta; nasiya avtomatik)
CREATE TABLE IF NOT EXISTS daypay (
  department_id  INT UNSIGNED NOT NULL,
  date           DATE         NOT NULL,
  naqd           DECIMAL(14,2) NOT NULL DEFAULT 0,
  karta          DECIMAL(14,2) NOT NULL DEFAULT 0,
  updated_by     INT UNSIGNED NULL,
  PRIMARY KEY (department_id, date),
  CONSTRAINT fk_dp_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
  CONSTRAINT fk_dp_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8.8 Kunni yopish (Telegram kanalga hisobot yuborildi)
CREATE TABLE IF NOT EXISTS dayclose (
  department_id  INT UNSIGNED NOT NULL,
  date           DATE         NOT NULL,
  closed_at      DATETIME     NULL,
  sent           TINYINT(1)   NOT NULL DEFAULT 0,
  closed_by      INT UNSIGNED NULL,
  PRIMARY KEY (department_id, date),
  CONSTRAINT fk_dc_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
  CONSTRAINT fk_dc_user FOREIGN KEY (closed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8.9 Nasiya (qarzdorlar)
CREATE TABLE IF NOT EXISTS debts (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  department_id  INT UNSIGNED NOT NULL,
  date           DATE         NOT NULL,
  name           VARCHAR(120) NOT NULL,
  amount         DECIMAL(14,2) NOT NULL,
  is_paid        TINYINT(1)   NOT NULL DEFAULT 0,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_debts_dept (department_id, is_paid),
  CONSTRAINT fk_debts_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
  CONSTRAINT fk_debts_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8.10 Nasiya to‘lovlari
CREATE TABLE IF NOT EXISTS debt_payments (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  department_id  INT UNSIGNED NOT NULL,
  debt_id        INT UNSIGNED NOT NULL,
  date           DATE         NOT NULL,
  method         VARCHAR(20)  NOT NULL,                  -- 'naqd' | 'karta' | 'qo‘lda'
  amount         DECIMAL(14,2) NOT NULL,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_dpay_debt (debt_id),
  CONSTRAINT fk_dpay_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
  CONSTRAINT fk_dpay_debt FOREIGN KEY (debt_id) REFERENCES debts(id) ON DELETE CASCADE,
  CONSTRAINT fk_dpay_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8.11 Kunlik xarajatlar
CREATE TABLE IF NOT EXISTS expenses (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  department_id  INT UNSIGNED NOT NULL,
  date           DATE         NOT NULL,
  title          VARCHAR(160) NOT NULL,
  amount         DECIMAL(14,2) NOT NULL,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_exp_dept_date (department_id, date),
  CONSTRAINT fk_exp_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
  CONSTRAINT fk_exp_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===========================================================================
-- 9. Boshlang‘ich ma’lumot: Super Admin hisobi KODDA yaratilmaydi.
--    Birinchi super admin ni quyidagi so‘rov bilan qo‘lda qo‘shing (tg_id ni
--    o‘zingizning Telegram ID ingiz bilan almashtiring; PIN ni PHP skript
--    password_hash() bilan hosil qilib, pin_hash ga qo‘ying):
--
--   INSERT INTO users (tg_id, full_name, role, department_id, pin_hash, is_active)
--   VALUES (123456789, 'Bosh rahbar', 'super_admin', NULL, '<password_hash natijasi>', 1);
-- ===========================================================================
