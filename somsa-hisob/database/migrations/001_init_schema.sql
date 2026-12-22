-- ============================================================
-- SOMSA HISOB — 001: boshlang'ich sxema (MySQL 8 / InnoDB, utf8mb4)
-- Pul qiymatlari: DECIMAL. Miqdorlar: DECIMAL(14,4). Hamma jadvalda created_at / updated_at.
-- ============================================================

SET NAMES utf8mb4;

-- ---------- Foydalanuvchilar va kirish ----------
CREATE TABLE users (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  telegram_id     BIGINT UNSIGNED NULL,
  full_name       VARCHAR(120) NOT NULL,
  username        VARCHAR(64) NULL,
  role            ENUM('admin','viewer') NOT NULL DEFAULT 'viewer',
  status          ENUM('active','blocked') NOT NULL DEFAULT 'active',
  last_login_at   DATETIME NULL,
  created_by      INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_telegram (telegram_id),
  KEY idx_users_role_status (role, status),
  CONSTRAINT fk_users_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Har bir foydalanuvchiga alohida kirish kodi. Kod o'zi emas, HMAC indeks va password_hash saqlanadi.
CREATE TABLE access_codes (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED NOT NULL,
  code_index    CHAR(64) NOT NULL,
  code_hash     VARCHAR(255) NOT NULL,
  consumed_at   DATETIME NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_access_codes_user (user_id),
  UNIQUE KEY uq_access_codes_index (code_index),
  CONSTRAINT fk_access_codes_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sessions (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED NOT NULL,
  telegram_id   BIGINT UNSIGNED NOT NULL,
  token_hash    CHAR(64) NOT NULL,
  csrf_token    CHAR(64) NOT NULL,
  ip_address    VARCHAR(45) NULL,
  user_agent    VARCHAR(255) NULL,
  expires_at    DATETIME NOT NULL,
  last_seen_at  DATETIME NULL,
  revoked_at    DATETIME NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_sessions_token (token_hash),
  KEY idx_sessions_user (user_id, revoked_at),
  KEY idx_sessions_expires (expires_at),
  CONSTRAINT fk_sessions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rate_limits (
  id                 BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rate_key           VARCHAR(190) NOT NULL,
  hits               INT UNSIGNED NOT NULL DEFAULT 0,
  window_started_at  DATETIME NOT NULL,
  locked_until       DATETIME NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_rate_limits_key (rate_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Masalliqlar ombori ----------
CREATE TABLE ingredients (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(120) NOT NULL,
  unit         ENUM('kg','dona') NOT NULL DEFAULT 'kg',
  opening_qty  DECIMAL(14,4) NOT NULL DEFAULT 0,      -- boshlang'ich qoldiq
  stock_qty    DECIMAL(14,4) NOT NULL DEFAULT 0,      -- joriy qoldiq
  min_qty      DECIMAL(14,4) NOT NULL DEFAULT 0,      -- minimal qoldiq (ogohlantirish)
  avg_price    DECIMAL(14,4) NOT NULL DEFAULT 0,      -- xarid narxi (o'rtacha tannarx)
  sort_order   INT UNSIGNED NOT NULL DEFAULT 0,
  is_active    TINYINT(1) NOT NULL DEFAULT 1,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_ingredients_name (name),
  CONSTRAINT chk_ingredients_stock CHECK (stock_qty >= 0),
  CONSTRAINT chk_ingredients_price CHECK (avg_price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ingredient_movements (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ingredient_id   INT UNSIGNED NOT NULL,
  movement_type   ENUM('opening','purchase','production','production_void','adjustment') NOT NULL,
  qty             DECIMAL(14,4) NOT NULL,             -- + kirim, - sarf
  unit_price      DECIMAL(14,4) NOT NULL DEFAULT 0,
  amount          DECIMAL(16,2) NOT NULL DEFAULT 0,   -- + / - qiymat
  balance_after   DECIMAL(14,4) NOT NULL,
  ref_type        VARCHAR(40) NULL,
  ref_id          BIGINT UNSIGNED NULL,
  movement_date   DATE NOT NULL,
  note            VARCHAR(255) NULL,
  created_by      INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_im_ingredient_date (ingredient_id, movement_date),
  KEY idx_im_ref (ref_type, ref_id),
  CONSTRAINT fk_im_ingredient FOREIGN KEY (ingredient_id) REFERENCES ingredients (id) ON DELETE RESTRICT,
  CONSTRAINT fk_im_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Mahsulotlar va retseptlar ----------
CREATE TABLE products (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code              VARCHAR(40) NOT NULL,
  name              VARCHAR(120) NOT NULL,
  category          ENUM('juft','katta') NOT NULL,
  filling           ENUM('mol','qoy','ot','tovuq','kokat','qovoq') NOT NULL,
  sort_order        INT UNSIGNED NOT NULL DEFAULT 0,
  stock_qty         INT UNSIGNED NOT NULL DEFAULT 0,   -- tayyor mahsulot qoldig'i (dona)
  stock_value       DECIMAL(16,2) NOT NULL DEFAULT 0,  -- qoldiq tannarxi (o'rtacha)
  active_recipe_id  INT UNSIGNED NULL,
  is_active         TINYINT(1) NOT NULL DEFAULT 1,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_products_code (code),
  CONSTRAINT chk_products_stock CHECK (stock_qty >= 0),
  CONSTRAINT chk_products_value CHECK (stock_value >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Retsept versiyalari: o'zgarganda yangi versiya yaratiladi, eski ishlab chiqarishlar o'zgarmaydi.
CREATE TABLE recipes (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id    INT UNSIGNED NOT NULL,
  version       INT UNSIGNED NOT NULL,
  name          VARCHAR(160) NOT NULL,
  loss_percent  DECIMAL(6,2) NOT NULL DEFAULT 0,      -- yo'qotish foizi
  sale_price    DECIMAL(14,2) NOT NULL DEFAULT 0,     -- sotuv narxi (1 dona)
  note          VARCHAR(255) NULL,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_recipes_version (product_id, version),
  CONSTRAINT chk_recipes_loss CHECK (loss_percent >= 0 AND loss_percent < 100),
  CONSTRAINT chk_recipes_price CHECK (sale_price >= 0),
  CONSTRAINT fk_recipes_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_recipes_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE products
  ADD CONSTRAINT fk_products_active_recipe FOREIGN KEY (active_recipe_id) REFERENCES recipes (id) ON DELETE SET NULL;

CREATE TABLE recipe_items (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  recipe_id      INT UNSIGNED NOT NULL,
  ingredient_id  INT UNSIGNED NOT NULL,
  unit           ENUM('kg','dona') NOT NULL,           -- masalliq birligi (snapshot)
  qty_per_piece  DECIMAL(14,4) NOT NULL,               -- 1 dona uchun sof miqdor
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_recipe_items (recipe_id, ingredient_id),
  CONSTRAINT chk_recipe_items_qty CHECK (qty_per_piece > 0),
  CONSTRAINT fk_recipe_items_recipe FOREIGN KEY (recipe_id) REFERENCES recipes (id) ON DELETE CASCADE,
  CONSTRAINT fk_recipe_items_ingredient FOREIGN KEY (ingredient_id) REFERENCES ingredients (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Ishlab chiqarish ----------
CREATE TABLE production_batches (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  production_date  DATE NOT NULL,
  product_id       INT UNSIGNED NOT NULL,
  recipe_id        INT UNSIGNED NOT NULL,
  produced_qty     INT UNSIGNED NOT NULL,              -- jami ishlab chiqarilgan
  defect_qty       INT UNSIGNED NOT NULL DEFAULT 0,    -- brak
  good_qty         INT UNSIGNED NOT NULL,              -- omborga tushgan soni
  ingredient_cost  DECIMAL(16,2) NOT NULL DEFAULT 0,   -- masalliq tannarxi (jami)
  unit_cost        DECIMAL(14,4) NOT NULL DEFAULT 0,   -- 1 dona tannarxi
  good_value       DECIMAL(16,2) NOT NULL DEFAULT 0,
  defect_value     DECIMAL(16,2) NOT NULL DEFAULT 0,
  status           ENUM('active','voided') NOT NULL DEFAULT 'active',
  voided_at        DATETIME NULL,
  void_reason      VARCHAR(255) NULL,
  idempotency_key  CHAR(36) NOT NULL,                  -- takroriy saqlashdan himoya
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_batches_idem (idempotency_key),
  KEY idx_batches_date (production_date, status),
  KEY idx_batches_product (product_id, status),
  CONSTRAINT chk_batches_qty CHECK (produced_qty >= 1 AND defect_qty <= produced_qty AND good_qty = produced_qty - defect_qty),
  CONSTRAINT fk_batches_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE RESTRICT,
  CONSTRAINT fk_batches_recipe FOREIGN KEY (recipe_id) REFERENCES recipes (id) ON DELETE RESTRICT,
  CONSTRAINT fk_batches_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE production_items (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  batch_id       BIGINT UNSIGNED NOT NULL,
  ingredient_id  INT UNSIGNED NOT NULL,
  qty_used       DECIMAL(14,4) NOT NULL,
  unit_price     DECIMAL(14,4) NOT NULL,              -- ishlab chiqarish vaqtidagi narx (snapshot)
  amount         DECIMAL(16,2) NOT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_pi_batch (batch_id),
  KEY idx_pi_ingredient (ingredient_id),
  CONSTRAINT fk_pi_batch FOREIGN KEY (batch_id) REFERENCES production_batches (id) ON DELETE CASCADE,
  CONSTRAINT fk_pi_ingredient FOREIGN KEY (ingredient_id) REFERENCES ingredients (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Sotuv ----------
CREATE TABLE sales (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sale_date        DATE NOT NULL,
  total_qty        INT UNSIGNED NOT NULL DEFAULT 0,
  total_amount     DECIMAL(16,2) NOT NULL DEFAULT 0,
  total_cost       DECIMAL(16,2) NOT NULL DEFAULT 0,
  status           ENUM('active','cancelled') NOT NULL DEFAULT 'active',
  idempotency_key  CHAR(36) NOT NULL,
  note             VARCHAR(255) NULL,
  cancelled_at     DATETIME NULL,
  cancelled_by     INT UNSIGNED NULL,
  cancel_reason    VARCHAR(255) NULL,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_sales_idem (idempotency_key),
  KEY idx_sales_date (sale_date, status),
  CONSTRAINT fk_sales_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_sales_cancelled_by FOREIGN KEY (cancelled_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sale_items (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sale_id      BIGINT UNSIGNED NOT NULL,
  product_id   INT UNSIGNED NOT NULL,
  qty          INT UNSIGNED NOT NULL,
  unit_price   DECIMAL(14,2) NOT NULL,
  amount       DECIMAL(16,2) NOT NULL,
  unit_cost    DECIMAL(14,4) NOT NULL DEFAULT 0,     -- sotilgan paytdagi o'rtacha tannarx
  cost_amount  DECIMAL(16,2) NOT NULL DEFAULT 0,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_si_sale (sale_id),
  KEY idx_si_product (product_id),
  CONSTRAINT chk_sale_items_qty CHECK (qty > 0),
  CONSTRAINT fk_si_sale FOREIGN KEY (sale_id) REFERENCES sales (id) ON DELETE CASCADE,
  CONSTRAINT fk_si_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Xarajatlar ----------
CREATE TABLE expenses (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  expense_date  DATE NOT NULL,
  category      ENUM('salary','gas','electricity','transport','other') NOT NULL,
  amount        DECIMAL(14,2) NOT NULL,
  note          VARCHAR(255) NULL,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_expenses_date (expense_date),
  CONSTRAINT chk_expenses_amount CHECK (amount > 0),
  CONSTRAINT fk_expenses_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Inventarizatsiya ----------
CREATE TABLE inventory_adjustments (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  item_type        ENUM('ingredient','product') NOT NULL,
  item_id          INT UNSIGNED NOT NULL,
  adjustment_date  DATE NOT NULL,
  expected_qty     DECIMAL(14,4) NOT NULL,
  actual_qty       DECIMAL(14,4) NOT NULL,
  diff_qty         DECIMAL(14,4) NOT NULL,
  value_diff       DECIMAL(16,2) NOT NULL DEFAULT 0,
  reason           VARCHAR(255) NULL,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_adj_item (item_type, item_id),
  KEY idx_adj_date (adjustment_date),
  CONSTRAINT fk_adj_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Kunlik hisobot (saqlangan snapshot) ----------
CREATE TABLE daily_reports (
  id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  report_date       DATE NOT NULL,
  produced_qty      INT NOT NULL DEFAULT 0,
  sold_qty          INT NOT NULL DEFAULT 0,
  defect_qty        INT NOT NULL DEFAULT 0,
  ingredient_cost   DECIMAL(16,2) NOT NULL DEFAULT 0,
  cogs              DECIMAL(16,2) NOT NULL DEFAULT 0,
  revenue           DECIMAL(16,2) NOT NULL DEFAULT 0,
  expenses          DECIMAL(16,2) NOT NULL DEFAULT 0,
  net_profit        DECIMAL(16,2) NOT NULL DEFAULT 0,
  snapshot          JSON NULL,
  generated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_daily_reports_date (report_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Telegram jurnali ----------
CREATE TABLE telegram_logs (
  id                   BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  report_date          DATE NULL,
  action               ENUM('send_report') NOT NULL DEFAULT 'send_report',
  status               ENUM('sent','failed') NOT NULL,
  chat_id              VARCHAR(64) NOT NULL,
  telegram_message_id  BIGINT NULL,
  image_bytes          INT UNSIGNED NULL,
  confirmed_resend     TINYINT(1) NOT NULL DEFAULT 0,
  error_message        VARCHAR(500) NULL,
  user_id              INT UNSIGNED NULL,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_tg_date (report_date, status),
  CONSTRAINT fk_tg_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Audit jurnali ----------
CREATE TABLE audit_logs (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      INT UNSIGNED NULL,
  action       VARCHAR(80) NOT NULL,
  entity_type  VARCHAR(60) NOT NULL,
  entity_id    VARCHAR(60) NULL,
  old_values   JSON NULL,
  new_values   JSON NULL,
  ip_address   VARCHAR(45) NULL,
  user_agent   VARCHAR(255) NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_audit_created (created_at),
  KEY idx_audit_entity (entity_type, entity_id),
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Sozlamalar (maxfiy bo'lmagan) ----------
CREATE TABLE settings (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  setting_key    VARCHAR(100) NOT NULL,
  setting_value  TEXT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_settings_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- STANDART MA'LUMOTLAR (haqiqiy katalog; miqdorlar 0 — hisobchi kiritadi)
-- ============================================================

INSERT INTO ingredients (name, unit, sort_order) VALUES
  ('Mol go’shti', 'kg', 1),
  ('Qo’y go’shti', 'kg', 2),
  ('Ot go’shti', 'kg', 3),
  ('Tovuq go’shti', 'kg', 4),
  ('Mol yog’i', 'kg', 5),
  ('Qo’y yog’i', 'kg', 6),
  ('Un', 'kg', 7),
  ('Piyoz', 'kg', 8),
  ('Kartoshka', 'kg', 9),
  ('Ko’kat', 'kg', 10),
  ('Qovoq', 'kg', 11),
  ('Tuxum', 'dona', 12),
  ('Sedana', 'kg', 13),
  ('Kunjut', 'kg', 14);

INSERT INTO products (code, name, category, filling, sort_order) VALUES
  ('JUFT-MOL',    'Juft — mol go’shtli',    'juft', 'mol',    1),
  ('JUFT-QOY',    'Juft — qo’y go’shtli',   'juft', 'qoy',    2),
  ('JUFT-OT',     'Juft — ot go’shtli',     'juft', 'ot',     3),
  ('JUFT-TOVUQ',  'Juft — tovuq go’shtli',  'juft', 'tovuq',  4),
  ('JUFT-KOKAT',  'Juft — ko’katli',        'juft', 'kokat',  5),
  ('JUFT-QOVOQ',  'Juft — qovoqli',         'juft', 'qovoq',  6),
  ('KATTA-MOL',   'Katta — mol go’shtli',   'katta', 'mol',   7),
  ('KATTA-QOY',   'Katta — qo’y go’shtli',  'katta', 'qoy',   8),
  ('KATTA-OT',    'Katta — ot go’shtli',    'katta', 'ot',    9),
  ('KATTA-TOVUQ', 'Katta — tovuq go’shtli', 'katta', 'tovuq', 10);

INSERT INTO settings (setting_key, setting_value) VALUES
  ('company_name', 'SOMSA HISOB'),
  ('currency', 'so‘m'),
  ('report_subtitle', 'Kunlik hisobot');
