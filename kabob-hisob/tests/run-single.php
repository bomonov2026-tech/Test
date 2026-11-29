<?php
declare(strict_types=1);

/**
 * Bitta faylli versiya (single/index.php) uchun integratsion testlar. PHP 7.4+.
 *   php tests/run-single.php
 *
 * XAVFSIZLIK: faqat app.env = local VA DB nomi "_test" bilan tugasa ishlaydi.
 * Testlar tranzaksion jadvallarni tozalaydi (savdo, ombor, ishlab chiqarish...).
 */

// Bitta faylli versiyani kutubxona sifatida yuklash (dispatch qilmasdan).
// Test bazasi: KH_TEST_DB muhit o'zgaruvchisi (default: kabob_single_test).
define('KH_LIBRARY', true);
define('KH_TEST_CONFIG', [
    'app' => ['env' => 'local', 'debug' => true],
    'db' => [
        'host' => getenv('KH_TEST_HOST') ?: '127.0.0.1',
        'port' => 3306,
        'name' => getenv('KH_TEST_DB') ?: 'kabob_single_test',
        'user' => getenv('KH_TEST_USER') ?: 'kabob',
        'pass' => getenv('KH_TEST_PASS') ?: 'kabob_test_pw',
    ],
    'telegram' => ['bot_token' => '123456:TEST_BOT_TOKEN', 'owner_telegram_id' => 111111],
    'auth' => ['dev_login' => true],
]);
require dirname(__DIR__) . '/single/index.php';
\Kh\Installer::ensure();

use Kh\Auth;
use Kh\Config;
use Kh\Database;
use Kh\HttpException;
use Kh\Validator;
use Kh\ValidationException;
use Kh\FinanceService;
use Kh\InventoryService;
use Kh\ProductionService;
use Kh\RecipeService;
use Kh\ReportService;
use Kh\SalesService;

if (Config::get('app.env') !== 'local' || substr((string) Config::get('db.name'), -5) !== '_test') {
    fwrite(STDERR, "Testlar faqat app.env=local va *_test bazada ishlaydi.\n");
    exit(2);
}

$passed = 0;
$failed = [];
function check(string $name, bool $cond, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  ok   $name\n";
    } else {
        $failed[] = $name;
        echo "  FAIL $name" . ($detail ? " ($detail)" : '') . "\n";
    }
}
function throwsCode(callable $fn, string $exClass): bool
{
    try {
        $fn();
    } catch (\Throwable $e) {
        return $e instanceof $exClass;
    }
    return false;
}
function eq($a, $b): bool
{
    return abs((float) $a - (float) $b) < 0.005;
}

// ---------------------------------------------------------------- Tozalash
$pdo = Database::pdo();
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'audit_logs', 'sale_returns', 'sale_item_costs', 'sale_items', 'sales', 'product_batches',
    'production_batches', 'recipe_items', 'recipe_versions', 'inventory_movements', 'meat_trimmings',
    'stocktake_items', 'stocktakes', 'inventory_batches', 'purchase_items', 'purchases', 'suppliers',
    'expenses', 'users',
] as $t) {
    $pdo->exec("TRUNCATE TABLE $t");
}
$pdo->exec("DELETE FROM ingredients WHERE name LIKE 'TEST %'");
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

$uid = fn(int $tg, string $role) => (int) Database::insert(
    'INSERT INTO users (telegram_id, full_name, role_code, is_active, created_at) VALUES (?, ?, ?, 1, NOW())',
    [$tg, "Test $role", $role]
);
$owner = $uid(900001, 'owner');
$manager = $uid(900002, 'manager');
$cook = $uid(900003, 'cook');
$accountant = $uid(900004, 'accountant');
function actAs(int $id): void
{
    $_SESSION = ['uid' => $id, 'csrf' => 'test-token'];
    Auth::resetCache();
}
actAs($owner);

$ing = function (string $name, string $cat, string $unit): int {
    return (int) Database::insert(
        'INSERT INTO ingredients (name, category, unit, min_stock, is_active, created_at) VALUES (?, ?, ?, 0, 1, NOW())',
        ["TEST $name", $cat, $unit]
    );
};
$meat = $ing('Go\'sht', 'meat', 'kg');
$sixi = $ing('Sixi', 'packaging', 'dona');
$un = $ing('Un', 'flour', 'kg');
$kabob = (int) Database::value("SELECT id FROM products WHERE code = 'KABOB'");
$somsa = (int) Database::value("SELECT id FROM products WHERE code = 'SOMSA'");
$today = date('Y-m-d');

