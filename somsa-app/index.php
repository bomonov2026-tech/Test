<?php
declare(strict_types=1);

/* Somsa xona — bitta fayl: backend (PHP), frontend (HTML/CSS/JS). */

/* ===== 1. Sozlamalar, baza ===== */
/* Somsa xona — umumiy sozlamalar, baza va yordamchi funksiyalar. */

date_default_timezone_set('Asia/Tashkent');

const DATA_DIR     = __DIR__ . '/data';   // baza shu papkada (ilova ichida)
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

/* ===== 2. API ===== */
/* Somsa xona — API. Rollar: admin (hammasini o‘zgartiradi), viewer (faqat ko‘radi). */

function current_role(): ?string {
    $r = $_SESSION['role'] ?? null;
    return in_array($r, ['admin', 'viewer'], true) ? $r : null;
}

function need_login(): void {
    if (current_role() === null) fail('Avval kiring', 401);
}

function need_admin(): void {
    $r = current_role();
    if ($r === null) fail('Avval kiring', 401);
    if ($r !== 'admin') fail('Faqat admin o‘zgartira oladi', 403);
}

/* Yozish so‘rovlari: POST + maxsus sarlavha (oddiy forma orqali yuborib bo‘lmaydi) */
function need_post(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('Noto‘g‘ri so‘rov', 405);
    if (empty($_SERVER['HTTP_X_SOMSA'])) fail('Ruxsat yo‘q', 403);
}

function needs_setup(PDO $p): bool {
    return (int)$p->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() === 0;
}

function check_password_length(string $pw): void {
    if (!preg_match('/^\d+$/', $pw)) fail('Parol faqat raqamlardan iborat bo‘lsin', 422);
    if (strlen($pw) < MIN_PASSWORD) fail('Parol kamida ' . MIN_PASSWORD . ' ta raqamdan iborat bo‘lsin', 422);
}

/* Admin va kuzatuvchi paroli bir xil bo‘lmasligi kerak */
function password_used_by_other(PDO $p, string $pw, string $role): bool {
    $other = $role === 'admin' ? 'viewer' : 'admin';
    $s = $p->prepare('SELECT password_hash FROM users WHERE role = ?');
    $s->execute([$other]);
    $h = $s->fetchColumn();
    return $h !== false && password_verify($pw, (string)$h);
}

