<?php
declare(strict_types=1);

/* Somsa xona — umumiy sozlamalar, baza va yordamchi funksiyalar. */

date_default_timezone_set('Asia/Tashkent');

const APP_ROOT     = __DIR__ . '/..';
const DATA_DIR     = APP_ROOT . '/data';
const TANDIR_COUNT = 5;      // tandirlar (katak) soni
const DEFAULT_BAKE = 12;     // standart pishish vaqti, daqiqa
const MIN_PASSWORD = 6;      // parol minimal uzunligi

function start_session(): void {
    session_name('somsa');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;

    if (!is_dir(DATA_DIR)) {
        mkdir(DATA_DIR, 0750, true);
        file_put_contents(DATA_DIR . '/.htaccess', "Require all denied\nDeny from all\n");
    }
    $pdo = new PDO('sqlite:' . DATA_DIR . '/somsa.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');
    install_schema($pdo);
    return $pdo;
}

function install_schema(PDO $p): void {
    $p->exec("CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        role TEXT NOT NULL UNIQUE CHECK (role IN ('admin', 'viewer')),
        password_hash TEXT NOT NULL)");
    $p->exec("CREATE TABLE IF NOT EXISTS settings (
        skey TEXT PRIMARY KEY,
        sval TEXT NOT NULL)");
    $p->exec("CREATE TABLE IF NOT EXISTS ingredients (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        unit TEXT NOT NULL DEFAULT 'kg',
        stock REAL NOT NULL DEFAULT 0,
        min_stock REAL NOT NULL DEFAULT 0,
        active INTEGER NOT NULL DEFAULT 1)");
    $p->exec("CREATE TABLE IF NOT EXISTS somsa_types (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        category TEXT NOT NULL CHECK (category IN ('juftli', 'katta')),
        active INTEGER NOT NULL DEFAULT 1)");
    $p->exec("CREATE TABLE IF NOT EXISTS recipes (
        type_id INTEGER NOT NULL REFERENCES somsa_types(id),
        ingredient_id INTEGER NOT NULL REFERENCES ingredients(id),
        qty REAL NOT NULL DEFAULT 0,
        PRIMARY KEY (type_id, ingredient_id))");
    $p->exec("CREATE TABLE IF NOT EXISTS tandirs (
        id INTEGER PRIMARY KEY,
        type_id INTEGER REFERENCES somsa_types(id),
        count INTEGER NOT NULL DEFAULT 0,
        started_at INTEGER,
        bake_min INTEGER NOT NULL DEFAULT 12)");
    $p->exec("CREATE TABLE IF NOT EXISTS production (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        type_id INTEGER NOT NULL REFERENCES somsa_types(id),
        count INTEGER NOT NULL,
        tandir_id INTEGER,
        created_at INTEGER NOT NULL)");
    $p->exec("CREATE INDEX IF NOT EXISTS idx_production_time ON production(created_at)");
    $p->exec("CREATE TABLE IF NOT EXISTS stock_log (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        ingredient_id INTEGER NOT NULL REFERENCES ingredients(id),
        delta REAL NOT NULL,
        note TEXT NOT NULL DEFAULT '',
        source TEXT NOT NULL DEFAULT 'manual',
        created_at INTEGER NOT NULL)");
    $p->exec("CREATE INDEX IF NOT EXISTS idx_stock_log_time ON stock_log(created_at)");

    if (!(int)$p->query('SELECT COUNT(*) FROM ingredients')->fetchColumn()) seed($p);
}

function seed(PDO $p): void {
    $ings = [['Mol go‘shti', 'kg'], ['Qo‘y go‘shti', 'kg'], ['Ot go‘shti', 'kg'], ['Tovuq go‘shti', 'kg'],
             ['Mol yog‘i', 'kg'], ['Qo‘y yog‘i', 'kg'], ['Un', 'kg'], ['Piyoz', 'kg'], ['Kartoshka', 'kg'],
             ['Kokat', 'kg'], ['Qovoq', 'kg'], ['Tuhum', 'dona'], ['Sedana', 'kg'], ['Kunjut', 'kg']];
    $s = $p->prepare('INSERT INTO ingredients(name, unit) VALUES(?, ?)');
    foreach ($ings as $x) $s->execute($x);

    $types = [['Mol go‘shtida jup', 'juftli'], ['Qo‘y go‘shtida jup', 'juftli'], ['Ot go‘shtida jup', 'juftli'],
              ['Tovuq go‘shtida jup', 'juftli'], ['Kokatli jup', 'juftli'], ['Qovoqli jup', 'juftli'],
              ['Mol go‘shtida', 'katta'], ['Qo‘y go‘shtida', 'katta'], ['Ot go‘shtida', 'katta'], ['Tovuq go‘shtida', 'katta']];
    $s = $p->prepare('INSERT INTO somsa_types(name, category) VALUES(?, ?)');
    foreach ($types as $x) $s->execute($x);

    $t = $p->prepare('INSERT INTO tandirs(id, bake_min) VALUES(?, ?)');
    for ($i = 1; $i <= TANDIR_COUNT; $i++) $t->execute([$i, DEFAULT_BAKE]);

    $p->prepare('INSERT INTO settings(skey, sval) VALUES(?, ?)')->execute(['default_bake', (string)DEFAULT_BAKE]);
}

function setting(PDO $p, string $key, string $def = ''): string {
    $s = $p->prepare('SELECT sval FROM settings WHERE skey = ?');
    $s->execute([$key]);
    $v = $s->fetchColumn();
    return $v === false ? $def : (string)$v;
}

function set_setting(PDO $p, string $key, string $val): void {
    $p->prepare('INSERT INTO settings(skey, sval) VALUES(?, ?) ON CONFLICT(skey) DO UPDATE SET sval = excluded.sval')
      ->execute([$key, $val]);
}

/* ============== YORDAMCHILAR ============== */
function json_out(array $d, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fail(string $msg, int $code = 400): void {
    json_out(['ok' => false, 'error' => $msg], $code);
}

function body(): array {
    return json_decode((string)file_get_contents('php://input'), true) ?: [];
}

function fmt(float $x): string {
    $s = rtrim(rtrim(number_format($x, 3, '.', ''), '0'), '.');
    return $s === '' ? '0' : $s;
}

function tx(PDO $p, callable $fn): void {
    $p->beginTransaction();
    try {
        $fn();
        $p->commit();
    } catch (Throwable $e) {
        if ($p->inTransaction()) $p->rollBack();
        throw $e;
    }
}
