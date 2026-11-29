-- ============================================================================
-- KABOB HISOB — 001_init: to'liq schema
-- MySQL 8.0+ (MariaDB 10.5+ ham mos). InnoDB, utf8mb4.
-- Pul: DECIMAL(14,2) | Miqdor (kg/litr): DECIMAL(14,3) | Birlik narxi: DECIMAL(14,4)
-- Ma'lumotlar bazasi nomi migrate.php tomonidan config.php dan olinadi.
-- ============================================================================

-- ---------- Rollar va ruxsatlar ----------------------------------------------
CREATE TABLE roles (
    code VARCHAR(20) NOT NULL PRIMARY KEY,
    name VARCHAR(60) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE permissions (
    code  VARCHAR(60) NOT NULL PRIMARY KEY,
    label VARCHAR(160) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE role_permissions (
    role_code       VARCHAR(20) NOT NULL,
    permission_code VARCHAR(60) NOT NULL,
    PRIMARY KEY (role_code, permission_code),
    CONSTRAINT fk_rp_role FOREIGN KEY (role_code) REFERENCES roles(code) ON DELETE CASCADE,
    CONSTRAINT fk_rp_perm FOREIGN KEY (permission_code) REFERENCES permissions(code) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    telegram_id   BIGINT UNSIGNED NOT NULL,
    full_name     VARCHAR(120) NOT NULL,
    username      VARCHAR(64) NULL,
    role_code     VARCHAR(20) NOT NULL,
    is_active     TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NULL,
    UNIQUE KEY uq_users_telegram (telegram_id),
    KEY idx_users_role (role_code),
    CONSTRAINT fk_users_role FOREIGN KEY (role_code) REFERENCES roles(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
    k          VARCHAR(80) NOT NULL PRIMARY KEY,
    v          TEXT NULL,
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NULL,
    action      VARCHAR(80) NOT NULL,
    entity      VARCHAR(60) NOT NULL,
    entity_id   BIGINT UNSIGNED NULL,
    details     TEXT NULL,
    ip          VARCHAR(45) NULL,
    created_at  DATETIME NOT NULL,
    KEY idx_audit_created (created_at),
    KEY idx_audit_entity (entity, entity_id),
    KEY idx_audit_user (user_id),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Ta'minotchilar va ingredientlar ----------------------------------
CREATE TABLE suppliers (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(150) NOT NULL,
    phone      VARCHAR(40) NULL,
    note       VARCHAR(255) NULL,
    is_active  TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ingredients (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(150) NOT NULL,
    category   ENUM('meat','flour','fat','vegetable','spice','fuel','packaging','other') NOT NULL,
    unit       ENUM('kg','litr','dona') NOT NULL,
    min_stock  DECIMAL(14,3) NOT NULL DEFAULT 0,
    is_active  TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ingredients_name (name),
    KEY idx_ingredients_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Kirim (xarid) ----------------------------------------------------
CREATE TABLE purchases (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    supplier_id   INT UNSIGNED NULL,
    purchase_date DATE NOT NULL,
    total_amount  DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    note          VARCHAR(255) NULL,
    created_by    INT UNSIGNED NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_purchases_date (purchase_date),
    CONSTRAINT fk_purchases_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
    CONSTRAINT fk_purchases_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_items (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    purchase_id   BIGINT UNSIGNED NOT NULL,
    ingredient_id INT UNSIGNED NOT NULL,
    quantity      DECIMAL(14,3) NOT NULL,
    unit_price    DECIMAL(14,2) NOT NULL,
    line_total    DECIMAL(14,2) NOT NULL,
    KEY idx_pi_purchase (purchase_id),
    KEY idx_pi_ingredient (ingredient_id),
    CONSTRAINT fk_pi_purchase FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE CASCADE,
    CONSTRAINT fk_pi_ingredient FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Ombor partiyalari (FIFO) -----------------------------------------
-- Har bir kirim qatori = bitta partiya. remaining_cost — qoldiqning qiymati.
-- Birlik narx = remaining_cost / remaining_qty (tozalashdan keyin avtomatik oshadi).
CREATE TABLE inventory_batches (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ingredient_id     INT UNSIGNED NOT NULL,
    purchase_item_id  BIGINT UNSIGNED NULL,
    source            ENUM('purchase','stocktake') NOT NULL DEFAULT 'purchase',
    initial_qty       DECIMAL(14,3) NOT NULL,
    remaining_qty     DECIMAL(14,3) NOT NULL,
    remaining_cost    DECIMAL(14,2) NOT NULL,
    received_at       DATETIME NOT NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_batch_fifo (ingredient_id, remaining_qty, received_at, id),
    CONSTRAINT fk_batch_ingredient FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE RESTRICT,
    CONSTRAINT fk_batch_pi FOREIGN KEY (purchase_item_id) REFERENCES purchase_items(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Go'sht tozalash: yalpi -> suyak, yog', chiqindi -> sof go'sht
CREATE TABLE meat_trimmings (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    batch_id    BIGINT UNSIGNED NOT NULL,
    gross_qty   DECIMAL(14,3) NOT NULL,
    bone_qty    DECIMAL(14,3) NOT NULL DEFAULT 0,
    fat_qty     DECIMAL(14,3) NOT NULL DEFAULT 0,
    waste_qty   DECIMAL(14,3) NOT NULL DEFAULT 0,
    net_qty     DECIMAL(14,3) NOT NULL,
    note        VARCHAR(255) NULL,
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_trim_batch (batch_id),
    CONSTRAINT fk_trim_batch FOREIGN KEY (batch_id) REFERENCES inventory_batches(id) ON DELETE CASCADE,
    CONSTRAINT fk_trim_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ombor harakatlari (ledger). qty: kirim +, chiqim -.
CREATE TABLE inventory_movements (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ingredient_id INT UNSIGNED NOT NULL,
    batch_id      BIGINT UNSIGNED NULL,
    movement_type ENUM('purchase','consumption','trim_loss','stocktake_in','stocktake_out') NOT NULL,
    qty           DECIMAL(14,3) NOT NULL,
    amount        DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    ref_type      VARCHAR(30) NULL,
    ref_id        BIGINT UNSIGNED NULL,
    created_by    INT UNSIGNED NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mov_ing_date (ingredient_id, created_at),
    KEY idx_mov_type_date (movement_type, created_at),
    KEY idx_mov_ref (ref_type, ref_id),
    CONSTRAINT fk_mov_ingredient FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE RESTRICT,
    CONSTRAINT fk_mov_batch FOREIGN KEY (batch_id) REFERENCES inventory_batches(id) ON DELETE SET NULL,
    CONSTRAINT fk_mov_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stocktakes (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    stocktake_date DATE NOT NULL,
    note           VARCHAR(255) NULL,
    created_by     INT UNSIGNED NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_st_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stocktake_items (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    stocktake_id  BIGINT UNSIGNED NOT NULL,
    ingredient_id INT UNSIGNED NOT NULL,
    system_qty    DECIMAL(14,3) NOT NULL,
    counted_qty   DECIMAL(14,3) NOT NULL,
    diff_qty      DECIMAL(14,3) NOT NULL,
    amount        DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    CONSTRAINT fk_sti_st FOREIGN KEY (stocktake_id) REFERENCES stocktakes(id) ON DELETE CASCADE,
    CONSTRAINT fk_sti_ing FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Mahsulotlar (kabob, somsa) va retseptlar -------------------------
CREATE TABLE products (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    code         VARCHAR(30) NOT NULL,
    name         VARCHAR(150) NOT NULL,
    product_type ENUM('kabob','somsa','other') NOT NULL,
    sale_price   DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    is_active    TINYINT(1) NOT NULL DEFAULT 1,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_products_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Retsept versiyalari. Versiya yozilgach o'zgarmaydi (immutable).
-- yield_qty: bir "porsiya" (bir partiya) dan necha dona chiqadi.
CREATE TABLE recipe_versions (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    product_id  INT UNSIGNED NOT NULL,
    version_no  INT UNSIGNED NOT NULL,
    yield_qty   DECIMAL(14,3) NOT NULL,
    note        VARCHAR(255) NULL,
    is_active   TINYINT(1) NOT NULL DEFAULT 0,
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_rv_product_version (product_id, version_no),
    KEY idx_rv_active (product_id, is_active),
    CONSTRAINT fk_rv_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    CONSTRAINT fk_rv_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- quantity: bir porsiya uchun, ingredient birligida (kg/litr/dona)
CREATE TABLE recipe_items (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    recipe_version_id INT UNSIGNED NOT NULL,
    ingredient_id     INT UNSIGNED NOT NULL,
    quantity          DECIMAL(14,4) NOT NULL,
    UNIQUE KEY uq_ri (recipe_version_id, ingredient_id),
    CONSTRAINT fk_ri_version FOREIGN KEY (recipe_version_id) REFERENCES recipe_versions(id) ON DELETE CASCADE,
    CONSTRAINT fk_ri_ingredient FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Ishlab chiqarish -------------------------------------------------
-- input_cost: FIFO bo'yicha sarflangan masalliqlar qiymati (snapshot).
-- Retsept keyin o'zgarsa ham bu yozuv o'zgarmaydi.
CREATE TABLE production_batches (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    product_id        INT UNSIGNED NOT NULL,
    recipe_version_id INT UNSIGNED NOT NULL,
    production_date   DATE NOT NULL,
    portions          DECIMAL(14,3) NOT NULL,
    planned_qty       INT UNSIGNED NOT NULL,
    produced_qty      INT UNSIGNED NOT NULL,
    defect_qty        INT UNSIGNED NOT NULL DEFAULT 0,
    waste_qty         INT UNSIGNED NOT NULL DEFAULT 0,
    finished_qty      INT UNSIGNED NOT NULL,
    input_cost        DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    unit_cost         DECIMAL(14,4) NOT NULL DEFAULT 0.0000,
    note              VARCHAR(255) NULL,
    created_by        INT UNSIGNED NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pb_product_date (product_id, production_date),
    CONSTRAINT fk_pb_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pb_version FOREIGN KEY (recipe_version_id) REFERENCES recipe_versions(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pb_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tayyor mahsulot partiyalari (FIFO) — omborda tayyor qoldiq shu yerda
CREATE TABLE product_batches (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    product_id      INT UNSIGNED NOT NULL,
    production_id   BIGINT UNSIGNED NOT NULL,
    initial_qty     INT UNSIGNED NOT NULL,
    remaining_qty   INT UNSIGNED NOT NULL,
    remaining_cost  DECIMAL(14,2) NOT NULL,
    produced_at     DATETIME NOT NULL,
    KEY idx_pdb_fifo (product_id, remaining_qty, produced_at, id),
    CONSTRAINT fk_pdb_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pdb_production FOREIGN KEY (production_id) REFERENCES production_batches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Savdo ------------------------------------------------------------
CREATE TABLE sales (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    sold_at       DATETIME NOT NULL,
    status        ENUM('completed','cancelled') NOT NULL DEFAULT 'completed',
    total_amount  DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    cost_amount   DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    note          VARCHAR(255) NULL,
    created_by    INT UNSIGNED NULL,
    cancelled_by  INT UNSIGNED NULL,
    cancelled_at  DATETIME NULL,
    cancel_reason VARCHAR(255) NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_sales_date (sold_at),
    KEY idx_sales_status (status),
    CONSTRAINT fk_sales_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_sales_cancel_user FOREIGN KEY (cancelled_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- line_total = quantity * unit_price - discount_amount
-- refunded_amount / returned_cost / returned_qty — qaytarishlar yig'indisi
CREATE TABLE sale_items (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    sale_id         BIGINT UNSIGNED NOT NULL,
    product_id      INT UNSIGNED NOT NULL,
    quantity        INT UNSIGNED NOT NULL,
    unit_price      DECIMAL(14,2) NOT NULL,
    discount_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    line_total      DECIMAL(14,2) NOT NULL,
    cost_amount     DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    returned_qty    INT UNSIGNED NOT NULL DEFAULT 0,
    refunded_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    returned_cost   DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    KEY idx_si_sale (sale_id),
    KEY idx_si_product (product_id),
    CONSTRAINT fk_si_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
    CONSTRAINT fk_si_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sotilgan qatorning qaysi tayyor-mahsulot partiyasidan olinganligi (FIFO iz)
CREATE TABLE sale_item_costs (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    sale_item_id      BIGINT UNSIGNED NOT NULL,
    product_batch_id  BIGINT UNSIGNED NOT NULL,
    quantity          INT UNSIGNED NOT NULL,
    amount            DECIMAL(14,2) NOT NULL,
    returned_qty      INT UNSIGNED NOT NULL DEFAULT 0,
    returned_amount   DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    KEY idx_sic_item (sale_item_id),
    CONSTRAINT fk_sic_item FOREIGN KEY (sale_item_id) REFERENCES sale_items(id) ON DELETE CASCADE,
    CONSTRAINT fk_sic_batch FOREIGN KEY (product_batch_id) REFERENCES product_batches(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sale_returns (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    sale_id         BIGINT UNSIGNED NOT NULL,
    sale_item_id    BIGINT UNSIGNED NOT NULL,
    quantity        INT UNSIGNED NOT NULL,
    refund_amount   DECIMAL(14,2) NOT NULL,
    cost_restored   DECIMAL(14,2) NOT NULL,
    reason          VARCHAR(255) NULL,
    created_by      INT UNSIGNED NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_sr_sale (sale_id),
    CONSTRAINT fk_sr_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
    CONSTRAINT fk_sr_item FOREIGN KEY (sale_item_id) REFERENCES sale_items(id) ON DELETE CASCADE,
    CONSTRAINT fk_sr_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Xarajatlar -------------------------------------------------------
CREATE TABLE expense_categories (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(120) NOT NULL,
    is_active  TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uq_expense_cat_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE expenses (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    category_id  INT UNSIGNED NOT NULL,
    expense_date DATE NOT NULL,
    amount       DECIMAL(14,2) NOT NULL,
    description  VARCHAR(255) NULL,
    created_by   INT UNSIGNED NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_exp_date (expense_date),
    KEY idx_exp_category (category_id),
    CONSTRAINT fk_exp_category FOREIGN KEY (category_id) REFERENCES expense_categories(id) ON DELETE RESTRICT,
    CONSTRAINT fk_exp_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