echo "\n== 1. Telegram initData HMAC ==\n";
$bot = 'TEST_BOT_TOKEN';
$makeInit = function (array $fields, string $token = 'TEST_BOT_TOKEN') {
    ksort($fields);
    $lines = [];
    foreach ($fields as $k => $v) {
        $lines[] = "$k=$v";
    }
    $secret = hash_hmac('sha256', $token, 'WebAppData', true);
    $hash = hash_hmac('sha256', implode("\n", $lines), $secret);
    return http_build_query($fields) . '&hash=' . $hash;
};
$user = json_encode(['id' => 111111, 'first_name' => 'Ali']);
$good = $makeInit(['auth_date' => (string) time(), 'user' => $user]);
$v = Auth::verifyInitData($good, $bot, 86400);
check('to\'g\'ri initData qabul qilinadi', (int) $v['user']['id'] === 111111);
check('noto\'g\'ri bot tokeni rad etiladi', throwsCode(fn() => Auth::verifyInitData($good, 'WRONG', 86400), HttpException::class));
$tampered = str_replace('111111', '222222', $good);
check('o\'zgartirilgan initData rad etiladi', throwsCode(fn() => Auth::verifyInitData($tampered, $bot, 86400), HttpException::class));
$old = $makeInit(['auth_date' => (string) (time() - 200000), 'user' => $user]);
check('eskirgan initData rad etiladi', throwsCode(fn() => Auth::verifyInitData($old, $bot, 86400), HttpException::class));
check('hash yo\'q bo\'lsa rad etiladi', throwsCode(fn() => Auth::verifyInitData('auth_date=' . time() . '&user=' . urlencode($user), $bot, 86400), HttpException::class));

echo "\n== 2. Validator ==\n";
check('majburiy maydon tekshiriladi', throwsCode(fn() => Validator::validate([], ['a' => 'required']), ValidationException::class));
check('son qabul qilinadi (vergul bilan ham)', (Validator::validate(['a' => '1,5'], ['a' => 'number'])['a'] === 1.5));
check('min qoidasi ishlaydi', throwsCode(fn() => Validator::validate(['a' => 0], ['a' => 'number|min:0.001']), ValidationException::class));
check('sana formati tekshiriladi', throwsCode(fn() => Validator::validate(['d' => '2026-13-40'], ['d' => 'date']), ValidationException::class));

echo "\n== 3. Kirim va FIFO ==\n";
$p1 = InventoryService::addPurchase(['purchase_date' => '2026-11-01', 'items' => [
    ['ingredient_id' => $meat, 'quantity' => 10.0, 'unit_price' => 80000.0],
]]);
check('birinchi kirim summasi 800 000', eq($p1['total_amount'], 800000));
InventoryService::addPurchase(['purchase_date' => '2026-11-10', 'items' => [
    ['ingredient_id' => $meat, 'quantity' => 10.0, 'unit_price' => 100000.0],
]]);
check('omborda 20 kg go\'sht', eq(InventoryService::stockOf($meat), 20));

$cost = Database::transaction(fn() => InventoryService::consumeFifo($meat, 15.0, 'test', 1, $owner));
check('FIFO: 15 kg = 800 000 + 500 000 = 1 300 000', eq($cost, 1300000), (string) $cost);
check('FIFO: qoldiq 5 kg', eq(InventoryService::stockOf($meat), 5));
$rest = Database::one('SELECT remaining_cost FROM inventory_batches WHERE ingredient_id = ? ORDER BY received_at DESC LIMIT 1', [$meat]);
check('FIFO: qolgan partiya qiymati 500 000', eq($rest['remaining_cost'], 500000));

check('yetarli bo\'lmasa xato va rollback', throwsCode(
    fn() => Database::transaction(fn() => InventoryService::consumeFifo($meat, 999.0, 'test', 2, $owner)),
    ValidationException::class
) && eq(InventoryService::stockOf($meat), 5));

echo "\n== 4. Go'sht tozalash ==\n";
InventoryService::addPurchase(['purchase_date' => $today, 'items' => [
    ['ingredient_id' => $meat, 'quantity' => 10.0, 'unit_price' => 90000.0],
]]);
$batchId = (int) Database::value(
    'SELECT id FROM inventory_batches WHERE ingredient_id = ? AND initial_qty = 10 AND remaining_cost = 900000',
    [$meat]
);
$tr = InventoryService::trimMeat($batchId, ['bone_qty' => 1.0, 'fat_qty' => 0.5, 'waste_qty' => 0.5]);
check('sof go\'sht = 8 kg', eq($tr['net_qty'], 8));
check('sof go\'sht birlik narxi 112 500', eq($tr['net_unit_cost'], 112500));
check('tozalashdan keyin qoldiq 8 kg', eq(InventoryService::stockOf($meat), 13));
check('ikki marta tozalash rad etiladi', throwsCode(fn() => InventoryService::trimMeat($batchId, ['bone_qty' => 0]), ValidationException::class));
$ledgerLoss = (float) Database::value(
    "SELECT SUM(qty) FROM inventory_movements WHERE movement_type = 'trim_loss' AND batch_id = ?",
    [$batchId]
);
check('yo\'qotish ledger\'da -2 kg', eq($ledgerLoss, -2));

