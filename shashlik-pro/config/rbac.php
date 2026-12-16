<?php
/*
 * RBAC manba fayli: ruxsatlar katalogi va standart rollar.
 *
 * - 'permissions': code => [modul, tavsif]. Seeder bazaga upsert qiladi.
 * - 'roles': code => [nomi, tavsif, ruxsatlar]. Ruxsatlar ro‘yxati yoki '*' (hammasi).
 *   Standart qiymatlar faqat rol birinchi marta yaratilganda yoziladi.
 *   Keyin admin panel orqali o‘zgartiriladi va seeder uni bekor qilmaydi.
 *   'super_admin' doim barcha ruxsatlar bilan sinxronlanadi.
 */
return [
    'permissions' => [
        'dashboard.view'     => ['dashboard', 'Bosh sahifa (dashboard) ko‘rish'],

        'users.view'         => ['users', 'Foydalanuvchilarni ko‘rish'],
        'users.manage'       => ['users', 'Foydalanuvchilarni yaratish, tahrirlash, parol tiklash'],
        'roles.view'         => ['users', 'Rollar va ruxsatlarni ko‘rish'],
        'roles.manage'       => ['users', 'Rollar va ruxsatlarni o‘zgartirish'],
        'audit.view'         => ['audit', 'Audit jurnali va kirish tarixini ko‘rish'],
        'settings.manage'    => ['settings', 'Tizim va Telegram sozlamalari'],

        'products.view'      => ['products', 'Mahsulotlarni ko‘rish'],
        'products.manage'    => ['products', 'Mahsulotlarni boshqarish'],
        'suppliers.manage'   => ['products', 'Ta’minotchilarni boshqarish'],

        'purchases.view'     => ['purchases', 'Xarid hujjatlarini ko‘rish'],
        'purchases.manage'   => ['purchases', 'Xarid hujjatlarini yaratish va tasdiqlash'],

        'inventory.view'     => ['inventory', 'Ombor qoldiqlari va harakatlarini ko‘rish'],
        'inventory.manage'   => ['inventory', 'Kirim, chiqim, inventarizatsiya, chiqindi'],

        'recipes.view'       => ['recipes', 'Retseptlarni ko‘rish'],
        'recipes.manage'     => ['recipes', 'Retseptlarni yaratish va o‘zgartirish'],

        'production.view'    => ['production', 'Ishlab chiqarish partiyalarini ko‘rish'],
        'production.manage' => ['production', 'Ishlab chiqarish partiyasini boshqarish'],

        'sales.view'         => ['sales', 'Sotuvlar tarixini ko‘rish'],
        'sales.manage'       => ['sales', 'POS orqali sotuv yaratish va bekor qilish'],
        'sales.return'       => ['sales', 'Sotuvni qaytarish'],

        'cash.view'          => ['cash', 'Kassa smenalarini ko‘rish'],
        'cash.manage'        => ['cash', 'Smena ochish, kirim/chiqim yozish'],
        'cash.close'         => ['cash', 'Smenani yopish va qayta ochish'],

        'expenses.view'      => ['expenses', 'Xarajatlarni ko‘rish'],
        'expenses.manage'    => ['expenses', 'Xarajat kiritish'],
        'expenses.approve'   => ['expenses', 'Xarajatni tasdiqlash'],

        'reports.view'       => ['reports', 'Operatsion hisobotlarni ko‘rish'],
        'reports.financial'  => ['reports', 'Moliyaviy hisobotlar (tannarx, yalpi/sof foyda)'],
        'reports.export'     => ['reports', 'Hisobotlarni Excel/PDF ga eksport qilish'],
    ],

    'roles' => [
        'super_admin' => [
            'name'        => 'Super Admin',
            'description' => 'Tizim egasi. Barcha ruxsatlar. Tahrirlab bo‘lmaydi.',
            'permissions' => '*',
            'system'      => true,
        ],
        'owner' => [
            'name'        => 'Direktor (Owner)',
            'description' => 'Biznes egasi. Barcha biznes ruxsatlari.',
            'permissions' => '*',
            'system'      => false,
        ],
        'accountant' => [
            'name'        => 'Buxgalter',
            'description' => 'Moliya, kassa, xarajat va hisobotlar.',
            'permissions' => [
                'dashboard.view', 'audit.view',
                'reports.view', 'reports.financial', 'reports.export',
                'products.view', 'recipes.view', 'purchases.view', 'inventory.view',
                'sales.view', 'cash.view', 'cash.close',
                'expenses.view', 'expenses.manage', 'expenses.approve',
            ],
            'system'      => false,
        ],
        'warehouse_manager' => [
            'name'        => 'Omborxona mudiri',
            'description' => 'Xarid, ombor qoldig‘i, kirim-chiqim, inventarizatsiya.',
            'permissions' => [
                'dashboard.view',
                'products.view', 'products.manage', 'suppliers.manage',
                'purchases.view', 'purchases.manage',
                'inventory.view', 'inventory.manage',
                'recipes.view', 'production.view', 'reports.view',
            ],
            'system'      => false,
        ],
        'chef' => [
            'name'        => 'Oshpaz',
            'description' => 'Retsept ko‘rish va ishlab chiqarish partiyalari.',
            'permissions' => [
                'dashboard.view',
                'products.view', 'recipes.view',
                'production.view', 'production.manage',
                'inventory.view',
            ],
            'system'      => false,
        ],
        'cashier' => [
            'name'        => 'Kassir',
            'description' => 'POS sotuvlari va smena kassasi. Moliyaviy hisobot yo‘q.',
            'permissions' => [
                'dashboard.view',
                'products.view',
                'sales.view', 'sales.manage',
                'cash.view', 'cash.manage',
            ],
            'system'      => false,
        ],
    ],
];
