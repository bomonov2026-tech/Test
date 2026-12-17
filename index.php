<?php
/*
 * SHASHLIK — bir sahifali hisob-kitob ilovasi (Telegram Wallet uslubida)
 * Talab: PHP 7.4+, pdo_sqlite, session. Ma'lumotlar: data/shashlik.sqlite (avtomatik yaratiladi).
 *
 * Kun mobaynida: har bir shashlik turiga "sotuvga chiqdi" va kun oxirida "qoldi" kiritiladi.
 * Sotildi = chiqdi − qoldi (avtomatik). Tushum, tannarx va foyda shu asosda hisoblanadi.
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Tashkent');
ini_set('display_errors', '0');
session_start();

const DB_FILE = __DIR__ . '/data/shashlik.sqlite';
const UNITS = ['g' => 'gramm (g)', 'ml' => 'millilitr (ml)', 'dona' => 'dona'];
const EMOJIS = ['🍢', '🐄', '🐑', '🫀', '🍗', '🐔', '🍖', '🥩', '🌶️', '🧅', '🌯'];

/** Toza SVG ikonkalar (24×24, currentColor). */
const ICONS = [
  'utensils'      => '<path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path d="M7 2v20"/><path d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"/>',
  'flame'         => '<path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.07-2.14-.22-4.05 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.15.43-2.29 1-3a2.5 2.5 0 0 0 2.5 2.5z"/>',
  'book-open'     => '<path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/>',
  'wallet'        => '<rect x="2" y="6" width="20" height="14" rx="2"/><path d="M22 10h-4a2 2 0 0 0 0 4h4"/><path d="M2 6V5a2 2 0 0 1 2-2h14"/>',
  'notebook-pen'  => '<path d="M13.4 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-7.4"/><path d="M2 6h4M2 10h4M2 14h4M2 18h4"/><path d="M21.4 2.6a2.1 2.1 0 0 0-3-3l-9.9 9.9L7 13l1.5-1.5z"/>',
  'calendar-check'=> '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="m9 16 2 2 4-4"/>',
  'banknote'      => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>',
  'credit-card'   => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
  'x'             => '<path d="M18 6 6 18M6 6l12 12"/>',
  'beef'          => '<path d="M4 12c0-4 3.5-7 8.5-7S21 8 21 12s-3.5 8-8.5 8S4 16 4 12z"/><path d="M9 11h.01M14 13h.01"/>',
  'drumstick'     => '<path d="M15.5 3.5c1.9 0 3.5 1.6 3.5 3.5 0 1.1-.5 2-1.4 2.6L11 17.8 6.2 19l1.2-4.8 7.2-6.1c.6-.9 1.1-1.6.9-2.6z"/><path d="M6 20l-2-2"/>',
  'heart'         => '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8z"/>',
  'circle'        => '<circle cx="12" cy="12" r="9"/>',
];
const EMOJI_ICON = ['🍢' => 'utensils', '🐄' => 'beef', '🐑' => 'beef', '🫀' => 'heart', '🍗' => 'drumstick', '🐔' => 'drumstick', '🍖' => 'beef', '🥩' => 'beef', '🌶️' => 'flame', '🧅' => 'circle', '🌯' => 'utensils'];
function ico(string $name, int $size = 20): string {
    $p = ICONS[$name] ?? ICONS['utensils'];
    return '<svg class="ic" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}
function emoji_icon(string $e, int $size = 20): string { return ico(EMOJI_ICON[$e] ?? 'utensils', $size); }
const DEFAULT_TYPES = [
    ['Qiyma', '🍢'], ['Mol kuskavoy', '🐄'], ['Qo‘y kuskavoy', '🐑'], ['Jigar', '🫀'],
    ['Tovuq qanot', '🍗'], ['Tovuq file', '🐔'], ['Dumba', '🍖'],
];
const SCHEMA = <<<'SQL'
CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT);
CREATE TABLE IF NOT EXISTS types (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, emoji TEXT NOT NULL DEFAULT '🍢', price REAL NOT NULL DEFAULT 0, pieces_per_kg REAL NOT NULL DEFAULT 10, packaging REAL NOT NULL DEFAULT 0, active INTEGER NOT NULL DEFAULT 1);
CREATE TABLE IF NOT EXISTS ingredients (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, unit TEXT NOT NULL DEFAULT 'g', price REAL NOT NULL DEFAULT 0, active INTEGER NOT NULL DEFAULT 1);
CREATE TABLE IF NOT EXISTS recipe (type_id INTEGER NOT NULL, ingredient_id INTEGER NOT NULL, qty REAL NOT NULL, PRIMARY KEY (type_id, ingredient_id));
CREATE TABLE IF NOT EXISTS purchases (id INTEGER PRIMARY KEY AUTOINCREMENT, date TEXT NOT NULL, ingredient_id INTEGER NOT NULL, qty REAL NOT NULL, cost REAL NOT NULL);
CREATE TABLE IF NOT EXISTS productions (id INTEGER PRIMARY KEY AUTOINCREMENT, date TEXT NOT NULL, type_id INTEGER NOT NULL, meat_kg REAL NOT NULL, pieces INTEGER NOT NULL, cost REAL NOT NULL, created TEXT);
CREATE TABLE IF NOT EXISTS daystock (date TEXT NOT NULL, type_id INTEGER NOT NULL, out_qty INTEGER NOT NULL DEFAULT 0, left_qty INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (date, type_id));
CREATE TABLE IF NOT EXISTS daypay (date TEXT PRIMARY KEY, naqd REAL NOT NULL DEFAULT 0, karta REAL NOT NULL DEFAULT 0);
CREATE TABLE IF NOT EXISTS dayclose (date TEXT PRIMARY KEY, closed_at TEXT, sent INTEGER NOT NULL DEFAULT 0);
CREATE TABLE IF NOT EXISTS debt_payments (id INTEGER PRIMARY KEY AUTOINCREMENT, debt_id INTEGER NOT NULL, date TEXT NOT NULL, method TEXT NOT NULL, amount REAL NOT NULL, created TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS debts (id INTEGER PRIMARY KEY AUTOINCREMENT, date TEXT NOT NULL, name TEXT NOT NULL, amount REAL NOT NULL, paid INTEGER NOT NULL DEFAULT 0, created TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS expenses (id INTEGER PRIMARY KEY AUTOINCREMENT, date TEXT NOT NULL, title TEXT NOT NULL, amount REAL NOT NULL, created TEXT);
SQL;

/* ---------- yordamchi funksiyalar ---------- */

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function money($n): string { return number_format(round((float)$n), 0, '.', ' ') . " so‘m"; }

function num($n): string {
    $f = (float)$n;
    if (abs($f - round($f)) < 0.00001) return number_format($f, 0, '.', ' ');
    return rtrim(rtrim(number_format($f, 2, '.', ' '), '0'), '.');
}

function fnum($s): float {
    $t = str_replace([' ', "\u{00A0}", '‘', '’'], '', trim((string)$s));
    // "1,500" (vergul + aniq 3 raqam) — ming ajratgich; "120,5" — o‘nlik kasr
    if (preg_match('/^-?\d{1,3}(,\d{3})+$/', $t)) $t = str_replace(',', '', $t);
    else $t = str_replace(',', '.', $t);
    return is_numeric($t) ? (float)$t : 0.0;
}

function valid_date($s): ?string {
    if (!is_string($s) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return null;
    [$y, $m, $dd] = array_map('intval', explode('-', $s));
    return checkdate($m, $dd, $y) ? $s : null;
}

/** Aniq son: keraksiz nollarsiz */
function dec(float $x, int $d = 3): string { return rtrim(rtrim(number_format($x, $d, '.', ''), '0'), '.') ?: '0'; }

/** Masalliq miqdorini odam tushunadigan ko'rinishda: 1250 g → 1.25 kg */
function qfmt(float $q, string $unit): string {
    if ($unit === 'g') return $q >= 1000 ? dec($q / 1000) . ' kg' : dec($q, 1) . ' g';
    if ($unit === 'ml') return $q >= 1000 ? dec($q / 1000) . ' l' : dec($q, 1) . ' ml';
    return dec($q, 1) . ' dona';
}

function today(): string { return date('Y-m-d'); }

function shift_day(string $d, int $n): string { return date('Y-m-d', strtotime($d . ' ' . ($n > 0 ? '+' : '') . $n . ' day')); }

function date_label(string $d): string {
    $days = ['Yakshanba', 'Dushanba', 'Seshanba', 'Chorshanba', 'Payshanba', 'Juma', 'Shanba'];
    return date('d.m.Y', strtotime($d)) . ' · ' . $days[(int)date('w', strtotime($d))];
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    if (!is_dir(dirname(DB_FILE))) mkdir(dirname(DB_FILE), 0755, true);
    $pdo = new PDO('sqlite:' . DB_FILE);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec(SCHEMA);
    return $pdo;
}

function q(string $sql, array $p = []): PDOStatement { $st = db()->prepare($sql); $st->execute($p); return $st; }
function all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function one(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r ? $r : null; }
function val(string $sql, array $p = []) { $r = q($sql, $p)->fetchColumn(); return $r === false || $r === null ? 0 : $r; }

function setting(string $k, string $def = ''): string {
    $r = one('SELECT v FROM settings WHERE k=?', [$k]);
    return $r ? (string)$r['v'] : $def;
}
function set_setting(string $k, string $v): void { q('INSERT OR REPLACE INTO settings (k, v) VALUES (?, ?)', [$k, $v]); }
function meat_price(): float { return (float)setting('meat_price', '0'); }

function now(): string { return date('Y-m-d H:i:s'); }
function is_logged(): bool { return !empty($_SESSION['ok']); }
function is_admin(): bool { return is_logged() && (($_SESSION['role'] ?? '') === 'admin'); }

/** Ruxsat berilgan Telegram ID lar (admin paneldan boshqariladi) */
function admin_ids(): array {
    $j = json_decode(setting('admin_ids', '[]'), true);
    return is_array($j) ? array_values(array_map('intval', $j)) : [];
}
function save_admin_ids(array $ids): void {
    set_setting('admin_ids', json_encode(array_values(array_unique(array_map('intval', $ids)))));
}

/** Telegram Mini App initData ni bot tokeni bilan tekshiradi (rasmiy algoritm). Tasdiqlansa foydalanuvchi massivini qaytaradi. */
function tg_init_user(string $initData, string $token): ?array {
    if ($initData === '' || $token === '') return null;
    parse_str($initData, $p);
    $hash = strtolower((string)($p['hash'] ?? ''));
    unset($p['hash']);
    if ($hash === '') return null;
    ksort($p);
    $lines = [];
    foreach ($p as $k => $v) $lines[] = $k . '=' . $v;
    $secret = hash_hmac('sha256', $token, 'WebAppData', true);
    if (!hash_equals(hash_hmac('sha256', implode("\n", $lines), $secret), $hash)) return null;
    if (time() - (int)($p['auth_date'] ?? 0) > 86400) return null; // 24 soatdan eski ma’lumot qabul qilinmaydi
    $u = json_decode((string)($p['user'] ?? ''), true);
    return is_array($u) && isset($u['id']) ? $u : null;
}

/** Tasdiqlangan Telegram foydalanuvchisini tizimga kiritadi. Ro‘yxat bo‘sh bo‘lsa, birinchi kirgan admin bo‘ladi. */
function tg_login_user(array $u): void {
    $id = (int)$u['id'];
    $ids = admin_ids();
    if (!$ids) {
        save_admin_ids([$id]);
        $ids = [$id];
        flash('Siz birinchi admin bo‘ldingiz. Boshqa Telegram ID larni admin paneldan qo‘shishingiz mumkin.');
    }
    if (!in_array($id, $ids, true)) {
        throw new RuntimeException('Bu Telegram ID ruxsat etilmagan. Sizning ID: ' . $id . '. Uni admin paneldan qo‘shishni egasidan so‘rang.');
    }
    session_regenerate_id(true);
    $_SESSION['ok'] = true;
    $_SESSION['role'] = 'admin';
    $_SESSION['uid'] = $id;
}

/* ---------- ma'lumot yordamchilari ---------- */

function types_active(): array { return all('SELECT * FROM types WHERE active=1 ORDER BY id'); }
function type_row(int $id): ?array { return one('SELECT * FROM types WHERE id=? AND active=1', [$id]); }
function ing_list(): array { return all('SELECT * FROM ingredients WHERE active=1 ORDER BY name'); }
function ing_row(int $id): ?array { return one('SELECT * FROM ingredients WHERE id=?', [$id]); }

/** 1 kg go'sht uchun masalliq tannarxi (so'm) */
function recipe_cost_kg(int $tid): float {
    return (float)val('SELECT COALESCE(SUM(r.qty * i.price), 0) FROM recipe r JOIN ingredients i ON i.id = r.ingredient_id WHERE r.type_id=?', [$tid]);
}

/** 1 dona tannarxi: (go'sht + masalliq) / 1 kg dan dona soni + qadoq */
function type_unit_cost(array $t): float {
    $pcs = max(0.1, (float)$t['pieces_per_kg']);
    return (meat_price() + recipe_cost_kg((int)$t['id'])) / $pcs + (float)$t['packaging'];
}

/** Ombordagi masalliq qoldig'i: xarid − retsept bo'yicha sarflangan */
function ing_stock(int $iid): float {
    $bought = (float)val('SELECT COALESCE(SUM(qty), 0) FROM purchases WHERE ingredient_id=?', [$iid]);
    $used = (float)val('SELECT COALESCE(SUM(r.qty * p.meat_kg), 0) FROM productions p JOIN recipe r ON r.type_id = p.type_id WHERE r.ingredient_id=?', [$iid]);
    return $bought - $used;
}

/** Berilgan go'sht kilosi uchun masalliq sarfi: [ingredient_id => miqdor] */
function need_for(int $tid, float $kg): array {
    $need = [];
    foreach (all('SELECT ingredient_id, qty FROM recipe WHERE type_id=?', [$tid]) as $r) {
        $need[(int)$r['ingredient_id']] = (float)$r['qty'] * $kg;
    }
    return $need;
}

/**
 * Kun bo'yicha har bir tur: chiqdi, qoldi, sotildi (= chiqdi − qoldi), tushum, tannarx.
 * Qaytaradi: ['rows' => [...], 'out' => int, 'sold' => int, 'revenue' => float, 'cost' => float]
 */
function day_report(string $d): array {
    $rows = [];
    $tot = ['out' => 0, 'sold' => 0, 'revenue' => 0.0, 'cost' => 0.0];
    foreach (types_active() as $t) {
        $tid = (int)$t['id'];
        $ds = one('SELECT out_qty, left_qty FROM daystock WHERE date=? AND type_id=?', [$d, $tid]);
        $made = (int)val('SELECT COALESCE(SUM(pieces),0) FROM productions WHERE type_id=? AND date=?', [$tid, $d]);
        $out = $ds ? (int)$ds['out_qty'] : 0;
        $closed = $ds && (int)$ds['left_qty'] >= 0;
        $left = $closed ? (int)$ds['left_qty'] : 0;
        $sold = $closed ? max(0, $out - $left) : 0;
        $uc = type_unit_cost($t);
        $rev = $sold * (float)$t['price'];
        $cost = $sold * $uc;
        $rows[] = [
            't' => $t, 'has' => (bool)$ds, 'closed' => $closed, 'out' => $out, 'left' => $left, 'sold' => $sold,
            'made' => $made, 'uc' => $uc, 'revenue' => $rev, 'cost' => $cost,
        ];
        $tot['out'] += $out; $tot['sold'] += $sold; $tot['revenue'] += $rev; $tot['cost'] += $cost;
    }
    return ['rows' => $rows] + $tot;
}

/** Bir martalik: Jigar, Tovuq qanot, Tovuq file yo‘q bo‘lsa qo‘shiladi (arxivga olinganlariga tegmaydi). */
function seed_missing_types(): void {
    if (setting('types_seed_v2') === '1') return;
    foreach ([['Jigar', '🫀'], ['Tovuq qanot', '🍗'], ['Tovuq file', '🐔']] as [$n, $e]) {
        if (!one('SELECT id FROM types WHERE name=?', [$n])) {
            q('INSERT INTO types (name, emoji, price, pieces_per_kg, packaging, active) VALUES (?, ?, 0, 10, 0, 1)', [$n, $e]);
        }
    }
    set_setting('types_seed_v2', '1');
}

function seed_if_empty(): void {
    if ((int)val('SELECT COUNT(*) FROM types') > 0) return;
    foreach (DEFAULT_TYPES as [$n, $e]) {
        q('INSERT INTO types (name, emoji, price, pieces_per_kg, packaging) VALUES (?, ?, 0, 10, 0)', [$n, $e]);
    }
    foreach ([['Piyoz', 'g'], ['Tuz', 'g'], ['Qora qalampir', 'g'], ['Zira', 'g'], ['Koriandr', 'g'], ['O‘simlik yog‘i', 'ml']] as [$n, $u]) {
        q('INSERT INTO ingredients (name, unit, price) VALUES (?, ?, 0)', [$n, $u]);
    }
}

/* ---------- xabar va yo'naltirish ---------- */

function flash(string $m, bool $err = false): void { $_SESSION[$err ? 'err' : 'msg'] = $m; }

function redirect(string $d, string $anchor = ''): void {
    header('Location: index.php?d=' . urlencode($d) . ($anchor !== '' ? '#' . $anchor : ''));
    exit;
}

/* ---------- POST amallari ---------- */

function handle_post(): void {
    $a = (string)($_POST['a'] ?? '');
    $d = valid_date($_POST['d'] ?? '') ?? today();
    $anchor = '';

    if (!in_array($a, ['login', 'tg_login', 'tg_setup'], true)) {
        if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) {
            flash('Sessiya eskirdi. Sahifani yangilab qayta urinib ko‘ring.', true);
            redirect($d);
        }
    }

    try {
        if (!in_array($a, ['login', 'tg_login', 'tg_setup'], true) && !is_logged()) throw new RuntimeException('Avval tizimga kiring.');

        if (!in_array($a, ['login', 'tg_login', 'tg_setup', 'logout'], true) && !is_admin()) throw new RuntimeException('Kiritish va o‘zgartirish faqat admin uchun.');
        switch ($a) {
            case 'login':
                // Faqat ko‘ruvchi paroli. Adminlar Telegram ID orqali kiradi.
                $vh = setting('view_hash');
                if ($vh === '') throw new RuntimeException('Ko‘ruvchi paroli o‘rnatilmagan. Kirish faqat Telegram ID orqali.');
                if (!password_verify((string)($_POST['pw'] ?? ''), $vh)) {
                    sleep(1);
                    throw new RuntimeException('Parol noto‘g‘ri.');
                }
                session_regenerate_id(true);
                $_SESSION['ok'] = true;
                $_SESSION['role'] = 'view';
                break;

            case 'view_pw':
                $vp = (string)($_POST['vpw'] ?? '');
                if ($vp === '') {
                    set_setting('view_hash', '');
                    flash('Ko‘ruvchi paroli o‘chirildi.');
                } else {
                    if (strlen($vp) < 4) throw new RuntimeException('Ko‘ruvchi paroli kamida 4 belgidan iborat bo‘lsin.');
                    set_setting('view_hash', password_hash($vp, PASSWORD_DEFAULT));
                    flash('Ko‘ruvchi paroli saqlandi.');
                }
                $anchor = 'sozlamalar';
                break;

            case 'tg_setup':
                // Birinchi marta: bot tokenini kiritish. Token initData ni tasdiqlasa, saqlanadi.
                $token = trim((string)($_POST['token'] ?? ''));
                if ($token === '') throw new RuntimeException('Bot tokenini kiriting.');
                $u = tg_init_user((string)($_POST['initData'] ?? ''), $token);
                if (!$u) throw new RuntimeException('Telegram ma’lumoti tasdiqlanmadi. Ilovani Telegram ichidan oching va tokenni to‘g‘ri kiriting.');
                set_setting('tg_token', $token);
                tg_login_user($u);
                break;

            case 'tg_login':
                $token = setting('tg_token');
                if ($token === '') throw new RuntimeException('Bot tokeni hali kiritilmagan.');
                $u = tg_init_user((string)($_POST['initData'] ?? ''), $token);
                if (!$u) throw new RuntimeException('Telegram ma’lumoti tasdiqlanmadi. Ilovani Telegram ichidan qayta oching.');
                tg_login_user($u);
                break;

            case 'adm_add':
                $nid = (int)($_POST['tid'] ?? 0);
                if ($nid <= 0) throw new RuntimeException('Telegram ID raqamini to‘g‘ri kiriting.');
                save_admin_ids(array_merge(admin_ids(), [$nid]));
                flash('Telegram ID qo‘shildi: ' . $nid . '.');
                $anchor = 'sozlamalar';
                break;

            case 'adm_del':
                $rid = (int)($_POST['id'] ?? 0);
                if ($rid === (int)($_SESSION['uid'] ?? 0)) throw new RuntimeException('O‘zingizni ro‘yxatdan o‘chira olmaysiz.');
                $left = array_values(array_filter(admin_ids(), fn($x) => $x !== $rid));
                if (!$left) throw new RuntimeException('Kamida bitta admin qolishi kerak.');
                save_admin_ids($left);
                flash('Telegram ID o‘chirildi.');
                $anchor = 'sozlamalar';
                break;

            case 'logout':
                $_SESSION = [];
                session_destroy();
                break;

            case 'meat':
                set_setting('meat_price', (string)max(0, fnum($_POST['v'] ?? '0')));
                flash('Go‘sht narxi saqlandi.');
                $anchor = 'settings';
                break;

            case 'stock':
                // Chiqdi: kun davomida qo‘shib boriladi. Qaytgan: kun oxirida kiritiladi. Sotildi = chiqdi − qaytgan.
                $adds = is_array($_POST['add'] ?? null) ? $_POST['add'] : [];
                $lefts = is_array($_POST['left'] ?? null) ? $_POST['left'] : [];
                db()->beginTransaction();
                foreach (types_active() as $t) {
                    $tid = (int)$t['id'];
                    $a = trim((string)($adds[$tid] ?? ''));
                    $l = trim((string)($lefts[$tid] ?? ''));
                    if ($a === '' && $l === '') continue;
                    $ds = one('SELECT out_qty, left_qty FROM daystock WHERE date=? AND type_id=?', [$d, $tid]);
                    $out = $ds ? (int)$ds['out_qty'] : 0;
                    $leftOld = $ds ? (int)$ds['left_qty'] : -1;
                    $ai = $a === '' ? 0 : (int)fnum($a);
                    if ($ai < 0) throw new RuntimeException($t['name'] . ': manfiy son kiritib bo‘lmaydi.');
                    $newOut = $out + $ai;
                    if ($l !== '') {
                        $li = (int)fnum($l);
                        if ($li < 0) throw new RuntimeException($t['name'] . ': manfiy son kiritib bo‘lmaydi.');
                        if ($li > $newOut) throw new RuntimeException($t['name'] . ': qaytgan (' . $li . ') chiqdidan (' . $newOut . ') ko‘p bo‘lmasin.');
                        $newLeft = $li;
                    } else {
                        $newLeft = $leftOld;
                    }
                    q('INSERT OR REPLACE INTO daystock (date, type_id, out_qty, left_qty) VALUES (?, ?, ?, ?)', [$d, $tid, $newOut, $newLeft]);
                }
                db()->commit();
                flash('Ombor hisobi saqlandi. Sotilgan sonlar avtomatik hisoblandi.');
                $anchor = 'stock';
                break;

            case 'pay':
                // Savdo tushumi kun bo'yicha; nasiya = tushum − naqd − karta (avtomatik)
                $rep = day_report($d);
                $naqd = max(0, fnum($_POST['naqd'] ?? '0'));
                $karta = max(0, fnum($_POST['karta'] ?? '0'));
                if ($naqd + $karta > $rep['revenue'] + 0.5) throw new RuntimeException('Naqd + karta savdo tushumidan oshib ketdi.');
                q('INSERT OR REPLACE INTO daypay (date, naqd, karta) VALUES (?, ?, ?)', [$d, $naqd, $karta]);
                flash('Kunlik to‘lov taqsimoti saqlandi.');
                $anchor = 'close';
                break;

            case 'prod':
                $t = type_row((int)($_POST['type_id'] ?? 0));
                $kg = fnum($_POST['kg'] ?? '');
                if (!$t) throw new RuntimeException('Shashlik turini tanlang.');
                if ($kg <= 0) throw new RuntimeException('Go‘sht kilosini kiriting.');
                foreach (need_for((int)$t['id'], $kg) as $iid => $qty) {
                    $st = ing_stock((int)$iid);
                    if ($qty > $st + 0.000001) {
                        $ing = ing_row((int)$iid) ?: ['name' => 'Masalliq', 'unit' => 'g'];
                        throw new RuntimeException(($ing['name'] ?? 'Masalliq') . ' yetarli emas: kerak ' . qfmt($qty, (string)$ing['unit']) . ', omborda ' . qfmt($st, (string)$ing['unit']) . '.');
                    }
                }
                $pieces = (int)floor($kg * (float)$t['pieces_per_kg'] + 1e-9);
                $cost = $kg * (meat_price() + recipe_cost_kg((int)$t['id']));
                q('INSERT INTO productions (date, type_id, meat_kg, pieces, cost, created) VALUES (?, ?, ?, ?, ?, ?)', [$d, $t['id'], $kg, $pieces, $cost, now()]);
                flash($t['name'] . ': ' . num($kg) . ' kg go‘shtdan ' . $pieces . ' dona tayyorlandi.');
                $anchor = 'prod';
                break;

            case 'ing_edit':
                $iid = (int)($_POST['id'] ?? 0);
                $cur = ing_row($iid);
                if (!$cur) throw new RuntimeException('Masalliq topilmadi.');
                $name = trim((string)($_POST['name'] ?? ''));
                if ($name === '') throw new RuntimeException('Masalliq nomini kiriting.');
                $unit = isset(UNITS[$_POST['unit'] ?? '']) ? $_POST['unit'] : $cur['unit'];
                $price = max(0, fnum($_POST['price'] ?? '0'));
                if ($unit !== $cur['unit'] && (all('SELECT id FROM purchases WHERE ingredient_id=? LIMIT 1', [$iid]) || all('SELECT ingredient_id FROM recipe WHERE ingredient_id=? LIMIT 1', [$iid]))) {
                    throw new RuntimeException('Birlikni o‘zgartirib bo‘lmaydi: masalliq xarid yoki retseptda ishlatilgan.');
                }
                q('UPDATE ingredients SET name=?, unit=?, price=? WHERE id=?', [$name, $unit, $price, $iid]);
                flash('Masalliq yangilandi: ' . $name . '.');
                $anchor = 'buy';
                break;

            case 'ing_off':
                $iid = (int)($_POST['id'] ?? 0);
                if (!ing_row($iid)) throw new RuntimeException('Masalliq topilmadi.');
                if (all('SELECT ingredient_id FROM recipe WHERE ingredient_id=? LIMIT 1', [$iid])) {
                    throw new RuntimeException('Masalliq retseptda ishlatilgan. Avval retseptdan olib tashlang.');
                }
                q('UPDATE ingredients SET active=0 WHERE id=?', [$iid]);
                flash('Masalliq arxivga olindi.');
                $anchor = 'buy';
                break;

            case 'buy':
                $iid = (int)($_POST['ing'] ?? 0);
                $qty = fnum($_POST['qty'] ?? '');
                $cost = fnum($_POST['cost'] ?? '');
                if (!ing_row($iid)) throw new RuntimeException('Masalliqni tanlang.');
                if ($qty <= 0 || $cost < 0) throw new RuntimeException('Miqdor va summani to‘g‘ri kiriting.');
                q('INSERT INTO purchases (date, ingredient_id, qty, cost) VALUES (?, ?, ?, ?)', [$d, $iid, $qty, $cost]);
                q('UPDATE ingredients SET price=? WHERE id=?', [$cost / $qty, $iid]);
                flash('Xarid saqlandi. Birlik narxi yangilandi.');
                $anchor = 'buy';
                break;

            case 'ing':
                $name = trim((string)($_POST['name'] ?? ''));
                if ($name === '') throw new RuntimeException('Masalliq nomini kiriting.');
                $unit = isset(UNITS[$_POST['unit'] ?? '']) ? $_POST['unit'] : 'g';
                q('INSERT INTO ingredients (name, unit, price) VALUES (?, ?, 0)', [$name, $unit]);
                flash('Masalliq qo‘shildi. Narxi xarid orqali belgilanadi.');
                $anchor = 'buy';
                break;

            case 'exp':
                $title = trim((string)($_POST['title'] ?? ''));
                $amt = fnum($_POST['amount'] ?? '');
                if ($title === '' || $amt <= 0) throw new RuntimeException('Xarajat nomi va summasini kiriting.');
                q('INSERT INTO expenses (date, title, amount, created) VALUES (?, ?, ?, ?)', [$d, $title, $amt, now()]);
                flash('Xarajat saqlandi: ' . money($amt) . '.');
                $anchor = 'exp';
                break;

            case 'type':
                $id = (int)($_POST['id'] ?? 0);
                $name = trim((string)($_POST['name'] ?? ''));
                if ($name === '') throw new RuntimeException('Shashlik nomini kiriting.');
                $emoji = in_array($_POST['emoji'] ?? '', EMOJIS, true) ? $_POST['emoji'] : '🍢';
                $vals = [$name, $emoji, max(0, fnum($_POST['price'] ?? '0')), 1000 / max(1, fnum($_POST['grams'] ?? '100')), max(0, fnum($_POST['pack'] ?? '0'))];
                if ($id > 0) {
                    q('UPDATE types SET name=?, emoji=?, price=?, pieces_per_kg=?, packaging=? WHERE id=?', array_merge($vals, [$id]));
                } else {
                    q('INSERT INTO types (name, emoji, price, pieces_per_kg, packaging) VALUES (?, ?, ?, ?, ?)', $vals);
                }
                flash('Shashlik turi saqlandi.');
                $anchor = 'types';
                break;

            case 'type_on':
                q('UPDATE types SET active=1 WHERE id=?', [(int)($_POST['id'] ?? 0)]);
                flash('Shashlik turi qaytarildi.');
                $anchor = 'types';
                break;

            case 'type_off':
                q('UPDATE types SET active=0 WHERE id=?', [(int)($_POST['id'] ?? 0)]);
                flash('Shashlik turi arxivga olindi.');
                $anchor = 'types';
                break;

            case 'recipe':
                $tid = (int)($_POST['type_id'] ?? 0);
                if (!type_row($tid)) throw new RuntimeException('Shashlik turi topilmadi.');
                db()->beginTransaction();
                q('DELETE FROM recipe WHERE type_id=?', [$tid]);
                $ings = is_array($_POST['ing'] ?? null) ? $_POST['ing'] : [];
                $qtys = is_array($_POST['qty'] ?? null) ? $_POST['qty'] : [];
                foreach ($ings as $i => $iid) {
                    $iid = (int)$iid;
                    $qty = fnum($qtys[$i] ?? '0');
                    if ($iid > 0 && $qty > 0) {
                        q('INSERT OR REPLACE INTO recipe (type_id, ingredient_id, qty) VALUES (?, ?, ?)', [$tid, $iid, $qty]);
                    }
                }
                db()->commit();
                flash('Retsept saqlandi (1 kg go‘sht uchun).');
                $anchor = 'recipe';
                break;

            case 'debt_add':
                $name = trim((string)($_POST['name'] ?? ''));
                $amt = fnum($_POST['amount'] ?? '');
                if ($name === '' || $amt <= 0) throw new RuntimeException('Ism va summani to‘g‘ri kiriting.');
                q('INSERT INTO debts (date, name, amount, paid, created) VALUES (?, ?, ?, 0, ?)', [$d, $name, $amt, now()]);
                flash('Nasiya qo‘shildi: ' . $name . ' — ' . money($amt) . '.');
                $anchor = 'nasiya';
                break;

            case 'debt_paid':
                $did = (int)($_POST['id'] ?? 0);
                $debt = one('SELECT * FROM debts WHERE id=?', [$did]);
                if ($debt) {
                    $rem = (float)$debt['amount'] - (float)val('SELECT COALESCE(SUM(amount),0) FROM debt_payments WHERE debt_id=?', [$did]);
                    if ($rem > 0.5) q('INSERT INTO debt_payments (debt_id, date, method, amount, created) VALUES (?, ?, ?, ?, ?)', [$did, $d, 'qo‘lda', $rem, now()]);
                }
                q('UPDATE debts SET paid=1 WHERE id=?', [$did]);
                flash('Nasiya to‘landi deb belgilandi.');
                $anchor = 'nasiya';
                break;

            case 'debt_del':
                q('DELETE FROM debt_payments WHERE debt_id=?', [(int)($_POST['id'] ?? 0)]);
                q('DELETE FROM debts WHERE id=?', [(int)($_POST['id'] ?? 0)]);
                flash('Nasiya o‘chirildi.');
                $anchor = 'nasiya';
                break;

            case 'del':
                $t = (string)($_POST['t'] ?? '');
                $id = (int)($_POST['id'] ?? 0);
                if (!in_array($t, ['expenses', 'productions', 'purchases'], true)) throw new RuntimeException('Noto‘g‘ri so‘rov.');
                $anchor = ['expenses' => 'exp', 'productions' => 'prod', 'purchases' => 'buy'][$t];
                q("DELETE FROM $t WHERE id=?", [$id]);
                flash('O‘chirildi.');
                break;

            case 'tg':
                $token = trim((string)($_POST['token'] ?? ''));
                if ($token !== '') set_setting('tg_token', $token);
                if (isset($_POST['chat'])) set_setting('tg_chat', trim((string)$_POST['chat']));
                flash('Telegram sozlamalari saqlandi.');
                $anchor = 'sozlamalar';
                break;

            case 'close_day':
                $F = day_figures($d);
                if ((int)$F['out'] === 0) throw new RuntimeException('Avval sotuvga chiqqan shashliklarni kiriting.');
                $file = render_day_png($d, $F);
                q('INSERT OR REPLACE INTO dayclose (date, closed_at, sent) VALUES (?, ?, 0)', [$d, now()]);
                $caption = "🍢 Shashlik · " . date('d.m.Y', strtotime($d)) . "\n"
                    . "Sotildi: " . (int)$F['sold'] . " dona · Tushum: " . money($F['revenue']) . "\n"
                    . "Sof foyda: " . money($F['profit']);
                tg_send_photo($file, $caption);
                q('UPDATE dayclose SET sent=1 WHERE date=?', [$d]);
                flash('Kun yopildi va Telegram kanaliga rasm yuborildi.');
                $anchor = 'close';
                break;

            default:
                throw new RuntimeException('Noma’lum amal.');
        }
    } catch (RuntimeException $e) {
        if (db()->inTransaction()) db()->rollBack();
        flash($e->getMessage(), true);
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        error_log('shashlik: ' . $e->getMessage());
        flash('Xatolik yuz berdi. Qayta urinib ko‘ring.', true);
    }
    redirect($d, $anchor);
}

/** Kun ko'rsatkichlari (sahifa, PNG va Telegram uchun bir xil) */
function day_figures(string $d): array {
    $rep = day_report($d);
    $pay = one('SELECT naqd, karta FROM daypay WHERE date=?', [$d]);
    $naqd = $pay ? (float)$pay['naqd'] : 0.0;
    $karta = $pay ? (float)$pay['karta'] : 0.0;
    $nasiya = max(0, $rep['revenue'] - $naqd - $karta);
    $exp = (float)val('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE date=?', [$d]);
    $buy = (float)val('SELECT COALESCE(SUM(cost),0) FROM purchases WHERE date=?', [$d]);
    $made = (int)val('SELECT COALESCE(SUM(pieces),0) FROM productions WHERE date=?', [$d]);
    $back = (int)array_sum(array_column($rep['rows'], 'left'));
    return $rep + [
        'naqd' => $naqd, 'karta' => $karta, 'nasiya' => $nasiya, 'exp' => $exp, 'buy' => $buy,
        'made' => $made, 'back' => $back, 'pay_set' => (bool)$pay,
        'profit' => $rep['revenue'] - $rep['cost'] - $exp,
        'kassa' => $naqd - $exp - $buy,
    ];
}

function font_path(bool $bold = false): string {
    $c = $bold
        ? ['/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf', __DIR__ . '/data/font-bold.ttf']
        : ['/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf', __DIR__ . '/data/font.ttf'];
    foreach ($c as $f) if (is_file($f)) return $f;
    throw new RuntimeException('PNG uchun shrift topilmadi (data/font.ttf kerak).');
}

/** Kun hisobi PNG rasmi. Fayl yo'lini qaytaradi. */
function render_day_png(string $d, array $F): string {
    if (!function_exists('imagecreatetruecolor')) throw new RuntimeException('Serverda GD kengaytmasi yo‘q.');
    $W = 900; $pad = 48; $rows = $F['rows']; $n = count($rows);
    $tblTop = 386; $rowH = 52; $y0 = 432; $tblEnd = $y0 + $n * $rowH + 58;
    $kvTop = $tblEnd + 30; $kvH = 64 + 8 * 44 + 24;
    $H = $kvTop + $kvH + 40;

    $img = imagecreatetruecolor($W, $H);
    $col = function (string $hex) use ($img): int {
        [$r, $g, $b] = sscanf(ltrim($hex, '#'), '%02x%02x%02x');
        return imagecolorallocate($img, $r, $g, $b);
    };
    $white = $col('#FFFFFF'); $sep = $col('#D1D1D6');
    imagefilledrectangle($img, 0, 0, $W, $H, $col('#F2F2F7'));

    // sarlavha: ko'k gradient (#6AB3F3 → #2B7AD6)
    for ($y = 0; $y < 212; $y++) {
        $t = $y / 212;
        $c = sprintf('#%02X%02X%02X', (int)(0x6A + (0x2B - 0x6A) * $t), (int)(0xB3 + (0x7A - 0xB3) * $t), (int)(0xF3 + (0xD6 - 0xF3) * $t));
        imagefilledrectangle($img, 0, $y, $W, $y, $col($c));
    }
    $T = function (int $x, int $y, float $size, string $hex, string $s, bool $bold = false, string $align = 'L') use ($img, $col): void {
        $f = font_path($bold);
        $b = imagettfbbox($size, 0, $f, $s);
        $w = $b[2] - $b[0];
        if ($align === 'R') $x -= $w; elseif ($align === 'C') $x -= intdiv($w, 2);
        imagettftext($img, $size, 0, $x, $y, $col($hex), $f, $s);
    };
    $card = function (int $x1, int $y1, int $x2, int $y2) use ($img, $white): void {
        imagefilledrectangle($img, $x1, $y1, $x2, $y2, $white);
    };

    $T($pad, 62, 34, '#FFFFFF', 'Shashlik', true);
    $T($pad, 100, 18, '#FFFFFF', date_label($d));
    $T($pad, 146, 17, '#FFFFFF', 'Savdo tushumi');
    $T($pad, 196, 40, '#FFFFFF', money($F['revenue']), true);

    // uchta kartochka: chiqdi, qaytgan, sotildi
    $cw = (int)(($W - 2 * $pad - 2 * 20) / 3);
    $items = [['Sotuvga chiqdi', (int)$F['out'] . ' ta'], ['Qaytgan', (int)$F['back'] . ' ta'], ['Sotildi', (int)$F['sold'] . ' ta']];
    foreach ($items as $i => [$lbl, $val]) {
        $x = $pad + $i * ($cw + 20);
        $card($x, 236, $x + $cw, 356);
        $T($x + 20, 278, 16, '#8E8E93', $lbl);
        $T($x + 20, 334, 30, '#000000', $val, true);
    }

    // shashlik turlari jadvali
    $cX = [420, 530, 636, $W - $pad - 16];
    $T($pad + 16, $tblTop + 30, 15, '#8E8E93', 'Shashlik turi');
    $T($cX[0], $tblTop + 30, 15, '#8E8E93', 'Chiqdi', false, 'R');
    $T($cX[1], $tblTop + 30, 15, '#8E8E93', 'Qaytgan', false, 'R');
    $T($cX[2], $tblTop + 30, 15, '#8E8E93', 'Sotildi', false, 'R');
    $T($cX[3], $tblTop + 30, 15, '#8E8E93', 'Tushum', false, 'R');
    $card($pad, $tblTop + 44, $W - $pad, $tblEnd);
    $y = $y0;
    foreach ($rows as $r) {
        $ty = $y + 34;
        $T($pad + 16, $ty, 19, '#000000', $r['t']['name']);
        $T($cX[0], $ty, 19, '#000000', (string)$r['out'], false, 'R');
        $T($cX[1], $ty, 19, '#000000', (string)$r['left'], false, 'R');
        $T($cX[2], $ty, 19, '#000000', (string)$r['sold'], true, 'R');
        $T($cX[3], $ty, 19, '#000000', num($r['revenue']), false, 'R');
        imageline($img, $pad + 16, $y + $rowH, $W - $pad - 16, $y + $rowH, $sep);
        $y += $rowH;
    }
    $T($pad + 16, $y + 36, 19, '#007AFF', 'Jami', true);
    $T($cX[0], $y + 36, 19, '#007AFF', (string)$F['out'], true, 'R');
    $T($cX[1], $y + 36, 19, '#007AFF', (string)$F['back'], true, 'R');
    $T($cX[2], $y + 36, 19, '#007AFF', (string)$F['sold'], true, 'R');
    $T($cX[3], $y + 36, 19, '#007AFF', num($F['revenue']), true, 'R');

    // moliya kartochkasi
    $card($pad, $kvTop, $W - $pad, $kvTop + $kvH);
    $T($pad + 20, $kvTop + 40, 19, '#000000', 'Moliya', true);
    $kv = [
        ['Naqd', money($F['naqd'])], ['Karta', money($F['karta'])], ['Nasiya', money($F['nasiya'])],
        ['Sotilgan shashlik tannarxi', money($F['cost'])], ['Kunlik xarajat', money($F['exp'])],
        ['Masalliq xaridi', money($F['buy'])], ['Sof foyda', money($F['profit'])],
    ];
    $ky = $kvTop + 60;
    foreach ($kv as [$l, $v]) {
        $bold = ($l === 'Sof foyda');
        $T($pad + 20, $ky + 30, 18, $bold ? '#000000' : '#3C3C43', $l, $bold);
        $T($W - $pad - 20, $ky + 30, 18, $bold ? '#007AFF' : '#000000', $v, true, 'R');
        $ky += 44;
    }
    $T($pad + 20, $ky + 30, 18, '#000000', 'Kassada bo‘lishi kerak', true);
    $T($W - $pad - 20, $ky + 30, 18, '#248A3D', money($F['kassa']), true, 'R');

    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $file = $dir . '/kun-' . $d . '.png';
    imagepng($img, $file);
    imagedestroy($img);
    return $file;
}

/** Telegram kanalga rasm yuborish (sendPhoto) */
function tg_send_photo(string $file, string $caption): void {
    $token = setting('tg_token');
    $chat = setting('tg_chat');
    if ($token === '' || $chat === '') throw new RuntimeException('Telegram sozlanmagan: Sozlamalarda bot tokeni va kanal ID kiriting.');
    if (!function_exists('curl_init')) throw new RuntimeException('Serverda cURL kengaytmasi yo‘q.');
    $ch = curl_init('https://api.telegram.org/bot' . $token . '/sendPhoto');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => ['chat_id' => $chat, 'caption' => $caption, 'photo' => new CURLFile($file, 'image/png', 'kun.png')],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 25,
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    if ($res === false) throw new RuntimeException('Telegram’ga ulanib bo‘lmadi.');
    $j = json_decode((string)$res, true);
    if (empty($j['ok'])) throw new RuntimeException('Telegram xatosi: ' . ($j['description'] ?? 'noma’lum'));
}

/* ---------- sahifalar ---------- */

function css(): string {
    return <<<'CSS'
:root{--bg:#EEF1EE;--card:#FBFCFB;--text:#1C2A21;--sec:#3D4F43;--hint:#66776B;--acc:#1E7B3A;--ok:#2E9E4E;--bad:#E53935;--sep:rgba(30,123,58,.14);--fill:#66776B;--fill-bg:rgba(30,123,58,.08);--tint:rgba(30,123,58,.12);--r:12px;--shadow:none}
@media (prefers-color-scheme:dark){:root:not([data-theme="light"]){--bg:#0F1A14;--card:#1A2A1F;--text:#EAF3EC;--sec:#A9C2B0;--hint:#7F9A87;--acc:#2E9E4E;--ok:#2E9E4E;--bad:#E53935;--sep:rgba(255,255,255,.08);--fill:#7F9A87;--fill-bg:rgba(255,255,255,.07);--tint:rgba(46,158,78,.18)}}
:root[data-theme="dark"]{--bg:#0F1A14;--card:#1A2A1F;--text:#EAF3EC;--sec:#A9C2B0;--hint:#7F9A87;--acc:#2E9E4E;--ok:#2E9E4E;--bad:#E53935;--sep:rgba(255,255,255,.08);--fill:#7F9A87;--fill-bg:rgba(255,255,255,.07);--tint:rgba(46,158,78,.18)}
*{box-sizing:border-box}
html,body{margin:0;background:var(--bg);color:var(--text);font:17px/1.35 -apple-system,BlinkMacSystemFont,"SF Pro Text","Helvetica Neue",Helvetica,Arial,sans-serif;-webkit-font-smoothing:antialiased;-webkit-text-size-adjust:100%}
a{color:var(--acc);text-decoration:none}
.wrap{max-width:520px;margin:0 auto;padding:0 16px 56px}
.top{display:flex;align-items:flex-end;justify-content:space-between;gap:8px;padding:14px 0 8px;position:sticky;top:0;z-index:5;background:color-mix(in srgb,var(--bg) 88%,transparent);-webkit-backdrop-filter:saturate(180%) blur(20px);backdrop-filter:saturate(180%) blur(20px)}
.brand{font-size:28px;font-weight:700;letter-spacing:-.4px;line-height:1.1;white-space:nowrap}
.datef{display:flex;align-items:center;gap:6px}
.datef input[type=date]{font:inherit;font-size:14px;font-weight:600;border:0;background:var(--card);color:var(--acc);border-radius:10px;padding:0 6px;height:34px;width:120px;-webkit-appearance:none;appearance:none}
.navb{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:50%;background:var(--card);color:var(--acc);font-size:22px;font-weight:600;line-height:1}
.flash{border-radius:var(--r);padding:12px 16px;margin:4px 0 14px;background:var(--card);font-weight:500;font-size:15px}
.flash.ok{color:var(--ok)}
.flash.err{color:var(--bad)}
.hero{border-radius:var(--r);padding:18px 16px;background:var(--card);margin-bottom:14px;scroll-margin-top:90px}
.hero .hl{font-size:13px;color:var(--hint);font-weight:500;text-transform:none}
.hero .hv{font-size:34px;font-weight:700;letter-spacing:-.5px;margin:4px 0 2px}
.hero .hs{font-size:14px;color:var(--hint)}
.hero .pays{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-top:14px}
.hero .pay{background:var(--bg);border-radius:10px;padding:9px 10px}
.hero .pay small{display:block;font-size:12px;color:var(--hint)}
.hero .pay b{font-size:15px;font-weight:600}
.hero .grid3{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-top:12px;border-top:.5px solid var(--sep);padding-top:12px}
.hero .grid3 small{display:block;font-size:12px;color:var(--hint)}
.hero .grid3 b{font-size:15px;font-weight:600}
.acts{display:grid;grid-template-columns:repeat(5,1fr);gap:6px;margin:0 0 16px}
.acts a{display:flex;flex-direction:column;align-items:center;gap:6px;font-size:12px;color:var(--text);text-align:center;font-weight:500}
.acts i{display:flex;align-items:center;justify-content:center;width:54px;height:54px;border-radius:14px;background:var(--card);font-size:24px;font-style:normal}
.card{background:var(--card);border-radius:var(--r);padding:16px;margin-bottom:16px;scroll-margin-top:90px}
.card h2{font-size:22px;font-weight:700;margin:0 0 2px;letter-spacing:-.2px}
.card .sub{font-size:14px;color:var(--hint);margin:0 0 14px;line-height:1.35}
.cgrid{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.tcard{background:var(--bg);border-radius:10px;padding:8px 9px;display:flex;flex-direction:column;gap:6px;min-width:0}
.tc-top{display:flex;align-items:center;gap:6px;min-width:0}
.tc-top .ico{width:26px;height:26px;flex:0 0 26px;font-size:14px;border-radius:7px}
.tc-name{font-weight:600;font-size:13px;line-height:1.15;overflow:hidden;text-overflow:ellipsis;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
.sold{display:flex;align-items:baseline;gap:4px;color:var(--hint);font-size:12px}
.sold b{font-size:20px;font-weight:700;color:var(--text);line-height:1;letter-spacing:-.3px}
.sold.big{color:var(--hint)}
.mini2{display:grid;grid-template-columns:1fr 1fr;gap:6px}
.mini2 label{font-size:11px;color:var(--hint)}
.mini2 input{margin-top:2px;text-align:center;font-weight:600;font-size:15px;padding:4px 4px;min-height:34px;border-radius:8px;background:var(--card);border:0}
.tmeta{font-size:11px;color:var(--hint);line-height:1.25;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.row{display:flex;align-items:center;gap:12px;padding:12px 0;border-top:.5px solid var(--sep)}
.row:first-of-type{border-top:0}
.ico{width:40px;height:40px;border-radius:10px;background:var(--tint);display:flex;align-items:center;justify-content:center;font-size:21px;flex:0 0 40px}
.grow{flex:1;min-width:0}
.name{font-weight:500;font-size:17px}
.meta{font-size:13px;color:var(--hint);margin-top:2px}
.right{text-align:right;white-space:nowrap}
.right b{font-size:16px;font-weight:600}
.tag{display:inline-block;font-size:13px;font-weight:600;border-radius:8px;padding:2px 8px;margin-left:4px;background:var(--tint);color:var(--acc)}
.tag.left{background:rgba(52,199,89,.16);color:var(--ok)}
.tag.zero{background:rgba(255,59,48,.14);color:var(--bad)}
.field{display:block;margin:12px 0}
.field span{display:block;font-size:13px;color:var(--hint);margin:0 0 6px 4px}
input,select{width:100%;font:inherit;font-size:17px;color:var(--text);background:var(--fill-bg);border:0;border-radius:10px;padding:11px 12px;min-height:44px;-webkit-appearance:none;appearance:none;outline:none}
input:focus,select:focus{box-shadow:0 0 0 2px var(--acc)}
select{background-image:linear-gradient(45deg,transparent 50%,var(--hint) 50%),linear-gradient(135deg,var(--hint) 50%,transparent 50%);background-position:calc(100% - 18px) 52%,calc(100% - 13px) 52%;background-size:5px 5px;background-repeat:no-repeat;padding-right:32px}
.two{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.tiles{display:grid;grid-template-columns:repeat(5,1fr);gap:8px;margin:8px 0}
.tiles label{position:relative;cursor:pointer}
.tiles input{position:absolute;opacity:0;pointer-events:none}
.tiles label span{display:flex;align-items:center;justify-content:center;min-height:48px;margin:0;border-radius:12px;background:var(--fill-bg);border:2px solid transparent;font-size:22px}
.tiles input:checked+span{border-color:var(--acc);background:var(--tint)}
.btn{display:block;width:100%;border:0;border-radius:12px;background:var(--acc);color:#fff;font:inherit;font-weight:600;font-size:17px;padding:14px;min-height:50px;cursor:pointer;margin-top:14px;-webkit-appearance:none}
.btn:active{opacity:.7}
.btn.ghost{background:var(--tint);color:var(--acc)}
.btn.danger{background:rgba(255,59,48,.14);color:var(--bad)}
.mini{border:0;background:none;color:var(--bad);font:inherit;font-size:14px;padding:6px 0;cursor:pointer}
.empty{font-size:15px;color:var(--hint);padding:10px 0}
.kv{display:flex;justify-content:space-between;gap:10px;padding:11px 0;border-top:.5px solid var(--sep);font-size:16px}
.kv:first-of-type{border-top:0}
.kv.total{font-weight:700}
.kv small{color:var(--hint)}
details.rt{border-top:.5px solid var(--sep);padding:12px 0}
details.rt summary{cursor:pointer;font-weight:500;font-size:17px;list-style:none;display:flex;align-items:center;gap:10px;color:var(--text)}
details.rt summary::-webkit-details-marker{display:none}
details.rt summary::after{content:"›";margin-left:auto;color:var(--hint);font-size:22px;transform:rotate(90deg);line-height:1}
details[open].rt summary::after{transform:rotate(-90deg)}
.rline{display:grid;grid-template-columns:1.6fr 1fr;gap:8px;margin-bottom:8px}
.rline input{text-align:right}
.cc{background:var(--bg);border-radius:12px;padding:9px 11px}
.cc small{display:block;font-size:12px;color:var(--hint)}
.cc b{display:block;font-size:17px;font-weight:700;margin-top:2px}
.used{font-size:13px;color:var(--hint);padding:6px 0 0 52px;width:100%}
.used div{display:flex;justify-content:space-between;padding:3px 0}
.tbl{width:100%;border-collapse:collapse;font-size:16px}
.tbl td{padding:11px 0;border-top:.5px solid var(--sep)}
.tbl td:last-child{text-align:right;white-space:nowrap;font-weight:600}
.tbl tr:first-child td{border-top:0}
.foot{text-align:center;font-size:13px;color:var(--hint);margin:22px 0 0}
.login{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:16px}
.login .card{width:100%;max-width:380px;text-align:center;padding:28px 22px}
.login .big{font-size:52px}
@media (max-width:360px){.acts{gap:4px}.acts i{width:48px;height:48px;font-size:21px}.cgrid{gap:8px}}
.rgrid{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:10px}
.rtile{border-radius:12px;padding:10px 10px;color:#fff;min-height:0;display:flex;flex-direction:column;justify-content:space-between;gap:6px;box-shadow:0 2px 10px rgba(0,0,0,.10);min-width:0}
.rt-top{display:flex;justify-content:space-between;align-items:flex-start;gap:6px}
.rt-ico{font-size:20px;line-height:1;filter:drop-shadow(0 1px 2px rgba(0,0,0,.15))}
.rt-num-w{text-align:right}
.rt-num{font-size:26px;font-weight:700;line-height:1;letter-spacing:-.5px}
.rt-cap{font-size:11px;opacity:.9;margin-top:2px}
.rt-in{display:grid;grid-template-columns:1fr 1fr;gap:4px}
.rt-in label{font-size:10px;font-weight:500;opacity:.92;display:block;min-width:0}
.rt-in input{margin-top:1px;background:#fff;color:#000;text-align:center;font-weight:600;font-size:13px;min-height:26px;padding:2px;border-radius:6px}
.rt-in input::placeholder{color:#8E8E93}
.rt-in input:focus{box-shadow:0 0 0 2px #fff}
.rt-name{font-weight:700;font-size:15px;letter-spacing:-.2px;line-height:1.15;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
.rt-meta{font-size:10px;opacity:.92;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:2px}
.rlist{background:var(--card);border-radius:var(--r);overflow:hidden;margin-bottom:16px}
.lrow{display:flex;align-items:center;gap:12px;padding:12px 16px;color:var(--text);border-top:.5px solid var(--sep)}
.lrow:first-child{border-top:0}
.lico{width:30px;height:30px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:16px;flex:0 0 30px;color:#fff}
.lname{flex:1;font-size:17px;font-weight:500}
.lval{font-size:15px;color:var(--hint);text-align:right}
.lchev{color:var(--hint);font-size:20px;margin-left:2px}
.lbox{border-top:.5px solid var(--sep)}
.lbox>summary{list-style:none;cursor:pointer}
.lbox>summary::-webkit-details-marker{display:none}
.lbox[open] .lchev{transform:rotate(90deg)}
.lbox form{padding:0 16px 14px}
.lbox .field{margin:8px 0}
.sheet{display:none}
.sheet:target{display:block;position:fixed;inset:0;z-index:40;overflow:auto;margin:0;border-radius:0;padding:64px 16px 32px;background:var(--bg);animation:sheetin .22s ease-out}
.sheet-x{display:none}
.sheet:target .sheet-x{display:inline-block;position:fixed;top:12px;right:14px;z-index:41;background:var(--card);color:var(--acc);border-radius:20px;padding:7px 14px;font-weight:600;font-size:15px;box-shadow:0 1px 6px rgba(0,0,0,.12)}
@keyframes sheetin{from{transform:translateY(24px);opacity:0}to{transform:none;opacity:1}}
.debt-add{margin-bottom:4px}
.dtot{font-size:15px;color:var(--hint);margin:16px 0 8px;font-weight:600}
.dlist{background:var(--card);border-radius:var(--r);overflow:hidden;margin-bottom:14px}
.drow{display:flex;align-items:center;gap:8px;padding:12px 14px;border-top:.5px solid var(--sep)}
.drow:first-child{border-top:0}
.drow form{margin:0}
.dinfo{flex:1;min-width:0}
.dname{font-weight:600;font-size:16px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.dmeta{font-size:12px;color:var(--hint)}
.damt{font-weight:700;font-size:16px;white-space:nowrap}
.dbtn{border:0;border-radius:8px;padding:6px 10px;font:inherit;font-size:13px;font-weight:600;background:var(--tint);color:var(--acc);cursor:pointer}
.dbtn.del{background:rgba(229,57,53,.12);color:var(--bad)}
.dpay{width:120px;flex:0 0 120px;text-align:right;font-weight:600;padding:8px 10px;min-height:38px}
[hidden]{display:none!important}
.wrap{padding-bottom:56px}
.tl{display:flex;align-items:center;gap:8px;min-width:0;flex:1 1 auto}
.top{flex-wrap:nowrap;align-items:center;padding:10px 0 8px}
.top .datef{margin-left:0;gap:4px}
.top .brand{font-size:21px;overflow:hidden;text-overflow:ellipsis}
.top .burger{width:36px;height:36px;flex:0 0 36px;border-radius:10px}
.top .datef input[type=date]{width:104px;height:30px;font-size:13px;padding:0 4px}
.top .navb{width:30px;height:30px;font-size:18px;flex:0 0 30px}
.burger{width:40px;height:40px;flex:0 0 40px;border:0;border-radius:12px;background:var(--acc);display:flex;flex-direction:column;justify-content:center;align-items:center;gap:4px;cursor:pointer;padding:0}
.burger i{display:block;width:18px;height:2px;border-radius:2px;background:#fff}
.scrim{position:fixed;inset:0;background:rgba(0,0,0,.4);opacity:0;pointer-events:none;transition:opacity .2s;z-index:40}
.drawer{position:fixed;left:0;top:0;bottom:0;width:272px;max-width:82vw;background:var(--card);color:var(--text);transform:translateX(-100%);transition:transform .25s;z-index:41;padding:22px 14px;display:flex;flex-direction:column;gap:8px}
.drawer .hd{font-size:20px;font-weight:700;padding:4px 8px 12px;border-bottom:1px solid var(--sep, rgba(0,0,0,.1));margin-bottom:6px}
.drawer a{display:flex;align-items:center;gap:12px;height:52px;padding:0 12px;border-radius:12px;color:var(--text);font-size:16px;font-weight:600;text-decoration:none;background:var(--fill-bg)}
.drawer a i{font-style:normal;width:30px;height:30px;border-radius:50%;background:var(--tint);color:var(--acc);display:flex;align-items:center;justify-content:center;flex:0 0 30px}
.drawer a.on{background:var(--acc);color:#fff}
.drawer a.on i{background:rgba(255,255,255,.22);color:#fff}
body.open .scrim{opacity:1;pointer-events:auto}
body.open .drawer{transform:translateX(0);box-shadow:4px 0 18px rgba(0,0,0,.18)}
body.viewer .burger{display:flex!important}
.ic{display:block;flex:0 0 auto}
h2 .ic,.brand .ic,label span .ic{display:inline-block;vertical-align:-4px;margin-right:4px}
.rtile.light{color:var(--text);box-shadow:0 1px 4px rgba(0,0,0,.12)}
.rtile.light .rt-in input{background:var(--fill-bg);color:var(--text)}
.rtile.light .rt-in input::placeholder{color:var(--hint)}
.rtile.light .rt-in input:focus{box-shadow:0 0 0 2px var(--acc)}
.rtile.light .rt-ico{color:var(--acc)}
.rt-ro{display:none;font-size:12px;opacity:.95}
body.viewer .rt-ro{display:block}
body.adm .rt-ro{display:none}
.rt-money{font-size:13px;font-weight:700;white-space:nowrap;margin-top:2px}
body.viewer input,body.viewer select,body.viewer textarea,body.viewer button,body.viewer .btn,body.viewer label.field,body.viewer details,body.viewer .rt-in,body.viewer .adm-only,body.viewer .sheet-x{display:none!important}
body.viewer .flash{display:none}
body.viewer .keep,body.viewer form.keep{display:block!important}
body.viewer button.keep{display:inline-block!important}
.in-tg #closebtn{display:none}
.in-tg .wrap{padding-bottom:96px}
CSS;
}

function flash_html(): string {
    $out = '';
    if (!empty($_SESSION['msg'])) { $out .= '<div class="flash ok">' . h($_SESSION['msg']) . '</div>'; unset($_SESSION['msg']); }
    if (!empty($_SESSION['err'])) { $out .= '<div class="flash err">' . h($_SESSION['err']) . '</div>'; unset($_SESSION['err']); }
    return $out;
}

function render_login(): string {
    $hasToken = setting('tg_token') !== '';
    $hadErr = !empty($_SESSION['err']);
    $hasView = setting('view_hash') !== '';
    ob_start(); ?>
<!doctype html>
<html lang="uz"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="light dark">
<script src="https://telegram.org/js/telegram-web-app.js"></script><title>Shashlik</title><style><?= css() ?></style></head>
<body><div class="login"><div class="card">
  <div class="big"><?= ico('utensils', 44) ?></div>
  <h2>Kirish</h2>
  <p class="sub" id="hint"><?= $hasToken ? 'Adminlar: ilovani Telegram ichidan oching, kirish Telegram ID orqali amalga oshadi.' : 'Birinchi marta: Telegram bot tokenini kiriting. Ilovani Telegram ichidan oching.' ?></p>
  <?= flash_html() ?>
  <?php if (!$hasToken): ?>
  <form method="post" action="index.php" id="tgsetup">
    <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
    <input type="hidden" name="a" value="tg_setup">
    <input type="hidden" name="initData" class="tgdata" value="">
    <input type="password" name="token" placeholder="Bot tokeni" autocomplete="off" required>
    <button class="btn" type="submit">Saqlash va kirish</button>
  </form>
  <?php else: ?>
  <form method="post" action="index.php" id="tglogin">
    <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
    <input type="hidden" name="a" value="tg_login">
    <input type="hidden" name="initData" class="tgdata" value="">
    <button class="btn" type="submit">Telegram orqali kirish</button>
  </form>
  <?php endif; ?>
  <?php if ($hasView): ?>
  <form method="post" action="index.php" style="margin-top:18px">
    <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
    <input type="hidden" name="a" value="login">
    <input type="password" name="pw" placeholder="Ko‘ruvchi paroli" autocomplete="current-password">
    <button class="btn ghost" type="submit">Ko‘rish</button>
  </form>
  <?php endif; ?>
</div></div>
<script>
(function () {
  var tg = window.Telegram && window.Telegram.WebApp;
  if (!tg || !tg.initData) return; // brauzerda Telegram ma’lumoti yo‘q
  if (tg.ready) tg.ready();
  document.querySelectorAll('.tgdata').forEach(function (i) { i.value = tg.initData; });
  var f = document.getElementById('tglogin');
  if (f && !<?= $hadErr ? 'true' : 'false' ?>) f.submit(); // xato bo‘lsa qayta yubormaslik (sikl bo‘lmasin)
  else document.getElementById('hint').textContent = 'Bot tokenini kiriting, so‘ng kirish tugmasini bosing.';
})();
</script>
</body></html>
<?php
    return (string)ob_get_clean();
}

function render_app(string $d): string {
    $types = types_active();
    $ings = ing_list();
    $csrf = h($_SESSION['csrf']);
    $F = day_figures($d);
    extract($F);
    $rep = $F;
    $pay = $F['pay_set'];
    // Nasiya ro‘yxati (ko‘rinishdan oldin hisoblanishi shart)
    $debts = array_values(array_filter(
        all('SELECT d.*, d.amount - COALESCE((SELECT SUM(p.amount) FROM debt_payments p WHERE p.debt_id = d.id), 0) AS remaining FROM debts d WHERE d.paid = 0 ORDER BY d.id DESC'),
        fn($x) => (float)$x['remaining'] > 0.5));
    $debtSum = array_sum(array_map(fn($x) => (float)$x['remaining'], $debts));

    $optHtml = '';
    foreach ($types as $t) $optHtml .= '<option value="' . (int)$t['id'] . '">' . h($t['emoji'] . ' ' . $t['name']) . '</option>';
    $ingOpt = '';
    foreach ($ings as $i) $ingOpt .= '<option value="' . (int)$i['id'] . '">' . h($i['name']) . ' (' . h(UNITS[$i['unit']] ?? $i['unit']) . ')</option>';

    ob_start(); ?>
<!doctype html>
<html lang="uz"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="light dark">
<script src="https://telegram.org/js/telegram-web-app.js"></script><title>Shashlik · <?= h($d) ?></title><style><?= css() ?></style></head>
<body class="<?= is_admin() ? 'adm' : 'viewer' ?>"><div class="wrap">

<header class="top">
  <div class="tl">
    <button class="burger" type="button" aria-label="Menyu" onclick="document.body.classList.toggle('open')"><i></i><i></i><i></i></button>
    <div class="brand"><?= ico('utensils', 26) ?> Shashlik</div>
  </div>
  <form class="datef" method="get" action="index.php">
    <a class="navb" href="?d=<?= h(shift_day($d, -1)) ?>">‹</a>
    <input type="date" name="d" value="<?= h($d) ?>" onchange="this.form.submit()">
    <a class="navb" href="?d=<?= h(shift_day($d, 1)) ?>">›</a>
  </form>
</header>

<?= flash_html() ?>


<!-- 1. Sotuv: chiqdi / qoldi → sotildi avtomatik -->
<div class="view" id="v-sotuv">
<section class="card" id="stock">
  <h2>Shashlik sotuvi</h2>
  <p class="sub">“Ertalab chiqqanini “+ Chiqdi”ga kiriting, kun davomida qo‘shib boring. Kun oxirida qolganini “Qaytgan”ga kiriting. Sotildi va tushum avtomatik chiqadi.</p>
  <?php if (!$types): ?><div class="empty">Shashlik turi yo‘q. Quyida qo‘shing.</div><?php else: ?>
  <form method="post" action="index.php">
    <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="d" value="<?= h($d) ?>">
    <input type="hidden" name="a" value="stock">
    <?php $PAL = [['#2E9E4E','#1E7B3A',0]]; ?>
    <div class="rgrid">
      <?php foreach ($rep['rows'] as $ri => $r): $t = $r['t']; $tid = (int)$t['id'];
        $leftVal = $r['closed'] ? $r['left'] : '';
        $pc = $PAL[$ri % count($PAL)]; ?>
      <div class="rtile" data-out="<?= (int)$r['out'] ?>" data-left="<?= $r['closed'] ? (int)$r['left'] : -1 ?>" data-price="<?= (float)$t['price'] ?>" style="background:linear-gradient(135deg,<?= $pc[0] ?>,<?= $pc[1] ?>)">
        <div class="rt-top">
          <div class="rt-num-w"><div class="rt-num out-v"><?= (int)$r['out'] ?></div><div class="rt-cap">chiqdi jami</div></div>
          <div class="rt-num-w"><div class="rt-num sold-v"><?= (int)$r['sold'] ?></div><div class="rt-cap">sotildi</div></div>
        </div>
        <div class="rt-ro">Chiqdi: <b><?= (int)$r['out'] ?></b> · Qaytgan: <b><?= $r['closed'] ? (int)$r['left'] : '—' ?></b></div>
        <div class="rt-in">
          <label>+ Chiqdi<input name="add[<?= $tid ?>]" inputmode="numeric" placeholder="0"></label>
          <label>Qaytgan<input name="left[<?= $tid ?>]" inputmode="numeric" value="<?= h($leftVal) ?>" placeholder="0"></label>
        </div>
        <div>
          <div class="rt-name"><?= h($t['name']) ?></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="dtot" id="daytot">Jami sotildi: <?= (int)$rep['sold'] ?> ta</div>
    <button class="btn" type="submit">Saqlash</button>
  </form>
  <?php endif; ?>
  <script>
  (function () {
    var tiles = [].slice.call(document.querySelectorAll('.rtile'));
    function fmt(n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' so\u2018m'; }
    function calc() {
      var totS = 0, totM = 0;
      tiles.forEach(function (c) {
        var add = c.querySelector('input[name^="add"]'), lf = c.querySelector('input[name^="left"]');
        var tot = (parseInt(c.dataset.out, 10) || 0) + (parseInt(add.value, 10) || 0);
        var lv = lf.value.trim(), saved = parseInt(c.dataset.left, 10), sold = 0;
        if (lv !== '') sold = Math.max(0, tot - (parseInt(lv, 10) || 0));
        else if (saved >= 0) sold = Math.max(0, tot - saved);
        var money = sold * (parseFloat(c.dataset.price) || 0);
        c.querySelector('.sold-v').textContent = sold;
        c.querySelector('.out-v').textContent = tot;
        totS += sold; totM += money;
      });
      document.getElementById('daytot').textContent = 'Jami sotildi: ' + totS + ' ta';
    }
    tiles.forEach(function (c) { c.querySelectorAll('input').forEach(function (i) { i.addEventListener('input', calc); }); });
    calc();
  })();
  </script>
</section>


</div>
<div class="view" id="v-sozlamalar">
  <section class="card adm-only" id="access">
    <h2><?= ico('x') ?> Kirish</h2>
    <p class="sub">Faqat ro‘yxatdagi Telegram ID lar kira oladi. Ilovani Telegram ichidan ochish kerak.</p>
    <?php $myId = (int)($_SESSION['uid'] ?? 0); ?>
    <div class="lbox" style="border-top:0">
    <?php foreach (admin_ids() as $aid): ?>
      <div class="row">
        <div class="grow"><div class="name"><?= (int)$aid ?><?= $aid === $myId ? ' <span class="tag">siz</span>' : '' ?></div><div class="meta">Telegram ID</div></div>
        <?php if ($aid !== $myId): ?>
        <form method="post" action="index.php">
          <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="d" value="<?= h($d) ?>">
          <input type="hidden" name="a" value="adm_del"><input type="hidden" name="id" value="<?= (int)$aid ?>">
          <button class="dbtn del" type="submit">O‘chirish</button>
        </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    </div>
    <form method="post" action="index.php" style="margin-top:10px">
      <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="d" value="<?= h($d) ?>">
      <input type="hidden" name="a" value="adm_add">
      <label class="field"><span>Yangi Telegram ID</span><input name="tid" inputmode="numeric" placeholder="masalan: 123456789" required></label>
      <button class="btn" type="submit">Qo‘shish</button>
    </form>
    <form method="post" action="index.php" style="margin-top:14px">
      <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="d" value="<?= h($d) ?>">
      <input type="hidden" name="a" value="view_pw">
      <label class="field"><span>Ko‘ruvchi paroli</span><input name="vpw" type="password" autocomplete="new-password" placeholder="<?= setting('view_hash') !== '' ? 'o‘rnatilgan (yangisini yozing)' : 'yo‘q' ?>"></label>
      <p class="sub" style="margin:0 0 8px">Ko‘ruvchi paroli bilan kirgan odam faqat ko‘radi, hech narsa kiritolmaydi. Bo‘sh qoldirsangiz, parol o‘chadi.</p>
      <button class="btn ghost" type="submit">Parolni saqlash</button>
    </form>
    <form method="post" action="index.php" style="margin-top:14px">
      <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="d" value="<?= h($d) ?>">
      <input type="hidden" name="a" value="tg">
      <label class="field"><span>Telegram bot tokeni</span><input name="token" type="password" autocomplete="off" placeholder="<?= setting('tg_token') !== '' ? 'o‘rnatilgan (yangisini yozing)' : 'yo‘q' ?>"></label>
      <button class="btn ghost" type="submit">Tokenni saqlash</button>
    </form>
  </section>
</div>
<div class="view" id="v-tayyor">
<section class="card" id="prod">
  <h2><?= ico('flame') ?> Tayyorlash</h2>
  <p class="sub">Necha kg go‘sht ishlatildi → necha dona chiqdi, masalliq retsept bo‘yicha sarflanadi</p>
  <?php if (!$types): ?><div class="empty">Avval shashlik turini qo‘shing.</div><?php else: ?>
  <form method="post" action="index.php">
    <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="d" value="<?= h($d) ?>">
    <input type="hidden" name="a" value="prod">
    <div class="two">
      <label class="field"><span>Shashlik turi</span><select name="type_id" required><?= $optHtml ?></select></label>
      <label class="field"><span>Go‘sht (kg)</span><input name="kg" inputmode="decimal" placeholder="masalan: 5" required></label>
    </div>
    <button class="btn" type="submit">Tayyorlandi</button>
  </form>
  <?php endif; ?>

  <?php
    $prods = all('SELECT p.*, t.name, t.emoji FROM productions p JOIN types t ON t.id=p.type_id WHERE p.date=? ORDER BY p.id DESC', [$d]);
    if (!$prods): ?><div class="empty" style="margin-top:8px">Bu kunda tayyorlash yo‘q.</div><?php endif;
    foreach ($prods as $p):
      $used = all('SELECT i.name, i.unit, r.qty*? qty FROM recipe r JOIN ingredients i ON i.id=r.ingredient_id WHERE r.type_id=? ORDER BY i.name', [(float)$p['meat_kg'], (int)$p['type_id']]);
  ?>
    <div class="row" style="flex-wrap:wrap">
      <div class="ico"><?= emoji_icon($p['emoji']) ?></div>
      <div class="grow">
        <div class="name"><?= h($p['name']) ?></div>
        <div class="meta"><?= num($p['meat_kg']) ?> kg go‘sht → <b><?= (int)$p['pieces'] ?> dona</b> · xarajat <?= money($p['cost']) ?></div>
      </div>
      <form method="post" action="index.php" onsubmit="return confirm('O‘chirilsinmi?')">
        <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="d" value="<?= h($d) ?>">
        <input type="hidden" name="a" value="del"><input type="hidden" name="t" value="productions"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
        <button class="mini" type="submit">o‘chirish</button>
      </form>
      <?php if ($used): ?>
      <div class="used">
        <?php foreach ($used as $u): ?>
          <div><span><?= h($u['name']) ?></span><span><?= h(qfmt((float)$u['qty'], $u['unit'])) ?></span></div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>

  <?php
    $dayUse = all('SELECT i.name, i.unit, SUM(r.qty*p.meat_kg) qty FROM productions p JOIN recipe r ON r.type_id=p.type_id JOIN ingredients i ON i.id=r.ingredient_id WHERE p.date=? GROUP BY i.id ORDER BY i.name', [$d]);
    if ($dayUse): ?>
  <h2 style="margin-top:14px">Kun bo‘yicha masalliq sarfi</h2>
  <table class="tbl">
    <?php foreach ($dayUse as $u): ?>
      <tr><td><?= h($u['name']) ?></td><td><?= h(qfmt((float)$u['qty'], $u['unit'])) ?></td></tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>
</section>
  <section class="card adm-only" id="types">
    <h2><?= ico('utensils') ?> Shashlik turlari</h2>
    <p class="sub">Sotuv katakchalarida faqat faol turlar ko‘rinadi. Yangi tur qo‘shing yoki arxivdagini qaytaring.</p>
    <div class="dlist">
      <?php foreach (all('SELECT * FROM types ORDER BY active DESC, id') as $t): ?>
      <div class="drow">
        <div class="ico"><?= emoji_icon($t['emoji']) ?></div>
        <div class="dinfo">
          <div class="dname"><?= h($t['name']) ?></div>
          <div class="dmeta"><?= money($t['price']) ?> · 1 dona <?= h(dec(1000 / max(0.1, (float)$t['pieces_per_kg']))) ?> g<?= (int)$t['active'] ? '' : ' · arxivda' ?></div>
        </div>
        <form method="post" action="index.php">
          <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="d" value="<?= h($d) ?>">
          <input type="hidden" name="a" value="<?= (int)$t['active'] ? 'type_off' : 'type_on' ?>"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
          <button class="dbtn<?= (int)$t['active'] ? ' del' : '' ?>" type="submit"><?= (int)$t['active'] ? 'Arxivga' : 'Qaytarish' ?></button>
        </form>
      </div>
      <details class="rt" style="padding:0 14px 12px">
        <summary>Tahrirlash</summary>
        <form method="post" action="index.php">
          <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="d" value="<?= h($d) ?>">
          <input type="hidden" name="a" value="type"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
          <label class="field"><span>Nomi</span><input name="name" required value="<?= h($t['name']) ?>"></label>
          <label class="field"><span>Belgi</span>
            <select name="emoji"><?php foreach (EMOJIS as $e): ?><option value="<?= h($e) ?>"<?= $e === $t['emoji'] ? ' selected' : '' ?>><?= h($e) ?></option><?php endforeach; ?></select>
          </label>
          <div class="two">
            <label class="field"><span>Narxi (so‘m/dona)</span><input name="price" inputmode="decimal" value="<?= h(dec((float)$t['price'], 2)) ?>"></label>
            <label class="field"><span>1 dona (gramm)</span><input name="grams" inputmode="decimal" value="<?= h(dec(1000 / max(0.1, (float)$t['pieces_per_kg']), 1)) ?>"></label>
          </div>
          <label class="field"><span>Qadoq (so‘m/dona)</span><input name="pack" inputmode="decimal" value="<?= h(dec((float)$t['packaging'], 2)) ?>"></label>
          <button class="btn" type="submit">Saqlash</button>
        </form>
      </details>
      <?php endforeach; ?>
    </div>
    <form method="post" action="index.php" class="debt-add">
      <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="d" value="<?= h($d) ?>">
      <input type="hidden" name="a" value="type">
      <label class="field"><span>Nomi</span><input name="name" required placeholder="masalan: Dumba shashlik"></label>
      <label class="field"><span>Belgi</span>
        <select name="emoji"><?php foreach (EMOJIS as $e): ?><option value="<?= h($e) ?>"><?= h($e) ?></option><?php endforeach; ?></select>
      </label>
      <div class="two">
        <label class="field"><span>Narxi (so‘m/dona)</span><input name="price" inputmode="decimal" placeholder="masalan: 18000"></label>
        <label class="field"><span>1 dona (gramm)</span><input name="grams" inputmode="decimal" value="100"></label>
      </div>
      <label class="field"><span>Qadoq (so‘m/dona)</span><input name="pack" inputmode="decimal" value="0"></label>
      <button class="btn" type="submit">Tur qo‘shish</button>
    </form>
  </section>
</div>
<div class="view" id="v-xarajat">
<section class="card" id="exp">
  <h2><?= ico('wallet') ?> Kunlik xarajat</h2>
  <p class="sub">Ko‘mir, gaz, transport, ijara va boshqa xarajatlar</p>
  <form method="post" action="index.php">
    <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="d" value="<?= h($d) ?>">
    <input type="hidden" name="a" value="exp">
    <div class="two">
      <label class="field"><span>Nomi</span><input name="title" placeholder="Ko‘mir" required></label>
      <label class="field"><span>Summa (so‘m)</span><input name="amount" inputmode="decimal" placeholder="0" required></label>
    </div>
    <button class="btn" type="submit">Xarajatni saqlash</button>
  </form>
  <?php
    $exps = all('SELECT * FROM expenses WHERE date=? ORDER BY id DESC', [$d]);
    if (!$exps): ?><div class="empty" style="margin-top:10px">Bu kunda xarajat yo‘q.</div><?php endif;
    foreach ($exps as $x): ?>
    <div class="row">
      <div class="ico"><?= ico('wallet') ?></div>
      <div class="grow"><div class="name"><?= h($x['title']) ?></div></div>
      <div class="right">
        <b><?= money($x['amount']) ?></b>
        <form method="post" action="index.php" onsubmit="return confirm('O‘chirilsinmi?')">
          <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="d" value="<?= h($d) ?>">
          <input type="hidden" name="a" value="del"><input type="hidden" name="t" value="expenses"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
          <button class="mini" type="submit">o‘chirish</button>
        </form>
      </div>
    </div>
  <?php endforeach; ?>
</section>
</div>
<div class="view" id="v-nasiya">
<section class="card" id="nasiya">
  <h2><?= ico('notebook-pen') ?> Nasiya</h2>
  <p class="sub">Qarzdorlar ro‘yxati. Ism va summani kiriting, to‘lagach “To‘landi” ni bosing.</p>
  <form method="post" action="index.php" class="debt-add">
    <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="d" value="<?= h($d) ?>">
    <input type="hidden" name="a" value="debt_add">
    <div class="two">
      <label class="field"><span>Ism</span><input name="name" required placeholder="masalan: Aziz aka"></label>
      <label class="field"><span>Summa (so‘m)</span><input name="amount" inputmode="decimal" required placeholder="masalan: 50000"></label>
    </div>
    <button class="btn" type="submit">Nasiya qo‘shish</button>
  </form>
  <div class="dtot">Qarzdorlar · jami <?= money($debtSum) ?></div>
  <?php if (!$debts): ?><div class="empty">Ochiq nasiya yo‘q.</div><?php else: ?>
  <div class="dlist">
    <?php foreach ($debts as $x): ?>
    <div class="drow">
      <div class="dinfo">
        <div class="dname"><?= h($x['name']) ?></div>
        <div class="dmeta"><?= h(date('d.m.Y', strtotime($x['date']))) ?></div>
      </div>
      <div class="damt"><?= money($x['remaining']) ?></div>
      <form method="post" action="index.php">
        <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="d" value="<?= h($d) ?>">
        <input type="hidden" name="a" value="debt_paid"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
        <button class="dbtn" type="submit">To‘landi</button>
      </form>
      <form method="post" action="index.php" onsubmit="return confirm('O‘chirilsinmi?')">
        <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="d" value="<?= h($d) ?>">
        <input type="hidden" name="a" value="debt_del"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
        <button class="dbtn del" type="submit"><?= ico('x', 14) ?></button>
      </form>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>
</div>
<div class="view" id="v-kunlik">
<section class="card" id="close">
  <h2><?= ico('calendar-check') ?> Kunlik savdoni yopish</h2>
  <p class="sub">Bugungi savdo tushumini naqd va karta bo‘yicha kiriting. Qolgani nasiya bo‘ladi.</p>
  <form method="post" action="index.php">
    <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="d" value="<?= h($d) ?>">
    <input type="hidden" name="a" value="pay">
    <span class="field" style="margin-bottom:0"><span>Tushum: <?= money($rep['revenue']) ?></span></span>
    <div class="two">
      <label class="field"><span><?= ico('banknote', 16) ?> Naqd</span><input name="naqd" inputmode="decimal" value="<?= $pay ? num($naqd) : '' ?>" placeholder="0"></label>
      <label class="field"><span><?= ico('credit-card', 16) ?> Karta</span><input name="karta" inputmode="decimal" value="<?= $pay ? num($karta) : '' ?>" placeholder="0"></label>
    </div>
    <p class="meta" style="margin:0">Nasiya avtomatik: <b><?= money($nasiya) ?></b></p>
    <button class="btn ghost" type="submit">Saqlash</button>
  </form>

</section>
</div>

<?php
  $expSum = (float)val('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE date=?', [$d]);
?>

<!-- Nasiya oynasi -->

<!-- Kunlik savdoni yopish -->


<!-- 2. Tayyorlash -->

<!-- 3. Xarajat -->

<!-- 5. Retsept -->

<script>
(function () {
  var tg = window.Telegram && window.Telegram.WebApp;
  if (!tg || !tg.initData) return; // brauzerda oddiy ishlaydi
  if (tg.ready) tg.ready();
  if (tg.expand) tg.expand();
  var p = tg.themeParams || {}, st = document.documentElement.style;
  function set(k, v) { if (v) st.setProperty(k, v); }
  // ranglar Paynet palitrasida qoladi (Telegram mavzusi qo‘llanmaydi)
  document.body.classList.add('in-tg');
  var form = document.getElementById('closeform'), btn = document.getElementById('closebtn');
  if (form && tg.MainButton) {
    tg.MainButton.setParams({
      text: btn ? btn.textContent.trim() : 'Kunni yopish',
      color: p.button_color, text_color: p.button_text_color, is_visible: true
    });
    tg.MainButton.onClick(function () { form.submit(); });
  }
})();
</script>
<div class="scrim" onclick="document.body.classList.remove('open')"></div>
<aside class="drawer" id="drawer" aria-label="Bo‘limlar">
  <div class="hd">Shashlik<div style="font-size:12px;font-weight:400;opacity:.7;margin-top:2px">Bo‘limlar</div></div>
  <a href="#sotuv" data-t="sotuv"><i><?= ico('utensils', 16) ?></i>Sotuv</a>
  <a href="#tayyor" data-t="tayyor"><i><?= ico('flame', 16) ?></i>Tayyorlash</a>
  <a href="#xarajat" data-t="xarajat"><i><?= ico('wallet', 16) ?></i>Xarajat</a>
  <a href="#nasiya" data-t="nasiya"><i><?= ico('notebook-pen', 16) ?></i>Nasiya</a>
  <a href="#kunlik" data-t="kunlik"><i><?= ico('calendar-check', 16) ?></i>Kunlik yopish</a>
  <a href="#sozlamalar" data-t="sozlamalar" class="adm-only"><i><?= ico('rows', 16) ?></i>Sozlamalar</a>
</aside>
<script>
(function () {
  var map = {sotuv:'sotuv', stock:'sotuv', tayyor:'tayyor', prod:'tayyor', types:'tayyor', sozlamalar:'sozlamalar',
             xarajat:'xarajat', exp:'xarajat', nasiya:'nasiya', kunlik:'kunlik', close:'kunlik'};
  function show() {
    var key = map[(location.hash || '#sotuv').slice(1)] || 'sotuv';
    document.querySelectorAll('.view').forEach(function (v) { v.hidden = v.id !== 'v-' + key; });
    document.querySelectorAll('.drawer a').forEach(function (a) { a.classList.toggle('on', a.dataset.t === key); });
    document.body.classList.remove('open');
    window.scrollTo(0, 0);
  }
  window.addEventListener('hashchange', show);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') document.body.classList.remove('open'); });
  show();
})();
</script>
<form method="post" action="index.php" class="keep" style="text-align:center;margin-top:12px">
  <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="a" value="logout">
  <button class="mini keep" type="submit">Chiqish</button>
</form>
<p class="foot">Shashlik hisob-kitob · ma’lumotlar faqat shu qurilmada</p>
</div></body></html>
<?php
    return (string)ob_get_clean();
}

/* ---------- marshrutlash ---------- */

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    handle_post();
}

$d = valid_date($_GET['d'] ?? '') ?? today();
if (is_logged()) seed_missing_types();
echo is_logged() ? render_app($d) : render_login();