function date_range(): array {
    $from = (string)($_GET['from'] ?? date('Y-m-d'));
    $to = (string)($_GET['to'] ?? date('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))
        fail('Sana formati: YYYY-MM-DD', 422);
    $s = strtotime($from . ' 00:00:00');
    $e = strtotime($to . ' 00:00:00');
    if ($s === false || $e === false || $e < $s) fail('Sana oralig‘i noto‘g‘ri', 422);
    return [$s, $e + 86400];   // [boshlanish, tugash) — tugash kuni kiradi
}

/* ============== HOLAT ============== */
function state(PDO $p): array {
    $ings = array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'unit' => $r['unit'],
        'stock' => (float)$r['stock'], 'min_stock' => (float)$r['min_stock']],
        $p->query('SELECT id, name, unit, stock, min_stock FROM ingredients WHERE active = 1 ORDER BY id')->fetchAll());

    $recs = [];
    foreach ($p->query('SELECT type_id, ingredient_id, qty FROM recipes WHERE qty > 0')->fetchAll() as $r)
        $recs[(int)$r['type_id']][] = ['ingredient_id' => (int)$r['ingredient_id'], 'qty' => (float)$r['qty']];
    $types = array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'category' => $r['category'],
        'recipe' => $recs[(int)$r['id']] ?? []],
        $p->query('SELECT id, name, category FROM somsa_types WHERE active = 1 ORDER BY id')->fetchAll());

    $tandirs = array_map(fn($r) => ['id' => (int)$r['id'],
        'type_id' => $r['type_id'] !== null ? (int)$r['type_id'] : null,
        'type_name' => (string)($r['type_name'] ?? ''), 'count' => (int)$r['count'],
        'started_at' => (int)$r['started_at'], 'bake_min' => (int)$r['bake_min']],
        $p->query('SELECT t.id, t.type_id, t.count, t.started_at, t.bake_min, ty.name AS type_name
                   FROM tandirs t LEFT JOIN somsa_types ty ON ty.id = t.type_id ORDER BY t.id')->fetchAll());

    [$s, $e] = [strtotime('today'), strtotime('tomorrow')];
    $st = $p->prepare('SELECT ty.id, ty.name, ty.category, COALESCE(SUM(pr.count), 0) AS total
                       FROM somsa_types ty
                       LEFT JOIN production pr ON pr.type_id = ty.id AND pr.created_at >= ? AND pr.created_at < ?
                       WHERE ty.active = 1 GROUP BY ty.id ORDER BY ty.id');
    $st->execute([$s, $e]);
    $today = array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'category' => $r['category'],
        'total' => (int)$r['total']], $st->fetchAll());

    $log = array_map(fn($r) => ['delta' => (float)$r['delta'], 'note' => (string)$r['note'],
        'created_at' => (int)$r['created_at'], 'name' => $r['name'], 'unit' => $r['unit']],
        $p->query('SELECT l.delta, l.note, l.created_at, i.name, i.unit FROM stock_log l
                   JOIN ingredients i ON i.id = l.ingredient_id ORDER BY l.id DESC LIMIT 40')->fetchAll());

    return [
        'role' => current_role(),
        'ings' => $ings, 'types' => $types, 'tandirs' => $tandirs, 'today' => $today, 'log' => $log,
        'settings' => [
            'default_bake' => (int)setting($p, 'default_bake', (string)DEFAULT_BAKE),
            'viewer_enabled' => (int)$p->query("SELECT COUNT(*) FROM users WHERE role = 'viewer'")->fetchColumn() > 0,
            'tg_chat_id' => setting($p, 'tg_chat_id', ''),
            'tg_token_set' => tg_token() !== '',
            'tg_last_daily' => setting($p, 'tg_last_daily', ''),
        ],
    ];
}

function report(PDO $p, int $s, int $e): array {
    $st = $p->prepare('SELECT ty.id, ty.name, ty.category, COALESCE(SUM(pr.count), 0) AS total
                       FROM somsa_types ty
                       LEFT JOIN production pr ON pr.type_id = ty.id AND pr.created_at >= ? AND pr.created_at < ?
                       WHERE ty.active = 1 GROUP BY ty.id ORDER BY ty.id');
    $st->execute([$s, $e]);
    $types = array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'category' => $r['category'],
        'total' => (int)$r['total']], $st->fetchAll());

    $use = $p->prepare("SELECT i.name, i.unit, -SUM(l.delta) AS used
                        FROM stock_log l JOIN ingredients i ON i.id = l.ingredient_id
                        WHERE l.source = 'production' AND l.created_at >= ? AND l.created_at < ?
                        GROUP BY i.id ORDER BY i.id");
    $use->execute([$s, $e]);
    $ingredients = array_map(fn($r) => ['name' => $r['name'], 'unit' => $r['unit'], 'used' => (float)$r['used']],
        $use->fetchAll());

    return ['types' => $types, 'total' => array_sum(array_column($types, 'total')), 'ingredients' => $ingredients];
}

function export_csv(PDO $p, int $s, int $e): void {
    $q = $p->prepare('SELECT pr.created_at, pr.tandir_id, ty.name, ty.category, pr.count
                      FROM production pr JOIN somsa_types ty ON ty.id = pr.type_id
                      WHERE pr.created_at >= ? AND pr.created_at < ? ORDER BY pr.created_at');
    $q->execute([$s, $e]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="somsa-' . date('Ymd', $s) . '-' . date('Ymd', $e - 1) . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // Excel uchun UTF-8 BOM
    fputcsv($out, ['Sana', 'Vaqt', 'Tandir', 'Somsa turi', 'Guruh', 'Soni']);
    foreach ($q->fetchAll() as $r) {
        fputcsv($out, [date('Y-m-d', (int)$r['created_at']), date('H:i', (int)$r['created_at']),
            $r['tandir_id'] . '-chi tandir', $r['name'], $r['category'] === 'katta' ? 'Katta' : 'Juftli', $r['count']]);
    }
    fclose($out);
    exit;
}

/* ============== API MARSHRUTLARI ============== */
function handle_api(string $a): void {
    $p = db();

    switch ($a) {
        case 'status':
            json_out(['ok' => true, 'needs_setup' => needs_setup($p), 'role' => current_role()]);

        case 'setup':   // birinchi marta: admin paroli o‘rnatiladi
            need_post();
            if (!needs_setup($p)) fail('Tizim allaqachon sozlangan', 409);
            $pw = (string)(body()['password'] ?? '');
            check_password_length($pw);
            $p->prepare("INSERT INTO users(role, password_hash) VALUES('admin', ?)")
              ->execute([password_hash($pw, PASSWORD_DEFAULT)]);
            session_regenerate_id(true);
            $_SESSION['role'] = 'admin';
            json_out(['ok' => true, 'role' => 'admin']);

        case 'login':
            need_post();
            $pw = (string)(body()['password'] ?? '');
            $role = null;
            foreach ($p->query("SELECT role, password_hash FROM users ORDER BY role = 'admin' DESC")->fetchAll() as $u) {
                if (password_verify($pw, $u['password_hash'])) { $role = $u['role']; break; }
            }
            if ($role === null) { sleep(1); fail('Parol noto‘g‘ri', 401); }
            session_regenerate_id(true);
            $_SESSION['role'] = $role;
            json_out(['ok' => true, 'role' => $role]);

        case 'logout':
            need_post();
            $_SESSION = [];
            session_destroy();
            json_out(['ok' => true]);

        case 'state':
            need_login();
            json_out(['ok' => true] + state($p));

        case 'report':
            need_login();
            [$s, $e] = date_range();
            json_out(['ok' => true] + report($p, $s, $e));

        case 'export':
            need_login();
            [$s, $e] = date_range();
            export_csv($p, $s, $e);
    }

    /* ---- Faqat admin uchun yozish amallari ---- */
    need_post();
    need_admin();
    $b = body();

    switch ($a) {
        case 'ing_save':
            $id = (int)($b['id'] ?? 0);
            $name = mb_substr(trim((string)($b['name'] ?? '')), 0, 100);
            $unit = mb_substr(trim((string)($b['unit'] ?? 'kg')), 0, 10) ?: 'kg';
            $min = max(0.0, (float)($b['min_stock'] ?? 0));
            if ($name === '') fail('Masalliq nomini kiriting', 422);
            if ($id > 0) {
                $p->prepare('UPDATE ingredients SET name = ?, unit = ?, min_stock = ? WHERE id = ?')
                  ->execute([$name, $unit, $min, $id]);
            } else {
                $p->prepare('INSERT INTO ingredients(name, unit, min_stock) VALUES(?, ?, ?)')
                  ->execute([$name, $unit, $min]);
            }
            json_out(['ok' => true]);

        case 'ing_move':   // qo‘lda kirim (+) yoki chiqim (-)
            $id = (int)($b['id'] ?? 0);
            $delta = (float)($b['delta'] ?? 0);
            $note = mb_substr(trim((string)($b['note'] ?? '')), 0, 100);
            if ($delta == 0.0) fail('Miqdorni kiriting', 422);
            tx($p, function () use ($p, $id, $delta, $note) {
                $cur = $p->prepare('SELECT stock FROM ingredients WHERE id = ?');
                $cur->execute([$id]);
                $stock = $cur->fetchColumn();
                if ($stock === false) throw new RuntimeException('Masalliq topilmadi');
                if ((float)$stock + $delta < -1e-9)
                    throw new RuntimeException('Omborda yetarli emas (bor: ' . fmt((float)$stock) . ')');
                $p->prepare('UPDATE ingredients SET stock = stock + ? WHERE id = ?')->execute([$delta, $id]);
                $p->prepare("INSERT INTO stock_log(ingredient_id, delta, note, source, created_at)
                             VALUES(?, ?, ?, 'manual', ?)")->execute([$id, $delta, $note, time()]);
            });
            json_out(['ok' => true]);

        case 'type_save':
            $id = (int)($b['id'] ?? 0);
            $name = mb_substr(trim((string)($b['name'] ?? '')), 0, 100);
            $cat = ($b['category'] ?? '') === 'katta' ? 'katta' : 'juftli';
            if ($name === '') fail('Somsa turi nomini kiriting', 422);
            if ($id > 0) {
                $p->prepare('UPDATE somsa_types SET name = ?, category = ? WHERE id = ?')->execute([$name, $cat, $id]);
            } else {
                $p->prepare('INSERT INTO somsa_types(name, category) VALUES(?, ?)')->execute([$name, $cat]);
                $id = (int)$p->lastInsertId();
            }
            json_out(['ok' => true, 'id' => $id]);

        case 'type_delete':
            $p->prepare('UPDATE somsa_types SET active = 0 WHERE id = ?')->execute([(int)($b['id'] ?? 0)]);
            json_out(['ok' => true]);

        case 'recipe_save':
            $tid = (int)($b['type_id'] ?? 0);
            $chk = $p->prepare('SELECT COUNT(*) FROM somsa_types WHERE id = ?');
            $chk->execute([$tid]);
            if (!(int)$chk->fetchColumn()) fail('Somsa turi topilmadi', 404);
            tx($p, function () use ($p, $tid, $b) {
                $p->prepare('DELETE FROM recipes WHERE type_id = ?')->execute([$tid]);
                $ins = $p->prepare('INSERT INTO recipes(type_id, ingredient_id, qty) VALUES(?, ?, ?)');
                foreach ((array)($b['items'] ?? []) as $it) {
                    if (!is_array($it)) continue;
                    $iid = (int)($it['ingredient_id'] ?? 0);
                    $q = (float)($it['qty'] ?? 0);
                    if ($iid > 0 && $q > 0) $ins->execute([$tid, $iid, $q]);
                }
            });
            json_out(['ok' => true]);

        case 'tandir_place':   // somsa tandirga qo‘yiladi → masalliq ombordan ayriladi
            $tid = (int)($b['tandir_id'] ?? 0);
            $type = (int)($b['type_id'] ?? 0);
            $cnt = (int)($b['count'] ?? 0);
            $bake = (int)($b['bake_min'] ?? DEFAULT_BAKE);
            if ($tid < 1 || $tid > TANDIR_COUNT) fail('Katak topilmadi', 404);
            if ($cnt < 1 || $cnt > 500) fail('Somsa sonini kiriting (1–500)', 422);
            if ($bake < 1 || $bake > 120) fail('Pishish vaqti 1–120 daqiqa bo‘lsin', 422);
            tx($p, function () use ($p, $tid, $type, $cnt, $bake) {
                $t = $p->prepare('SELECT count FROM tandirs WHERE id = ?');
                $t->execute([$tid]);
                $cur = $t->fetch();
                if ($cur === false) throw new RuntimeException('Katak topilmadi');
                if ((int)$cur['count'] > 0) throw new RuntimeException('Bu tandir band');

                $ty = $p->prepare('SELECT id FROM somsa_types WHERE id = ? AND active = 1');
                $ty->execute([$type]);
                if ($ty->fetch() === false) throw new RuntimeException('Somsa turi topilmadi');

                $rs = $p->prepare('SELECT r.ingredient_id, r.qty, i.stock, i.name, i.unit
                                   FROM recipes r JOIN ingredients i ON i.id = r.ingredient_id
                                   WHERE r.type_id = ? AND r.qty > 0');
                $rs->execute([$type]);
                $rows = $rs->fetchAll();
                if (!$rows) throw new RuntimeException('Bu tur uchun retsept kiritilmagan');

                foreach ($rows as $r) {
                    $need = (float)$r['qty'] * $cnt;
                    if ((float)$r['stock'] + 1e-9 < $need)
                        throw new RuntimeException('Yetarli emas: ' . $r['name'] . ' (kerak ' . fmt($need) . ' ' .
                            $r['unit'] . ', bor ' . fmt((float)$r['stock']) . ')');
                }
                $note = $tid . '-chi tandir: ' . $cnt . ' ta somsa';
                foreach ($rows as $r) {
                    $need = (float)$r['qty'] * $cnt;
                    $p->prepare('UPDATE ingredients SET stock = stock - ? WHERE id = ?')
                      ->execute([$need, (int)$r['ingredient_id']]);
                    $p->prepare("INSERT INTO stock_log(ingredient_id, delta, note, source, created_at)
                                 VALUES(?, ?, ?, 'production', ?)")
                      ->execute([(int)$r['ingredient_id'], -$need, $note, time()]);
                }
                $p->prepare('UPDATE tandirs SET type_id = ?, count = ?, started_at = ?, bake_min = ? WHERE id = ?')
                  ->execute([$type, $cnt, time(), $bake, $tid]);
                $p->prepare('INSERT INTO production(type_id, count, tandir_id, created_at) VALUES(?, ?, ?, ?)')
                  ->execute([$type, $cnt, $tid, time()]);
            });
            json_out(['ok' => true]);

        case 'tandir_take':   // pishgan somsa chiqarildi → katak bo‘shaydi
            $p->prepare('UPDATE tandirs SET type_id = NULL, count = 0, started_at = NULL WHERE id = ?')
              ->execute([(int)($b['tandir_id'] ?? 0)]);
            json_out(['ok' => true]);

        case 'tg_setup_bot':   // webhook va menyu tugmasini o‘rnatadi (Web App)
            $url = app_url();
            if (substr($url, 0, 8) !== 'https://') fail('Telegram Web App uchun sayt HTTPS orqali ochilishi kerak', 422);
            tg_call('setWebhook', [
                'url' => $url,
                'secret_token' => tg_webhook_secret(),
                'allowed_updates' => ['message'],
                'drop_pending_updates' => true,
            ]);
            tg_call('setChatMenuButton', [
                'menu_button' => ['type' => 'web_app', 'text' => 'Menyu', 'web_app' => ['url' => $url]],
            ]);
            json_out(['ok' => true, 'url' => $url]);

        case 'tg_report':   // hisobotni hozir guruhga yuborish
            $r = send_daily_report($p, true);
            json_out(['ok' => true, 'result' => $r]);

        case 'settings_save':
            if (array_key_exists('tg_chat_id', $b)) {
                $cid = trim((string)$b['tg_chat_id']);
                if ($cid !== '' && !preg_match('/^-?\d{5,20}$/', $cid)) fail('Guruh ID noto‘g‘ri (masalan: -1001234567890)', 422);
                set_setting($p, 'tg_chat_id', $cid);
            }
            if (isset($b['default_bake'])) {
                $v = (int)$b['default_bake'];
                if ($v < 1 || $v > 120) fail('Pishish vaqti 1–120 daqiqa bo‘lsin', 422);
                set_setting($p, 'default_bake', (string)$v);
            }
            if (!empty($b['admin_password'])) {
                $pw = (string)$b['admin_password'];
                check_password_length($pw);
                if (password_used_by_other($p, $pw, 'admin')) fail('Parol kuzatuvchi paroli bilan bir xil bo‘lmasin', 422);
                $p->prepare("UPDATE users SET password_hash = ? WHERE role = 'admin'")
                  ->execute([password_hash($pw, PASSWORD_DEFAULT)]);
            }
            if (array_key_exists('viewer_password', $b)) {
                $vp = (string)$b['viewer_password'];
                if ($vp === '') {
                    $p->prepare("DELETE FROM users WHERE role = 'viewer'")->execute();   // kuzatuvchi o‘chirildi
                } else {
                    check_password_length($vp);
                    if (password_used_by_other($p, $vp, 'viewer')) fail('Parol admin paroli bilan bir xil bo‘lmasin', 422);
                    $p->prepare("DELETE FROM users WHERE role = 'viewer'")->execute();
                    $p->prepare("INSERT INTO users(role, password_hash) VALUES('viewer', ?)")
                      ->execute([password_hash($vp, PASSWORD_DEFAULT)]);
                }
            }
            json_out(['ok' => true]);
    }

    fail('Noma’lum so‘rov', 404);
}

function run_api(string $a): void {
    try {
        handle_api($a);
    } catch (RuntimeException $e) {
        fail($e->getMessage(), 422);
    } catch (Throwable $e) {
        error_log('somsa: ' . $e->getMessage());
        json_out(['ok' => false, 'error' => 'Server xatosi'], 500);
    }
}

/* ===== 2b. Telegram: kunlik hisobot ===== */
/* Bot tokeni faqat TELEGRAM_BOT_TOKEN muhit o‘zgaruvchisidan olinadi (kodga yozilmaydi). */
function tg_token(): string {
    $t = getenv('TELEGRAM_BOT_TOKEN');
    return $t === false ? '' : trim($t);
}

function tg_send(string $chatId, string $text): void {
    $token = tg_token();
    if ($token === '') throw new RuntimeException('Bot tokeni sozlanmagan (TELEGRAM_BOT_TOKEN)');
    if ($chatId === '') throw new RuntimeException('Guruh ID kiritilmagan');
    if (mb_strlen($text) > 4000) $text = mb_substr($text, 0, 3990) . "\n…";

    $ch = curl_init('https://api.telegram.org/bot' . $token . '/sendMessage');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => ['chat_id' => $chatId, 'text' => $text],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    $j = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($j) || empty($j['ok'])) {
        $why = is_array($j) && isset($j['description']) ? $j['description'] : ($err !== '' ? $err : 'noma’lum xato');
        throw new RuntimeException('Telegram xatosi: ' . $why);
    }
}

function daily_report_text(PDO $p, int $s, int $e, string $day): string {
    $r = report($p, $s, $e);
    $lines = ['📊 Somsa xona — kunlik hisobot', 'Sana: ' . $day, '', 'Jami tayyorlangan: ' . $r['total'] . ' ta'];
    foreach (['juftli' => 'Juftli somsa', 'katta' => 'Katta somsa'] as $cat => $title) {
        $sum = 0;
        foreach ($r['types'] as $t) if ($t['category'] === $cat) $sum += $t['total'];
        $lines[] = '';
        $lines[] = $title . ': ' . $sum . ' ta';
        foreach ($r['types'] as $t) {
            if ($t['category'] === $cat && $t['total'] > 0) $lines[] = '  • ' . $t['name'] . ' — ' . $t['total'] . ' ta';
        }
    }
    $lines[] = '';
    $lines[] = 'Sarflangan masalliqlar:';
    if (!$r['ingredients']) $lines[] = '  — yo‘q';
    foreach ($r['ingredients'] as $i) $lines[] = '  • ' . $i['name'] . ' — ' . fmt($i['used']) . ' ' . $i['unit'];

    $low = $p->query('SELECT name, stock, unit FROM ingredients WHERE active = 1 AND min_stock > 0 AND stock <= min_stock ORDER BY id')->fetchAll();
    if ($low) {
        $lines[] = '';
        $lines[] = '⚠️ Kam qolgan masalliqlar:';
        foreach ($low as $l) $lines[] = '  • ' . $l['name'] . ' — ' . fmt((float)$l['stock']) . ' ' . $l['unit'];
    }
    return implode("\n", $lines);
}

/* Kunlik hisobotni guruhga yuboradi. Bir kunda bir marta (force bo‘lmasa). */
function send_daily_report(PDO $p, bool $force = false): string {
    $day = date('Y-m-d');
    if (!$force && setting($p, 'tg_last_daily', '') === $day) return 'already';
    $chat = setting($p, 'tg_chat_id', '');
    tg_send($chat, daily_report_text($p, strtotime('today'), strtotime('tomorrow'), $day));
    set_setting($p, 'tg_last_daily', $day);
    return 'sent';
}

/* ===== 2c. Telegram Web App bot ===== */
/* Webhook sirrini token asosida hosil qilamiz (alohida sir saqlanmaydi). */
function tg_webhook_secret(): string {
    return hash_hmac('sha256', 'somsa-webhook', tg_token());
}

/* Telegram API chaqiruvi (JSON). Xato bo‘lsa RuntimeException. */
function tg_call(string $method, array $params): array {
    $token = tg_token();
    if ($token === '') throw new RuntimeException('Bot tokeni sozlanmagan (TELEGRAM_BOT_TOKEN)');
    $ch = curl_init('https://api.telegram.org/bot' . $token . '/' . $method);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    $j = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($j) || empty($j['ok'])) {
        $why = is_array($j) && isset($j['description']) ? $j['description'] : ($err !== '' ? $err : 'noma’lum xato');
        throw new RuntimeException('Telegram xatosi: ' . $why);
    }
    return $j;
}

/* Joriy sahifaning to‘liq manzili (so‘rov parametrlarisiz). Web App uchun HTTPS shart. */
function app_url(): string {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $path = strtok($_SERVER['REQUEST_URI'] ?? '/index.php', '?');
    return ($https ? 'https' : 'http') . '://' . $host . $path;
}

/* /start yoki /menu — ilovani ochadigan tugma */
function handle_tg_update(array $u): void {
    $msg = $u['message'] ?? null;
    if (!$msg || !isset($msg['text'])) return;
    $cmd = strtolower(explode('@', explode(' ', trim((string)$msg['text']))[0])[0]);
    if ($cmd !== '/start' && $cmd !== '/menu') return;
    tg_call('sendMessage', [
        'chat_id' => $msg['chat']['id'],
        'text' => 'Assalomu alaykum! Somsa xona paneli.',
        'reply_markup' => ['inline_keyboard' => [[['text' => '🥟 Somsa xonani ochish', 'web_app' => ['url' => app_url()]]]]],
    ]);
}

/* Cron: php /yo‘l/index.php daily-report */
if (PHP_SAPI === 'cli') {
    if (($argv[1] ?? '') !== 'daily-report') {
        fwrite(STDERR, "Foydalanish: php index.php daily-report\n");
        exit(2);
    }
    try {
        echo send_daily_report(db()) . PHP_EOL;
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, $e->getMessage() . PHP_EOL);
        exit(1);
    }
}

/* ===== 3. Ishga tushirish ===== */
/* Somsa xona — kirish nuqtasi. Barcha so‘rovlar shu fayl orqali o‘tadi. */


/* Telegram webhook: Telegram xabarlarini qabul qiladi (sir tokeni bilan tekshiriladi) */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_GET['api'])) {
    $upd = json_decode((string)file_get_contents('php://input'), true);
    if (is_array($upd) && isset($upd['update_id'])) {
        $got = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
        if (tg_token() === '' || !hash_equals(tg_webhook_secret(), $got)) {
            http_response_code(403);
            exit;
        }
        try {
            handle_tg_update($upd);
        } catch (Throwable $e) {
            error_log('somsa tg: ' . $e->getMessage());
        }
        http_response_code(200);
        echo 'OK';
        exit;
    }
}

start_session();

if (isset($_GET['api'])) {
    run_api((string)$_GET['api']);
}

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
?>
<!doctype html>
<html lang="uz">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#1c1917">
<title>Somsa xona</title>
<script src="https://telegram.org/js/telegram-web-app.js"></script>
<style>
:root{
  --brand:#b45309; --brand2:#f59e0b; --ink:#1c1917; --mut:#78716c; --bg:#fafaf9;
  --card:#fff; --line:#e7e5e4; --ok:#15803d; --okbg:#f0fdf4; --red:#dc2626; --redbg:#fef2f2; --r:16px;
}
*{box-sizing:border-box}
html,body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}
button,input,select{font:inherit;color:inherit}
button{cursor:pointer;border:0;background:none;padding:0}
.hidden{display:none!important}
.viewer .admin-only{display:none!important}
.muted{color:var(--mut)}
.err{color:var(--red);font-size:13px;min-height:18px;margin:8px 0 0}
.hint{color:var(--mut);font-size:14px;margin:0 0 14px}

/* ---- tugmalar ---- */
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:11px 16px;border-radius:12px;font-weight:700;font-size:14px}
.btn.primary{background:linear-gradient(120deg,var(--brand),var(--brand2));color:#fff;box-shadow:0 6px 14px rgba(180,83,9,.22)}
.btn.primary.block{display:flex;width:100%;margin-top:6px}
.btn.ghost{background:#fff;border:1px solid var(--line)}
.btn.danger{color:var(--red);background:#fff;border:1px solid #fecaca}
.btn.sm{padding:8px 12px;font-size:13px}
.btn:disabled{opacity:.55}

/* ---- kirish ---- */
.auth{min-height:100vh;display:grid;place-items:center;padding:20px}
.acard{width:100%;max-width:360px;background:#fff;border-radius:22px;padding:28px 22px;box-shadow:0 10px 30px rgba(28,25,23,.1);text-align:center}
.acard .logo{font-size:48px}
.acard h1{margin:6px 0 8px;font-size:22px}
.acard input{width:100%;padding:14px;border:1.5px solid var(--line);border-radius:14px;font-size:16px;margin:0 0 10px;outline:0;background:#fff}
.acard input:focus{border-color:var(--brand2)}

/* ---- tepa ---- */
header.top{position:sticky;top:0;z-index:5;display:flex;justify-content:space-between;align-items:center;gap:10px;padding:12px 16px;background:#1c1917;color:#fff}
.brand{display:flex;align-items:center;gap:8px;font-size:17px}
.brand em{font-style:normal;font-size:11px;background:rgba(255,255,255,.14);padding:3px 8px;border-radius:99px;margin-left:4px}
header .btn.ghost{background:transparent;border-color:rgba(255,255,255,.3);color:#fff}

main{max-width:760px;margin:0 auto;padding:16px 16px 110px}
h2.gh{font-size:13px;margin:22px 0 8px;color:var(--mut);text-transform:uppercase;letter-spacing:.6px}
.toolbar{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px}
.toolbar .grow{flex:1}

/* ---- tandirlar ---- */
.grid5{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px}
.card{background:var(--card);border-radius:var(--r);padding:14px;box-shadow:0 2px 10px rgba(28,25,23,.06);border:2px solid transparent;display:flex;flex-direction:column;gap:6px}
.card h3{margin:0;font-size:16px}
.tandir.empty{border:2px dashed #d6d3d1;background:#fff}
.tandir.busy{border-color:#fcd34d;background:#fffbeb}
.tandir.ready{border-color:var(--ok);background:var(--okbg);animation:blink 1s infinite}
@keyframes blink{50%{box-shadow:0 0 0 6px rgba(21,128,61,.18)}}
.ttype{font-weight:800;font-size:15px;margin-top:4px}
.clock{font-size:30px;font-weight:800;font-variant-numeric:tabular-nums;color:var(--brand);margin:4px 0 2px}
.tandir.ready .clock{color:var(--ok)}
.bar{height:8px;border-radius:99px;background:#e7e5e4;overflow:hidden}
.bar i{display:block;height:100%;width:0;background:linear-gradient(90deg,var(--brand),var(--brand2));transition:width .9s linear}
.tandir .btn{margin-top:6px}

/* ---- ro‘yxatlar ---- */
.list{display:flex;flex-direction:column;gap:8px}
.row{display:flex;align-items:center;gap:10px;background:var(--card);border-radius:14px;padding:12px 14px;box-shadow:0 1px 6px rgba(28,25,23,.05)}
.row.low{border-left:4px solid var(--red)}
.rinfo{flex:1;min-width:0}
.rinfo b{display:block}
.rinfo small{color:var(--mut);font-size:12px}
.rqty{font-weight:800;font-variant-numeric:tabular-nums;white-space:nowrap}
.rqty small{font-weight:400;color:var(--mut)}
.rqty.neg{color:var(--red)}
.rqty.pos{color:var(--ok)}
.badge-low{margin-left:6px;background:#fee2e2;color:#991b1b;font-size:11px;padding:2px 6px;border-radius:99px;font-weight:800}
.ract{display:flex;gap:6px}
.ract button{width:36px;height:36px;border-radius:11px;background:#f5f5f4;font-weight:800;font-size:16px}
.ract .in{background:#dcfce7;color:#166534}
.ract .out{background:#fee2e2;color:#991b1b}

/* ---- statistika / hisobot ---- */
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-bottom:12px}
.stat{background:var(--card);border-radius:var(--r);padding:14px;box-shadow:0 1px 6px rgba(28,25,23,.05)}
.stat small{color:var(--mut);font-size:13px}
.stat b{display:block;font-size:24px;margin-top:2px}
.filters{display:flex;gap:8px;flex-wrap:wrap;align-items:end;background:#fff;padding:12px;border-radius:var(--r);margin-bottom:12px}
.filters label{display:flex;flex-direction:column;font-size:12px;color:var(--mut);font-weight:700;gap:4px}
.filters input{padding:9px 10px;border:1.5px solid var(--line);border-radius:10px;font-size:14px}

/* ---- forma (sheet) ---- */
.overlay{position:fixed;inset:0;background:rgba(28,25,23,.5);display:flex;align-items:flex-end;justify-content:center;z-index:40}
.sheet{position:relative;width:100%;max-width:580px;max-height:92vh;overflow:auto;background:#fff;border-radius:24px 24px 0 0;padding:22px 20px calc(24px + env(safe-area-inset-bottom))}
.sheet h2{margin:0 0 12px;font-size:20px}
.sheet h4{margin:18px 0 8px;font-size:13px;color:var(--mut);text-transform:uppercase;letter-spacing:.5px}
.sheet .x{position:absolute;top:12px;right:12px;width:36px;height:36px;border-radius:50%;background:#f5f5f4}
.field{display:block;margin-bottom:12px}
.field>span{display:block;font-size:13px;font-weight:700;color:#44403c;margin-bottom:5px}
.field input,.field select{width:100%;padding:12px 13px;border:1.5px solid var(--line);border-radius:12px;background:#fff;outline:0;font-size:16px}
.field input:focus,.field select:focus{border-color:var(--brand2)}
.grid2f{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.rrow{display:flex;align-items:center;gap:8px;padding:8px 0;border-bottom:1px solid var(--line)}
.rrow span{flex:1;font-size:14px}
.rrow input{width:110px;padding:9px 10px;border:1.5px solid var(--line);border-radius:10px;font-size:15px;text-align:right}
.rrow em{font-style:normal;color:var(--mut);font-size:13px;width:44px}
.row2{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:16px}
.need{list-style:none;padding:0;margin:0}
.need li{display:flex;align-items:center;gap:8px;padding:7px 0;border-bottom:1px solid var(--line);font-size:14px}
.need li span{flex:1}
.need li small{color:var(--mut)}
.need li.short{color:var(--red)}
.need li.short b::after{content:" ⚠️"}
.sec{margin-top:6px;padding-top:6px;border-top:1px dashed var(--line)}

/* ---- pastki tabs ---- */
nav.tabs{position:fixed;left:0;right:0;bottom:0;display:flex;justify-content:space-around;background:#fff;border-top:1px solid var(--line);padding:6px 4px calc(6px + env(safe-area-inset-bottom));z-index:10}
nav.tabs button{flex:1;display:flex;flex-direction:column;align-items:center;font-size:11px;font-weight:700;color:#a8a29e;padding:4px 0}
nav.tabs i{font-style:normal;font-size:19px;line-height:1.2}
nav.tabs button.on{color:var(--brand)}

.toast{position:fixed;left:50%;bottom:92px;transform:translateX(-50%);background:#1c1917;color:#fff;padding:11px 16px;border-radius:14px;font-size:14px;opacity:0;transition:.25s;pointer-events:none;z-index:60;max-width:90%;text-align:center}
.toast.show{opacity:1}
</style>
</head>
<body>

<section id="auth" class="auth hidden">
  <form id="authForm" class="acard">
    <div class="logo">🥟</div>
    <h1 id="authTitle">Kirish</h1>
    <p id="authHint" class="hint"></p>
    <input id="pw1" class="pin" type="password" inputmode="numeric" pattern="[0-9]*" data-digits placeholder="Parol (raqamlar)" autocomplete="current-password" required>
    <input id="pw2" class="pin hidden" type="password" inputmode="numeric" pattern="[0-9]*" data-digits placeholder="Parolni takrorlang" autocomplete="new-password">
    <button class="btn primary block" type="submit" id="authBtn">Kirish</button>
    <p id="authErr" class="err"></p>
  </form>
</section>

<div id="app" class="hidden">
  <header class="top">
    <div class="brand"><span>🥟</span><b>Somsa xona</b><em id="roleBadge"></em></div>
    <button class="btn ghost sm" data-act="logout">Chiqish</button>
  </header>

  <main id="view"></main>

  <nav class="tabs">
    <button data-tab="tandir"><i>🔥</i>Tandirlar</button>
    <button data-tab="ombor"><i>📦</i>Ombor</button>
    <button data-tab="retsept"><i>📝</i>Retsept</button>
    <button data-tab="hisobot"><i>📊</i>Hisobot</button>
    <button data-tab="sozlama" class="admin-only"><i>⚙️</i>Sozlama</button>
  </nav>
</div>

<div id="overlay" class="overlay hidden"><div id="sheet" class="sheet"></div></div>
<div id="toast" class="toast"></div>

<script>
/* Somsa xona — frontend. Tabiiy JS, freymvorksiz. */
(() => {
  'use strict';

  const CAT = { juftli: 'Juftli somsa', katta: 'Katta somsa' };
  const ORD = ['1-chi', '2-chi', '3-chi', '4-chi', '5-chi', '6-chi', '7-chi', '8-chi', '9-chi', '10-chi'];
  const TABS = ['tandir', 'ombor', 'retsept', 'hisobot', 'sozlama'];

  const S = {
    role: null, tab: 'tandir', st: null, authMode: 'login', timers: false,
    rep: null, from: today(), to: today(),
  };

  /* ---------- yordamchilar ---------- */
  const $ = (s, r = document) => r.querySelector(s);
  const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const num = n => String(Math.round((Number(n) || 0) * 1000) / 1000);
  const ing = id => S.st.ings.find(i => i.id === id);
  const type = id => S.st.types.find(t => t.id === id);
  const tandirName = id => (ORD[id - 1] || id + '-chi') + ' tandir';
  const fmtTime = s => { s = Math.max(0, Math.ceil(s)); return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0'); };
  const fmtDT = ts => new Date(ts * 1000).toLocaleString('uz-UZ', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
  function today() { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
  const isAdmin = () => S.role === 'admin';

  function toast(msg) {
    const t = $('#toast');
    t.textContent = msg; t.classList.add('show');
    clearTimeout(toast._t); toast._t = setTimeout(() => t.classList.remove('show'), 2200);
  }
  async function run(fn) { try { await fn(); } catch (e) { toast(e.message); } }

  function openSheet(html) {
    $('#sheet').innerHTML = '<button class="x" data-act="close" aria-label="Yopish">✕</button>' + html;
    $('#overlay').classList.remove('hidden');
  }
  function closeSheet() { $('#overlay').classList.add('hidden'); $('#sheet').innerHTML = ''; }
  const sheetOpen = () => !$('#overlay').classList.contains('hidden');

  /* ---------- API ---------- */
  async function api(name, { body = null, params = null } = {}) {
    const qs = new URLSearchParams({ api: name, ...(params || {}) });
    const opt = { method: body ? 'POST' : 'GET', headers: { 'X-Somsa': '1', 'Content-Type': 'application/json' }, credentials: 'same-origin' };
    if (body) opt.body = JSON.stringify(body);
    const r = await fetch('index.php?' + qs.toString(), opt);
    let j;
    try { j = await r.json(); }
    catch (e) { throw new Error('Server bilan aloqa xatosi (HTTP ' + r.status + ')'); }
    if (!j.ok) { const err = new Error(j.error || 'Xatolik'); err.status = r.status; throw err; }
    return j;
  }

  /* Parol maydonlari: faqat raqam qabul qilinadi */
  document.addEventListener('input', e => {
    if (e.target.matches && e.target.matches('[data-digits]')) {
      const clean = e.target.value.replace(/\D/g, '');
      if (clean !== e.target.value) e.target.value = clean;
    }
  });

  /* ---------- kirish / sozlash ---------- */
  function showAuth(mode) {
    S.authMode = mode;
    const setup = mode === 'setup';
    $('#authTitle').textContent = setup ? 'Birinchi sozlash' : 'Kirish';
    $('#authHint').textContent = setup
      ? 'Admin paroli o‘rnatilmagan. Admin paroli kamida 6 ta raqam bo‘lsin.'
      : 'Parolni kiriting. Admin — o‘zgartiradi, kuzatuvchi — faqat ko‘radi.';
    $('#pw2').classList.toggle('hidden', !setup);
    $('#pw1').autocomplete = setup ? 'new-password' : 'current-password';
    $('#authBtn').textContent = setup ? 'Saqlash va kirish' : 'Kirish';
    $('#pw1').value = ''; $('#pw2').value = ''; $('#authErr').textContent = '';
    $('#app').classList.add('hidden');
    $('#auth').classList.remove('hidden');
  }

  $('#authForm').addEventListener('submit', async e => {
    e.preventDefault();
    const pw = $('#pw1').value;
    const btn = $('#authBtn');
    btn.disabled = true;
    try {
      if (S.authMode === 'setup') {
        if (pw !== $('#pw2').value) throw new Error('Parollar bir xil emas');
        await api('setup', { body: { password: pw } });
      } else {
        await api('login', { body: { password: pw } });
      }
      await enter();
    } catch (err) {
      $('#authErr').textContent = err.message;
    } finally {
      btn.disabled = false;
    }
  });

  async function enter() {
    const st = await api('state');
    S.role = st.role;
    S.st = st;
    document.body.classList.toggle('viewer', S.role !== 'admin');
    $('#roleBadge').textContent = S.role === 'admin' ? 'Admin' : 'Kuzatuvchi';
    $('#auth').classList.add('hidden');
    $('#app').classList.remove('hidden');
    if (!S.timers) {
      S.timers = true;
      setInterval(tick, 1000);
      setInterval(() => { if (!sheetOpen()) refresh(); }, 15000);   // boshqa qurilmadagi o‘zgarishlar
    }
    if (S.tab === 'hisobot') loadReport(); else render();
  }

  async function refresh() {
    try { S.st = await api('state'); if (S.tab !== 'hisobot') render(); }
    catch (e) { if (e.status === 401) { S.role = null; boot(); } }
  }

  async function boot() {
    const s = await api('status');
    if (s.needs_setup) return showAuth('setup');
    if (!s.role) return showAuth('login');
    await enter();
  }

  $('[data-act="logout"]').addEventListener('click', () => run(async () => {
    await api('logout', { body: {} });
    S.role = null; S.st = null; document.body.classList.remove('viewer');
    location.reload();
  }));

  /* ---------- ko‘rinishlar ---------- */
  function render() {
    if (!S.st) return;
    if (!isAdmin() && S.tab === 'sozlama') S.tab = 'tandir';
    document.querySelectorAll('nav.tabs button').forEach(b => b.classList.toggle('on', b.dataset.tab === S.tab));
    const views = { tandir: tandirView, ombor: omborView, retsept: retseptView, hisobot: hisobotView, sozlama: sozlamaView };
    $('#view').innerHTML = views[S.tab]();
    if (S.tab === 'hisobot') bindReportFilters();
    tick();
  }

  document.querySelector('nav.tabs').addEventListener('click', e => {
    const b = e.target.closest('button[data-tab]');
    if (!b) return;
    S.tab = b.dataset.tab;
    if (S.tab === 'hisobot') return loadReport();
    render();
  });

  /* 1. Tandirlar */
  function tandirView() {
    return '<div class="grid5">' + S.st.tandirs.map(t => {
      if (!t.count) return `<div class="card tandir empty">
          <h3>${esc(tandirName(t.id))}</h3>
          <div class="muted">Bo‘sh</div>
          ${isAdmin() ? `<button class="btn primary sm" data-act="place" data-v="${t.id}">+ Somsa joylash</button>` : ''}
        </div>`;
      const end = t.started_at + t.bake_min * 60;
      return `<div class="card tandir busy" data-start="${t.started_at}" data-end="${end}">
          <h3>${esc(tandirName(t.id))}</h3>
          <div class="ttype">${esc(t.type_name)}</div>
          <div class="muted">${t.count} ta somsa</div>
          <div class="clock">--:--</div>
          <div class="bar"><i></i></div>
          ${isAdmin() ? `<button class="btn ghost sm" data-act="take" data-v="${t.id}">✅ Chiqardi</button>` : ''}
        </div>`;
    }).join('') + '</div>';
  }

  function tick() {
    if (!S.st) return;
    const now = Date.now() / 1000;
    document.querySelectorAll('.tandir.busy').forEach(c => {
      const s = +c.dataset.start, e = +c.dataset.end, rem = e - now;
      c.querySelector('.clock').textContent = rem > 0 ? fmtTime(rem) : 'TAYYOR!';
      c.querySelector('.bar i').style.width = Math.min(100, Math.max(0, (now - s) / (e - s) * 100)) + '%';
      c.classList.toggle('ready', rem <= 0);
    });
  }

  function needHTML(tid, cnt) {
    const t = type(tid);
    if (!t || !(cnt > 0)) return '';
    if (!t.recipe.length) return '<p class="err">Bu tur uchun retsept kiritilmagan</p>';
    return '<ul class="need">' + t.recipe.map(r => {
      const i = ing(r.ingredient_id);
      if (!i) return '';
      const need = r.qty * cnt, short = need > i.stock + 1e-9;
      return `<li class="${short ? 'short' : ''}"><span>${esc(i.name)} <small>(bor: ${num(i.stock)} ${esc(i.unit)})</small></span>
        <b>${num(need)} ${esc(i.unit)}</b></li>`;
    }).join('') + '</ul>';
  }

  function typeOptions(selected) {
    return Object.keys(CAT).map(c => `<optgroup label="${CAT[c]}">` +
      S.st.types.filter(t => t.category === c).map(t =>
        `<option value="${t.id}" ${t.id === selected ? 'selected' : ''}>${esc(t.name)}</option>`).join('') +
      '</optgroup>').join('');
  }

  function openPlace(tid) {
    openSheet(`<h2>${esc(tandirName(tid))}</h2>
      <label class="field"><span>Somsa turi</span><select id="pt">${typeOptions()}</select></label>
      <div class="grid2f">
        <label class="field"><span>Soni (dona)</span><input id="pc" type="number" min="1" inputmode="numeric" value="20"></label>
        <label class="field"><span>Pishish (daqiqa)</span><input id="pb" type="number" min="1" max="120" value="${S.st.settings.default_bake}"></label>
      </div>
      <h4>Ombordan ketadigan masalliqlar</h4>
      <div id="need"></div>
      <div class="row2"><span></span><button class="btn primary" id="go">Joylash</button></div>`);
    const upd = () => { $('#need').innerHTML = needHTML(+$('#pt').value, +$('#pc').value); };
    $('#pt').onchange = upd; $('#pc').oninput = upd; upd();
    $('#go').onclick = () => run(async () => {
      await api('tandir_place', { body: { tandir_id: tid, type_id: +$('#pt').value, count: +$('#pc').value, bake_min: +$('#pb').value } });
      closeSheet(); toast('Joylandi, masalliq ombordan ayirildi');
      await refresh();
    });
  }

  /* 2. Ombor */
  function omborView() {
    return `<div class="toolbar">
        <span class="grow muted">Masalliqlar qoldig‘i</span>
        <button class="btn primary sm admin-only" data-act="ing-new">+ Yangi masalliq</button>
      </div>
      <div class="list">` + S.st.ings.map(i => {
        const low = i.min_stock > 0 && i.stock <= i.min_stock;
        return `<div class="row ${low ? 'low' : ''}">
          <div class="rinfo"><b>${esc(i.name)}</b><small>minimal: ${num(i.min_stock)} ${esc(i.unit)}</small></div>
          <div class="rqty">${num(i.stock)} <small>${esc(i.unit)}</small>${low ? '<span class="badge-low">KAM</span>' : ''}</div>
          <div class="ract admin-only">
            <button class="in" data-act="ing-in" data-v="${i.id}" aria-label="Kirim">+</button>
            <button class="out" data-act="ing-out" data-v="${i.id}" aria-label="Chiqim">−</button>
            <button data-act="ing-edit" data-v="${i.id}" aria-label="Tahrirlash">✏️</button>
          </div></div>`;
      }).join('') + '</div>';
  }

  function openMove(id, sign) {
    const i = ing(id);
    openSheet(`<h2>${sign > 0 ? 'Kirim' : 'Chiqim'}: ${esc(i.name)}</h2>
      <p class="muted">Omborda: ${num(i.stock)} ${esc(i.unit)}</p>
      <label class="field"><span>Miqdor (${esc(i.unit)})</span><input id="mq" type="number" step="any" min="0" inputmode="decimal"></label>
      <label class="field"><span>Izoh</span><input id="mn" maxlength="100" placeholder="masalan: bozordan olindi"></label>
      <button class="btn primary block" id="go">Saqlash</button>`);
    $('#go').onclick = () => run(async () => {
      const q = Math.abs(+$('#mq').value);
      if (!(q > 0)) throw new Error('Miqdorni kiriting');
      await api('ing_move', { body: { id, delta: sign * q, note: $('#mn').value } });
      closeSheet(); await refresh();
    });
  }

  function openIng(id) {
    const i = id ? ing(id) : { name: '', unit: 'kg', min_stock: 0 };
    const units = [...new Set(['kg', 'g', 'dona', 'litr', i.unit])];
    openSheet(`<h2>${id ? 'Masalliqni tahrirlash' : 'Yangi masalliq'}</h2>
      <label class="field"><span>Nomi</span><input id="in" maxlength="100" value="${esc(i.name)}"></label>
      <div class="grid2f">
        <label class="field"><span>O‘lchov birligi</span><select id="iu">${units.map(u => `<option ${u === i.unit ? 'selected' : ''}>${esc(u)}</option>`).join('')}</select></label>
        <label class="field"><span>Minimal qoldiq</span><input id="im" type="number" step="any" min="0" value="${i.min_stock}"></label>
      </div>
      <div class="row2"><span></span><button class="btn primary" id="go">Saqlash</button></div>`);
    $('#go').onclick = () => run(async () => {
      await api('ing_save', { body: { id, name: $('#in').value, unit: $('#iu').value, min_stock: +$('#im').value || 0 } });
      closeSheet(); await refresh();
    });
  }

  /* 3. Retsept */
  function retseptView() {
    return `<div class="toolbar">
        <span class="grow muted">1 ta somsaga ketadigan masalliqlar</span>
        <button class="btn primary sm admin-only" data-act="type-new">+ Yangi tur</button>
      </div>` + Object.keys(CAT).map(c => `<h2 class="gh">${CAT[c]}</h2><div class="list">` +
        S.st.types.filter(t => t.category === c).map(t => `<div class="row">
          <div class="rinfo"><b>${esc(t.name)}</b><small>${t.recipe.length} ta masalliq</small></div>
          <div class="ract admin-only"><button data-act="type-edit" data-v="${t.id}" aria-label="Retsept">✏️</button></div>
        </div>`).join('') + '</div>').join('');
  }

  function openType(id) {
    const t = id ? type(id) : { name: '', category: 'juftli', recipe: [] };
    const q = {};
    t.recipe.forEach(r => { q[r.ingredient_id] = r.qty; });
    const rows = S.st.ings.map(i => `<label class="rrow">
        <span>${esc(i.name)}</span>
        <input type="number" step="any" min="0" inputmode="decimal" data-ing="${i.id}" value="${q[i.id] ?? ''}" placeholder="0">
        <em>${esc(i.unit)}</em></label>`).join('');
    openSheet(`<h2>${id ? 'Somsa turini tahrirlash' : 'Yangi somsa turi'}</h2>
      <label class="field"><span>Nomi</span><input id="tn" maxlength="100" value="${esc(t.name)}"></label>
      <label class="field"><span>Guruh</span><select id="tc">
        <option value="juftli" ${t.category === 'juftli' ? 'selected' : ''}>Juftli somsa</option>
        <option value="katta" ${t.category === 'katta' ? 'selected' : ''}>Katta somsa</option></select></label>
      <h4>Retsept — 1 ta somsa uchun miqdor</h4>
      <div>${rows}</div>
      <div class="row2">${id ? '<button class="btn danger" id="del">O‘chirish</button>' : '<span></span>'}
        <button class="btn primary" id="go">Saqlash</button></div>`);
    $('#go').onclick = () => run(async () => {
      const saved = await api('type_save', { body: { id, name: $('#tn').value, category: $('#tc').value } });
      const items = [...document.querySelectorAll('[data-ing]')].map(el => ({ ingredient_id: +el.dataset.ing, qty: +el.value || 0 }));
      await api('recipe_save', { body: { type_id: saved.id, items } });
      closeSheet(); toast('Saqlandi'); await refresh();
    });
    if (id) $('#del').onclick = () => run(async () => {
      if (!confirm('Bu somsa turini o‘chirasizmi?')) return;
      await api('type_delete', { body: { id } });
      closeSheet(); await refresh();
    });
  }

  /* 4. Hisobot */
  function hisobotView() {
    const r = S.rep;
    const stats = r ? `<div class="stats">
        <div class="stat"><small>Tanlangan davrda tayyorlangan</small><b>${r.total} ta</b></div>
        <div class="stat"><small>Juftli</small><b>${r.types.filter(t => t.category === 'juftli').reduce((s, t) => s + t.total, 0)} ta</b></div>
        <div class="stat"><small>Katta</small><b>${r.types.filter(t => t.category === 'katta').reduce((s, t) => s + t.total, 0)} ta</b></div>
      </div>
      <h2 class="gh">Somsa turlari bo‘yicha</h2>
      <div class="list">${r.types.map(t => `<div class="row">
          <div class="rinfo"><b>${esc(t.name)}</b><small>${CAT[t.category]}</small></div>
          <div class="rqty">${t.total} ta</div></div>`).join('')}</div>
      <h2 class="gh">Sarflangan masalliqlar</h2>
      <div class="list">${r.ingredients.length ? r.ingredients.map(i => `<div class="row">
          <div class="rinfo"><b>${esc(i.name)}</b></div>
          <div class="rqty">${num(i.used)} <small>${esc(i.unit)}</small></div></div>`).join('')
        : '<div class="muted">Bu davrda sarf yo‘q</div>'}</div>` : '<div class="muted">Yuklanmoqda…</div>';

    return `<div class="filters">
        <label>Boshlanish<input type="date" id="rf" value="${S.from}"></label>
        <label>Tugash<input type="date" id="rt" value="${S.to}"></label>
        <button class="btn ghost sm" id="rshow">Ko‘rsatish</button>
        <a class="btn primary sm" id="rcsv" href="index.php?api=export&from=${S.from}&to=${S.to}">⬇ CSV</a>
      </div>` + stats + '<h2 class="gh">Ombor harakatlari (so‘nggi 40)</h2><div class="list">' +
      (S.st.log.length ? S.st.log.map(l => `<div class="row">
          <div class="rinfo"><b>${esc(l.name)}</b><small>${esc(l.note)} · ${fmtDT(l.created_at)}</small></div>
          <div class="rqty ${l.delta < 0 ? 'neg' : 'pos'}">${l.delta > 0 ? '+' : ''}${num(l.delta)} ${esc(l.unit)}</div></div>`).join('')
        : '<div class="muted">Hozircha harakat yo‘q</div>') + '</div>';
  }

  function bindReportFilters() {
    const btn = $('#rshow');
    if (btn) btn.onclick = () => loadReport($('#rf').value, $('#rt').value);
  }

  async function loadReport(from = S.from, to = S.to) {
    S.from = from; S.to = to;
    S.tab = 'hisobot';
    document.querySelectorAll('nav.tabs button').forEach(b => b.classList.toggle('on', b.dataset.tab === 'hisobot'));
    if (!S.rep) $('#view').innerHTML = hisobotView();
    try {
      S.rep = await api('report', { params: { from, to } });
    } catch (e) { return toast(e.message); }
    $('#view').innerHTML = hisobotView();
    bindReportFilters();
    const c = $('#rcsv'); if (c) c.href = `index.php?api=export&from=${from}&to=${to}`;
    // Joriy filtrlar qiymatlarini saqlab qolish
    const rf = $('#rf'), rt = $('#rt');
    if (rf) rf.value = from; if (rt) rt.value = to;
  }

  /* 5. Sozlama (faqat admin) */
  function sozlamaView() {
    const s = S.st.settings;
    return `<h2 class="gh">Umumiy</h2>
      <div class="row" style="margin-bottom:12px">
        <div class="rinfo"><b>Standart pishish vaqti</b><small>daqiqa</small></div>
        <input id="sb" type="number" min="1" max="120" value="${s.default_bake}" style="width:90px;padding:9px;border:1.5px solid var(--line);border-radius:10px;font-size:15px">
        <button class="btn primary sm" id="sbSave">Saqlash</button>
      </div>
      <h2 class="gh">Kirish parollari</h2>
      <div class="card" style="gap:10px">
        <label class="field" style="margin:0"><span>Admin paroli (yangilash)</span>
          <input id="pa" class="pin" type="password" inputmode="numeric" pattern="[0-9]*" data-digits placeholder="Yangi admin paroli (kamida 6 raqam)" autocomplete="new-password"></label>
        <button class="btn primary sm" id="paSave" style="align-self:flex-start">Admin parolini yangilash</button>
        <div class="sec"></div>
        <label class="field" style="margin:0"><span>Kuzatuvchi paroli</span>
          <input id="pv" class="pin" type="password" inputmode="numeric" pattern="[0-9]*" data-digits placeholder="${s.viewer_enabled ? 'Yangi parol (yoki o‘chirish uchun bo‘sh qoldirib saqlang)' : 'Kuzatuvchi paroli (kamida 6 raqam)'}" autocomplete="new-password"></label>
        <div class="muted" style="font-size:13px">Holat: ${s.viewer_enabled ? '✅ yoqilgan (faqat ko‘rish)' : '⛔ o‘chirilgan'}</div>
        <button class="btn primary sm" id="pvSave" style="align-self:flex-start">Kuzatuvchi parolini saqlash</button>
      </div>
      <h2 class="gh">Telegram guruhga kunlik hisobot</h2>
      <div class="card" style="gap:10px">
        <div class="muted" style="font-size:13px">Bot token: ${s.tg_token_set ? '✅ serverda sozlangan' : '⛔ TELEGRAM_BOT_TOKEN muhit o‘zgaruvchisi yo‘q'}</div>
        <label class="field" style="margin:0"><span>Guruh ID</span>
          <input id="tgc" inputmode="text" value="${esc(s.tg_chat_id)}" placeholder="-1001234567890" maxlength="21"></label>
        <div class="row2" style="margin:0">
          <button class="btn primary sm" id="tgSave">Guruh ID ni saqlash</button>
          <button class="btn ghost sm" id="tgSend" ${s.tg_token_set && s.tg_chat_id ? '' : 'disabled'}>📤 Hozir yuborish</button>
        </div>
        <div class="sec"></div>
        <div class="muted" style="font-size:13px">Telegram Web App: bot ichida "🥟 Somsa xonani ochish" tugmasi chiqadi. Sayt HTTPS bo‘lishi shart.</div>
        <button class="btn primary sm" id="tgBot" style="align-self:flex-start" ${s.tg_token_set ? '' : 'disabled'}>🤖 Botni ulash (Web App)</button>
        <div class="muted" style="font-size:13px">Oxirgi yuborilgan: ${esc(s.tg_last_daily || '—')}. Har kuni avtomatik yuborish uchun serverda cron: <code>55 23 * * * php /yo‘l/index.php daily-report</code></div>
      </div>`;
  }

  document.addEventListener('click', e => {
    const t = e.target.closest('[data-act],#sbSave,#paSave,#pvSave,#tgSave,#tgSend,#tgBot');
    if (!t) return;
    if (t.id === 'tgBot') return run(async () => {
      if (!confirm('Bot webhook va menyu tugmasi shu sahifaga ulansinmi?')) return;
      const r = await api('tg_setup_bot', { body: {} });
      toast('Bot ulandi: ' + r.url);
    });
    if (t.id === 'tgSave') return run(async () => {
      await api('settings_save', { body: { tg_chat_id: $('#tgc').value.trim() } });
      toast('Guruh ID saqlandi'); await refresh();
    });
    if (t.id === 'tgSend') return run(async () => {
      if (!confirm('Bugungi hisobot guruhga yuborilsinmi?')) return;
      await api('tg_report', { body: {} });
      toast('Hisobot guruhga yuborildi'); await refresh();
    });
    if (t.id === 'sbSave') return run(async () => {
      await api('settings_save', { body: { default_bake: +$('#sb').value } });
      toast('Saqlandi'); await refresh();
    });
    if (t.id === 'paSave') return run(async () => {
      const v = $('#pa').value;
      if (!v) throw new Error('Yangi parolni kiriting');
      await api('settings_save', { body: { admin_password: v } });
      toast('Admin paroli yangilandi'); $('#pa').value = '';
    });
    if (t.id === 'pvSave') return run(async () => {
      const v = $('#pv').value;
      const off = v === '' && S.st.settings.viewer_enabled;
      if (off && !confirm('Kuzatuvchi kirishi o‘chirilsinmi?')) return;
      await api('settings_save', { body: { viewer_password: v } });
      toast(off ? 'Kuzatuvchi o‘chirildi' : 'Kuzatuvchi paroli saqlandi');
      $('#pv').value = ''; await refresh();
    });
    switch (t.dataset.act) {
      case 'close': return closeSheet();
      case 'place': return openPlace(+t.dataset.v);
      case 'take': return run(async () => {
        if (!confirm('Somsalar chiqarildimi? Katak bo‘shaydi.')) return;
        await api('tandir_take', { body: { tandir_id: +t.dataset.v } });
        await refresh();
      });
      case 'ing-in': return openMove(+t.dataset.v, 1);
      case 'ing-out': return openMove(+t.dataset.v, -1);
      case 'ing-edit': return openIng(+t.dataset.v);
      case 'ing-new': return openIng(0);
      case 'type-edit': return openType(+t.dataset.v);
      case 'type-new': return openType(0);
    }
  });

  /* Telegram ichida ochilganda: tayyor holat va to‘liq ekran */
  if (window.Telegram && Telegram.WebApp) { Telegram.WebApp.ready(); Telegram.WebApp.expand(); }

  boot().catch(e => toast(e.message));
})();
</script>
</body>
</html>
