<?php
/*
 * Shashlik — ichki hisob-kitob tizimi (bitta fayl: index.php)
 * Talab: PHP 7.4+ (PDO SQLite). Ma'lumotlar data/hisob.sqlite faylida saqlanadi.
 *
 * Birinchi kirishda boshliq (ega) hisobini yarating. Keyin xodimlarni parol bilan qo'shing.
 *   boss  — hamma narsa: mahsulot, xomashyo, retsept, narx, xodimlar, hisobot, o'chirish
 *   xodim — kunlik amallar: savdo, ishlab chiqarish, xomashyo xaridi, xarajat, nasiya undirish, qoldiqni ko'rish
 *
 * Nginx ishlatsangiz data/ papkasini veb orqali ochiq qilmang (location /data/ { deny all; }).
 */

date_default_timezone_set('Asia/Tashkent');

const APP_NAME   = 'Shashlik';
const CURRENCY   = "so'm";
const DB_FILE    = __DIR__ . '/data/hisob.sqlite';
const MAX_FAILS  = 5;      // shuncha noto'g'ri paroldan keyin vaqtincha bloklanadi
const LOCK_SEC   = 600;    // bloklash vaqti (soniya)
const MIN_PASS   = 6;

const PAGES       = ['dash', 'sales', 'prod', 'buy', 'exp', 'debt', 'stock', 'calc', 'masalliq', 'close', 'products', 'recipes', 'rep', 'settings', 'pw'];
const BOSS_PAGES  = ['products', 'recipes', 'rep', 'settings'];
const BOSS_ACTIONS = ['sale_del', 'prod_del', 'buy_del', 'exp_del', 'adj', 'ing', 'prod_save', 'recipe', 'close', 'close_resend', 'tg_save', 'tg_test', 'seed_menu', 'month_send'];
const UNITS_ING   = ['g' => 'gramm (g)', 'ml' => 'millilitr (ml)', 'dona' => 'dona'];
const CATS_ING    = ['gosht' => 'Go‘sht', 'yog' => 'Yog‘', 'non' => 'Non / un', 'sabzavot' => 'Sabzavot', 'meva' => 'Meva', 'ziravor' => 'Ziravor', 'boshqa' => 'Boshqa'];
const SEED_INGREDIENTS = array(
    array('Mol go‘shti', 'g', 'gosht'), array('Qo‘y go‘shti', 'g', 'gosht'), array('Tovuq go‘shti', 'g', 'gosht'),
    array('Tovuq qanotcha', 'g', 'gosht'), array('Jigar', 'g', 'gosht'),
    array('Mol yog‘i', 'g', 'yog'), array('Dumba yog‘i', 'g', 'yog'), array('Qo‘y yog‘i', 'g', 'yog'),
    array('Non', 'g', 'non'), array('Un', 'g', 'non'),
    array('Piyoz', 'g', 'sabzavot'), array('Pomidor', 'g', 'sabzavot'), array('Bulg‘or qalampir', 'g', 'sabzavot'), array('Chesnok', 'g', 'sabzavot'),
    array('Kivi', 'g', 'meva'), array('Limon', 'g', 'meva'),
    array('Tuz', 'g', 'ziravor'), array('Ziravorlar (aralash)', 'g', 'ziravor'), array('Qora qalampir', 'g', 'ziravor'),
    array('Zira', 'g', 'ziravor'), array('Koriandr', 'g', 'ziravor'), array('Paprika', 'g', 'ziravor'),
    array('Qo‘y dumbasi', 'g', 'gosht'), array('Kefir', 'g', 'boshqa'),
    array('O‘simlik yog‘i', 'ml', 'yog'), array('Limon sharbati', 'ml', 'meva'),
);
/* Standart menyu: [nomi, 1 porsiya (g), sotuv narxi (so'm), retsept (1 kg go'sht uchun, g/ml)].
   Narxi 0 bo'lganlarni "Mahsulot / xomashyo" bo'limida to'ldiring. */
const SEED_MENU = array(
    array('Qiyma mol kabob', 120, 18000, array(
        array('Mol go‘shti', 1000), array('Dumba yog‘i', 150), array('Piyoz', 150), array('Tuz', 18),
        array('Zira', 3), array('Qora qalampir', 2), array('Koriandr', 2))),
    array('Qiyma qo‘y kabob', 120, 0, array(
        array('Qo‘y go‘shti', 1000), array('Dumba yog‘i', 100), array('Piyoz', 120), array('Tuz', 18),
        array('Zira', 4), array('Qora qalampir', 2))),
    array('Mol go‘shti kuskavoy', 130, 28000, array(
        array('Mol go‘shti', 1000), array('Piyoz', 200), array('O‘simlik yog‘i', 40), array('Tuz', 16),
        array('Zira', 3), array('Qora qalampir', 2), array('Koriandr', 2))),
    array('Qo‘y kuskavoy', 130, 30000, array(
        array('Qo‘y go‘shti', 1000), array('Piyoz', 200), array('Dumba yog‘i', 100), array('Tuz', 16),
        array('Zira', 4), array('Qora qalampir', 2))),
    array('Tovuq qanotcha', 150, 15000, array(
        array('Tovuq qanotcha', 1000), array('O‘simlik yog‘i', 40), array('Tuz', 15), array('Paprika', 5),
        array('Chesnok', 15), array('Qora qalampir', 2), array('Limon sharbati', 20), array('Kefir', 100))),
    array('Tovuq kuskavoy', 130, 18000, array(
        array('Tovuq go‘shti', 1000), array('O‘simlik yog‘i', 40), array('Piyoz', 150), array('Tuz', 15),
        array('Paprika', 5), array('Zira', 2), array('Qora qalampir', 2), array('Chesnok', 10),
        array('Limon sharbati', 15))),
    array('Dumba', 0, 0, array(
        array('Qo‘y dumbasi', 1000), array('Tuz', 12), array('Zira', 3), array('Qora qalampir', 2),
        array('Koriandr', 2))),
    array('Jigar kabob', 130, 15000, array(
        array('Jigar', 1000), array('Dumba yog‘i', 250), array('Tuz', 15), array('Qora qalampir', 3),
        array('Zira', 2))),
);
const CATS_EXP    = ['Gaz', 'Ko‘mir', 'Ijara', 'Oylik', 'Transport', 'Kommunal', 'Ta‘mirlash', 'Boshqa'];
const PAY_TYPES   = ['naqd' => 'Naqd', 'karta' => 'Karta', 'nasiya' => 'Nasiya'];
const NAV = [
    ['dash', 'Bosh sahifa', false],
    ['sales', 'Savdo', false],
    ['prod', 'Ishlab chiqarish', false],
    ['buy', 'Xomashyo xaridi', false],
    ['exp', 'Xarajatlar', false],
    ['debt', 'Nasiya', false],
    ['stock', 'Qoldiq', false],
    ['calc', 'Hisoblash', false],
    ['masalliq', 'Kunlik masalliq', false],
    ['close', 'Kunni yopish', false],
    ['settings', 'Telegram sozlamalari', true],
    ['products', 'Mahsulot / xomashyo', true],
    ['recipes', 'Retseptlar', true],
    ['rep', 'Hisobot', true],
    ['pw', 'Parolim', false],
];

/* ================= Sessiya va xavfsizlik ================= */
if (session_status() === PHP_SESSION_NONE) {
    session_name('HISOB');
    session_set_cookie_params(array(
        'lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']),
    ));
    session_start();
}
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

/* ================= Ma'lumotlar bazasi ================= */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dir = dirname(DB_FILE);
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    if (!file_exists($dir . '/.htaccess')) {
        file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    $pdo = new PDO('sqlite:' . DB_FILE, null, null, array(
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ));
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    migrate($pdo);
    return $pdo;
}

function add_col(PDO $p, string $table, string $col, string $def): void
{
    foreach ($p->query('PRAGMA table_info(' . $table . ')')->fetchAll() as $c) {
        if ($c['name'] === $col) {
            return;
        }
    }
    $p->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $col . ' ' . $def);
}

function migrate(PDO $p): void
{
    $p->exec("CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE,
        pass TEXT NOT NULL,
        role TEXT NOT NULL CHECK (role IN ('boss','xodim')),
        active INTEGER NOT NULL DEFAULT 1,
        created TEXT NOT NULL)");
    $p->exec("CREATE TABLE IF NOT EXISTS ingredients (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE,
        unit TEXT NOT NULL DEFAULT 'g',
        category TEXT NOT NULL DEFAULT 'boshqa')");
    $p->exec("CREATE TABLE IF NOT EXISTS purchases (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        date TEXT NOT NULL,
        ingredient_id INTEGER NOT NULL REFERENCES ingredients(id),
        qty REAL NOT NULL,
        total INTEGER NOT NULL,
        supplier TEXT NOT NULL DEFAULT '',
        user_id INTEGER, created TEXT NOT NULL)");
    $p->exec("CREATE TABLE IF NOT EXISTS adjustments (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        date TEXT NOT NULL,
        ingredient_id INTEGER NOT NULL REFERENCES ingredients(id),
        diff REAL NOT NULL,
        note TEXT NOT NULL DEFAULT '',
        user_id INTEGER, created TEXT NOT NULL)");
    $p->exec("CREATE TABLE IF NOT EXISTS products (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE,
        unit TEXT NOT NULL DEFAULT 'dona',
        price INTEGER NOT NULL DEFAULT 0,
        batch_yield REAL NOT NULL DEFAULT 1,
        active INTEGER NOT NULL DEFAULT 1)");
    add_col($p, 'products', 'portion_g', 'REAL NOT NULL DEFAULT 0');
    add_col($p, 'products', 'loss_pct', 'REAL NOT NULL DEFAULT 0');
    $p->exec("CREATE TABLE IF NOT EXISTS recipe_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE,
        ingredient_id INTEGER NOT NULL REFERENCES ingredients(id),
        qty REAL NOT NULL,
        UNIQUE (product_id, ingredient_id))");
    $p->exec("CREATE TABLE IF NOT EXISTS productions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        date TEXT NOT NULL,
        product_id INTEGER NOT NULL REFERENCES products(id),
        batches REAL NOT NULL,
        qty REAL NOT NULL,
        cost REAL NOT NULL,
        note TEXT NOT NULL DEFAULT '',
        user_id INTEGER, created TEXT NOT NULL)");
    $p->exec("CREATE TABLE IF NOT EXISTS production_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        production_id INTEGER NOT NULL REFERENCES productions(id) ON DELETE CASCADE,
        ingredient_id INTEGER NOT NULL REFERENCES ingredients(id),
        qty REAL NOT NULL,
        unit_cost REAL NOT NULL,
        cost REAL NOT NULL)");
    $p->exec("CREATE TABLE IF NOT EXISTS sales (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        date TEXT NOT NULL,
        product_id INTEGER NOT NULL REFERENCES products(id),
        qty REAL NOT NULL,
        unit_price INTEGER NOT NULL,
        total INTEGER NOT NULL,
        unit_cost REAL NOT NULL DEFAULT 0,
        cost REAL NOT NULL DEFAULT 0,
        payment TEXT NOT NULL CHECK (payment IN ('naqd','karta','nasiya')),
        customer TEXT NOT NULL DEFAULT '',
        user_id INTEGER, created TEXT NOT NULL)");
    $p->exec("CREATE TABLE IF NOT EXISTS payments (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        sale_id INTEGER NOT NULL REFERENCES sales(id) ON DELETE CASCADE,
        date TEXT NOT NULL,
        amount INTEGER NOT NULL,
        user_id INTEGER, created TEXT NOT NULL)");
    $p->exec("CREATE TABLE IF NOT EXISTS expenses (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        date TEXT NOT NULL,
        category TEXT NOT NULL,
        description TEXT NOT NULL DEFAULT '',
        amount INTEGER NOT NULL,
        user_id INTEGER, created TEXT NOT NULL)");
    $p->exec("CREATE TABLE IF NOT EXISTS login_fail (
        ip TEXT PRIMARY KEY,
        fails INTEGER NOT NULL DEFAULT 0,
        until INTEGER NOT NULL DEFAULT 0)");
    $p->exec("CREATE TABLE IF NOT EXISTS day_closings (date TEXT PRIMARY KEY, payload TEXT NOT NULL, sent INTEGER NOT NULL DEFAULT 0, sent_info TEXT NOT NULL DEFAULT '', created TEXT NOT NULL)");
    $p->exec("CREATE INDEX IF NOT EXISTS i_sales_date ON sales(date)");
    $p->exec("CREATE INDEX IF NOT EXISTS i_sales_pay ON sales(payment)");
    $p->exec("CREATE INDEX IF NOT EXISTS i_pay_date ON payments(date)");
    $p->exec("CREATE INDEX IF NOT EXISTS i_purch_date ON purchases(date)");
    $p->exec("CREATE INDEX IF NOT EXISTS i_exp_date ON expenses(date)");
    $p->exec("CREATE INDEX IF NOT EXISTS i_prod_date ON productions(date)");
}

function q(string $sql, array $p = array()): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($p);
    return $st;
}
function all(string $sql, array $p = array()): array { return q($sql, $p)->fetchAll(); }
function one(string $sql, array $p = array()): ?array { $r = q($sql, $p)->fetch(); return $r ? $r : null; }
function val(string $sql, array $p = array())
{
    $r = q($sql, $p)->fetchColumn();
    return $r === false || $r === null ? 0 : $r;
}
function ins(string $table, array $data): int
{
    $cols = array_keys($data);
    $sql = 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
    q($sql, array_values($data));
    return (int)db()->lastInsertId();
}
function tx(callable $fn)
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $r = $fn();
        $pdo->commit();
        return $r;
    } catch (Throwable $t) {
        $pdo->rollBack();
        throw $t;
    }
}

/* ================= Yordamchi funksiyalar ================= */
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function now(): string { return date('Y-m-d H:i:s'); }
function today(): string { return date('Y-m-d'); }
function money($n): string { return number_format(round((float)$n), 0, '.', ' ') . ' ' . CURRENCY; }
function num($n, int $dec = 2): string
{
    $s = number_format((float)$n, $dec, '.', ' ');
    if (strpos($s, '.') !== false) {
        $s = rtrim(rtrim($s, '0'), '.');
    }
    return $s === '' || $s === '-0' ? '0' : $s;
}
function qty_unit($qty, string $unit): string { return num($qty) . ' ' . $unit; }
function unit_price_str(string $unit, float $p): string
{
    if ($unit === 'g') return money($p * 1000) . ' / kg';
    if ($unit === 'ml') return money($p * 1000) . ' / l';
    return money($p) . ' / dona';
}
function valid_date(string $d): bool
{
    $t = DateTime::createFromFormat('Y-m-d', $d);
    return $t !== false && $t->format('Y-m-d') === $d;
}
function cur_date(string $key = 'd'): string
{
    $d = isset($_GET[$key]) ? (string)$_GET[$key] : '';
    return valid_date($d) ? $d : today();
}
function post(string $k, string $def = ''): string { return isset($_POST[$k]) ? trim((string)$_POST[$k]) : $def; }
function fnum(string $k): float { return (float)str_replace(array(' ', ','), array('', '.'), post($k)); }
function fint(string $k): int { return (int)round(fnum($k)); }

function flash(string $msg, string $type = 'ok'): void { $_SESSION['flash'] = array($msg, $type); }
function take_flash(): ?array
{
    $f = isset($_SESSION['flash']) ? $_SESSION['flash'] : null;
    unset($_SESSION['flash']);
    return $f;
}
function go(string $p, array $extra = array()): void
{
    $q = array_merge(array('p' => $p), $extra);
    header('Location: ?' . http_build_query($q));
    exit;
}

function csrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf()) . '">'; }
function csrf_ok(): bool { return isset($_POST['csrf']) && hash_equals(csrf(), (string)$_POST['csrf']); }

/* ================= Foydalanuvchi va ruxsat ================= */
function me(): ?array
{
    static $u = false;
    if ($u !== false) {
        return $u;
    }
    $id = isset($_SESSION['uid']) ? (int)$_SESSION['uid'] : 0;
    $u = $id ? one('SELECT id, name, role FROM users WHERE id = ? AND active = 1', array($id)) : null;
    if (!$u) {
        unset($_SESSION['uid']);
        $u = null;
    }
    return $u;
}
function is_boss(): bool { $m = me(); return $m !== null && $m['role'] === 'boss'; }
function uid(): ?int { $m = me(); return $m ? (int)$m['id'] : null; }
function base(): array { return array('user_id' => uid(), 'created' => now()); }

