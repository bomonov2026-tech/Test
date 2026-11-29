<?php
declare(strict_types=1);

/**
 * Boshlang'ich ma'lumotlar (idempotent — qayta ishga tushirish xavfsiz).
 *   php database/seed.php
 *
 * Rollar, ruxsatlar, xarajat kategoriyalari, kabob/somsa mahsulotlari va
 * tipik masalliqlar. Savdo/kirim ma'lumotlari QO'SHILMAYDI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Faqat CLI');
}

require dirname(__DIR__) . '/app/bootstrap.php';

use Kh\Core\Database;

const PERMISSIONS = [
    'dashboard.view' => 'Bosh sahifa (asosiy ko\'rsatkichlar)',
    'dashboard.finance' => 'Bosh sahifada foyda ko\'rsatkichlari',
    'inventory.view' => 'Ombor qoldig\'ini ko\'rish',
    'inventory.manage' => 'Kirim, tozalash, inventarizatsiya, masalliqlar',
    'recipes.view' => 'Retseptlarni ko\'rish',
    'recipes.manage' => 'Retsept va mahsulotlarni boshqarish',
    'production.view' => 'Ishlab chiqarishni ko\'rish',
    'production.manage' => 'Ishlab chiqarish yozuvi yaratish',
    'sales.view' => 'Savdolarni ko\'rish',
    'sales.manage' => 'Savdo yaratish',
    'sales.refund' => 'Chegirma, qaytarish va bekor qilish',
    'expenses.view' => 'Xarajatlarni ko\'rish',
    'expenses.manage' => 'Xarajat qo\'shish/o\'zgartirish',
    'reports.view' => 'Hisobotlarni ko\'rish va eksport',
    'reports.finance' => 'Hisobotda tannarx va foyda',
    'users.manage' => 'Xodimlar, rollar, audit jurnali',
    'settings.manage' => 'Tizim sozlamalari',
];

const ROLES = [
    'owner' => ['Owner (egasi)', '*'],
    'manager' => ['Menejer', [
        'dashboard.view', 'inventory.view', 'inventory.manage', 'recipes.view', 'recipes.manage',
        'production.view', 'production.manage', 'sales.view', 'sales.manage', 'sales.refund',
        'expenses.view', 'expenses.manage', 'reports.view',
    ]],
    'cook' => ['Oshpaz', [
        'dashboard.view', 'inventory.view', 'recipes.view', 'production.view', 'production.manage',
    ]],
    'accountant' => ['Buxgalter', [
        'dashboard.view', 'inventory.view', 'sales.view', 'expenses.view', 'expenses.manage', 'reports.view',
    ]],
];

const EXPENSE_CATEGORIES = ['Ish haqi', 'Ijara', 'Elektr energiya', 'Gaz (kommunal)', 'Transport', 'Ta\'mirlash', 'Boshqa'];

const PRODUCTS = [
    ['KABOB', 'Kabob (shashlik)', 'kabob'],
    ['SOMSA', 'Somsa', 'somsa'],
];

// name, category, unit
const INGREDIENTS = [
    ['Mol go\'shti', 'meat', 'kg'],
    ['Qo\'y go\'shti', 'meat', 'kg'],
    ['Un', 'flour', 'kg'],
    ['Piyoz', 'vegetable', 'kg'],
    ['Yog\'', 'fat', 'kg'],
    ['Ziravor (aralash)', 'spice', 'kg'],
    ['Tuz', 'spice', 'kg'],
    ['Ko\'mir', 'fuel', 'kg'],
    ['Gaz (balon)', 'fuel', 'dona'],
    ['Shashlik sixi', 'packaging', 'dona'],
    ['Somsa qadoq qog\'ozi', 'packaging', 'dona'],
];

$pdo = Database::pdo();
Database::transaction(function () use ($pdo) {
    foreach (ROLES as $code => [$name]) {
        $pdo->prepare('INSERT INTO roles (code, name) VALUES (?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name)')
            ->execute([$code, $name]);
    }
    foreach (PERMISSIONS as $code => $label) {
        $pdo->prepare('INSERT INTO permissions (code, label) VALUES (?, ?) ON DUPLICATE KEY UPDATE label = VALUES(label)')
            ->execute([$code, $label]);
    }
    // Rol ruxsatlari: owner — hammasi; boshqalar — ro'yxat bo'yicha (qayta yoziladi)
    foreach (ROLES as $code => [, $perms]) {
        $list = $perms === '*' ? array_keys(PERMISSIONS) : $perms;
        $pdo->prepare('DELETE FROM role_permissions WHERE role_code = ?')->execute([$code]);
        $ins = $pdo->prepare('INSERT INTO role_permissions (role_code, permission_code) VALUES (?, ?)');
        foreach ($list as $perm) {
            $ins->execute([$code, $perm]);
        }
    }
    foreach (EXPENSE_CATEGORIES as $name) {
        $pdo->prepare('INSERT IGNORE INTO expense_categories (name, is_active) VALUES (?, 1)')->execute([$name]);
    }
    foreach (PRODUCTS as [$code, $name, $type]) {
        $pdo->prepare('INSERT IGNORE INTO products (code, name, product_type, sale_price, is_active, created_at)
                       VALUES (?, ?, ?, 0, 1, NOW())')->execute([$code, $name, $type]);
    }
    foreach (INGREDIENTS as [$name, $cat, $unit]) {
        $pdo->prepare('INSERT IGNORE INTO ingredients (name, category, unit, min_stock, is_active, created_at)
                       VALUES (?, ?, ?, 0, 1, NOW())')->execute([$name, $cat, $unit]);
    }
});

echo "Seed yakunlandi: rollar, ruxsatlar, kategoriyalar, mahsulotlar, masalliqlar.\n";
