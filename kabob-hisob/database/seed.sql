-- ============================================================================
-- KABOB HISOB — seed.sql (boshlang'ich ma'lumotlar)
-- Mazmuni database/seed.php bilan bir xil. phpMyAdmin / cPanel'da
-- 001_init.sql dan KEYIN import qilinadi. Qayta import qilish xavfsiz (idempotent).
-- Savdo, kirim va ishlab chiqarish ma'lumotlari QO'SHILMAYDI.
-- ============================================================================

INSERT INTO roles (code, name) VALUES
  ('owner', 'Owner (egasi)'),
  ('manager', 'Menejer'),
  ('cook', 'Oshpaz'),
  ('accountant', 'Buxgalter')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO permissions (code, label) VALUES
  ('dashboard.view', 'Bosh sahifa (asosiy ko''rsatkichlar)'),
  ('dashboard.finance', 'Bosh sahifada foyda ko''rsatkichlari'),
  ('inventory.view', 'Ombor qoldig''ini ko''rish'),
  ('inventory.manage', 'Kirim, tozalash, inventarizatsiya, masalliqlar'),
  ('recipes.view', 'Retseptlarni ko''rish'),
  ('recipes.manage', 'Retsept va mahsulotlarni boshqarish'),
  ('production.view', 'Ishlab chiqarishni ko''rish'),
  ('production.manage', 'Ishlab chiqarish yozuvi yaratish'),
  ('sales.view', 'Savdolarni ko''rish'),
  ('sales.manage', 'Savdo yaratish'),
  ('sales.refund', 'Chegirma, qaytarish va bekor qilish'),
  ('expenses.view', 'Xarajatlarni ko''rish'),
  ('expenses.manage', 'Xarajat qo''shish/o''zgartirish'),
  ('reports.view', 'Hisobotlarni ko''rish va eksport'),
  ('reports.finance', 'Hisobotda tannarx va foyda'),
  ('users.manage', 'Xodimlar, rollar, audit jurnali'),
  ('settings.manage', 'Tizim sozlamalari')
ON DUPLICATE KEY UPDATE label = VALUES(label);

-- Owner — barcha ruxsatlar
DELETE FROM role_permissions WHERE role_code = 'owner';
INSERT INTO role_permissions (role_code, permission_code)
  SELECT 'owner', code FROM permissions;

DELETE FROM role_permissions WHERE role_code IN ('manager', 'cook', 'accountant');
INSERT INTO role_permissions (role_code, permission_code) VALUES
  ('manager', 'dashboard.view'), ('manager', 'inventory.view'), ('manager', 'inventory.manage'),
  ('manager', 'recipes.view'), ('manager', 'recipes.manage'), ('manager', 'production.view'),
  ('manager', 'production.manage'), ('manager', 'sales.view'), ('manager', 'sales.manage'),
  ('manager', 'sales.refund'), ('manager', 'expenses.view'), ('manager', 'expenses.manage'),
  ('manager', 'reports.view'),
  ('cook', 'dashboard.view'), ('cook', 'inventory.view'), ('cook', 'recipes.view'),
  ('cook', 'production.view'), ('cook', 'production.manage'),
  ('accountant', 'dashboard.view'), ('accountant', 'inventory.view'), ('accountant', 'sales.view'),
  ('accountant', 'expenses.view'), ('accountant', 'expenses.manage'), ('accountant', 'reports.view');

INSERT IGNORE INTO expense_categories (name, is_active) VALUES
  ('Ish haqi', 1), ('Ijara', 1), ('Elektr energiya', 1), ('Gaz (kommunal)', 1),
  ('Transport', 1), ('Ta''mirlash', 1), ('Boshqa', 1);

INSERT IGNORE INTO products (code, name, product_type, sale_price, is_active, created_at) VALUES
  ('KABOB', 'Kabob (shashlik)', 'kabob', 0, 1, NOW()),
  ('SOMSA', 'Somsa', 'somsa', 0, 1, NOW());

INSERT IGNORE INTO ingredients (name, category, unit, min_stock, is_active, created_at) VALUES
  ('Mol go''shti', 'meat', 'kg', 0, 1, NOW()),
  ('Qo''y go''shti', 'meat', 'kg', 0, 1, NOW()),
  ('Un', 'flour', 'kg', 0, 1, NOW()),
  ('Piyoz', 'vegetable', 'kg', 0, 1, NOW()),
  ('Yog''', 'fat', 'kg', 0, 1, NOW()),
  ('Ziravor (aralash)', 'spice', 'kg', 0, 1, NOW()),
  ('Tuz', 'spice', 'kg', 0, 1, NOW()),
  ('Ko''mir', 'fuel', 'kg', 0, 1, NOW()),
  ('Gaz (balon)', 'fuel', 'dona', 0, 1, NOW()),
  ('Shashlik sixi', 'packaging', 'dona', 0, 1, NOW()),
  ('Somsa qadoq qog''ozi', 'packaging', 'dona', 0, 1, NOW());

-- Migratsiya jadvalini ham belgilash (phpMyAdmin orqali import qilingan bo'lsa)
CREATE TABLE IF NOT EXISTS schema_migrations (
    version VARCHAR(190) NOT NULL PRIMARY KEY,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO schema_migrations (version) VALUES ('001_init.sql');