function login_wait(): int
{
    $r = one('SELECT until FROM login_fail WHERE ip = ?', array(client_ip()));
    return ($r && (int)$r['until'] > time()) ? (int)$r['until'] - time() : 0;
}
function login_failed(): void
{
    $ip = client_ip();
    q('INSERT INTO login_fail (ip, fails, until) VALUES (?, 1, 0)
       ON CONFLICT(ip) DO UPDATE SET fails = fails + 1', array($ip));
    $r = one('SELECT fails FROM login_fail WHERE ip = ?', array($ip));
    if ($r && (int)$r['fails'] >= MAX_FAILS) {
        q('UPDATE login_fail SET fails = 0, until = ? WHERE ip = ?', array(time() + LOCK_SEC, $ip));
    }
}
function client_ip(): string { return isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '0'; }

/* ================= Qoldiq va tannarx ================= */
function ing_price(int $id): float
{
    $r = one('SELECT total, qty FROM purchases WHERE ingredient_id = ? AND qty > 0 ORDER BY date DESC, id DESC LIMIT 1', array($id));
    return $r ? $r['total'] / $r['qty'] : 0.0;
}
function ing_stock(int $id): float
{
    return (float)val(
        'SELECT (SELECT COALESCE(SUM(qty),0) FROM purchases WHERE ingredient_id = ?)
              - (SELECT COALESCE(SUM(qty),0) FROM production_items WHERE ingredient_id = ?)
              + (SELECT COALESCE(SUM(diff),0) FROM adjustments WHERE ingredient_id = ?)',
        array($id, $id, $id)
    );
}
function prod_stock(int $id): float
{
    return (float)val(
        'SELECT (SELECT COALESCE(SUM(qty),0) FROM productions WHERE product_id = ?)
              - (SELECT COALESCE(SUM(qty),0) FROM sales WHERE product_id = ?)',
        array($id, $id)
    );
}
function prod_unit_cost(int $id): float
{
    $r = one('SELECT cost, qty FROM productions WHERE product_id = ? AND qty > 0 ORDER BY date DESC, id DESC LIMIT 1', array($id));
    return $r ? $r['cost'] / $r['qty'] : 0.0;
}
function debt_total(): float
{
    return (float)val(
        "SELECT COALESCE(SUM(s.total),0) - COALESCE((SELECT SUM(p.amount) FROM payments p JOIN sales s2 ON s2.id = p.sale_id WHERE s2.payment = 'nasiya'),0)
         FROM sales s WHERE s.payment = 'nasiya'"
    );
}
function main_item(array $items): ?array
{
    $best = null;
    foreach ($items as $it) {
        if ($it['category'] === 'gosht' && ($best === null || (float)$it['qty'] > (float)$best['qty'])) {
            $best = $it;
        }
    }
    if ($best === null) {
        foreach ($items as $it) {
            if ($best === null || (float)$it['qty'] > (float)$best['qty']) {
                $best = $it;
            }
        }
    }
    return $best;
}

/* 1 partiyadan chiqadigan mahsulot miqdori (porsiya yoki dona) */
function eff_yield(array $prod, float $totalG): float
{
    $pg = (float)$prod['portion_g'];
    if ($pg > 0) {
        return $totalG * (1 - (float)$prod['loss_pct'] / 100) / $pg;
    }
    return (float)$prod['batch_yield'];
}

function recipe_cost(int $pid): array
{
    $rows = all('SELECT ri.ingredient_id, ri.qty, i.name, i.unit, i.category FROM recipe_items ri
                 JOIN ingredients i ON i.id = ri.ingredient_id WHERE ri.product_id = ? ORDER BY i.name', array($pid));
    $cost = 0.0;
    foreach ($rows as &$r) {
        $r['price'] = ing_price((int)$r['ingredient_id']);
        $r['sum'] = $r['price'] * $r['qty'];
        $cost += $r['sum'];
    }
    unset($r);
    return array($rows, $cost);
}

/* ================= Kirish / o'rnatish ================= */
/* Retseptdagi jami go‘sht (g). Bir nechta go‘sht turi bo‘lsa, hammasi qo‘shiladi. */
function meat_total(array $items): float
{
    $s = 0.0;
    foreach ($items as $it) {
        if ($it['category'] === 'gosht') {
            $s += (float)$it['qty'];
        }
    }
    if ($s > 0) {
        return $s;
    }
    $m = main_item($items);
    return $m ? (float)$m['qty'] : 0.0;
}

/* Standart xomashyo, mahsulot va retseptlarni qo'shadi. Mavjudlariga tegmaydi. Qo'shilgan mahsulotlar sonini qaytaradi. */
function seed_menu(): int
{
    foreach (SEED_INGREDIENTS as $si) {
        q('INSERT OR IGNORE INTO ingredients (name, unit, category) VALUES (?, ?, ?)', $si);
    }
    $added = 0;
    foreach (SEED_MENU as $m) {
        list($name, $portion, $price, $items) = $m;
        if ((int)val('SELECT COUNT(*) FROM products WHERE name = ?', array($name)) === 0) {
            q('INSERT INTO products (name, unit, price, batch_yield, portion_g, loss_pct, active) VALUES (?, ?, ?, 1, ?, 0, 1)',
                array($name, 'porsiya', $price, $portion));
            $added++;
        }
        $pid = (int)val('SELECT id FROM products WHERE name = ?', array($name));
        if ((int)val('SELECT COUNT(*) FROM recipe_items WHERE product_id = ?', array($pid)) === 0) {
            foreach ($items as $it) {
                q('INSERT OR IGNORE INTO recipe_items (product_id, ingredient_id, qty) VALUES (?, (SELECT id FROM ingredients WHERE name = ?), ?)',
                    array($pid, $it[0], $it[1]));
            }
        }
    }
    return $added;
}

function handle_auth(): void
{
    $a = post('a');
    if ($a === 'setup' && (int)val('SELECT COUNT(*) FROM users') === 0) {
        if (!csrf_ok()) { flash('Sessiya tugagan. Qayta urining.', 'err'); go('dash'); }
        $name = post('name');
        $pass = isset($_POST['pass']) ? (string)$_POST['pass'] : '';
        $pass2 = isset($_POST['pass2']) ? (string)$_POST['pass2'] : '';
        if ($name === '' || mb_strlen($pass) < MIN_PASS) { flash('Ism bo‘sh bo‘lmasin, parol kamida ' . MIN_PASS . ' belgi bo‘lsin.', 'err'); go('dash'); }
        if ($pass !== $pass2) { flash('Parollar bir xil emas.', 'err'); go('dash'); }
        $id = ins('users', array('name' => $name, 'pass' => password_hash($pass, PASSWORD_DEFAULT), 'role' => 'boss', 'active' => 1, 'created' => now()));
        foreach (SEED_INGREDIENTS as $si) {
            q('INSERT OR IGNORE INTO ingredients (name, unit, category) VALUES (?, ?, ?)', $si);
        }
        seed_menu();
        session_regenerate_id(true);
        $_SESSION['uid'] = $id;
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
        flash('Boshliq hisobi yaratildi. Xush kelibsiz!');
        go('dash');
    }
    if ($a === 'login') {
        if (!csrf_ok()) { flash('Sessiya tugagan. Qayta urining.', 'err'); go('dash'); }
        $wait = login_wait();
        if ($wait > 0) { flash('Juda ko‘p noto‘g‘ri urinish. ' . ceil($wait / 60) . ' daqiqadan keyin urining.', 'err'); go('dash'); }
        $name = post('name');
        $pass = isset($_POST['pass']) ? (string)$_POST['pass'] : '';
        $u = $name === '' ? null : one('SELECT * FROM users WHERE name = ? COLLATE NOCASE AND active = 1', array($name));
        if (!$u || !password_verify($pass, $u['pass'])) {
            login_failed();
            flash('Ism yoki parol noto‘g‘ri.', 'err');
            go('dash');
        }
        q('DELETE FROM login_fail WHERE ip = ?', array(client_ip()));
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
        go('dash');
    }
}

function page_auth(): string
{
    $setup = (int)val('SELECT COUNT(*) FROM users') === 0;
    $msg = take_flash();
    $h = '<div class="auth">
        <div class="logo big">🍢</div>
        <h1 class="brand">' . e(APP_NAME) . '</h1>
        <p class="sub">' . ($setup ? 'Birinchi kirish: boshliq (ega) hisobini yarating.' : 'Tizimga kirish uchun ism va parolingizni kiriting.') . '</p>';
    if ($msg) {
        $h .= '<div class="msg ' . e($msg[1]) . '">' . e($msg[0]) . '</div>';
    }
    if ($setup) {
        $h .= '<form method="post" class="card">' . csrf_field() . '<input type="hidden" name="a" value="setup">
            <label class="f"><span>Ism (boshliq)</span><input name="name" required maxlength="40"></label>
            <label class="f"><span>Parol (kamida ' . MIN_PASS . ' belgi)</span><input type="password" name="pass" required minlength="' . MIN_PASS . '"></label>
            <label class="f"><span>Parolni takrorlang</span><input type="password" name="pass2" required minlength="' . MIN_PASS . '"></label>
            <button class="btn" type="submit">Hisobni yaratish</button></form>';
    } else {
        $h .= '<form method="post" class="card">' . csrf_field() . '<input type="hidden" name="a" value="login">
            <label class="f"><span>Ism</span><input name="name" required autocomplete="username" maxlength="40"></label>
            <label class="f"><span>Parol</span><input type="password" name="pass" required autocomplete="current-password"></label>
            <button class="btn" type="submit">Kirish</button></form>';
    }
    return $h . '</div>';
}

/* ================= POST amallari ================= */
function handle_post(): void
{
    $back = in_array(post('p'), PAGES, true) ? post('p') : 'dash';
    if (!csrf_ok()) {
        flash('Sessiya tugagan. Sahifani yangilab qayta urining.', 'err');
        go($back);
    }
    $a = post('a');
    if (in_array($a, BOSS_ACTIONS, true) && !is_boss()) {
        flash('Bu amal faqat boshliq uchun.', 'err');
        go($back);
    }
    $extra = array();
    if (valid_date(post('date'))) {
        $extra['d'] = post('date');
    }

    try {
        switch ($a) {
            /* ---- Savdo ---- */
            case 'sale':
                $prod = one('SELECT * FROM products WHERE id = ? AND active = 1', array((int)post('product_id')));
                $date = post('date');
                $qty = fnum('qty');
                $pay = post('payment');
                $cust = post('customer');
                $price = post('unit_price') === '' ? ($prod ? (int)$prod['price'] : 0) : fint('unit_price');
                if (!$prod) { flash('Mahsulot tanlanmagan.', 'err'); break; }
                if (!valid_date($date)) { flash('Sana noto‘g‘ri.', 'err'); break; }
                if ($qty <= 0) { flash('Miqdor 0 dan katta bo‘lsin.', 'err'); break; }
                if ($price < 0 || !isset(PAY_TYPES[$pay])) { flash('Narx yoki to‘lov turi noto‘g‘ri.', 'err'); break; }
                if ($pay === 'nasiya' && $cust === '') { flash('Nasiya uchun mijoz ismini kiriting.', 'err'); break; }
                $total = (int)round($qty * $price);
                $paidNow = post('paid_now') === '' ? 0 : fint('paid_now');
                $paid = $pay === 'nasiya' ? $paidNow : $total;
                if ($paid < 0 || $paid > $total) { flash('Oldindan to‘lov 0 dan ' . money($total) . ' gacha bo‘lishi kerak.', 'err'); break; }
                $have = prod_stock((int)$prod['id']);
                if ($qty > $have + 1e-9) { flash('Omborda yetarli emas: qoldiq ' . num($have) . ' ' . $prod['unit'] . '. Avval ishlab chiqarishni kiriting.', 'err'); break; }
                tx(function () use ($prod, $date, $qty, $price, $total, $pay, $cust, $paid) {
                    $ucost = prod_unit_cost((int)$prod['id']);
                    $sid = ins('sales', array_merge(base(), array(
                        'date' => $date, 'product_id' => (int)$prod['id'], 'qty' => $qty, 'unit_price' => (int)$price,
                        'total' => $total, 'unit_cost' => $ucost, 'cost' => $ucost * $qty,
                        'payment' => $pay, 'customer' => $pay === 'nasiya' ? $cust : '',
                    )));
                    if ($paid > 0) {
                        ins('payments', array_merge(base(), array('sale_id' => $sid, 'date' => $date, 'amount' => $paid)));
                    }
                });
                flash('Savdo saqlandi: ' . num($qty) . ' ' . $prod['unit'] . ' — ' . money($total) . ($pay === 'nasiya' ? ' (nasiya, qarz ' . money($total - $paid) . ')' : ''));
                $extra['d'] = $date;
                break;

            case 'sale_del':
                q('DELETE FROM sales WHERE id = ?', array((int)post('id')));
                flash('Savdo o‘chirildi.');
                break;

            case 'pay':
                $s = one("SELECT s.*, COALESCE((SELECT SUM(amount) FROM payments WHERE sale_id = s.id), 0) paid
                          FROM sales s WHERE s.id = ? AND s.payment = 'nasiya'", array((int)post('sale_id')));
                $amount = fint('amount');
                $date = post('date');
                $out = $s ? (int)$s['total'] - (int)$s['paid'] : 0;
                if (!$s || $out <= 0) { flash('Bu savdoda qarz yo‘q.', 'err'); break; }
                if (!valid_date($date) || $amount <= 0 || $amount > $out) { flash('To‘lov 0 dan ' . money($out) . ' gacha bo‘lishi kerak.', 'err'); break; }
                ins('payments', array_merge(base(), array('sale_id' => (int)$s['id'], 'date' => $date, 'amount' => $amount)));
                flash($s['customer'] . ' — ' . money($amount) . ' qarz to‘landi. Qoldiq qarz: ' . money($out - $amount));
                $extra['d'] = $date;
                break;

            /* ---- Ishlab chiqarish ---- */
            case 'prod':
                $prod = one('SELECT * FROM products WHERE id = ? AND active = 1', array((int)post('product_id')));
                $date = post('date');
                $batches = fnum('batches');
                if (!$prod) { flash('Mahsulot tanlanmagan.', 'err'); break; }
                if (!valid_date($date) || $batches <= 0) { flash('Sana yoki partiya soni noto‘g‘ri.', 'err'); break; }
                list($items) = recipe_cost((int)$prod['id']);
                if (!$items) { flash('Bu mahsulot uchun retsept kiritilmagan. Avval «Retseptlar» bo‘limida kiriting.', 'err'); break; }
                $warn = array();
                $qtyOut = $batches * eff_yield($prod, array_sum(array_column($items, 'qty')));
                $pid = (int)$prod['id'];
                $cost = tx(function () use ($items, $prod, $date, $batches, $qtyOut, &$warn) {
                    $total = 0.0;
                    $prodId = ins('productions', array_merge(base(), array(
                        'date' => $date, 'product_id' => (int)$prod['id'], 'batches' => $batches, 'qty' => $qtyOut, 'cost' => 0,
                    )));
                    foreach ($items as $it) {
                        $iid = (int)$it['ingredient_id'];
                        $need = (float)$it['qty'] * $batches;
                        $uc = ing_price($iid);
                        if ($uc <= 0) { $warn[] = $it['name'] . ' narxi kiritilmagan'; }
                        if (ing_stock($iid) < $need - 1e-9) { $warn[] = $it['name'] . ' omborda yetmadi'; }
                        ins('production_items', array('production_id' => $prodId, 'ingredient_id' => $iid, 'qty' => $need, 'unit_cost' => $uc, 'cost' => $need * $uc));
                        $total += $need * $uc;
                    }
                    q('UPDATE productions SET cost = ? WHERE id = ?', array($total, $prodId));
                    return $total;
                });
                $msg = 'Ishlab chiqarildi: ' . num($qtyOut) . ' ' . $prod['unit'] . ', tannarx ' . money($cost) . ' (1 dona ≈ ' . money($qtyOut > 0 ? $cost / $qtyOut : 0) . ')';
                if ($warn) {
                    flash($msg . '. Ogohlantirish: ' . implode('; ', array_unique($warn)), 'warn');
                } else {
                    flash($msg);
                }
                $extra['d'] = $date;
                break;

            case 'prod_del':
                q('DELETE FROM productions WHERE id = ?', array((int)post('id')));
                flash('Ishlab chiqarish yozuvi o‘chirildi.');
                break;

            /* ---- Xomashyo xaridi ---- */
            case 'buy':
                $ing = one('SELECT * FROM ingredients WHERE id = ?', array((int)post('ingredient_id')));
                $date = post('date');
                $qu = post('qty_unit', $ing ? $ing['unit'] : 'g');
                $mult = 1.0;
                if ($ing && $ing['unit'] === 'g' && $qu === 'kg') { $mult = 1000.0; }
                elseif ($ing && $ing['unit'] === 'ml' && $qu === 'l') { $mult = 1000.0; }
                elseif ($ing && $qu !== $ing['unit']) { flash('Birlik mos emas: ' . $ing['name'] . ' ' . $ing['unit'] . ' da o‘lchanadi.', 'err'); break; }
                $qty = fnum('qty') * $mult;
                $total = fint('total');
                if (!$ing) { flash('Xomashyo tanlanmagan.', 'err'); break; }
                if (!valid_date($date) || $qty <= 0 || $total <= 0) { flash('Miqdor va summa 0 dan katta bo‘lsin.', 'err'); break; }
                ins('purchases', array_merge(base(), array(
                    'date' => $date, 'ingredient_id' => (int)$ing['id'], 'qty' => $qty, 'total' => $total,
                    'supplier' => post('supplier'),
                )));
                flash($ing['name'] . ': ' . qty_unit($qty, $ing['unit']) . ' — ' . money($total) . ' qo‘shildi.');
                $extra['d'] = $date;
                break;

            case 'buy_del':
                q('DELETE FROM purchases WHERE id = ?', array((int)post('id')));
                flash('Xarid o‘chirildi.');
                break;

            /* ---- Xarajatlar ---- */
            case 'exp':
                $cat = post('category');
                $date = post('date');
                $amount = fint('amount');
                if (!in_array($cat, CATS_EXP, true)) { flash('Xarajat turi noto‘g‘ri.', 'err'); break; }
                if (!valid_date($date) || $amount <= 0) { flash('Summa 0 dan katta bo‘lsin.', 'err'); break; }
                ins('expenses', array_merge(base(), array('date' => $date, 'category' => $cat, 'amount' => $amount, 'description' => post('description'))));
                flash($cat . ': ' . money($amount) . ' saqlandi.');
                $extra['d'] = $date;
                break;

            case 'exp_del':
                q('DELETE FROM expenses WHERE id = ?', array((int)post('id')));
                flash('Xarajat o‘chirildi.');
                break;

            /* ---- Qoldiq sanash (boshliq) ---- */
            case 'adj':
                $ing = one('SELECT * FROM ingredients WHERE id = ?', array((int)post('ingredient_id')));
                $actual = fnum('actual');
                if (!$ing || $actual < 0) { flash('Xomashyo yoki miqdor noto‘g‘ri.', 'err'); break; }
                $diff = $actual - ing_stock((int)$ing['id']);
                if (abs($diff) < 1e-9) { flash('Qoldiq o‘zgarmadi.', 'info'); break; }
                ins('adjustments', array_merge(base(), array('date' => today(), 'ingredient_id' => (int)$ing['id'], 'diff' => $diff, 'note' => 'Qoldiq sanash')));
                flash($ing['name'] . ' qoldig‘i ' . qty_unit($actual, $ing['unit']) . ' ga tuzatildi (' . ($diff >= 0 ? '+' : '') . num($diff) . ').');
                break;

            /* ---- Xomashyo va mahsulot (boshliq) ---- */
            case 'ing':
                $id = (int)post('id');
                $name = post('name');
                $unit = post('unit');
                $cat = post('category');
                if ($name === '' || !isset(UNITS_ING[$unit]) || !isset(CATS_ING[$cat])) { flash('Nomi, birligi yoki turi noto‘g‘ri.', 'err'); break; }
                if ($id) {
                    q('UPDATE ingredients SET name = ?, unit = ?, category = ? WHERE id = ?', array($name, $unit, $cat, $id));
                    flash('Xomashyo yangilandi.');
                } else {
                    ins('ingredients', array('name' => $name, 'unit' => $unit, 'category' => $cat));
                    flash('Xomashyo qo‘shildi.');
                }
                break;

            case 'prod_save':
                $id = (int)post('id');
                $name = post('name');
                $unit = post('unit') === 'porsiya' ? 'porsiya' : 'dona';
                $price = fint('price');
                $yield = fnum('batch_yield');
                $portion = fnum('portion_g');
                $loss = fnum('loss_pct');
                $active = isset($_POST['active']) ? 1 : 0;
                if ($name === '' || ($portion <= 0 && $yield <= 0) || $price < 0 || $loss < 0 || $loss >= 100) { flash('Nomi, narx va partiya chiqimi to‘g‘ri bo‘lsin.', 'err'); break; }
                if ($id) {
                    q('UPDATE products SET name = ?, unit = ?, price = ?, batch_yield = ?, portion_g = ?, loss_pct = ?, active = ? WHERE id = ?', array($name, $unit, $price, $yield, $portion, $loss, $active, $id));
                    flash('Mahsulot yangilandi.');
                } else {
                    ins('products', array('name' => $name, 'unit' => $unit, 'price' => $price, 'batch_yield' => $yield, 'portion_g' => $portion, 'loss_pct' => $loss, 'active' => $active));
                    flash('Mahsulot qo‘shildi.');
                }
                break;

            case 'recipe':
                $pid = (int)post('product_id');
                $ings = isset($_POST['ing']) && is_array($_POST['ing']) ? $_POST['ing'] : array();
                $qtys = isset($_POST['qty']) && is_array($_POST['qty']) ? $_POST['qty'] : array();
                $map = array();
                foreach ($ings as $i => $iid) {
                    $iid = (int)$iid;
                    $qv = isset($qtys[$i]) ? (float)str_replace(array(' ', ','), array('', '.'), (string)$qtys[$i]) : 0;
                    if ($iid && $qv > 0) {
                        $map[$iid] = (isset($map[$iid]) ? $map[$iid] : 0) + $qv;
                    }
                }
                if (!one('SELECT id FROM products WHERE id = ?', array($pid))) { flash('Mahsulot topilmadi.', 'err'); break; }
                tx(function () use ($pid, $map) {
                    q('DELETE FROM recipe_items WHERE product_id = ?', array($pid));
                    foreach ($map as $iid => $qv) {
                        ins('recipe_items', array('product_id' => $pid, 'ingredient_id' => $iid, 'qty' => $qv));
                    }
                });
                flash('Retsept saqlandi (' . count($map) . ' ta xomashyo). Eslatma: oldingi ishlab chiqarish tannarxi o‘zgarmaydi.');
                $extra['rp'] = $pid;
                break;

            case 'seed_menu':
                $n = seed_menu();
                flash($n ? $n . ' ta yangi mahsulot va retsept qo‘shildi.' : 'Standart menyu allaqachon mavjud. Yangi narsa qo‘shilmadi.');
                break;

            case 'month_send':
                $ym = date('Y-m', strtotime('first day of last month'));
                list($ok, $info) = send_month($ym);
                flash($ok ? 'Oylik hisobot (' . $ym . ') Telegram‘ga yuborildi.' : $info, $ok ? 'ok' : 'err');
                break;

            /* ---- Kunni yopish va Telegram ---- */
            case 'close':
                $date = post('date');
                if (!valid_date($date)) { flash('Sana noto‘g‘ri.', 'err'); break; }
                $clean = array();
                if (isset($_POST['counted']) && is_array($_POST['counted'])) {
                    foreach ($_POST['counted'] as $k => $v) {
                        $v = str_replace(array(' ', ','), array('', '.'), trim((string)$v));
                        if ($v !== '' && is_numeric($v)) { $clean[(int)$k] = (float)$v; }
                    }
                }
                $cashRaw = str_replace(array(' ', ','), array('', '.'), trim(post('cash')));
                $cash = ($cashRaw !== '' && is_numeric($cashRaw)) ? (float)$cashRaw : null;
                $rep = build_report($date, $clean, $cash);
                list($ok, $info) = send_report($rep);
                save_closing($date, $rep, $ok, $info);
                flash($ok ? 'Kun yopildi, hisobot Telegram‘ga yuborildi.' : 'Kun yopildi. Telegram‘ga yuborilmadi: ' . $info . ' (PNG ni qo‘lda yuklab olishingiz mumkin).', $ok ? 'ok' : 'warn');
                $extra['d'] = $date;
                break;

            case 'close_resend':
                $date = post('date');
                $row = one('SELECT payload FROM day_closings WHERE date = ?', array($date));
                if (!$row) { flash('Bu kun hali yopilmagan.', 'err'); break; }
                $rep = json_decode((string)$row['payload'], true);
                list($ok, $info) = send_report(is_array($rep) ? $rep : array());
                save_closing($date, is_array($rep) ? $rep : array(), $ok, $info);
                flash($ok ? 'Hisobot qayta yuborildi.' : $info, $ok ? 'ok' : 'err');
                $extra['d'] = $date;
                break;

            case 'tg_save':
                $s = settings();
                $tok = post('token');
                if ($tok !== '') { $s['bot_token'] = $tok; }
                $chat = preg_replace('/\s+/', '', post('chat_id'));
                if ($chat !== '' && !preg_match('/^-?\d+$/', $chat)) { flash('Chat ID faqat raqam bo‘lishi kerak.', 'err'); break; }
                $s['chat_id'] = $chat;
                save_settings($s);
                flash('Telegram sozlamalari saqlandi.');
                break;

            case 'tg_test':
                $s = settings();
                list($ok, $info) = tg_call('sendMessage', array('chat_id' => (string)(isset($s['chat_id']) ? $s['chat_id'] : ''), 'text' => 'Test: Shashlik hisobi ulandi.'));
                flash($ok ? 'Test xabar yuborildi.' : $info, $ok ? 'ok' : 'err');
                break;

            /* ---- Hamma uchun ---- */
            case 'my_pass':
                $u = one('SELECT * FROM users WHERE id = ?', array(uid()));
                $old = isset($_POST['old']) ? (string)$_POST['old'] : '';
                $new = isset($_POST['new']) ? (string)$_POST['new'] : '';
                if (!$u || !password_verify($old, $u['pass'])) { flash('Joriy parol noto‘g‘ri.', 'err'); break; }
                if (mb_strlen($new) < MIN_PASS) { flash('Yangi parol kamida ' . MIN_PASS . ' belgi bo‘lsin.', 'err'); break; }
                q('UPDATE users SET pass = ? WHERE id = ?', array(password_hash($new, PASSWORD_DEFAULT), uid()));
                flash('Parolingiz o‘zgartirildi.');
                break;

            default:
                flash('Noma‘lum amal.', 'err');
        }
    } catch (PDOException $ex) {
        if ((string)$ex->getCode() === '23000') {
            flash('Bu nom allaqachon mavjud.', 'err');
        } else {
            flash('Xatolik yuz berdi: ' . $ex->getMessage(), 'err');
        }
    }
    go($back, $extra);
}

/* ================= Sahifalar ================= */
function datebar(string $p, string $d, array $keep = array()): string
{
    $h = '<form class="dbar" method="get"><input type="hidden" name="p" value="' . e($p) . '">';
    foreach ($keep as $k => $v) {
        $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    }
    return $h . '<input type="date" name="d" value="' . e($d) . '"><button class="btn sec" type="submit">Ko‘rish</button></form>';
}
function card(string $title, string $html, string $extra = ''): string
{
    return '<section class="card"><h2 class="sh">' . $title . '</h2>' . $html . '</section>' . $extra;
}
function sel_opts(array $list, $selected, string $labelKey = 'name', string $valKey = 'id', string $suffixKey = ''): string
{
    $o = '';
    foreach ($list as $it) {
        $label = $it[$labelKey];
        if ($suffixKey !== '' && isset($it[$suffixKey])) {
            $label .= $it[$suffixKey];
        }
        $o .= '<option value="' . e($it[$valKey]) . '"' . ((string)$it[$valKey] === (string)$selected ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $o;
}
function table(array $head, array $rows, array $numCols = array()): string
{
    $h = '<div class="tw"><table><thead><tr>';
    foreach ($head as $i => $th) {
        $h .= '<th class="' . (in_array($i, $numCols, true) ? 'n' : '') . '">' . $th . '</th>';
    }
    $h .= '</tr></thead><tbody>';
    if (!$rows) {
        $h .= '<tr><td colspan="' . count($head) . '" class="muted">Ma‘lumot yo‘q</td></tr>';
    }
    foreach ($rows as $r) {
        $h .= '<tr>';
        foreach ($r as $i => $td) {
            $h .= '<td class="' . (in_array($i, $numCols, true) ? 'n' : '') . '">' . $td . '</td>';
        }
        $h .= '</tr>';
    }
    return $h . '</tbody></table></div>';
}
function del_form(string $p, string $a, int $id, string $d = ''): string
{
    if (!is_boss()) {
        return '';
    }
    return '<form method="post" class="inl" onsubmit="return confirm(\'O‘chirilsinmi?\')">' . csrf_field()
        . '<input type="hidden" name="p" value="' . e($p) . '"><input type="hidden" name="a" value="' . e($a) . '">'
        . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="date" value="' . e($d) . '">'
        . '<button class="lnk danger" type="submit">O‘chirish</button></form>';
}

function page_dash(string $d): string
{
    $boss = is_boss();
    $s = one('SELECT COUNT(*) n, COALESCE(SUM(total),0) t, COALESCE(SUM(cost),0) c FROM sales WHERE date = ?', array($d));
    $cashIn = (float)val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE date = ?', array($d));
    $collected = (float)val("SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN sales s ON s.id = p.sale_id
                             WHERE p.date = ? AND s.payment = 'nasiya' AND s.date <> ?", array($d, $d));
    $newDebt = (float)val("SELECT COALESCE(SUM(total),0) FROM sales WHERE date = ? AND payment = 'nasiya'", array($d));
    $buy = (float)val('SELECT COALESCE(SUM(total),0) FROM purchases WHERE date = ?', array($d));
    $exp = (float)val('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE date = ?', array($d));
    $pr = one('SELECT COUNT(*) n, COALESCE(SUM(qty),0) q, COALESCE(SUM(cost),0) c FROM productions WHERE date = ?', array($d));
    $byPay = all('SELECT payment, COALESCE(SUM(total),0) t FROM sales WHERE date = ? GROUP BY payment', array($d));
    $pays = array('naqd' => 0, 'karta' => 0, 'nasiya' => 0);
    foreach ($byPay as $r) { $pays[$r['payment']] = (float)$r['t']; }
    $by = all('SELECT p.name, p.unit, SUM(s.qty) qty, SUM(s.total) total FROM sales s JOIN products p ON p.id = s.product_id
               WHERE s.date = ? GROUP BY p.id ORDER BY total DESC', array($d));

    $profit = (float)$s['t'] - (float)$s['c'] - $exp;
    $net = $cashIn - $buy - $exp;

    $k = '<section class="hero"><div class="hl">Bugungi savdo · ' . (int)$s['n'] . ' ta</div>'
        . '<div class="hv">' . money($s['t']) . '</div>'
        . '<div class="hs">Naqd ' . money($pays['naqd']) . ' · Karta ' . money($pays['karta']) . ' · Nasiya ' . money($pays['nasiya']) . '</div>'
        . '</section>';
    $kpi = '<details class="kpi-more"><summary>Batafsil ko‘rsatkichlar</summary><div class="kpis">';
    $kpi .= '<div class="kpi"><small>Kirim (to‘lovlar)</small><b>' . money($cashIn) . '</b></div>';
    $kpi .= '<div class="kpi"><small>Chiqim (xarid + xarajat)</small><b>' . money($buy + $exp) . '</b></div>';
    $kpi .= '<div class="kpi"><small>Sof pul oqimi</small><b class="' . ($net >= 0 ? 'pos' : 'neg') . '">' . money($net) . '</b></div>';
    $kpi .= '<div class="kpi"><small>Yangi nasiya</small><b>' . money($newDebt) . '</b></div>';
    $kpi .= '<div class="kpi"><small>Qarz undirildi</small><b>' . money($collected) . '</b></div>';
    $kpi .= '<div class="kpi"><small>Ishlab chiqarildi</small><b>' . num($pr['q']) . ' dona</b><div class="kv">' . (int)$pr['n'] . ' ta partiya</div></div>';
    $kpi .= '<div class="kpi"><small>Umumiy nasiya qarz</small><b class="neg">' . money(debt_total()) . '</b></div>';
    if ($boss) {
        $kpi .= '<div class="kpi"><small>Tannarx</small><b>' . money($s['c']) . '</b></div>';
        $kpi .= '<div class="kpi"><small>Sof foyda (xarajat bilan)</small><b class="' . ($profit >= 0 ? 'pos' : 'neg') . '">' . money($profit) . '</b></div>';
    }
    $kpi .= '</div></details>';

    $rows = array();
    foreach ($by as $r) {
        $rows[] = array(e($r['name']), num($r['qty']) . ' ' . e($r['unit']), money($r['total']));
    }
    $closed = one('SELECT created FROM day_closings WHERE date = ?', array($d));
    $buyN = (int)val('SELECT COUNT(*) FROM purchases WHERE date = ?', array($d));
    $steps = array(
        array('🍢', 'Tayyorlash', (float)$pr['q'] > 0 ? num($pr['q']) . ' ta tayyorlandi' : 'Bugun hali tayyorlanmagan', 'prod', (float)$pr['q'] > 0),
        array('🧾', 'Sotish', (int)$s['n'] > 0 ? (int)$s['n'] . ' ta savdo · ' . money($s['t']) : 'Savdo hali yo‘q', 'sales', (int)$s['n'] > 0),
        array('📦', 'Xarid', $buyN > 0 ? $buyN . ' ta xarid · ' . money($buy) : 'Xarid hali yo‘q', 'buy', $buyN > 0),
        array('💸', 'Xarajat', $exp > 0 ? money($exp) . ' sarflandi' : 'Xarajat hali yo‘q', 'exp', $exp > 0),
        array('🌙', 'Kunni yopish', $closed ? 'Yopilgan · ' . substr((string)$closed['created'], 11, 5) : 'Hali yopilmagan', 'close', (bool)$closed),
    );
    $flow = '<h2 class="sh">Bugungi ish</h2><div class="steps">';
    foreach ($steps as $st) {
        $flow .= '<a class="step' . ($st[4] ? ' done' : '') . '" href="?p=' . $st[3] . '&d=' . e($d) . '">'
            . '<i>' . $st[0] . '</i><span class="st"><b>' . e($st[1]) . '</b><small>' . e($st[2]) . '</small></span><span class="ch">›</span></a>';
    }
    $flow .= '</div>';
    $html = datebar('dash', $d) . $k . $flow;
    $html .= card('Bugungi sotuv (mahsulot bo‘yicha)', table(array('Mahsulot', 'Miqdor', 'Summa'), $rows, array(1, 2)));
    $html .= $kpi;
    return $html;
}

function page_sales(string $d): string
{
    $prods = all('SELECT * FROM products WHERE active = 1 ORDER BY name');
    $tiles = '';
    foreach ($prods as $pr) {
        $pid = (int)$pr['id'];
        $tiles .= '<label class="tile"><input type="radio" name="product_id" value="' . $pid . '" data-price="' . (int)$pr['price'] . '" required>'
            . '<b>' . e($pr['name']) . '</b><small>' . money($pr['price']) . ' · qoldiq ' . num(prod_stock($pid)) . ' ' . e($pr['unit']) . '</small></label>';
    }
    if ($tiles === '') {
        $tiles = '<p class="hint">Avval mahsulot qo‘shing (Mahsulotlar bo‘limi).</p>';
    }

    $form = '<form method="post" class="f-grid" id="salef">' . csrf_field()
        . '<input type="hidden" name="p" value="sales"><input type="hidden" name="a" value="sale"><input type="hidden" name="date" value="' . e($d) . '">'
        . '<div class="lbl">1. Mahsulot</div><div class="tiles">' . $tiles . '</div>'
        . '<div class="lbl">2. Miqdor</div>'
        . '<div class="qty"><button type="button" class="stp" data-step="-1" aria-label="Kamaytirish">−</button>'
        . '<input name="qty" id="qty" inputmode="decimal" placeholder="0" required aria-label="Miqdor">'
        . '<button type="button" class="stp" data-step="1" aria-label="Ko‘paytirish">+</button></div>'
        . '<div class="chips"><button type="button" class="chip" data-q="1">1</button><button type="button" class="chip" data-q="5">5</button>'
        . '<button type="button" class="chip" data-q="10">10</button><button type="button" class="chip" data-q="20">20</button></div>'
        . '<div class="lbl">3. To‘lov</div><div class="seg">'
        . '<label class="tile on"><input type="radio" name="payment" value="naqd" checked><b>Naqd</b></label>'
        . '<label class="tile"><input type="radio" name="payment" value="karta"><b>Karta</b></label>'
        . '<label class="tile"><input type="radio" name="payment" value="nasiya"><b>Nasiya</b></label></div>'
        . '<div id="nasiya" hidden class="g2"><label class="f"><span>Mijoz ismi</span><input name="customer" maxlength="60"></label>'
        . '<label class="f"><span>Oldindan to‘lov</span><input name="paid_now" inputmode="numeric" placeholder="0"></label></div>'
        . '<details class="pricebox"><summary>Narxni o‘zgartirish</summary>'
        . '<label class="f" style="margin-top:10px"><span>Bir birlik narxi (bo‘sh = standart)</span><input name="unit_price" id="uprice" inputmode="numeric" placeholder="standart"></label></details>'
        . '<div class="sumline"><span>Jami</span><b id="sumv">0 so‘m</b></div>'
        . '<button class="btn" type="submit">Savdoni saqlash</button></form>'
        . '<script>(function(){var f=document.getElementById("salef");if(!f)return;'
        . 'var qty=document.getElementById("qty"),up=document.getElementById("uprice"),sv=document.getElementById("sumv"),nas=document.getElementById("nasiya");'
        . 'function fmt(n){return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g," ")+" so‘m";}'
        . 'function price(){var r=f.querySelector("input[name=product_id]:checked");var b=r?parseFloat(r.getAttribute("data-price"))||0:0;var o=parseFloat(String(up.value).replace(/\s/g,"").replace(",","."));return (up.value===""||isNaN(o))?b:o;}'
        . 'function sum(){var q=parseFloat(String(qty.value).replace(",","."))||0;sv.textContent=fmt(q*price());}'
        . 'function mark(name){f.querySelectorAll("input[name="+name+"]").forEach(function(i){i.parentNode.classList.toggle("on",i.checked);});}'
        . 'f.querySelectorAll("input[type=radio]").forEach(function(i){i.addEventListener("change",function(){mark(i.name);sum();nas.hidden=!f.querySelector("input[name=payment]:checked")||f.querySelector("input[name=payment]:checked").value!=="nasiya";});});'
        . 'f.querySelectorAll("[data-step]").forEach(function(b){b.addEventListener("click",function(){var v=(parseFloat(String(qty.value).replace(",","."))||0)+parseFloat(b.getAttribute("data-step"));qty.value=Math.max(0,v);sum();});});'
        . 'f.querySelectorAll("[data-q]").forEach(function(b){b.addEventListener("click",function(){qty.value=b.getAttribute("data-q");sum();});});'
        . 'qty.addEventListener("input",sum);up.addEventListener("input",sum);sum();})();</script>';

    $sales = all('SELECT s.*, p.name pname, p.unit punit, u.name uname,
                    COALESCE((SELECT SUM(amount) FROM payments WHERE sale_id = s.id), 0) paid
                  FROM sales s JOIN products p ON p.id = s.product_id LEFT JOIN users u ON u.id = s.user_id
                  WHERE s.date = ? ORDER BY s.id DESC', array($d));
    $sum = 0;
    $rowOf = function (array $s) use ($d): string {
        $pay = PAY_TYPES[$s['payment']];
        if ($s['payment'] === 'nasiya') {
            $pay .= ' · qarz ' . money((float)$s['total'] - (float)$s['paid']);
        }
        $who = $s['customer'] !== '' ? ' · ' . $s['customer'] : '';
        return '<div class="srow"><div class="sinfo"><b>' . e($s['pname']) . '</b>'
            . '<small>' . e(substr($s['created'], 11, 5)) . ' · ' . num($s['qty']) . ' ' . e($s['punit']) . ' · ' . e($pay) . e($who) . '</small></div>'
            . '<div class="sval">' . money($s['total']) . '<div>' . del_form('sales', 'sale_del', (int)$s['id'], $d) . '</div></div></div>';
    };
    $recent = '';
    $older = '';
    foreach ($sales as $i => $s) {
        $sum += (float)$s['total'];
        if ($i < 5) { $recent .= $rowOf($s); } else { $older .= $rowOf($s); }
    }
    if ($sales === array()) {
        $recent = '<p class="hint">Bu kunda hali savdo yo‘q.</p>';
    }
    if ($older !== '') {
        $recent .= '<details class="pricebox"><summary>Barcha savdolar (' . count($sales) . ')</summary>' . $older . '</details>';
    }
    $recent .= '<div class="total">Kun bo‘yicha jami: <b>' . money($sum) . '</b></div>';

    return datebar('sales', $d) . card('Yangi savdo', $form) . card('So‘nggi savdolar', $recent);
}

function page_prod(string $d): string
{
    $prods = all('SELECT * FROM products WHERE active = 1 ORDER BY name');
    $form = '<form method="post" class="f-grid">' . csrf_field()
        . '<input type="hidden" name="p" value="prod"><input type="hidden" name="a" value="prod">
        <label class="f"><span>Sana</span><input type="date" name="date" value="' . e($d) . '" required></label>
        <label class="f"><span>Mahsulot</span><select name="product_id" required>' . ($prods ? '' : '<option value="">Avval mahsulot qo‘shing</option>');
    foreach ($prods as $pr) {
        $form .= '<option value="' . (int)$pr['id'] . '">' . e($pr['name']) . ' (1 partiya = ' . num($pr['batch_yield']) . ' ' . e($pr['unit']) . ')</option>';
    }
    $form .= '</select></label>
        <label class="f"><span>Partiya soni</span><input name="batches" inputmode="decimal" required placeholder="masalan 2"></label>
        <p class="hint">Xomashyo retseptga qarab avtomatik sarflanadi va tannarx hisoblanadi.</p>
        <button class="btn" type="submit">Ishlab chiqarishni saqlash</button></form>';

    $rows = array();
    $list = all('SELECT pr.*, p.name pname, p.unit punit, u.name uname FROM productions pr
                 JOIN products p ON p.id = pr.product_id LEFT JOIN users u ON u.id = pr.user_id
                 WHERE pr.date = ? ORDER BY pr.id DESC', array($d));
    foreach ($list as $r) {
        $unit = $r['qty'] > 0 ? $r['cost'] / $r['qty'] : 0;
        $rows[] = array(
            e(substr($r['created'], 11, 5)),
            e($r['pname']) . '<div class="kv">' . e($r['uname']) . ' · ' . num($r['batches']) . ' partiya</div>',
            num($r['qty']) . ' ' . e($r['punit']),
            money($r['cost']) . '<div class="kv">1 ta ≈ ' . money($unit) . '</div>' . del_form('prod', 'prod_del', (int)$r['id'], $d),
        );
    }
    $stock = array();
    foreach ($prods as $pr) {
        $stock[] = array(e($pr['name']), num(prod_stock((int)$pr['id'])) . ' ' . e($pr['unit']), money(prod_unit_cost((int)$pr['id'])));
    }
    return datebar('prod', $d) . card('Yangi ishlab chiqarish', $form)
        . card('Ishlab chiqarish — ' . e($d), table(array('Vaqt', 'Mahsulot', 'Chiqim', 'Tannarx'), $rows, array(2, 3)))
        . card('Tayyor mahsulot qoldig‘i', table(array('Mahsulot', 'Qoldiq', '1 ta tannarxi'), $stock, array(1, 2)));
}

function page_buy(string $d): string
{
    $ings = all('SELECT * FROM ingredients ORDER BY category, name');
    $opts = '';
    foreach ($ings as $i) {
        $opts .= '<option value="' . (int)$i['id'] . '">' . e($i['name']) . ' (' . e($i['unit']) . ')</option>';
    }
    $form = '<form method="post" class="f-grid">' . csrf_field()
        . '<input type="hidden" name="p" value="buy"><input type="hidden" name="a" value="buy">
        <label class="f"><span>Sana</span><input type="date" name="date" value="' . e($d) . '" required></label>
        <label class="f"><span>Xomashyo / ziravor</span><select name="ingredient_id" required>' . ($opts ?: '<option value="">Avval xomashyo qo‘shing</option>') . '</select></label>
        <div class="g2">
          <label class="f"><span>Miqdor</span><div class="qrow"><input name="qty" inputmode="decimal" required placeholder="masalan 25"><select name="qty_unit"><option value="kg">kg</option><option value="g">g</option><option value="l">l</option><option value="ml">ml</option><option value="dona">dona</option></select></div></label>
          <label class="f"><span>Umumiy summa (so‘m)</span><input name="total" inputmode="numeric" required placeholder="masalan 475000"></label>
        </div>
        <label class="f"><span>Yetkazib beruvchi</span><input name="supplier" maxlength="60"></label>
        <p class="hint">Narx xarid paytidagi birlikka hisoblanadi (oxirgi xarid narxi tannarxga olinadi).</p>
        <button class="btn" type="submit">Xaridni saqlash</button></form>';

    $rows = array();
    $list = all('SELECT p.*, i.name iname, i.unit iunit FROM purchases p JOIN ingredients i ON i.id = p.ingredient_id
                 WHERE p.date = ? ORDER BY p.id DESC', array($d));
    $sum = 0;
    foreach ($list as $r) {
        $sum += (float)$r['total'];
        $rows[] = array(
            e($r['iname']) . '<div class="kv">' . e($r['supplier']) . '</div>',
            num($r['qty']) . ' ' . e($r['iunit']),
            money($r['total']) . '<div class="kv">' . unit_price_str($r['iunit'], $r['total'] / $r['qty']) . '</div>' . del_form('buy', 'buy_del', (int)$r['id'], $d),
        );
    }
    $html = datebar('buy', $d) . card('Yangi xarid', $form)
        . card('Xaridlar — ' . e($d), table(array('Xomashyo', 'Miqdor', 'Summa'), $rows, array(1, 2))
            . '<div class="total">Jami: <b>' . money($sum) . '</b></div>');
    return $html;
}

function page_exp(string $d): string
{
    $cats = '';
    foreach (CATS_EXP as $c) {
        $cats .= '<option>' . e($c) . '</option>';
    }
    $form = '<form method="post" class="f-grid">' . csrf_field()
        . '<input type="hidden" name="p" value="exp"><input type="hidden" name="a" value="exp">
        <label class="f"><span>Sana</span><input type="date" name="date" value="' . e($d) . '" required></label>
        <div class="g2">
          <label class="f"><span>Turi</span><select name="category">' . $cats . '</select></label>
          <label class="f"><span>Summa (so‘m)</span><input name="amount" inputmode="numeric" required placeholder="masalan 50000"></label>
        </div>
        <label class="f"><span>Izoh</span><input name="description" maxlength="120"></label>
        <button class="btn" type="submit">Xarajatni saqlash</button></form>';

    $rows = array();
    $list = all('SELECT e.*, u.name uname FROM expenses e LEFT JOIN users u ON u.id = e.user_id WHERE e.date = ? ORDER BY e.id DESC', array($d));
    $sum = 0;
    foreach ($list as $r) {
        $sum += (float)$r['amount'];
        $rows[] = array(e($r['category']), e($r['description']) . '<div class="kv">' . e($r['uname']) . '</div>', money($r['amount']) . del_form('exp', 'exp_del', (int)$r['id'], $d));
    }
    return datebar('exp', $d) . card('Yangi xarajat', $form)
        . card('Xarajatlar — ' . e($d), table(array('Turi', 'Izoh', 'Summa'), $rows, array(2))
            . '<div class="total">Jami: <b>' . money($sum) . '</b></div>');
}

function page_debt(): string
{
    $sales = all("SELECT s.id, s.date, s.customer, s.total, p.name pname,
                    COALESCE((SELECT SUM(amount) FROM payments WHERE sale_id = s.id), 0) paid
                  FROM sales s JOIN products p ON p.id = s.product_id
                  WHERE s.payment = 'nasiya' ORDER BY s.customer COLLATE NOCASE, s.date, s.id");
    $byCust = array();
    $open = array();
    foreach ($sales as $s) {
        $out = (float)$s['total'] - (float)$s['paid'];
        if ($out <= 0.5) {
            continue;
        }
        $c = $s['customer'];
        $byCust[$c] = (isset($byCust[$c]) ? $byCust[$c] : 0) + $out;
        $open[] = array_merge($s, array('out' => $out));
    }
    $cust = array();
    foreach ($byCust as $name => $sum) {
        $cust[] = array(e($name), money($sum));
    }
    $html = card('Mijozlar bo‘yicha qarz', table(array('Mijoz', 'Qarz'), $cust, array(1)));

    $body = '';
    foreach ($open as $s) {
        $body .= '<div class="debt">
            <div class="dh"><b>' . e($s['customer']) . '</b> <span class="kv">' . e($s['date']) . ' · ' . e($s['pname']) . '</span>
            <span class="neg">' . money($s['out']) . '</span></div>
            <form method="post" class="inl-pay">' . csrf_field()
            . '<input type="hidden" name="p" value="debt"><input type="hidden" name="a" value="pay">
            <input type="hidden" name="sale_id" value="' . (int)$s['id'] . '">
            <input name="amount" inputmode="numeric" value="' . e((int)$s['out']) . '" aria-label="To‘lov summasi">
            <input type="date" name="date" value="' . e(today()) . '" aria-label="Sana">
            <button class="btn sm" type="submit">To‘lash</button></form></div>';
    }
    if ($body === '') {
        $body = '<p class="muted">Ochiq qarz yo‘q.</p>';
    }
    return $html . card('Ochiq qarzlar (to‘lovni qisman ham kiritish mumkin)', $body);
}

function page_stock(): string
{
    $rows = array();
    $ings = all('SELECT * FROM ingredients ORDER BY category, name');
    $total = 0;
    foreach ($ings as $i) {
        $st = ing_stock((int)$i['id']);
        $pr = ing_price((int)$i['id']);
        $val = $st * $pr;
        $total += $val;
        $rows[] = array(e($i['name']) . '<div class="kv">' . e(CATS_ING[$i['category']]) . '</div>', num($st) . ' ' . e($i['unit']),
            e(unit_price_str($i['unit'], $pr)), money($val));
    }
    $html = card('Xomashyo va ziravorlar qoldig‘i', table(array('Nomi', 'Qoldiq', 'Oxirgi narx', 'Qiymati'), $rows, array(1, 2, 3))
        . '<div class="total">Umumiy qiymat: <b>' . money($total) . '</b></div>');

    $prods = array();
    foreach (all('SELECT * FROM products ORDER BY name') as $pr) {
        $prods[] = array(e($pr['name']), num(prod_stock((int)$pr['id'])) . ' ' . e($pr['unit']), money($pr['price']));
    }
    $html .= card('Tayyor mahsulot', table(array('Mahsulot', 'Qoldiq', 'Sotuv narxi'), $prods, array(1, 2)));

    if (is_boss() && $ings) {
        $opts = '';
        foreach ($ings as $i) {
            $opts .= '<option value="' . (int)$i['id'] . '">' . e($i['name']) . ' (hozir ' . num(ing_stock((int)$i['id'])) . ' ' . e($i['unit']) . ')</option>';
        }
        $html .= card('Qoldiqni sanab tuzatish', '<form method="post" class="f-grid">' . csrf_field()
            . '<input type="hidden" name="p" value="stock"><input type="hidden" name="a" value="adj">
            <label class="f"><span>Xomashyo</span><select name="ingredient_id">' . $opts . '</select></label>
            <label class="f"><span>Haqiqiy qoldiq (sanaganingiz)</span><input name="actual" inputmode="decimal" required></label>
            <p class="hint">Farq «qoldiq tuzatish» sifatida yoziladi (yo‘qotish yoki ortiqcha).</p>
            <button class="btn" type="submit">Tuzatish</button></form>');
    }
    return $html;
}

function page_products(): string
{
    $ei = (int)(isset($_GET['ei']) ? $_GET['ei'] : 0);
    $ep = (int)(isset($_GET['ep']) ? $_GET['ep'] : 0);
    $ing = $ei ? one('SELECT * FROM ingredients WHERE id = ?', array($ei)) : null;
    $pr = $ep ? one('SELECT * FROM products WHERE id = ?', array($ep)) : null;

    $unitOpts = '';
    foreach (UNITS_ING as $k => $v) {
        $unitOpts .= '<option value="' . e($k) . '"' . ($ing && $ing['unit'] === $k ? ' selected' : '') . '>' . e($v) . '</option>';
    }
    $catOpts = '';
    foreach (CATS_ING as $k => $v) {
        $catOpts .= '<option value="' . e($k) . '"' . ($ing && $ing['category'] === $k ? ' selected' : '') . '>' . e($v) . '</option>';
    }
    $ingForm = '<form method="post" class="f-grid">' . csrf_field()
        . '<input type="hidden" name="p" value="products"><input type="hidden" name="a" value="ing">
        <input type="hidden" name="id" value="' . ($ing ? (int)$ing['id'] : 0) . '">
        <label class="f"><span>Nomi</span><input name="name" required maxlength="60" value="' . e($ing ? $ing['name'] : '') . '"></label>
        <div class="g2">
          <label class="f"><span>Birlik</span><select name="unit">' . $unitOpts . '</select></label>
          <label class="f"><span>Turi</span><select name="category">' . $catOpts . '</select></label>
        </div>
        <button class="btn" type="submit">' . ($ing ? 'Yangilash' : 'Qo‘shish') . '</button>'
        . ($ing ? ' <a class="lnk" href="?p=products">Bekor qilish</a>' : '') . '</form>';
    $iRows = array();
    foreach (all('SELECT * FROM ingredients ORDER BY category, name') as $i) {
        $iRows[] = array(e($i['name']), e(CATS_ING[$i['category']]), e($i['unit']),
            '<a class="lnk" href="?p=products&ei=' . (int)$i['id'] . '">Tahrirlash</a>');
    }

    $prOpts = '<option value="porsiya"' . ($pr && $pr['unit'] === 'porsiya' ? ' selected' : '') . '>porsiya</option><option value="dona"' . (!$pr || $pr['unit'] === 'dona' ? ' selected' : '') . '>dona</option>';
    $prForm = '<form method="post" class="f-grid">' . csrf_field()
        . '<input type="hidden" name="p" value="products"><input type="hidden" name="a" value="prod_save">
        <input type="hidden" name="id" value="' . ($pr ? (int)$pr['id'] : 0) . '">
        <label class="f"><span>Mahsulot nomi</span><input name="name" required maxlength="60" value="' . e($pr ? $pr['name'] : '') . '" placeholder="masalan: Mol go‘shtli shashlik"></label>
        <div class="g2">
          <label class="f"><span>Birlik</span><select name="unit">' . $prOpts . '</select></label>
          <label class="f"><span>Sotuv narxi (so‘m)</span><input name="price" inputmode="numeric" required value="' . e($pr ? (int)$pr['price'] : '') . '"></label>
        </div>
        <div class="g2">
          <label class="f"><span>1 porsiya og‘irligi (g)</span><input name="portion_g" inputmode="decimal" value="' . e($pr ? num($pr['portion_g']) : '0') . '" placeholder="masalan 120"></label>
          <label class="f"><span>Pishish / yo‘qotish (%)</span><input name="loss_pct" inputmode="decimal" value="' . e($pr ? num($pr['loss_pct']) : '0') . '"></label>
        </div>
        <label class="f"><span>Porsiya og‘irligi 0 bo‘lsa: 1 partiyadan necha dona</span><input name="batch_yield" inputmode="decimal" value="' . e($pr ? num($pr['batch_yield']) : '1') . '"></label>
        <p class="hint">Porsiya og‘irligi kiritilsa, chiqish retseptdagi jami grammdan avtomatik hisoblanadi (masalan 1625 g ÷ 120 g).</p>
        <label class="chk"><input type="checkbox" name="active" value="1"' . (!$pr || $pr['active'] ? ' checked' : '') . '> Sotuvda (faol)</label>
        <button class="btn" type="submit">' . ($pr ? 'Yangilash' : 'Qo‘shish') . '</button>'
        . ($pr ? ' <a class="lnk" href="?p=products">Bekor qilish</a>' : '') . '</form>';
    $pRows = array();
    foreach (all('SELECT * FROM products ORDER BY name') as $p) {
        $pRows[] = array(e($p['name']) . ($p['active'] ? '' : ' <span class="kv">(o‘chiq)</span>'), money($p['price']),
            ($p['portion_g'] > 0 ? num($p['portion_g']) . ' g / porsiya' : num($p['batch_yield']) . ' ' . e($p['unit'])),
            '<a class="lnk" href="?p=products&ep=' . (int)$p['id'] . '">Tahrirlash</a>');
    }
    return card($ing ? 'Xomashyoni tahrirlash' : 'Yangi xomashyo / ziravor', $ingForm)
        . card('Xomashyo va ziravorlar', table(array('Nomi', 'Turi', 'Birlik', ''), $iRows))
        . card($pr ? 'Mahsulotni tahrirlash' : 'Yangi mahsulot', $prForm)
        . card('Mahsulotlar', table(array('Nomi', 'Narx', '1 partiya', ''), $pRows, array(1)))
        . card('Standart menyu', '<p class="hint">8 ta standart mahsulot (kabob, kuskavoy, tovuq, dumba, jigar) va ularning retseptlarini qo‘shadi. Mavjud mahsulotlarga tegmaydi.</p>'
            . '<form method="post">' . csrf_field() . '<input type="hidden" name="p" value="products"><input type="hidden" name="a" value="seed_menu"><button class="btn sec" type="submit">Standart menyuni yuklash</button></form>');
}

/* Kunlik masalliq: bir nechta mahsulot kilosi bo‘yicha umumiy xomashyo (g/ml/dona) */
function page_masalliq(): string
{
    $boss = is_boss();
    $prods = all('SELECT * FROM products WHERE active = 1 ORDER BY name');
    if (!$prods) {
        return card('Kunlik masalliq', '<p class="muted">Avval mahsulot va retsept kiriting.</p>');
    }
    $kgs = isset($_GET['kg']) && is_array($_GET['kg']) ? $_GET['kg'] : array();

    $form = '<form method="get" class="f-grid"><input type="hidden" name="p" value="masalliq">';
    foreach ($prods as $pr) {
        $pid = (int)$pr['id'];
        $val = isset($kgs[$pid]) ? (string)$kgs[$pid] : '';
        $form .= '<label class="f"><span>' . e($pr['name']) . ' — go‘sht (kg)</span>'
            . '<input name="kg[' . $pid . ']" inputmode="decimal" value="' . e($val) . '" placeholder="0"></label>';
    }
    $form .= '<button class="btn" type="submit">Masalliqni hisoblash</button></form>';
    $hint = '<p class="hint">Har bir mahsulot uchun asosiy go‘sht kilosini kiriting. Tizim retsept bo‘yicha barcha masalliqni grammda jamlaydi.</p>';

    $need = array();
    $outs = array();
    $totalMeat = 0.0;
    $totalCost = 0.0;
    foreach ($prods as $pr) {
        $pid = (int)$pr['id'];
        $kg = max(0.0, (float)str_replace(',', '.', (string)(isset($kgs[$pid]) ? $kgs[$pid] : '0')));
        if ($kg <= 0) {
            continue;
        }
        list($items, $costBatch) = recipe_cost($pid);
        if (!$items) {
            continue;
        }
        $meatG = meat_total($items);
        $factor = $meatG > 0 ? ($kg * 1000) / $meatG : 0.0;
        $totalG = array_sum(array_column($items, 'qty'));
        $outQty = $factor * eff_yield($pr, $totalG);
        $totalMeat += $kg;
        $totalCost += $factor * $costBatch;
        $outs[] = array(e($pr['name']), num($kg) . ' kg', num(floor($outQty + 1e-9)) . ' ' . e($pr['unit']));
        foreach ($items as $it) {
            $iid = (int)$it['ingredient_id'];
            if (!isset($need[$iid])) {
                $need[$iid] = array('name' => $it['name'], 'unit' => $it['unit'], 'category' => $it['category'], 'qty' => 0.0, 'price' => (float)$it['price']);
            }
            $need[$iid]['qty'] += $factor * (float)$it['qty'];
        }
    }
    if (!$need) {
        return card('Kunlik masalliq', $form . $hint);
    }

    $catOrder = array_flip(array_keys(CATS_ING));
    uasort($need, function ($a, $b) use ($catOrder) {
        $ca = isset($catOrder[$a['category']]) ? $catOrder[$a['category']] : 99;
        $cb = isset($catOrder[$b['category']]) ? $catOrder[$b['category']] : 99;
        return $ca === $cb ? strcmp($a['name'], $b['name']) : $ca - $cb;
    });
    $rows = array();
    $short = 0;
    foreach ($need as $iid => $n) {
        $have = ing_stock((int)$iid);
        $lack = max(0.0, $n['qty'] - $have);
        if ($lack > 0.0001) {
            $short++;
        }
        $txt = num($n['qty'], 0) . ' ' . e($n['unit'])
            . ($n['unit'] === 'g' && $n['qty'] >= 1000 ? ' <span class="kv">(' . num($n['qty'] / 1000) . ' kg)</span>' : '');
        $state = $lack > 0.0001
            ? '<span class="neg">' . num($lack, 0) . ' ' . e($n['unit']) . ' kam</span>'
            : '<span class="pos">yetarli</span>';
        $row = array(e($n['name']), $txt, $state);
        if ($boss) {
            $row[] = money($n['price'] * $n['qty']);
        }
        $rows[] = $row;
    }
    $head = array('Xomashyo', 'Kerak', 'Ombor');
    $numCols = array(1);
    if ($boss) {
        $head[] = 'Tannarx';
        $numCols[] = 3;
    }

    $kpi = '<div class="kpis">'
        . '<div class="kpi"><small>Jami go‘sht</small><b>' . num($totalMeat) . ' kg</b></div>'
        . '<div class="kpi"><small>Yetishmaydigan</small><b class="' . ($short ? 'neg' : 'pos') . '">' . $short . ' ta</b></div>';
    if ($boss) {
        $kpi .= '<div class="kpi"><small>Jami tannarx</small><b>' . money($totalCost) . '</b></div>';
    }
    $kpi .= '</div>';

    $prodTbl = table(array('Mahsulot', 'Go‘sht', 'Chiqadi'), $outs, array(1, 2));
    return card('Kunlik masalliq', $form . $hint)
        . card('Natija', $kpi . card_flat('Mahsulotlar', $prodTbl) . card_flat('Xomashyo (jami)', table($head, $rows, $numCols)));
}

function card_flat(string $title, string $html): string
{
    return '<div class="subcard"><div class="lbl" style="margin-bottom:6px">' . $title . '</div>' . $html . '</div>';
}

function page_recipes(): string
{
    $prods = all('SELECT * FROM products ORDER BY name');
    $rp = (int)(isset($_GET['rp']) ? $_GET['rp'] : 0);
    if (!$rp && $prods) {
        $rp = (int)$prods[0]['id'];
    }
    $pick = '<form class="dbar" method="get"><input type="hidden" name="p" value="recipes"><select name="rp">'
        . sel_opts($prods, $rp) . '</select><button class="btn sec" type="submit">Tanlash</button></form>';
    if (!$prods) {
        return card('Retseptlar', '<p class="muted">Avval «Mahsulot / xomashyo» bo‘limida mahsulot qo‘shing.</p>');
    }
    $prod = one('SELECT * FROM products WHERE id = ?', array($rp));
    list($items, $cost) = recipe_cost($rp);
    $ings = all('SELECT * FROM ingredients ORDER BY category, name');

    $n = max(8, count($items) + 3);
    $form = '<form method="post">' . csrf_field()
        . '<input type="hidden" name="p" value="recipes"><input type="hidden" name="a" value="recipe">
        <input type="hidden" name="product_id" value="' . (int)$prod['id'] . '">
        <p class="hint">Retseptni 1 kg asosiy go‘sht uchun kiriting (g / ml / dona). Hisoblash va masalliq bo‘limi kilosiga qarab o‘zi masshtablaydi.</p>
        <div class="tw"><table class="rtbl"><thead><tr><th>Xomashyo</th><th class="n">Miqdor</th></tr></thead><tbody>';
    for ($i = 0; $i < $n; $i++) {
        $cur = isset($items[$i]) ? $items[$i] : null;
        $sel = '<select name="ing[]"><option value="">— tanlang —</option>';
        foreach ($ings as $g) {
            $sel .= '<option value="' . (int)$g['id'] . '"' . ($cur && (int)$cur['ingredient_id'] === (int)$g['id'] ? ' selected' : '') . '>' . e($g['name']) . ' (' . e($g['unit']) . ')</option>';
        }
        $sel .= '</select>';
        $form .= '<tr><td>' . $sel . '</td><td class="n"><input name="qty[]" inputmode="decimal" value="' . ($cur ? e(num($cur['qty'])) : '') . '"></td></tr>';
    }
    $form .= '</tbody></table></div><button class="btn" type="submit">Retseptni saqlash</button></form>';

    $perBatch = $cost;
    $yield = eff_yield($prod, array_sum(array_column($items, 'qty')));
    $perUnit = $yield > 0 ? $cost / $yield : 0;
    $est = '<div class="kpis"><div class="kpi"><small>1 partiya tannarxi (joriy narx)</small><b>' . money($perBatch) . '</b></div>
            <div class="kpi"><small>1 ta mahsulot tannarxi</small><b>' . money($perUnit) . '</b></div></div>';
    $m = main_item($items);
    $info = '<p class="hint">1 partiya jami: <b>' . num(array_sum(array_column($items, 'qty')), 0) . ' g</b> · '
        . 'go‘sht jami: ' . num(meat_total($items), 0) . ' g</p>';
    return card('Mahsulot tanlang', $pick) . card('Retsept — ' . e($prod['name']), $est . $info . $form);
}

function page_rep(string $from, string $to): string
{
    $rows = array();
    $tot = array('rev' => 0.0, 'cost' => 0.0);
    foreach (all('SELECT p.name, p.unit, COALESCE(SUM(s.qty),0) qty, COALESCE(SUM(s.total),0) rev, COALESCE(SUM(s.cost),0) cost
                  FROM products p JOIN sales s ON s.product_id = p.id AND s.date BETWEEN ? AND ?
                  GROUP BY p.id ORDER BY rev DESC', array($from, $to)) as $r) {
        $tot['rev'] += (float)$r['rev'];
        $tot['cost'] += (float)$r['cost'];
        $prof = (float)$r['rev'] - (float)$r['cost'];
        $rows[] = array(e($r['name']), num($r['qty']) . ' ' . e($r['unit']), money($r['rev']), money($r['cost']),
            '<span class="' . ($prof >= 0 ? 'pos' : 'neg') . '">' . money($prof) . '</span>');
    }
    $exp = (float)val('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE date BETWEEN ? AND ?', array($from, $to));
    $buy = (float)val('SELECT COALESCE(SUM(total),0) FROM purchases WHERE date BETWEEN ? AND ?', array($from, $to));
    $prodCost = (float)val('SELECT COALESCE(SUM(cost),0) FROM productions WHERE date BETWEEN ? AND ?', array($from, $to));
    $collected = (float)val("SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN sales s ON s.id = p.sale_id
                             WHERE s.payment = 'nasiya' AND p.date BETWEEN ? AND ?", array($from, $to));
    $profit = $tot['rev'] - $tot['cost'] - $exp;

    $prodRows = array();
    foreach (all('SELECT p.name, p.unit, SUM(pr.batches) b, SUM(pr.qty) q, SUM(pr.cost) c FROM productions pr
                  JOIN products p ON p.id = pr.product_id WHERE pr.date BETWEEN ? AND ? GROUP BY p.id ORDER BY p.name', array($from, $to)) as $r) {
        $prodRows[] = array(e($r['name']), num($r['b']) . ' partiya', num($r['q']) . ' ' . e($r['unit']), money($r['c']));
    }
    $useRows = array();
    foreach (all('SELECT i.name, i.unit, SUM(pi.qty) q, SUM(pi.cost) c FROM production_items pi
                  JOIN productions pr ON pr.id = pi.production_id JOIN ingredients i ON i.id = pi.ingredient_id
                  WHERE pr.date BETWEEN ? AND ? GROUP BY i.id ORDER BY i.category, i.name', array($from, $to)) as $r) {
        $useRows[] = array(e($r['name']), num($r['q']) . ' ' . e($r['unit']), money($r['c']));
    }
    $pays = array();
    foreach (all('SELECT payment, COALESCE(SUM(total),0) t FROM sales WHERE date BETWEEN ? AND ? GROUP BY payment', array($from, $to)) as $r) {
        $pays[] = array(PAY_TYPES[$r['payment']], money($r['t']));
    }
    $cats = array();
    foreach (all('SELECT category, COALESCE(SUM(amount),0) t FROM expenses WHERE date BETWEEN ? AND ? GROUP BY category ORDER BY t DESC', array($from, $to)) as $r) {
        $cats[] = array(e($r['category']), money($r['t']));
    }

    $k = '<div class="kpis">
        <div class="kpi"><small>Savdo</small><b>' . money($tot['rev']) . '</b></div>
        <div class="kpi"><small>Tannarx (sotilgan)</small><b>' . money($tot['cost']) . '</b></div>
        <div class="kpi"><small>Boshqa xarajatlar</small><b>' . money($exp) . '</b></div>
        <div class="kpi"><small>Sof foyda</small><b class="' . ($profit >= 0 ? 'pos' : 'neg') . '">' . money($profit) . '</b></div>
        <div class="kpi"><small>Xomashyo xaridi</small><b>' . money($buy) . '</b></div>
        <div class="kpi"><small>Ishlab chiqarish tannarxi</small><b>' . money($prodCost) . '</b></div>
        <div class="kpi"><small>Nasiyadan undirilgan</small><b>' . money($collected) . '</b></div>
        <div class="kpi"><small>Umumiy ochiq qarz</small><b class="neg">' . money(debt_total()) . '</b></div>
      </div>';
    $form = '<form class="dbar" method="get"><input type="hidden" name="p" value="rep">
        <input type="date" name="from" value="' . e($from) . '"><input type="date" name="to" value="' . e($to) . '">
        <button class="btn sec" type="submit">Hisoblash</button></form>';
    return $form . $k
        . card('Mahsulotlar bo‘yicha', table(array('Mahsulot', 'Sotildi', 'Savdo', 'Tannarx', 'Foyda'), $rows, array(1, 2, 3, 4)))
        . card('To‘lov turlari', table(array('Turi', 'Summa'), $pays, array(1)))
        . card('Xarajatlar turi bo‘yicha', table(array('Turi', 'Summa'), $cats, array(1)))
        . card('Ishlab chiqarish (mahsulot bo‘yicha)', table(array('Mahsulot', 'Partiya', 'Chiqim', 'Tannarx'), $prodRows, array(1, 2, 3)))
        . card('Xomashyo sarfi (retsept bo‘yicha)', table(array('Xomashyo', 'Sarflangan', 'Qiymati'), $useRows, array(1, 2)));
}

function page_calc(): string
{
    $boss = is_boss();
    $prods = all('SELECT * FROM products WHERE active = 1 ORDER BY name');
    if (!$prods) {
        return card('Hisoblash', '<p class="muted">Avval mahsulot va retsept kiriting.</p>');
    }
    $pidReq = (int)(isset($_GET['pid']) ? $_GET['pid'] : 0);
    $prod = $pidReq ? one('SELECT * FROM products WHERE id = ?', array($pidReq)) : null;
    if (!$prod) {
        $prod = $prods[0];
    }
    $pid = (int)$prod['id'];
    $kgRaw = isset($_GET['kg']) ? str_replace(',', '.', (string)$_GET['kg']) : '10';
    $kg = max(0.0, (float)$kgRaw);

    $form = '<form class="dbar" method="get"><input type="hidden" name="p" value="calc">
        <select name="pid">' . sel_opts($prods, $pid) . '</select>
        <input name="kg" inputmode="decimal" value="' . e(num($kg)) . '" aria-label="Asosiy go‘sht (kg)" style="flex:0 0 120px">
        <button class="btn sec" type="submit">Hisoblash</button></form>
        <p class="hint">Asosiy go‘sht (kg) kiriting. Tizim retsept bo‘yicha qolgan hamma xomashyo grammini hisoblaydi.</p>';

    list($items, $costBatch) = recipe_cost($pid);
    if (!$items) {
        return card('Hisoblash', $form . '<p class="muted">Bu mahsulot uchun retsept kiritilmagan. «Retseptlar» bo‘limida kiriting.</p>');
    }

    $main = main_item($items);
    $totalG = array_sum(array_column($items, 'qty'));
    $loss = (float)$prod['loss_pct'];
    $pg = (float)$prod['portion_g'];
    $meatG = meat_total($items);
    $factor = $meatG > 0 ? ($kg * 1000) / $meatG : 0.0;
    $outQty = $factor * eff_yield($prod, $totalG);
    $full = floor($outQty + 1e-9);
    $outKg = $factor * $totalG * (1 - $loss / 100) / 1000;
    $price = (float)$prod['price'];
    $revenue = $full * $price;
    $cost = $factor * $costBatch;
    $unit = $prod['unit'];

    $rows = array();
    $short = 0;
    foreach ($items as $it) {
        $need = $factor * (float)$it['qty'];
        $have = ing_stock((int)$it['ingredient_id']);
        $lack = max(0.0, $need - $have);
        if ($lack > 0.0001) {
            $short++;
        }
        $needTxt = num($need, 0) . ' ' . e($it['unit'])
            . ($it['unit'] === 'g' && $need >= 1000 ? ' <span class="kv">(' . num($need / 1000) . ' kg)</span>' : '');
        $state = $lack > 0.0001
            ? '<span class="neg">' . num($lack, 0) . ' ' . e($it['unit']) . ' kam</span>'
            : '<span class="pos">yetarli</span>';
        $name = e($it['name']) . ($it['category'] === 'gosht' ? ' <span class="kv">· go‘sht</span>' : '');
        $row = array($name, $needTxt, $state);
        if ($boss) {
            $row[] = money($it['price'] * $need);
        }
        $rows[] = $row;
    }
    $head = array('Xomashyo', 'Kerak', 'Ombor');
    $numCols = array(1);
    if ($boss) {
        $head[] = 'Tannarx';
        $numCols[] = 3;
    }

    $kpi = '<div class="kpis">';
    $kpi .= '<div class="kpi"><small>Asosiy go‘sht</small><b>' . num($kg) . ' kg</b></div>';
    if ($pg > 0) {
        $kpi .= '<div class="kpi"><small>Tayyor qiyma / massa</small><b>' . num($outKg) . ' kg</b>'
            . '<div class="kv">' . num($outKg * 1000 / max(1, $outQty)) . ' g / porsiya o‘rtacha</div></div>';
        $kpi .= '<div class="kpi"><small>To‘liq porsiya (' . num($pg, 0) . ' g)</small><b>' . num($full, 0) . ' ta</b>'
            . '<div class="kv">qoldiq ' . num(($outQty - $full) * $pg, 0) . ' g</div></div>';
    } else {
        $kpi .= '<div class="kpi"><small>Chiqish</small><b>' . num($outQty) . ' ' . e($unit) . '</b></div>';
    }
    $kpi .= '<div class="kpi"><small>Sotuv summasi</small><b>' . money($revenue) . '</b>'
        . '<div class="kv">' . num($full, 0) . ' × ' . money($price) . '</div></div>';
    if ($boss) {
        $kpi .= '<div class="kpi"><small>Tannarx</small><b>' . money($cost) . '</b>'
            . '<div class="kv">1 ta ≈ ' . money($outQty > 0 ? $cost / $outQty : 0) . '</div></div>';
        $kpi .= '<div class="kpi"><small>Taxminiy foyda</small><b class="' . ($revenue - $cost >= 0 ? 'pos' : 'neg') . '">' . money($revenue - $cost) . '</b></div>';
    }
    $kpi .= '</div>';

    $write = '';
    if ($factor > 0) {
        $write = card('Ishlab chiqarishga yozish', '<form method="post" class="f-grid">' . csrf_field()
            . '<input type="hidden" name="p" value="calc"><input type="hidden" name="a" value="prod">
            <input type="hidden" name="product_id" value="' . $pid . '">
            <input type="hidden" name="batches" value="' . e(number_format($factor, 6, '.', '')) . '">
            <label class="f"><span>Sana</span><input type="date" name="date" value="' . e(today()) . '" required></label>
            <p class="hint">Bu tugma xomashyoni omborda sarflaydi va tayyor mahsulotni qo‘shadi.' . ($short ? ' <span class="neg">Ba‘zi xomashyo yetmaydi — avval xarid qiling.</span>' : '') . '</p>
            <button class="btn" type="submit">Ishlab chiqarishga yozish</button></form>');
    }

    return card('Hisoblash', $form)
        . $kpi
        . card('Xomashyo miqdori (' . num($kg) . ' kg go‘sht uchun)', table($head, $rows, $numCols))
        . $write
        . page_assort();
}

/* ================= Sozlamalar (Telegram) ================= */
function settings(): array
{
    $f = dirname(DB_FILE) . '/settings.json';
    if (!is_file($f)) {
        return array();
    }
    $d = json_decode((string)file_get_contents($f), true);
    return is_array($d) ? $d : array();
}
function save_settings(array $s): void
{
    $dir = dirname(DB_FILE);
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    $f = $dir . '/settings.json';
    file_put_contents($f, json_encode($s, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    @chmod($f, 0600);
}
function tg_call(string $method, array $fields): array
{
    $s = settings();
    $token = isset($s['bot_token']) ? (string)$s['bot_token'] : '';
    if ($token === '') {
        return array(false, 'Bot tokeni kiritilmagan (Telegram sozlamalari).');
    }
    if (!function_exists('curl_init')) {
        return array(false, 'Serverda cURL o‘rnatilmagan.');
    }
    $ch = curl_init('https://api.telegram.org/bot' . $token . '/' . $method);
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $fields,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_CONNECTTIMEOUT => 10,
    ));
    $body = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false) {
        return array(false, 'Telegramga ulanib bo‘lmadi: ' . $err);
    }
    $j = json_decode((string)$body, true);
    if (!is_array($j) || empty($j['ok'])) {
        return array(false, 'Telegram xatosi: ' . (is_array($j) && isset($j['description']) ? $j['description'] : 'noma‘lum'));
    }
    return array(true, 'ok');
}
function tg_send_png(string $png, string $caption): array
{
    $s = settings();
    if (empty($s['chat_id'])) {
        return array(false, 'Chat ID kiritilmagan (Telegram sozlamalari).');
    }
    $tmp = tempnam(sys_get_temp_dir(), 'hisob');
    file_put_contents($tmp, $png);
    $r = tg_call('sendPhoto', array(
        'chat_id' => (string)$s['chat_id'],
        'caption' => $caption,
        'photo' => new CURLFile($tmp, 'image/png', 'kun-yopish.png'),
    ));
    @unlink($tmp);
    return $r;
}

/* ================= Hisobot ma'lumotlari ================= */
function build_report(string $d, array $counted = array(), ?float $cashCounted = null): array
{
    $prods = array();
    foreach (all('SELECT * FROM products ORDER BY name') as $p) {
        $pid = (int)$p['id'];
        $start = (float)val('SELECT COALESCE(SUM(qty),0) FROM productions WHERE product_id = ? AND date < ?', array($pid, $d))
            - (float)val('SELECT COALESCE(SUM(qty),0) FROM sales WHERE product_id = ? AND date < ?', array($pid, $d));
        $made = (float)val('SELECT COALESCE(SUM(qty),0) FROM productions WHERE product_id = ? AND date = ?', array($pid, $d));
        $sold = one('SELECT COALESCE(SUM(qty),0) q, COALESCE(SUM(total),0) t, COALESCE(SUM(cost),0) c FROM sales WHERE product_id = ? AND date = ?', array($pid, $d));
        $soldQty = (float)$sold['q'];
        $has = array_key_exists($pid, $counted);
        if (abs($start) < 1e-9 && abs($made) < 1e-9 && abs($soldQty) < 1e-9 && !$has) {
            continue;
        }
        $expected = $start + $made - $soldQty;
        $cnt = $has ? (float)$counted[$pid] : null;
        $prods[] = array(
            'id' => $pid, 'name' => $p['name'], 'unit' => $p['unit'],
            'start' => $start, 'made' => $made, 'sold' => $soldQty,
            'sold_total' => (float)$sold['t'], 'sold_cost' => (float)$sold['c'],
            'expected' => $expected, 'counted' => $cnt,
            'diff' => $cnt === null ? null : $expected - $cnt,
        );
    }

    $meatIn = (float)val("SELECT COALESCE(SUM(p.qty),0) FROM purchases p JOIN ingredients i ON i.id = p.ingredient_id
                          WHERE p.date = ? AND i.category = 'gosht' AND i.unit = 'g'", array($d)) / 1000;
    $meatUsed = (float)val("SELECT COALESCE(SUM(pi.qty),0) FROM production_items pi
                            JOIN productions pr ON pr.id = pi.production_id JOIN ingredients i ON i.id = pi.ingredient_id
                            WHERE pr.date = ? AND i.category = 'gosht' AND i.unit = 'g'", array($d)) / 1000;
    $s = one('SELECT COUNT(*) n, COALESCE(SUM(total),0) t, COALESCE(SUM(cost),0) c FROM sales WHERE date = ?', array($d));
    $byPay = array('naqd' => 0.0, 'karta' => 0.0, 'nasiya' => 0.0);
    foreach (all('SELECT payment, COALESCE(SUM(total),0) t FROM sales WHERE date = ? GROUP BY payment', array($d)) as $r) {
        $byPay[$r['payment']] = (float)$r['t'];
    }
    $debtPaid = (float)val("SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN sales s ON s.id = p.sale_id
                            WHERE s.payment = 'nasiya' AND p.date = ?", array($d));
    $exp = (float)val('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE date = ?', array($d));
    $buy = (float)val('SELECT COALESCE(SUM(total),0) FROM purchases WHERE date = ?', array($d));
    $cashExpected = $byPay['naqd'] + $debtPaid - $exp - $buy;

    return array(
        'date' => $d,
        'products' => $prods,
        'sales_count' => (int)$s['n'],
        'sales_total' => (float)$s['t'],
        'sales_cost' => (float)$s['c'],
        'naqd' => $byPay['naqd'],
        'karta' => $byPay['karta'],
        'nasiya' => $byPay['nasiya'],
        'debt_paid' => $debtPaid,
        'debt_open' => debt_total(),
        'expenses' => $exp,
        'exp_items' => array_map(function ($x) { return array('name' => (string)$x['category'], 'total' => (float)$x['t']); },
            all('SELECT category, COALESCE(SUM(amount),0) t FROM expenses WHERE date = ? GROUP BY category ORDER BY t DESC', array($d))),
        'purchases' => $buy,
        'profit' => (float)$s['t'] - (float)$s['c'] - $exp,
        'meat_in' => $meatIn,
        'meat_used' => $meatUsed,
        'cash_expected' => $cashExpected,
        'cash_counted' => $cashCounted,
        'cash_diff' => $cashCounted === null ? null : $cashCounted - $cashExpected,
        'created' => now(),
    );
}

function save_closing(string $date, array $rep, bool $sent, string $info): void
{
    q('INSERT INTO day_closings (date, payload, sent, sent_info, created) VALUES (?, ?, ?, ?, ?)
       ON CONFLICT(date) DO UPDATE SET payload = excluded.payload, sent = excluded.sent,
       sent_info = excluded.sent_info, created = excluded.created',
        array($date, json_encode($rep, JSON_UNESCAPED_UNICODE), $sent ? 1 : 0, $info, now()));
}

/* ================= PNG hisobot (GD) ================= */
function font_file(): ?string
{
    foreach (array(dirname(DB_FILE) . '/font.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf') as $f) {
        if (is_file($f)) {
            return $f;
        }
    }
    return null;
}
/* Logotip shrifti (ixtiyoriy): data/brand.ttf (masalan Lobster). Bo‘lmasa oddiy shrift ishlatiladi. */
function brand_font(): ?string
{
    $f = dirname(DB_FILE) . '/brand.ttf';
    return is_file($f) ? $f : font_file();
}

function ptxt(string $s): string
{
    return str_replace(array('‘', 'ʼ', 'ʻ', '’'), "'", $s);
}
function render_png(array $r): ?string
{
    $font = font_file();
    if ($font === null || !function_exists('imagecreatetruecolor')) {
        return null;
    }
    $W = 900;
    $H = 1500 + 52 * count($r['products']);
    $im = imagecreatetruecolor($W, $H);
    $col = function (string $hex) use ($im): int {
        return imagecolorallocate($im, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
    };
    $bg = $col('EFEFF4');
    $white = $col('FFFFFF');
    $ink = $col('000000');
    $sub = $col('707579');
    $pos = $col('4FAE4E');
    $neg = $col('E53935');
    $ln = $col('E3E3E8');
    $accent = $col('3390EC');
    $ribbon = $col('2B7AD6');
    $cream = $col('FFFFFF');
    $gold = $col('FFFFFF');
    $brandFont = brand_font() ?: $font;
    imagefilledrectangle($im, 0, 0, $W, $H, $bg);

    // Olov gradienti: sariq → apelsin → qizil (logotipdagidek)
    for ($y = 0; $y < 150; $y++) {
        $t = $y / 150;
        if ($t < 0.55) { $u = $t / 0.55; $r0 = 0x6A + (0x33 - 0x6A) * $u; $g0 = 0xB3 + (0x90 - 0xB3) * $u; $b0 = 0xF3 + (0xEC - 0xF3) * $u; }
        else { $u = ($t - 0.55) / 0.45; $r0 = 0x33 + (0x2B - 0x33) * $u; $g0 = 0x90 + (0x7A - 0x90) * $u; $b0 = 0xEC + (0xD6 - 0xEC) * $u; }
        $c = imagecolorallocate($im, (int)$r0, (int)$g0, (int)$b0);
        imageline($im, 0, $y, $W, $y, $c);
    }
    $text = function (int $size, int $x, int $y, int $color, $s, string $align = 'left') use ($im, $font): void {
        $s = ptxt((string)$s);
        if ($align !== 'left') {
            $bb = imagettfbbox($size, 0, $font, $s);
            $w = $bb[2] - $bb[0];
            $x = $align === 'right' ? $x - $w : $x - (int)($w / 2);
        }
        imagettftext($im, $size, 0, $x, $y, $color, $font, $s);
    };
    $box = function (int $x1, int $y1, int $x2, int $y2) use ($im, $white): void {
        imagefilledrectangle($im, $x1, $y1, $x2, $y2, $white);
    };
    $signed = function (float $v): string {
        return ($v > 0.0001 ? '+' : '') . num($v);
    };

    $bt = function (int $size, int $x, int $y, int $color, $s) use ($im, $brandFont): void {
        imagettftext($im, $size, 0, $x, $y, $color, $brandFont, ptxt((string)$s));
    };
    $bt(50, 40, 74, $cream, APP_NAME);
    $text(20, 40, 102, $cream, 'Kun yopish · ' . $r['date']);
    imagefilledrectangle($im, 0, 118, $W, 150, $ribbon);
    $text(18, $W / 2, 142, $gold, 'FRESH MEAT ONLY · KUNLIK HISOBOT', 'center');

    // Asosiy karta
    $box(30, 170, $W - 30, 400);
    $text(20, 60, 210, $sub, 'Bugungi savdo (' . $r['sales_count'] . ' ta)');
    $text(42, 60, 264, $ink, money($r['sales_total']));
    $text(20, 60, 308, $sub, 'Naqd ' . money($r['naqd']) . ' · Karta ' . money($r['karta']) . ' · Nasiya ' . money($r['nasiya']));
    $text(20, 60, 352, $sub, 'Sof foyda');
    $text(30, 60, 388, $r['profit'] >= 0 ? $pos : $neg, money($r['profit']));
    imagefilledrectangle($im, 30, 170, 36, 400, $accent);

    // Raqamlar to'ri
    $items = array(
        array('Tannarx (sotilgan)', money($r['sales_cost']), $ink),
        array('Boshqa xarajat', money($r['expenses']), $ink),
        array('Xomashyo xaridi', money($r['purchases']), $ink),
        array('Yangi nasiya', money($r['nasiya']), $ink),
        array('Nasiyadan to‘langan', money($r['debt_paid']), $pos),
        array('Ochiq qarz (jami)', money($r['debt_open']), $r['debt_open'] > 0 ? $neg : $ink),
    );
    foreach ($items as $i => $it) {
        $x = 30 + ($i % 2) * 435;
        $y = 420 + (int)floor($i / 2) * 116;
        $box($x, $y, $x + 405, $y + 96);
        $text(18, $x + 24, $y + 36, $sub, $it[0]);
        $text(28, $x + 24, $y + 78, $it[2], $it[1]);
    }

    // Go'sht va kassa
    $y0 = 770;
    $box(30, $y0, 435, $y0 + 160);
    $text(18, 54, $y0 + 38, $sub, 'Go‘sht');
    $text(22, 54, $y0 + 80, $ink, 'Xarid: ' . num($r['meat_in']) . ' kg');
    $text(22, 54, $y0 + 120, $ink, 'Ishlatildi: ' . num($r['meat_used']) . ' kg');
    $box(465, $y0, $W - 30, $y0 + 160);
    $text(18, 489, $y0 + 38, $sub, 'Kassa (naqd)');
    if ($r['cash_counted'] === null) {
        $text(20, 489, $y0 + 80, $ink, 'Kutilgan: ' . money($r['cash_expected']));
        $text(20, 489, $y0 + 120, $sub, 'Sanalmagan');
    } else {
        $dd = (float)$r['cash_diff'];
        $text(20, 489, $y0 + 74, $ink, 'Sanalgan: ' . money($r['cash_counted']));
        $text(20, 489, $y0 + 100, $sub, 'Kutilgan: ' . money($r['cash_expected']));
        $text(22, 489, $y0 + 132, abs($dd) < 1 ? $pos : $neg, 'Farq: ' . ($dd > 0 ? '+' : '') . money($dd));
    }

    // Mahsulotlar jadvali
    $ty = 950;
    $tEnd = $ty + 70 + 46 * max(1, count($r['products']));
    $box(30, $ty, $W - 30, $tEnd);
    $text(16, 50, $ty + 40, $sub, 'Mahsulot');
    $text(16, 420, $ty + 40, $sub, 'Ishlab', 'right');
    $text(16, 520, $ty + 40, $sub, 'Sotildi', 'right');
    $text(16, 625, $ty + 40, $sub, 'Kutilgan', 'right');
    $text(16, 735, $ty + 40, $sub, 'Sanalgan', 'right');
    $text(16, 862, $ty + 40, $sub, 'Farq', 'right');
    imageline($im, 40, $ty + 52, $W - 40, $ty + 52, $ln);
    $ry = $ty + 84;
    if (!$r['products']) {
        $text(20, 50, $ry, $sub, 'Bugun harakat bo‘lmadi');
    }
    foreach ($r['products'] as $p) {
        $name = mb_strlen($p['name']) > 24 ? mb_substr($p['name'], 0, 23) . '…' : $p['name'];
        $text(20, 50, $ry, $ink, $name);
        $text(20, 420, $ry, $ink, num($p['made']), 'right');
        $text(20, 520, $ry, $ink, num($p['sold']), 'right');
        $text(20, 625, $ry, $ink, num($p['expected']), 'right');
        $text(20, 735, $ry, $ink, $p['counted'] === null ? '—' : num($p['counted']), 'right');
        if ($p['diff'] === null) {
            $text(20, 862, $ry, $sub, '—', 'right');
        } else {
            $text(20, 862, $ry, abs($p['diff']) < 0.0001 ? $pos : $neg, $signed($p['diff']), 'right');
        }
        $ry += 46;
    }
    // Xarajatlar nimaga
    $ex = isset($r['exp_items']) && is_array($r['exp_items']) ? $r['exp_items'] : array();
    $ey = $tEnd + 30;
    $exShow = array_slice($ex, 0, 8);
    $eEnd = $ey + 70 + 38 * max(1, count($exShow));
    $box(30, $ey, $W - 30, $eEnd);
    $text(16, 50, $ey + 40, $sub, 'Xarajat (nimaga)');
    $text(16, 862, $ey + 40, $sub, 'Summa', 'right');
    imageline($im, 40, $ey + 52, $W - 40, $ey + 52, $ln);
    $xy = $ey + 84;
    if (!$exShow) {
        $text(20, 50, $xy, $sub, isset($r['exp_items']) ? 'Bugun xarajat bo‘lmadi' : 'Ma‘lumot yo‘q (kun qayta yopilsa chiqadi)');
    }
    foreach ($exShow as $x) {
        $nm = mb_strlen($x['name']) > 30 ? mb_substr($x['name'], 0, 29) . '…' : $x['name'];
        $text(20, 50, $xy, $ink, $nm);
        $text(20, 862, $xy, $ink, money($x['total']), 'right');
        $xy += 38;
    }
    $text(16, 40, $eEnd + 40, $sub, 'Hisob: ' . date('d.m.Y H:i') . ' · Farq = kutilgan − sanalgan (+ bo‘lsa yo‘qotish)');

    $endY = $eEnd + 70;
    $cropped = imagecrop($im, array('x' => 0, 'y' => 0, 'width' => $W, 'height' => $endY));
    ob_start();
    imagepng($cropped ?: $im);
    $bin = ob_get_clean();
    imagedestroy($im);
    if ($cropped) {
        imagedestroy($cropped);
    }
    return $bin;
}

function send_report(array $rep): array
{
    $png = render_png($rep);
    if ($png === null) {
        return array(false, 'Rasm chizib bo‘lmadi: shrift topilmadi (data/font.ttf ni yuklang).');
    }
    $cap = 'Kun yopish ' . $rep['date'] . "\nSavdo: " . money($rep['sales_total']) . "\nSof foyda: " . money($rep['profit']);
    return tg_send_png($png, $cap);
}

/* ================= Oylik hisobot (avtomatik) ================= */
function build_month(string $ym): array
{
    $from = $ym . '-01';
    $to = date('Y-m-t', strtotime($from));
    $r = array('ym' => $ym);

    $s = one('SELECT COUNT(*) n, COALESCE(SUM(total),0) t, COALESCE(SUM(cost),0) c FROM sales WHERE date BETWEEN ? AND ?', array($from, $to));
    $r['sales_count'] = (int)$s['n'];
    $r['sales_total'] = (float)$s['t'];
    $r['sales_cost'] = (float)$s['c'];

    $r['by_pay'] = array('naqd' => 0.0, 'karta' => 0.0, 'nasiya' => 0.0);
    foreach (all('SELECT payment, COALESCE(SUM(total),0) t FROM sales WHERE date BETWEEN ? AND ? GROUP BY payment', array($from, $to)) as $x) {
        $r['by_pay'][$x['payment']] = (float)$x['t'];
    }

    $r['products'] = array();
    foreach (all('SELECT p.name, p.unit, SUM(s.qty) q, SUM(s.total) t FROM sales s JOIN products p ON p.id = s.product_id
                  WHERE s.date BETWEEN ? AND ? GROUP BY p.id ORDER BY t DESC', array($from, $to)) as $x) {
        $r['products'][] = array('name' => $x['name'], 'unit' => $x['unit'], 'qty' => (float)$x['q'], 'total' => (float)$x['t']);
    }

    $r['made'] = (float)val('SELECT COALESCE(SUM(qty),0) FROM productions WHERE date BETWEEN ? AND ?', array($from, $to));

    $r['meat'] = array();
    foreach (all("SELECT i.name, SUM(pi.qty) q FROM production_items pi
                  JOIN productions pr ON pr.id = pi.production_id JOIN ingredients i ON i.id = pi.ingredient_id
                  WHERE pr.date BETWEEN ? AND ? AND i.category = 'gosht' AND i.unit = 'g'
                  GROUP BY i.id ORDER BY q DESC", array($from, $to)) as $x) {
        $r['meat'][] = array('name' => $x['name'], 'kg' => (float)$x['q'] / 1000);
    }

    $r['expenses'] = array();
    foreach (all('SELECT category, COALESCE(SUM(amount),0) t FROM expenses WHERE date BETWEEN ? AND ? GROUP BY category ORDER BY t DESC', array($from, $to)) as $x) {
        $r['expenses'][] = array('name' => $x['category'], 'total' => (float)$x['t']);
    }
    $r['purchases'] = (float)val('SELECT COALESCE(SUM(total),0) FROM purchases WHERE date BETWEEN ? AND ?', array($from, $to));
    $r['debt_paid'] = (float)val("SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN sales s ON s.id = p.sale_id
                                  WHERE s.payment = 'nasiya' AND p.date BETWEEN ? AND ?", array($from, $to));
    $r['exp_total'] = 0.0;
    foreach ($r['expenses'] as $x) { $r['exp_total'] += $x['total']; }
    $r['profit'] = $r['sales_total'] - $r['sales_cost'] - $r['exp_total'];
    return $r;
}

function month_text(array $m): string
{
    $ln = array();
    $ln[] = 'Oylik hisobot: ' . $m['ym'];
    $ln[] = '';
    $ln[] = 'Savdo: ' . money($m['sales_total']) . ' (' . $m['sales_count'] . ' ta savdo)';
    $ln[] = '  Naqd ' . money($m['by_pay']['naqd']) . ' · Karta ' . money($m['by_pay']['karta']) . ' · Nasiya ' . money($m['by_pay']['nasiya']);
    $ln[] = 'Qarz undirildi: ' . money($m['debt_paid']);
    $ln[] = 'Tannarx: ' . money($m['sales_cost']);
    $ln[] = 'Xarajat: ' . money($m['exp_total']);
    $ln[] = 'Xarid: ' . money($m['purchases']);
    $ln[] = 'Sof foyda (xarajat bilan): ' . money($m['profit']);
    $ln[] = '';
    $ln[] = 'Sotilgan mahsulotlar:';
    if (!$m['products']) { $ln[] = '  — savdo yo‘q'; }
    foreach ($m['products'] as $x) {
        $ln[] = '  ' . $x['name'] . ': ' . num($x['qty']) . ' ' . $x['unit'] . ' — ' . money($x['total']);
    }
    $ln[] = 'Ishlab chiqarildi: ' . num($m['made']) . ' dona';
    $ln[] = '';
    $ln[] = 'Go‘sht sarfi: ' . num(array_sum(array_column($m['meat'], 'kg'))) . ' kg';
    foreach ($m['meat'] as $x) {
        $ln[] = '  ' . $x['name'] . ': ' . num($x['kg']) . ' kg';
    }
    $ln[] = '';
    $ln[] = 'Xarajatlar nimaga:';
    if (!$m['expenses']) { $ln[] = '  — xarajat yo‘q'; }
    foreach ($m['expenses'] as $x) {
        $ln[] = '  ' . $x['name'] . ': ' . money($x['total']);
    }
    return implode("\n", $ln);
}

function send_month(string $ym): array
{
    $s = settings();
    if (empty($s['chat_id'])) {
        return array(false, 'Chat ID kiritilmagan (Telegram sozlamalari).');
    }
    return tg_call('sendMessage', array('chat_id' => (string)$s['chat_id'], 'text' => month_text(build_month($ym))));
}

/* Har oyning birinchi kunlari boshliq kirganda o'tgan oy hisobotini bir marta yuboradi (cron shart emas). */
function maybe_send_monthly(): void
{
    $prev = date('Y-m', strtotime('first day of last month'));
    $s = settings();
    if (empty($s['bot_token']) || empty($s['chat_id'])) {
        return;
    }
    if (!isset($s['monthly_last'])) {
        // Birinchi o'rnatish: keyingi oydan boshlab yuboriladi
        $s['monthly_last'] = $prev;
        save_settings($s);
        return;
    }
    if ($s['monthly_last'] === $prev) {
        return;
    }
    if (isset($s['monthly_try']) && time() - (int)$s['monthly_try'] < 3600) {
        return; // xato bo‘lsa, soatda bir marta qayta urinadi
    }
    $s['monthly_try'] = time();
    save_settings($s);
    list($ok) = send_month($prev);
    if ($ok) {
        $s = settings();
        $s['monthly_last'] = $prev;
        save_settings($s);
    }
}

/* ================= Sahifalar: Kunni yopish va Sozlamalar ================= */
function page_close(string $d): string
{
    $rep = build_report($d);
    $rows = '';
    foreach ($rep['products'] as $p) {
        $rows .= '<tr><td>' . e($p['name']) . '<div class="kv">boshida ' . num($p['start']) . ' · ishlab ' . num($p['made'])
            . ' · sotildi ' . num($p['sold']) . '</div></td>'
            . '<td class="n">' . num($p['expected']) . ' ' . e($p['unit']) . '</td>'
            . '<td class="n"><input name="counted[' . (int)$p['id'] . ']" inputmode="decimal" placeholder="' . e(num($p['expected'])) . '" style="width:110px;height:42px"></td></tr>';
    }
    $already = one('SELECT sent, created FROM day_closings WHERE date = ?', array($d));
    $note = $already ? '<div class="msg info">Bu kun ' . e(substr($already['created'], 0, 16)) . ' da yopilgan. Qayta yopsangiz yangi hisobot yuboriladi.</div>' : '';

    $sum = '<div class="kpis">
        <div class="kpi hero-k"><small>Savdo (' . $rep['sales_count'] . ' ta)</small><b>' . money($rep['sales_total']) . '</b></div>
        <div class="kpi"><small>Sof foyda</small><b class="' . ($rep['profit'] >= 0 ? 'pos' : 'neg') . '">' . money($rep['profit']) . '</b></div>
        <div class="kpi"><small>Kutilgan naqd</small><b>' . money($rep['cash_expected']) . '</b></div>
        <div class="kpi"><small>Go‘sht (xarid / ishlatildi)</small><b>' . num($rep['meat_in']) . ' / ' . num($rep['meat_used']) . ' kg</b></div>
      </div>';

    $form = '<form method="post" class="f-grid">' . csrf_field()
        . '<input type="hidden" name="p" value="close"><input type="hidden" name="a" value="close"><input type="hidden" name="date" value="' . e($d) . '">
        <p class="hint">Har bir mahsulotdan omborda sanalgan qolgan sonni kiriting. Bo‘sh qoldirsangiz, kutilgan son hisobga olinadi.</p>
        <div class="tw"><table class="rtbl"><thead><tr><th>Mahsulot</th><th class="n">Kutilgan</th><th class="n">Sanalgan</th></tr></thead><tbody>'
        . ($rows ?: '<tr><td colspan="3" class="muted">Bu kunda mahsulot harakati yo‘q</td></tr>')
        . '</tbody></table></div>
        <label class="f"><span>Kassada sanalgan naqd pul (so‘m)</span><input name="cash" inputmode="numeric" placeholder="bo‘sh = tekshirilmaydi"></label>
        <button class="btn" type="submit">Kunni yopish va Telegram‘ga yuborish</button></form>';

    $recent = all('SELECT date, payload, sent, sent_info FROM day_closings ORDER BY date DESC LIMIT 15');
    $rr = array();
    foreach ($recent as $r) {
        $pl = json_decode((string)$r['payload'], true);
        $pl = is_array($pl) ? $pl : array();
        $status = $r['sent'] ? '<span class="pos">Yuborildi</span>' : '<span class="neg">' . e($r['sent_info']) . '</span>';
        $rr[] = array(e($r['date']), money(isset($pl['sales_total']) ? $pl['sales_total'] : 0),
            money(isset($pl['profit']) ? $pl['profit'] : 0), $status
            . '<div><a class="lnk" href="?p=close_img&d=' . e($r['date']) . '" target="_blank">PNG</a> '
            . '<form method="post" class="inl">' . csrf_field() . '<input type="hidden" name="p" value="close"><input type="hidden" name="a" value="close_resend"><input type="hidden" name="date" value="' . e($r['date']) . '"><button class="lnk" type="submit">Qayta yuborish</button></form></div>');
    }
    $calc = '<div class="cashcalc">'
        . '<div><span>Naqd savdo</span><b>' . money($rep['naqd']) . '</b></div>'
        . '<div><span>+ Nasiyadan to‘langan</span><b>' . money($rep['debt_paid']) . '</b></div>'
        . '<div><span>− Xarajat</span><b>' . money($rep['expenses']) . '</b></div>'
        . '<div><span>− Xarid (naqd)</span><b>' . money($rep['purchases']) . '</b></div>'
        . '<div class="tot"><span>= Kassada bo‘lishi kerak</span><b>' . money($rep['cash_expected']) . '</b></div>'
        . '<p class="hint">Karta orqali savdo: ' . money($rep['karta']) . ' (kassaga kirmaydi). Nasiya: ' . money($rep['nasiya']) . ' (qarz).</p>'
        . '</div>';
    $sumCard = card('Kun hisobi', $calc);

    return datebar('close', $d) . $note . $sum . $sumCard
        . card('Kunni yopish — ' . e($d), $form)
        . card('Oxirgi yopilgan kunlar', table(array('Sana', 'Savdo', 'Foyda', 'Telegram'), $rr, array(1, 2)));
}

function page_settings(): string
{
    $s = settings();
    $hasTok = !empty($s['bot_token']);
    $form = '<form method="post" class="f-grid">' . csrf_field()
        . '<input type="hidden" name="p" value="settings"><input type="hidden" name="a" value="tg_save">
        <label class="f"><span>Bot tokeni (@BotFather dan)</span><input type="password" name="token" autocomplete="off" placeholder="' . ($hasTok ? 'saqlangan — o‘zgartirish uchun yangisini kiriting' : '123456:ABC...') . '"></label>
        <label class="f"><span>Chat ID (sizning Telegram ID raqamingiz)</span><input name="chat_id" inputmode="numeric" value="' . e(isset($s['chat_id']) ? $s['chat_id'] : '') . '"></label>
        <button class="btn" type="submit">Saqlash</button></form>';
    $status = '<p class="hint">Token: ' . ($hasTok ? 'saqlangan' : 'yo‘q') . ' · Rasm shrifti: '
        . (font_file() ? 'topildi' : 'topilmadi — DejaVuSans.ttf ni data/font.ttf nomi bilan yuklang') . '</p>';
    $test = '<form method="post">' . csrf_field() . '<input type="hidden" name="p" value="settings"><input type="hidden" name="a" value="tg_test">
        <button class="btn sec" type="submit">Test xabar yuborish</button></form>';
    $monthly = '<p class="hint">O‘tgan oy hisoboti (savdo, sotilgan shashlik, go‘sht sarfi, xarajatlar) har oyning birinchi kuni boshliq ilovaga kirganda bir marta avtomatik Telegram‘ga yuboriladi.</p>'
        . '<form method="post">' . csrf_field() . '<input type="hidden" name="p" value="settings"><input type="hidden" name="a" value="month_send"><button class="btn sec" type="submit">Oylik hisobotni hozir yuborish</button></form>';
    return card('Telegram ulanishi', $form . $status) . card('Tekshirish', $test) . card('Oylik hisobot', $monthly);
}

function page_assort(): string
{
    $boss = is_boss();
    $rows = array();
    foreach (all('SELECT * FROM products WHERE active = 1 ORDER BY name') as $p) {
        list($items, $cost) = recipe_cost((int)$p['id']);
        $meat = meat_total($items);
        if (!$items || $meat <= 0) {
            continue;
        }
        $total = array_sum(array_column($items, 'qty'));
        $yield = eff_yield($p, $total);
        $perKg = $yield * 1000 / $meat;
        $unitCost = $yield > 0 ? $cost / $yield : 0.0;
        $price = (float)$p['price'];
        $row = array(e($p['name']), num($perKg) . ' ' . e($p['unit']));
        if ($boss) {
            $margin = $price > 0 ? ($price - $unitCost) / $price * 100 : 0;
            $row[] = money($cost * 1000 / $meat);
            $row[] = money($unitCost);
        }
        $row[] = money($price);
        if ($boss) {
            $row[] = '<span class="' . ($margin >= 0 ? 'pos' : 'neg') . '">' . num($margin, 1) . '%</span>';
        }
        $rows[] = $row;
    }
    if (!$rows) {
        return '';
    }
    $head = array('Mahsulot', '1 kg go‘sht → chiqish', '1 porsiya narxi');
    $num = array(1);
    if ($boss) {
        $head = array('Mahsulot', '1 kg go‘sht → chiqish', '1 kg tannarx', '1 porsiya tannarx', 'Sotuv narxi', 'Marja');
        $num = array(1, 2, 3, 4, 5);
    }
    $head = $boss ? $head : array('Mahsulot', '1 kg go‘sht → chiqish', 'Sotuv narxi');
    if (!$boss) {
        $num = array(1, 2);
    }
    return card('Assortiment — 1 kg go‘sht bo‘yicha', table($head, $rows, $num));
}

function page_pw(): string
{
    $form = '<form method="post" class="f-grid">' . csrf_field()
        . '<input type="hidden" name="p" value="pw"><input type="hidden" name="a" value="my_pass">
        <label class="f"><span>Joriy parol</span><input type="password" name="old" required autocomplete="current-password"></label>
        <label class="f"><span>Yangi parol (kamida ' . MIN_PASS . ' belgi)</span><input type="password" name="new" required minlength="' . MIN_PASS . '" autocomplete="new-password"></label>
        <button class="btn" type="submit">Parolni o‘zgartirish</button></form>';
    return card('Parolimni o‘zgartirish', $form);
}

/* ================= Ko'rinish (Telegram Wallet uslubi) ================= */
function css(): string
{
    return <<<'CSS'
:root{--bg:#EFEFF4;--card:#FFFFFF;--tx:#000000;--sub:#707579;--ln:#E3E3E8;--in:#F1F1F4;--ac:#3390EC;--acs:rgba(51,144,236,.12);--hero:linear-gradient(135deg,#6AB3F3 0%,#3390EC 55%,#2B7AD6 100%);--onhero:#FFFFFF;--onac:#FFFFFF;--pos:#4FAE4E;--neg:#E53935;--okb:#E4F5E4;--errb:#FDE9E8;--warnb:#FFF5DC;--bar:rgba(255,255,255,.94);--sh:0 1px 2px rgba(0,0,0,.05);--r:20px;color-scheme:light}
:root[data-theme="dark"]{--bg:#17212B;--card:#232E3C;--tx:#F5F5F5;--sub:#7F91A4;--ln:#2B3A4B;--in:#1B2632;--ac:#6AB3F3;--acs:rgba(106,179,243,.16);--hero:linear-gradient(135deg,#5288C1 0%,#3F6FA3 60%,#2E5A88 100%);--onhero:#FFFFFF;--onac:#FFFFFF;--pos:#7BC862;--neg:#EC3942;--okb:#1E3024;--errb:#3A1F24;--warnb:#3A3019;--bar:rgba(35,46,60,.94);--sh:none;color-scheme:dark}
@media (prefers-color-scheme:dark){:root:not([data-theme="light"]){--bg:#17212B;--card:#232E3C;--tx:#F5F5F5;--sub:#7F91A4;--ln:#2B3A4B;--in:#1B2632;--ac:#6AB3F3;--acs:rgba(106,179,243,.16);--hero:linear-gradient(135deg,#5288C1 0%,#3F6FA3 60%,#2E5A88 100%);--onhero:#FFFFFF;--onac:#FFFFFF;--pos:#7BC862;--neg:#EC3942;--okb:#1E3024;--errb:#3A1F24;--warnb:#3A3019;--bar:rgba(35,46,60,.94);--sh:none;color-scheme:dark}}
*{box-sizing:border-box}
html,body{margin:0;padding:0;background:var(--bg);color:var(--tx);overflow-x:hidden}
.brand{font-family:"Lobster","Brush Script MT",cursive;font-weight:400;letter-spacing:.5px;color:var(--ac);text-shadow:0 2px 0 rgba(0,0,0,.12)}
body{font-family:-apple-system,BlinkMacSystemFont,"SF Pro Text",Roboto,"Segoe UI",Helvetica,Arial,sans-serif;font-size:15px;line-height:1.4;-webkit-font-smoothing:antialiased;min-height:100vh}
button,input,select{font:inherit}
.wrap{max-width:760px;margin:0 auto;padding:14px 14px calc(120px + env(safe-area-inset-bottom))}
a{color:var(--ac)}

/* sarlavha */
.hd{display:flex;align-items:center;justify-content:space-between;gap:10px;margin:2px 0 14px}
.me{display:flex;align-items:center;gap:12px;min-width:0}
.av{width:44px;height:44px;border-radius:50%;background:var(--hero);color:var(--onhero);font-weight:700;font-size:18px;display:flex;align-items:center;justify-content:center;flex:0 0 auto}
.me b{display:block;font-size:16px;font-weight:700;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.me div span{display:block;font-size:13px;color:var(--sub);margin-top:1px}
.out{font-size:13px;font-weight:600;color:var(--ac);text-decoration:none;padding:8px 14px;border-radius:999px;background:var(--acs);white-space:nowrap}

/* bosh karta (balans uslubi) */
.hero{position:relative;background:var(--hero);color:var(--onhero);border-radius:24px;padding:22px 16px 18px;margin-bottom:12px;text-align:center;box-shadow:var(--sh)}
.hero>*{position:relative}
.hl{font-size:14px;color:var(--onhero);opacity:.7;font-weight:500}
.hv{font-family:"Bebas Neue",Impact,sans-serif;font-size:64px;font-weight:400;letter-spacing:1px;line-height:1.05;margin:4px 0 4px;font-variant-numeric:tabular-nums;word-break:break-word}
.hs{font-size:13px;color:var(--onhero);opacity:.75;line-height:1.5}
.qact{display:grid;grid-template-columns:repeat(5,1fr);gap:6px;margin-top:18px}
.qact a{display:flex;flex-direction:column;align-items:center;gap:6px;text-decoration:none;color:var(--onhero);font-size:12px;font-weight:500;text-align:center}
.qact i{width:52px;height:52px;border-radius:50%;background:rgba(255,246,238,.18);color:var(--onhero);display:flex;align-items:center;justify-content:center;font-size:22px;font-style:normal}

/* kartalar va ro'yxatlar */
.card{background:var(--card);border-radius:var(--r);box-shadow:var(--sh);padding:16px;margin-bottom:12px}
.sh{margin:0 0 12px;font-family:"Bebas Neue",Impact,sans-serif;font-size:28px;font-weight:400;letter-spacing:1.4px;text-transform:uppercase;color:var(--tx)}
.msg{padding:12px 14px;border-radius:16px;margin-bottom:12px;font-weight:500;font-size:14px}
.msg.ok{background:var(--okb);color:var(--pos)}
.msg.err{background:var(--errb);color:var(--neg)}
.msg.warn{background:var(--warnb);color:var(--tx)}
.msg.info{background:var(--acs);color:var(--ac)}
.subcard{background:var(--card);border-radius:var(--r);box-shadow:var(--sh);padding:14px;margin-bottom:12px}
.steps{display:flex;flex-direction:column;gap:10px;margin:0 0 14px}
.step{display:flex;align-items:center;gap:14px;padding:14px 16px;min-height:72px;border-radius:var(--r);background:var(--card);color:var(--tx);text-decoration:none;box-shadow:var(--sh)}
.step:active{opacity:.85}
.step i{width:48px;height:48px;border-radius:50%;background:var(--acs);display:flex;align-items:center;justify-content:center;font-size:22px;font-style:normal;flex:0 0 auto}
.step .st{flex:1;min-width:0}
.step b{display:block;font-size:16px;font-weight:700}
.step small{display:block;color:var(--sub);font-size:13px;margin-top:2px;overflow-wrap:anywhere}
.step .ch{color:var(--sub);font-size:24px;line-height:1}
.step.done i{background:var(--okb);color:var(--pos)}
.step.done small{color:var(--tx);opacity:.8}
.cashcalc>div{display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-bottom:1px solid var(--ln);font-size:15px}
.cashcalc>div:last-of-type{border-bottom:0}
.cashcalc .tot{font-weight:700;font-size:17px;padding-top:14px}
.cashcalc b{font-variant-numeric:tabular-nums;white-space:nowrap}
.kpi-more{margin:0 0 12px}
.kpi-more summary{cursor:pointer;list-style:none;background:var(--card);border-radius:var(--r);padding:14px 16px;font-weight:600;color:var(--ac);box-shadow:var(--sh)}
.kpi-more summary::-webkit-details-marker{display:none}
.kpi-more summary:after{content:"▾";float:right;transition:transform .2s}
.kpi-more[open] summary:after{transform:rotate(180deg)}
.kpi-more .kpis{margin-top:10px}
.kpis{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:0 0 12px}
.kpi{background:var(--card);border-radius:18px;padding:14px;box-shadow:var(--sh);min-width:0}
.kpi small{color:var(--sub);font-size:12.5px;font-weight:500}
.kpi b{display:block;font-size:17px;font-weight:700;margin-top:4px;font-variant-numeric:tabular-nums;word-break:break-word}
.kpi .kv{margin-top:4px}
.kv{color:var(--sub);font-size:12px;font-weight:400}
.muted{color:var(--sub)}
.pos{color:var(--pos)!important}
.neg{color:var(--neg)!important}

/* formalar */
.f-grid{display:flex;flex-direction:column;gap:12px}
.f{display:flex;flex-direction:column;gap:6px;min-width:0}
.f span,.lbl{font-size:13px;color:var(--sub);font-weight:500}
input:not([type=checkbox]):not([type=radio]),select,textarea{width:100%;min-width:0;height:46px;border-radius:14px;border:0;background:var(--in);color:var(--tx);padding:0 14px;font-size:16px;outline:none;appearance:none;-webkit-appearance:none}
select{background-image:linear-gradient(45deg,transparent 50%,var(--sub) 50%),linear-gradient(135deg,var(--sub) 50%,transparent 50%);background-position:calc(100% - 18px) 50%,calc(100% - 13px) 50%;background-size:5px 5px;background-repeat:no-repeat;padding-right:32px}
input:focus,select:focus{box-shadow:0 0 0 2px var(--ac)}
.g2{display:grid;grid-template-columns:1fr 1fr;gap:12px}
/* savdo: plitkali tez kiritish */
.tiles{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.tile{position:relative;display:flex;flex-direction:column;justify-content:center;gap:4px;padding:14px;border-radius:18px;background:var(--in);border:1.5px solid transparent;cursor:pointer;min-width:0;text-align:left}
.tile input{position:absolute;opacity:0;pointer-events:none;width:1px;height:1px}
.tile b{font-size:15px;font-weight:600;line-height:1.25;overflow-wrap:anywhere}
.tile small{color:var(--sub);font-size:12.5px;line-height:1.35}
.tile.on{border-color:var(--ac);background:var(--acs)}
.tile:focus-within{box-shadow:0 0 0 2px var(--ac)}
.seg{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
.seg .tile{align-items:center;text-align:center;padding:16px 8px}
.qty{display:grid;grid-template-columns:56px minmax(0,1fr) 56px;gap:8px;align-items:center}
.qty input{text-align:center;font-size:24px;font-weight:700;height:56px}
.stp{width:56px;height:56px;border-radius:16px;border:0;background:var(--in);color:var(--tx);font-size:24px;font-weight:600;cursor:pointer}
.stp:active{opacity:.7}
.chips{display:flex;gap:8px;flex-wrap:wrap}
.chip{padding:9px 16px;border-radius:999px;background:var(--in);border:0;color:var(--tx);font-weight:600;font-size:14px;cursor:pointer}
.chip:active{opacity:.7}
.sumline{display:flex;justify-content:space-between;align-items:baseline;gap:12px;padding:4px 2px;font-size:14px;color:var(--sub)}
.sumline b{font-family:"Bebas Neue",Impact,sans-serif;font-size:40px;font-weight:400;letter-spacing:1px;color:var(--tx);font-variant-numeric:tabular-nums}
.pricebox{background:var(--in);border-radius:14px;padding:12px 14px}
.pricebox summary{cursor:pointer;color:var(--ac);font-weight:600;font-size:14px;list-style:none}
.pricebox summary::-webkit-details-marker{display:none}
.srow{display:flex;justify-content:space-between;gap:10px;padding:12px 0;border-top:1px solid var(--ln)}
.srow:first-of-type{border-top:0}
.sinfo{min-width:0}
.sinfo b{display:block;font-size:15px;font-weight:600;overflow-wrap:anywhere}
.sinfo small{display:block;color:var(--sub);font-size:12.5px;margin-top:2px;line-height:1.4}
.sval{text-align:right;font-weight:700;font-variant-numeric:tabular-nums;white-space:nowrap}
.sval>div{font-weight:400;margin-top:2px}
@media (max-width:460px){.seg{grid-template-columns:1fr 1fr 1fr}.seg .tile{padding:14px 4px}}
.chk{display:flex;gap:8px;align-items:center;font-size:14px}
.chk input{width:20px;height:20px}
.pay{border:0;border-radius:14px;background:var(--in);padding:10px 14px;display:flex;flex-wrap:wrap;gap:10px 18px;margin:0}
.pay legend{font-size:13px;color:var(--sub);font-weight:500;padding:0 4px}
.pay label{font-size:15px;display:flex;align-items:center;gap:8px}
.pay input{width:18px;height:18px;accent-color:var(--ac)}
.hint{font-size:12.5px;color:var(--sub);margin:0;line-height:1.5}

/* tugmalar */
.btn{display:flex;align-items:center;justify-content:center;width:100%;min-height:48px;padding:12px 16px;border:0;border-radius:14px;background:var(--ac);color:var(--onac);font-weight:600;font-size:16px;cursor:pointer;text-decoration:none}
.btn:active{opacity:.88}
.btn.sec{background:var(--acs);color:var(--ac);width:auto}
.btn.sm{min-height:40px;width:auto;padding:8px 16px;font-size:14px;border-radius:12px}
.lnk{background:none;border:0;color:var(--ac);font-weight:600;cursor:pointer;padding:4px 0;font-size:13px;text-decoration:none}
.lnk.danger{color:var(--neg)}
.inl{display:inline}
.inl-pass{display:flex;gap:6px;margin-top:6px;flex-wrap:wrap}
.inl-pass input{height:40px;width:150px;font-size:14px}
.inl-pay{display:grid;grid-template-columns:1fr 1fr auto;gap:8px;margin-top:10px}
.inl-pay input{height:42px;font-size:15px}
.inl-pay .btn{width:auto}
.dh{display:flex;justify-content:space-between;flex-wrap:wrap;gap:6px;align-items:baseline}
.debt{border-top:1px solid var(--ln);padding:14px 0}
.debt:first-child{padding-top:0;border-top:0}
.dbar{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 12px}
.dbar input[type=date]{height:44px;border-radius:14px;border:0;background:var(--card);color:var(--tx);padding:0 12px;font-size:15px;min-width:0;flex:1 1 150px;box-shadow:var(--sh)}
.dbar select{height:44px;border-radius:14px;border:0;background:var(--card);color:var(--tx);padding:0 12px;font-size:15px;flex:1 1 200px;min-width:0;box-shadow:var(--sh)}
.dbar .btn{width:auto}
.qrow{display:grid;grid-template-columns:1fr 110px;gap:8px}

/* jadvallar */
.tw{overflow-x:auto;-webkit-overflow-scrolling:touch;margin:0 -4px}
table{width:100%;border-collapse:collapse;font-size:14px}
th,td{padding:12px 6px;border-bottom:1px solid var(--ln);text-align:left;vertical-align:top}
tr:last-child td{border-bottom:0}
th{color:var(--sub);font-weight:500;font-size:12px;white-space:nowrap;padding-top:4px}
td{min-width:0}
th.n,td.n{text-align:right;white-space:nowrap}
.rtbl td:first-child{width:62%}
.rtbl input{height:42px}
.total{padding:14px 6px 0;text-align:right;color:var(--sub);font-size:14px}
.total b{color:var(--tx);font-size:17px;margin-left:6px}

/* pastki tab-bar (Wallet kabi) */
.tabbar{position:fixed;left:50%;transform:translateX(-50%);bottom:calc(10px + env(safe-area-inset-bottom));width:min(560px,calc(100% - 20px));border-radius:999px;box-shadow:0 8px 28px rgba(0,0,0,.14);display:grid;grid-template-columns:repeat(6,1fr);background:var(--bar);-webkit-backdrop-filter:blur(18px) saturate(1.4);backdrop-filter:blur(18px) saturate(1.4);padding:6px 6px;z-index:50}
.ti{display:flex;flex-direction:column;align-items:center;gap:3px;padding:6px 0;text-decoration:none;color:var(--sub);font-size:11.5px;font-weight:500;position:relative}
.ti i{font-size:21px;font-style:normal;line-height:1.1}
.ti.on{color:var(--ac);font-weight:600}
.more{position:relative}
.more summary{list-style:none;display:flex;flex-direction:column;align-items:center;gap:3px;padding:6px 0;font-size:11.5px;font-weight:500;color:var(--sub);cursor:pointer}
.more summary::-webkit-details-marker{display:none}
.more summary i{font-size:21px;font-style:normal;line-height:1.1}
.more[open] summary,.more.on summary{color:var(--ac);font-weight:600}
.sheet{position:absolute;bottom:calc(100% + 10px);right:0;width:250px;max-height:70vh;overflow:auto;background:var(--card);border-radius:20px;box-shadow:0 14px 34px rgba(0,0,0,.2);padding:8px;display:flex;flex-direction:column;gap:2px;z-index:60}
.sheet a{padding:13px 14px;border-radius:14px;text-decoration:none;color:var(--tx);font-size:15px;font-weight:500}
.sheet a:active{background:var(--in)}
.sheet a.on{color:var(--ac);background:var(--acs);font-weight:600}
.sheet a.bs{color:var(--sub)}

/* kirish sahifasi */
.auth{max-width:380px;margin:44px auto 0;text-align:center}
.logo{width:44px;height:44px;border-radius:50%;background:var(--hero);display:flex;align-items:center;justify-content:center;font-size:22px;flex:0 0 auto}
.logo.big{width:76px;height:76px;font-size:38px;margin:0 auto 14px;box-shadow:0 12px 28px rgba(51,144,236,.3)}
.auth h1{font-size:24px;margin:0 0 6px;font-weight:700;letter-spacing:-.4px}
.auth .sub{color:var(--sub);font-size:14px;margin:0 0 18px;line-height:1.5}
.auth .card{text-align:left;padding:18px}
.auth .f{margin-bottom:14px}
.auth .btn{margin-top:4px}

@media (max-width:460px){
  .g2{grid-template-columns:1fr}
  .kpis{grid-template-columns:1fr}
  .hv{font-size:48px}
  .inl-pay{grid-template-columns:1fr}
  .inl-pay .btn{width:100%}
  .sheet{right:-6px}
}
CSS;
}

function layout(string $title, string $content): void
{
    $u = me();
    $p = isset($_GET['p']) ? (string)$_GET['p'] : 'dash';
    echo '<!doctype html><html lang="uz"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#EFEFF4">
<meta name="robots" content="noindex,nofollow">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Lobster&display=swap" rel="stylesheet">
<title>' . e($title) . ' — ' . e(APP_NAME) . '</title>
<style>' . css() . '</style></head><body><div class="wrap">';
    if ($u) {
        $isBoss = $u['role'] === 'boss';
        echo '<header class="hd"><div class="me"><span class="av">' . e(mb_strtoupper(mb_substr($u['name'], 0, 1))) . '</span>
              <div><b>' . e($u['name']) . '</b><span>' . ($isBoss ? 'Boshliq' : 'Xodim') . ' · ' . e(APP_NAME) . '</span></div></div>
              <a class="out" href="?p=logout">Chiqish</a></header>';
    }
    $msg = take_flash();
    if ($msg) {
        echo '<div class="msg ' . e($msg[1]) . '">' . e($msg[0]) . '</div>';
    }
    echo $content;
    echo '</div>';

    if ($u) {
        $primary = array('dash' => array('🏠', 'Bosh'), 'sales' => array('🧾', 'Savdo'), 'prod' => array('🍢', 'Ishlab'), 'calc' => array('🧮', 'Hisob'), 'debt' => array('💳', 'Nasiya'));
        echo '<nav class="tabbar" aria-label="Asosiy menyu">';
        foreach ($primary as $key => $v) {
            echo '<a class="ti' . ($p === $key ? ' on' : '') . '" href="?p=' . e($key) . '"><i>' . $v[0] . '</i><span>' . e($v[1]) . '</span></a>';
        }
        $moreOn = !isset($primary[$p]) && $p !== 'logout';
        echo '<details class="more' . ($moreOn ? ' on' : '') . '"><summary><i>⋯</i><span>Ko‘proq</span></summary><div class="sheet">';
        foreach (NAV as $n) {
            if (isset($primary[$n[0]]) || ($n[2] && !$isBoss)) {
                continue;
            }
            echo '<a href="?p=' . e($n[0]) . '" class="' . ($p === $n[0] ? 'on' : '') . ($n[2] ? ' bs' : '') . '">' . e($n[1]) . '</a>';
        }
        echo '<a href="?p=logout">Chiqish</a>';
        echo '</div></details></nav>';
    }
    echo '</body></html>';
}

/* ================= Marshrutlash ================= */
if (isset($_GET['p']) && $_GET['p'] === 'logout') {
    $_SESSION = array();
    if (session_id() !== '') {
        session_destroy();
    }
    header('Location: ?');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (me() === null) {
        handle_auth();
        go('dash');
    }
    handle_post();
}

if (me() === null) {
    layout('Kirish', page_auth());
    exit;
}

if (is_boss()) {
    maybe_send_monthly();
}

if (isset($_GET['p']) && $_GET['p'] === 'close_img') {
    if (!is_boss()) { http_response_code(403); exit('Ruxsat yo‘q'); }
    $d0 = cur_date();
    $row = one('SELECT payload FROM day_closings WHERE date = ?', array($d0));
    $rep = $row ? json_decode((string)$row['payload'], true) : build_report($d0);
    $png = render_png(is_array($rep) ? $rep : build_report($d0));
    if ($png === null) { http_response_code(500); exit('Shrift topilmadi: data/font.ttf'); }
    header('Content-Type: image/png');
    header('Content-Disposition: inline; filename="kun-yopish-' . $d0 . '.png"');
    echo $png;
    exit;
}
$page = isset($_GET['p']) ? (string)$_GET['p'] : 'dash';
if (!in_array($page, PAGES, true)) {
    $page = 'dash';
}
if (in_array($page, BOSS_PAGES, true) && !is_boss()) {
    flash('Bu bo‘lim faqat boshliq uchun.', 'err');
    $page = 'dash';
}
$d = cur_date();
$from = isset($_GET['from']) && valid_date((string)$_GET['from']) ? (string)$_GET['from'] : date('Y-m-01');
$to = isset($_GET['to']) && valid_date((string)$_GET['to']) ? (string)$_GET['to'] : today();

switch ($page) {
    case 'sales': $out = page_sales($d); break;
    case 'prod': $out = page_prod($d); break;
    case 'buy': $out = page_buy($d); break;
    case 'exp': $out = page_exp($d); break;
    case 'debt': $out = page_debt(); break;
    case 'stock': $out = page_stock(); break;
    case 'products': $out = page_products(); break;
    case 'recipes': $out = page_recipes(); break;
    case 'calc': $out = page_calc(); break;
    case 'masalliq': $out = page_masalliq(); break;
    case 'rep': $out = page_rep($from, $to); break;
    case 'close': $out = page_close($d); break;
    case 'settings': $out = page_settings(); break;
    case 'pw': $out = page_pw(); break;
    default: $out = page_dash($d);
}
layout(NAV[array_search($page, array_column(NAV, 0), true)][1], $out);