echo "\n== 5. Retsept va ishlab chiqarish ==\n";
Database::transaction(fn() => InventoryService::addPurchase(['purchase_date' => $today, 'items' => [
    ['ingredient_id' => $sixi, 'quantity' => 100.0, 'unit_price' => 500.0],
]]));
$v1 = RecipeService::createVersion($kabob, ['yield_qty' => 10.0, 'note' => 'v1', 'items' => [
    ['ingredient_id' => $meat, 'quantity' => 0.1],
    ['ingredient_id' => $sixi, 'quantity' => 1.0],
]]);
check('birinchi retsept versiya 1', (int) Database::value('SELECT version_no FROM recipe_versions WHERE id = ?', [$v1]) === 1);
check('takror masalliq rad etiladi', throwsCode(fn() => RecipeService::createVersion($kabob, ['yield_qty' => 1.0, 'items' => [
    ['ingredient_id' => $meat, 'quantity' => 0.1], ['ingredient_id' => $meat, 'quantity' => 0.2],
]]), ValidationException::class));

$prod1 = ProductionService::create([
    'product_id' => $kabob, 'production_date' => $today, 'portions' => 2.0,
    'produced_qty' => 18, 'defect_qty' => 1, 'waste_qty' => 1, 'note' => null,
]);
check('reja = 20 dona', $prod1['planned_qty'] === 20);
check('tayyor = 16 dona', $prod1['finished_qty'] === 16);
// Meat FIFO: 0.2 kg from batch with 5 kg @ 100 000 -> 20 000 ; sixi 2 dona @ 500 -> 1 000
check('ishlab chiqarish tannarxi 21 000', eq($prod1['input_cost'], 21000), (string) $prod1['input_cost']);
check('birlik tannarx 1312.5', eq($prod1['unit_cost'], 1312.5));

RecipeService::createVersion($kabob, ['yield_qty' => 10.0, 'note' => 'v2', 'items' => [
    ['ingredient_id' => $meat, 'quantity' => 0.3],
    ['ingredient_id' => $sixi, 'quantity' => 1.0],
]]);
$stored = Database::one('SELECT input_cost, recipe_version_id FROM production_batches WHERE id = ?', [$prod1['id']]);
check('yangi retsept eski ishlab chiqarish tannarxini o\'zgartirmaydi', eq($stored['input_cost'], 21000) && (int) $stored['recipe_version_id'] === $v1);

$overflow = throwsCode(fn() => ProductionService::create([
    'product_id' => $kabob, 'production_date' => $today, 'portions' => 500.0, 'produced_qty' => 5000,
]), ValidationException::class);
check('ombor yetmasa ishlab chiqarish rad etiladi', $overflow);
check('rad etilgan ishlab chiqarish omborga ta\'sir qilmaydi', eq(InventoryService::stockOf($sixi), 98));

echo "\n== 6. Savdo, qaytarish, bekor qilish ==\n";
$sale = SalesService::create(['sold_at' => $today . ' 12:00:00', 'items' => [
    ['product_id' => $kabob, 'quantity' => 10, 'unit_price' => 30000.0, 'discount_amount' => 5000.0],
]]);
check('savdo summasi 295 000 (chegirma bilan)', eq($sale['total_amount'], 295000));
check('savdo tannarxi 13 125 (FIFO)', eq($sale['cost_amount'], 13125), (string) $sale['cost_amount']);
check('tayyor qoldiq 6 dona', (int) Database::value('SELECT SUM(remaining_qty) FROM product_batches WHERE product_id = ?', [$kabob]) === 6);
check('ortiqcha sotuv rad etiladi', throwsCode(fn() => SalesService::create(['items' => [
    ['product_id' => $kabob, 'quantity' => 7, 'unit_price' => 1.0],
]]), ValidationException::class));
check('ortiqcha sotuvda omborga ta\'sir yo\'q', (int) Database::value('SELECT SUM(remaining_qty) FROM product_batches WHERE product_id = ?', [$kabob]) === 6);

$item = $sale['items'][0];
$after = SalesService::returnItem($sale['id'], (int) $item['id'], 3, 'Sifat past');
$it2 = $after['items'][0];
check('qaytarishdan keyin qaytarilgan tovar: 3 dona', (int) $it2['returned_qty'] === 3);
check('qaytarish summasi 88 500', eq($it2['refunded_amount'], 88500));
check('qaytarilgan tannarx 3 937.5', eq($it2['returned_cost'], 3937.5));
check('tayyor qoldiq 9 dona', (int) Database::value('SELECT SUM(remaining_qty) FROM product_batches WHERE product_id = ?', [$kabob]) === 9);

$cancelled = SalesService::cancel($sale['id'], 'Test bekor');
check('bekor qilingan savdo status', $cancelled['status'] === 'cancelled');
check('bekor qilishda tayyor qoldiq 16 dona', (int) Database::value('SELECT SUM(remaining_qty) FROM product_batches WHERE product_id = ?', [$kabob]) === 16);
check('bekor qilishda qiymat 21 000 ga qaytdi', eq(Database::value('SELECT SUM(remaining_cost) FROM product_batches WHERE product_id = ?', [$kabob]), 21000));
check('bekor qilingan savdoni qayta bekor qilib bo\'lmaydi', throwsCode(fn() => SalesService::cancel($sale['id'], 'x'), ValidationException::class));

echo "\n== 7. Inventarizatsiya ==\n";
Database::transaction(fn() => InventoryService::addPurchase(['purchase_date' => $today, 'items' => [
    ['ingredient_id' => $un, 'quantity' => 5.0, 'unit_price' => 4000.0],
]]));
$sum = Database::transaction(fn() => InventoryService::stocktake([
    'stocktake_date' => $today,
    'items' => [['ingredient_id' => $un, 'counted_qty' => 4.0]],
]));
check('inventarizatsiya: 5 kg hisobda, 4 kg sanalgan -> -1', eq($sum['items'][0]['diff_qty'], -1));
$sum2 = Database::transaction(fn() => InventoryService::stocktake([
    'stocktake_date' => $today,
    'items' => [['ingredient_id' => $un, 'counted_qty' => 6.0]],
]));
check('ortiqcha qoldiq kirim qilindi (+2)', eq($sum2['items'][0]['diff_qty'], 2));
check('inventarizatsiyadan keyin 6 kg', eq(InventoryService::stockOf($un), 6));

echo "\n== 8. Xarajat va hisobot ==\n";
$catId = (int) Database::value("SELECT id FROM expense_categories WHERE name = 'Ijara'");
FinanceService::create(['category_id' => $catId, 'expense_date' => $today, 'amount' => 1000000.0, 'description' => 'test']);
$sum = ReportService::summary($today, $today, true);
check('hisobot: jami savdo to\'g\'ri (sof = 0 bekor qilingan)', eq($sum['totals']['revenue'], 0));
check('hisobot: xarajat 1 000 000', eq($sum['totals']['expenses'], 1000000));
check('hisobot: sof foyda = yalpi - xarajat', eq($sum['totals']['net_profit'], $sum['totals']['gross_profit'] - 1000000));
$sumNoFin = ReportService::summary($today, $today, false);
check('moliyasiz hisobotda foyda maydoni yo\'q', !array_key_exists('net_profit', $sumNoFin['totals']));
check('go\'sht: sotib olingan 10 kg (bugun)', eq($sum['meat']['purchased_kg'], 10));
check('go\'sht: tozalashda yo\'qolgan 2 kg', eq($sum['meat']['trim_loss_kg'], 2));
check('go\'sht: sof sarflangan 15.2 kg', eq($sum['meat']['used_kg'], 15.2), (string) $sum['meat']['used_kg']);

echo "\n== 9. Rollar va ruxsatlar ==\n";
actAs($cook);
check('oshpaz savdo yarata olmaydi', !Auth::can('sales.manage'));
check('oshpaz ishlab chiqarishni yuritadi', Auth::can('production.manage'));
actAs($manager);
check('menejer foyda ko\'ra olmaydi', !Auth::can('reports.finance'));
check('menejer savdoni bekor qila oladi', Auth::can('sales.refund'));
actAs($accountant);
check('buxgalter xarajat yuritadi', Auth::can('expenses.manage') && !Auth::can('reports.finance'));
actAs($owner);
check('owner hammasini ko\'radi', Auth::can('reports.finance') && Auth::can('users.manage') && Auth::can('settings.manage'));

echo "\n== Natija ==\n";
$total = $passed + count($failed);
echo "O'tdi: $passed / $total\n";
if ($failed) {
    echo 'Xato: ' . implode('; ', $failed) . "\n";
    exit(1);
}
echo "Barcha testlar o'tdi.\n";
