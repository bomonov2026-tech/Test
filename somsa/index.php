<?php
declare(strict_types=1);

/* ==========================================================================
 *  SOMSA XONA — masalliqlar ombori, somsa turlari va retsept, 5 ta tandir
 *  Talab: PHP 7.4+ (pdo_sqlite). Bitta fayl, bazasi data/somsa.sqlite da.
 *  Kirish: parol bilan. Parolni SOMSA_PASSWORD muhit o‘zgaruvchisi orqali
 *  ham berish mumkin.
 * ========================================================================== */

const SOMSA_PASSWORD = 'somsa2026';   // DARHOL o‘zgartiring
const TANDIR_COUNT   = 5;             // tandirlar (katak) soni
const DEFAULT_BAKE   = 12;            // pishish vaqti, daqiqa (standart)
const DATA_DIR       = __DIR__ . '/data';

date_default_timezone_set('Asia/Tashkent');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
                           'secure' => !empty($_SERVER['HTTPS'])]);
session_start();

/* ============== YORDAMCHILAR ============== */
function pass_value(): string {
  $e = getenv('SOMSA_PASSWORD');
  return ($e !== false && $e !== '') ? $e : SOMSA_PASSWORD;
}
function json_out(array $d, int $code = 200): void {
  http_response_code($code);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}
function fail(string $msg, int $code = 400): void { json_out(['ok' => false, 'error' => $msg], $code); }
function body(): array { return json_decode((string)file_get_contents('php://input'), true) ?: []; }
function fmt(float $x): string { return rtrim(rtrim(number_format($x, 3, '.', ''), '0'), '.') ?: '0'; }
function tx(PDO $p, callable $fn): void {
  $p->beginTransaction();
  try { $fn(); $p->commit(); }
  catch (Throwable $e) { if ($p->inTransaction()) $p->rollBack(); throw $e; }
}

/* ============== BAZA ============== */
function db(): PDO {
  static $pdo = null;
  if ($pdo) return $pdo;
  if (!is_dir(DATA_DIR)) {
    mkdir(DATA_DIR, 0750, true);
    file_put_contents(DATA_DIR . '/.htaccess', "Require all denied\nDeny from all\n");
  }
  $pdo = new PDO('sqlite:' . DATA_DIR . '/somsa.sqlite', null, null,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
  $pdo->exec('PRAGMA foreign_keys = ON');
  $pdo->exec("CREATE TABLE IF NOT EXISTS ingredients (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL,
              unit TEXT NOT NULL DEFAULT 'kg', stock REAL NOT NULL DEFAULT 0, min_stock REAL NOT NULL DEFAULT 0,
              active INTEGER NOT NULL DEFAULT 1)");
  $pdo->exec("CREATE TABLE IF NOT EXISTS somsa_types (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL,
              category TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1)");
  $pdo->exec("CREATE TABLE IF NOT EXISTS recipes (type_id INTEGER NOT NULL REFERENCES somsa_types(id),
              ingredient_id INTEGER NOT NULL REFERENCES ingredients(id), qty REAL NOT NULL DEFAULT 0,
              PRIMARY KEY (type_id, ingredient_id))");
  $pdo->exec("CREATE TABLE IF NOT EXISTS tandirs (id INTEGER PRIMARY KEY, type_id INTEGER,
              count INTEGER NOT NULL DEFAULT 0, started_at INTEGER, bake_min INTEGER NOT NULL DEFAULT 12)");
  $pdo->exec("CREATE TABLE IF NOT EXISTS production (id INTEGER PRIMARY KEY AUTOINCREMENT, type_id INTEGER NOT NULL,
              count INTEGER NOT NULL, tandir_id INTEGER, created_at INTEGER NOT NULL)");
  $pdo->exec("CREATE TABLE IF NOT EXISTS stock_log (id INTEGER PRIMARY KEY AUTOINCREMENT, ingredient_id INTEGER NOT NULL,
              delta REAL NOT NULL, note TEXT, created_at INTEGER NOT NULL)");
  if (!(int)$pdo->query('SELECT COUNT(*) FROM ingredients')->fetchColumn()) seed($pdo);
  return $pdo;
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
}

/* ============== HOLAT (barcha ma'lumot bitta so‘rovda) ============== */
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

  $tandirs = array_map(fn($r) => ['id' => (int)$r['id'], 'type_id' => $r['type_id'] !== null ? (int)$r['type_id'] : null,
      'type_name' => (string)($r['type_name'] ?? ''), 'count' => (int)$r['count'],
      'started_at' => (int)$r['started_at'], 'bake_min' => (int)$r['bake_min']],
    $p->query('SELECT t.id, t.type_id, t.count, t.started_at, t.bake_min, ty.name AS type_name
               FROM tandirs t LEFT JOIN somsa_types ty ON ty.id = t.type_id ORDER BY t.id')->fetchAll());

  $st = $p->prepare('SELECT ty.id, ty.name, ty.category, COALESCE(SUM(pr.count), 0) AS total
                     FROM somsa_types ty LEFT JOIN production pr ON pr.type_id = ty.id AND pr.created_at >= ?
                     WHERE ty.active = 1 GROUP BY ty.id ORDER BY ty.id');
  $st->execute([strtotime('today')]);
  $today = array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'category' => $r['category'],
    'total' => (int)$r['total']], $st->fetchAll());

  $log = array_map(fn($r) => ['delta' => (float)$r['delta'], 'note' => (string)$r['note'],
      'created_at' => (int)$r['created_at'], 'name' => $r['name'], 'unit' => $r['unit']],
    $p->query('SELECT l.delta, l.note, l.created_at, i.name, i.unit FROM stock_log l
               JOIN ingredients i ON i.id = l.ingredient_id ORDER BY l.id DESC LIMIT 40')->fetchAll());

  return ['ings' => $ings, 'types' => $types, 'tandirs' => $tandirs, 'today' => $today, 'log' => $log,
          'defaultBake' => DEFAULT_BAKE];
}

/* ============== API ============== */
function api(string $a): void {
  $p = db();
  $method = $_SERVER['REQUEST_METHOD'];

  if ($a === 'login') {
    if ($method !== 'POST') fail('Noto‘g‘ri so‘rov', 405);
    $b = body();
    if (!hash_equals(pass_value(), (string)($b['password'] ?? ''))) { sleep(1); fail('Parol noto‘g‘ri', 401); }
    session_regenerate_id(true);
    $_SESSION['somsa'] = true;
    json_out(['ok' => true]);
  }
  if ($a === 'logout') { $_SESSION = []; session_destroy(); json_out(['ok' => true]); }

  if (empty($_SESSION['somsa'])) fail('Avval kiring', 401);
  if ($a === 'state') json_out(['ok' => true] + state($p));

  if ($method !== 'POST') fail('Noto‘g‘ri so‘rov', 405);
  if (empty($_SERVER['HTTP_X_SOMSA'])) fail('Ruxsat yo‘q', 403);   // oddiy forma orqali yuborishni to‘sadi
  $b = body();

  switch ($a) {
    case 'ing_save':
      $id = (int)($b['id'] ?? 0);
      $name = mb_substr(trim((string)($b['name'] ?? '')), 0, 100);
      $unit = mb_substr(trim((string)($b['unit'] ?? 'kg')), 0, 10) ?: 'kg';
      $min = max(0.0, (float)($b['min_stock'] ?? 0));
      if ($name === '') fail('Masalliq nomini kiriting', 422);
      if ($id > 0) $p->prepare('UPDATE ingredients SET name = ?, unit = ?, min_stock = ? WHERE id = ?')->execute([$name, $unit, $min, $id]);
      else $p->prepare('INSERT INTO ingredients(name, unit, min_stock) VALUES(?, ?, ?)')->execute([$name, $unit, $min]);
      json_out(['ok' => true]);

    case 'ing_move':   // kirim (+) yoki chiqim (-)
      $id = (int)($b['id'] ?? 0);
      $delta = (float)($b['delta'] ?? 0);
      $note = mb_substr(trim((string)($b['note'] ?? '')), 0, 100);
      if ($delta == 0.0) fail('Miqdorni kiriting', 422);
      tx($p, function () use ($p, $id, $delta, $note) {
        $cur = $p->prepare('SELECT stock FROM ingredients WHERE id = ?');
        $cur->execute([$id]);
        $stock = $cur->fetchColumn();
        if ($stock === false) throw new RuntimeException('Masalliq topilmadi');
        if ((float)$stock + $delta < -1e-9) throw new RuntimeException('Omborda yetarli emas (bor: ' . fmt((float)$stock) . ')');
        $p->prepare('UPDATE ingredients SET stock = stock + ? WHERE id = ?')->execute([$delta, $id]);
        $p->prepare('INSERT INTO stock_log(ingredient_id, delta, note, created_at) VALUES(?, ?, ?, ?)')
          ->execute([$id, $delta, $note, time()]);
      });
      json_out(['ok' => true]);

    case 'type_save':
      $id = (int)($b['id'] ?? 0);
      $name = mb_substr(trim((string)($b['name'] ?? '')), 0, 100);
      $cat = (($b['category'] ?? '') === 'katta') ? 'katta' : 'juftli';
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
      if (!(int)$chk->fetchColumn()) fail('Tur topilmadi', 404);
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

    case 'tandir_place':   // somsa tandirga qo‘yiladi → masalliq omborddan ayriladi
      $tid = (int)($b['tandir_id'] ?? 0);
      $type = (int)($b['type_id'] ?? 0);
      $cnt = (int)($b['count'] ?? 0);
      $bake = (int)($b['bake_min'] ?? DEFAULT_BAKE);
      if ($cnt < 1 || $cnt > 500) fail('Somsa sonini kiriting (1–500)', 422);
      if ($bake < 1 || $bake > 120) fail('Pishish vaqti 1–120 daqiqa bo‘lsin', 422);
      tx($p, function () use ($p, $tid, $type, $cnt, $bake) {
        $t = $p->prepare('SELECT count FROM tandirs WHERE id = ?');
        $t->execute([$tid]);
        $cur = $t->fetch();
        if ($cur === false) throw new RuntimeException('Katak topilmadi');
        if ((int)$cur['count'] > 0) throw new RuntimeException('Bu tandir band');

        $tyStmt = $p->prepare('SELECT id FROM somsa_types WHERE id = ? AND active = 1');
        $tyStmt->execute([$type]);
        if ($tyStmt->fetch() === false) throw new RuntimeException('Somsa turi topilmadi');

        $rs = $p->prepare('SELECT r.ingredient_id, r.qty, i.stock, i.name, i.unit FROM recipes r
                           JOIN ingredients i ON i.id = r.ingredient_id WHERE r.type_id = ? AND r.qty > 0');
        $rs->execute([$type]);
        $rows = $rs->fetchAll();
        if (!$rows) throw new RuntimeException('Bu tur uchun retsept kiritilmagan');

        foreach ($rows as $r) {
          $need = (float)$r['qty'] * $cnt;
          if ((float)$r['stock'] + 1e-9 < $need)
            throw new RuntimeException('Yetarli emas: ' . $r['name'] . ' (kerak ' . fmt($need) . ' ' . $r['unit'] .
                                       ', bor ' . fmt((float)$r['stock']) . ')');
        }
        foreach ($rows as $r) {
          $need = (float)$r['qty'] * $cnt;
          $p->prepare('UPDATE ingredients SET stock = stock - ? WHERE id = ?')->execute([$need, (int)$r['ingredient_id']]);
          $p->prepare('INSERT INTO stock_log(ingredient_id, delta, note, created_at) VALUES(?, ?, ?, ?)')
            ->execute([(int)$r['ingredient_id'], -$need, $tid . '-chi tandir: ' . $cnt . ' ta somsa', time()]);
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
  }
  fail('Noma’lum so‘rov', 404);
}

/* ============== ISHGA TUSHIRISH ============== */
if (isset($_GET['api'])) {
  try { api((string)$_GET['api']); }
  catch (RuntimeException $e) { fail($e->getMessage(), 422); }
  catch (Throwable $e) { json_out(['ok' => false, 'error' => 'Server xatosi'], 500); }
}

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
echo <<<'HTML'
<!doctype html>
<html lang="uz">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no">
<meta name="robots" content="noindex,nofollow">
<title>Somsa xona</title>
<style>
:root{--p:#b45309;--p2:#f59e0b;--ink:#1c1917;--mut:#78716c;--bg:#fafaf9;--card:#fff;--line:#e7e5e4;--ok:#15803d;--red:#dc2626;--r:18px}
*{box-sizing:border-box}
html,body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}
button,input,select{font:inherit;color:inherit}
button{cursor:pointer;border:0;background:none;padding:0}
.hidden{display:none!important}
header{position:sticky;top:0;z-index:5;display:flex;justify-content:space-between;align-items:center;padding:14px 16px;background:#1c1917;color:#fff}
header b{font-size:17px}
main{max-width:720px;margin:0 auto;padding:16px 16px 110px}
h2.gh{font-size:15px;margin:22px 0 8px;color:var(--mut);text-transform:uppercase;letter-spacing:.5px}
.primary{display:inline-block;width:auto;padding:12px 18px;border-radius:14px;background:linear-gradient(120deg,var(--p),var(--p2));color:#fff;font-weight:700;box-shadow:0 6px 14px rgba(180,83,9,.25)}
.primary.block{display:block;width:100%;text-align:center;margin-top:12px}
.primary.sm{padding:9px 14px;font-size:14px}
.ghost{padding:9px 14px;border-radius:12px;background:#fff;border:1px solid var(--line);font-weight:700;font-size:14px}
.ghost.danger{color:var(--red)}
.toolbar{margin-bottom:10px}
.grid5{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px}
.card{background:var(--card);border-radius:var(--r);padding:14px;box-shadow:0 2px 10px rgba(28,25,23,.06);border:2px solid transparent;display:flex;flex-direction:column;gap:6px}
.card h3{margin:0;font-size:16px}
.card .muted{color:var(--mut);font-size:13px}
.tandir.empty{border:2px dashed #d6d3d1;background:#fff}
.tandir.busy{border-color:#fcd34d;background:#fffbeb}
.tandir.ready{border-color:var(--ok);background:#f0fdf4;animation:blink 1s infinite}
@keyframes blink{50%{box-shadow:0 0 0 6px rgba(21,128,61,.2)}}
.ttype{font-weight:800;font-size:15px;margin-top:4px}
.clock{font-size:30px;font-weight:800;font-variant-numeric:tabular-nums;margin:6px 0 2px;color:var(--p)}
.tandir.ready .clock{color:var(--ok)}
.bar{height:8px;border-radius:99px;background:#e7e5e4;overflow:hidden}
.bar i{display:block;height:100%;width:0;background:linear-gradient(90deg,var(--p),var(--p2));transition:width .9s linear}
.tandir .ghost{margin-top:6px}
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
.kam{margin-left:6px;background:#fee2e2;color:#991b1b;font-size:11px;padding:2px 6px;border-radius:99px;font-weight:800}
.ract{display:flex;gap:6px}
.ract button{width:36px;height:36px;border-radius:11px;background:#f5f5f4;font-weight:800;font-size:16px}
.ract button[data-act="ing-in"]{background:#dcfce7;color:#166534}
.ract button[data-act="ing-out"]{background:#fee2e2;color:#991b1b}
.stat{background:var(--card);border-radius:var(--r);padding:16px;margin-bottom:10px}
.stat small{color:var(--mut)}
.stat b{display:block;font-size:26px}
.login{min-height:100vh;display:grid;place-items:center;padding:20px}
.lcard{width:100%;max-width:340px;background:#fff;border-radius:22px;padding:28px 22px;box-shadow:0 10px 30px rgba(28,25,23,.1);text-align:center}
.lcard .logo{font-size:48px}
.lcard h1{margin:6px 0 16px;font-size:22px}
.lcard input{width:100%;padding:14px;border:1.5px solid var(--line);border-radius:14px;font-size:16px;margin-bottom:10px;outline:0}
.err{color:var(--red);font-size:13px;min-height:18px;margin:8px 0 0}
nav.tabs{position:fixed;left:0;right:0;bottom:0;display:grid;grid-template-columns:repeat(4,1fr);background:#fff;border-top:1px solid var(--line);padding:6px 4px calc(6px + env(safe-area-inset-bottom));z-index:10}
nav.tabs button{display:flex;flex-direction:column;align-items:center;font-size:12px;font-weight:700;color:#a8a29e;padding:6px 0}
nav.tabs button.on{color:var(--p)}
.wrap{position:fixed;inset:0;background:rgba(28,25,23,.5);display:flex;align-items:flex-end;justify-content:center;z-index:40}
.sheet{position:relative;width:100%;max-width:560px;max-height:92vh;overflow:auto;background:#fff;border-radius:24px 24px 0 0;padding:22px 20px 28px}
.sheet h2{margin:0 0 12px;font-size:20px}
.sheet h4{margin:18px 0 8px;font-size:14px;color:var(--mut)}
.sheet .x{position:absolute;top:12px;right:12px;width:36px;height:36px;border-radius:50%;background:#f5f5f4;font-size:14px}
.field{display:block;margin-bottom:12px}
.field span{display:block;font-size:13px;font-weight:700;color:#44403c;margin-bottom:5px}
.field input,.field select{width:100%;padding:12px 13px;border:1.5px solid var(--line);border-radius:12px;background:#fff;outline:0;font-size:16px}
.field input:focus,.field select:focus{border-color:var(--p2)}
.grid2f{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.rrow{display:flex;align-items:center;gap:8px;padding:8px 0;border-bottom:1px solid var(--line)}
.rrow span{flex:1;font-size:14px}
.rrow input{width:110px;padding:9px 10px;border:1.5px solid var(--line);border-radius:10px;font-size:15px;text-align:right}
.rrow em{font-style:normal;color:var(--mut);font-size:13px;width:44px}
.row2{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:16px}
.need{list-style:none;padding:0;margin:0 0 4px}
.need li{display:flex;align-items:center;gap:8px;padding:7px 0;border-bottom:1px solid var(--line);font-size:14px}
.need li span{flex:1}
.need li small{color:var(--mut)}
.need li.short{color:var(--red)}
.need li.short b::after{content:" ⚠️"}
.toast{position:fixed;left:50%;bottom:90px;transform:translateX(-50%);background:#1c1917;color:#fff;padding:11px 16px;border-radius:14px;font-size:14px;opacity:0;transition:.25s;pointer-events:none;z-index:60;max-width:90%;text-align:center}
.toast.show{opacity:1}
</style>
</head>
<body>

<div id="login" class="login hidden">
  <form id="lf" class="lcard">
    <div class="logo">🥟</div>
    <h1>Somsa xona</h1>
    <input id="lp" type="password" placeholder="Parol" autocomplete="current-password">
    <button class="primary block" type="submit">Kirish</button>
    <p id="le" class="err"></p>
  </form>
</div>

<div id="app" class="hidden">
  <header><b>🥟 Somsa xona</b><button class="ghost" data-act="logout">Chiqish</button></header>
  <main id="view"></main>
  <nav class="tabs">
    <button data-tab="tandir">🔥<span>Tandirlar</span></button>
    <button data-tab="ombor">📦<span>Ombor</span></button>
    <button data-tab="retsept">📝<span>Retsept</span></button>
    <button data-tab="hisobot">📊<span>Hisobot</span></button>
  </nav>
</div>

<div id="wrap" class="wrap hidden"><div id="sheet" class="sheet"></div></div>
<div id="toast" class="toast"></div>

<script>
const S = { tab: 'tandir', st: null, timer: null };
const CAT = { juftli: 'Juftli somsa', katta: 'Katta somsa' };
const ORD = ['1-chi', '2-chi', '3-chi', '4-chi', '5-chi', '6-chi', '7-chi', '8-chi', '9-chi', '10-chi'];
const $ = s => document.querySelector(s);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const num = n => String(Math.round((Number(n) || 0) * 1000) / 1000);
const ing = id => S.st.ings.find(i => i.id === id);
const fmtTime = s => { s = Math.max(0, Math.ceil(s)); return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0'); };
const fmtDate = ts => new Date(ts * 1000).toLocaleString('uz-UZ', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });

async function api(name, body) {
  const opt = { method: body ? 'POST' : 'GET', headers: { 'Content-Type': 'application/json', 'X-Somsa': '1' } };
  if (body) opt.body = JSON.stringify(body);
  const r = await fetch('?api=' + encodeURIComponent(name), opt);
  let j;
  try { j = await r.json(); } catch (e) { throw new Error('Server xatosi (HTTP ' + r.status + ')'); }
  if (!j.ok) { const err = new Error(j.error || 'Xatolik'); err.status = r.status; throw err; }
  return j;
}
async function run(fn) { try { await fn(); } catch (e) { toast(e.message); } }
function toast(msg) {
  const t = $('#toast'); t.textContent = msg; t.classList.add('show');
  clearTimeout(toast._t); toast._t = setTimeout(() => t.classList.remove('show'), 2200);
}
const sheetOpen = () => !$('#wrap').classList.contains('hidden');
function openSheet(html) { $('#sheet').innerHTML = '<button class="x" data-act="close">✕</button>' + html; $('#wrap').classList.remove('hidden'); }
function closeSheet() { $('#wrap').classList.add('hidden'); $('#sheet').innerHTML = ''; }

/* ---------- Kirish / yuklash ---------- */
function showLogin() { $('#app').classList.add('hidden'); $('#login').classList.remove('hidden'); }
async function load() {
  try { S.st = await api('state'); }
  catch (e) { if (e.status === 401) return showLogin(); return toast(e.message); }
  $('#login').classList.add('hidden'); $('#app').classList.remove('hidden');
  if (!S.timer) {
    S.timer = setInterval(tick, 1000);
    setInterval(() => { if (!sheetOpen()) load(); }, 20000);   // boshqa qurilmadagi o‘zgarishlarni ko‘rsatadi
  }
  render();
}
$('#lf').onsubmit = async e => {
  e.preventDefault();
  try { await api('login', { password: $('#lp').value }); $('#lp').value = ''; $('#le').textContent = ''; load(); }
  catch (err) { $('#le').textContent = err.message; }
};

/* ---------- Ko‘rinishlar ---------- */
function render() {
  document.querySelectorAll('nav.tabs button').forEach(b => b.classList.toggle('on', b.dataset.tab === S.tab));
  $('#view').innerHTML = { tandir: tandirHTML, ombor: ombHTML, retsept: retHTML, hisobot: hisHTML }[S.tab]();
  tick();
}

function tandirHTML() {
  return '<div class="grid5">' + S.st.tandirs.map(t => {
    const n = ORD[t.id - 1] || (t.id + '-chi');
    if (!t.count) return `<div class="card tandir empty">
        <h3>${n} tandir</h3><div class="muted">Bo‘sh</div>
        <button class="primary sm" data-act="place" data-v="${t.id}">+ Somsa joylash</button></div>`;
    const end = t.started_at + t.bake_min * 60;
    return `<div class="card tandir busy" data-start="${t.started_at}" data-end="${end}">
        <h3>${n} tandir</h3>
        <div class="ttype">${esc(t.type_name)}</div>
        <div class="muted">${t.count} ta somsa</div>
        <div class="clock">--:--</div>
        <div class="bar"><i></i></div>
        <button class="ghost" data-act="take" data-v="${t.id}">✅ Chiqardi</button></div>`;
  }).join('') + '</div>';
}

function ombHTML() {
  return `<div class="toolbar"><button class="primary sm" data-act="ing-new">+ Yangi masalliq</button></div>
  <div class="list">` + S.st.ings.map(i => {
    const low = i.min_stock > 0 && i.stock <= i.min_stock;
    return `<div class="row ${low ? 'low' : ''}">
      <div class="rinfo"><b>${esc(i.name)}</b><small>minimal: ${num(i.min_stock)} ${esc(i.unit)}</small></div>
      <div class="rqty">${num(i.stock)} <small>${esc(i.unit)}</small>${low ? '<span class="kam">KAM</span>' : ''}</div>
      <div class="ract">
        <button data-act="ing-in" data-v="${i.id}" aria-label="Kirim">+</button>
        <button data-act="ing-out" data-v="${i.id}" aria-label="Chiqim">−</button>
        <button data-act="ing-edit" data-v="${i.id}" aria-label="Tahrirlash">✏️</button>
      </div></div>`;
  }).join('') + '</div>';
}

function retHTML() {
  return `<div class="toolbar"><button class="primary sm" data-act="type-new">+ Yangi somsa turi</button></div>` +
    ['juftli', 'katta'].map(c => `<h2 class="gh">${CAT[c]}</h2><div class="list">` +
      S.st.types.filter(t => t.category === c).map(t => `<div class="row">
        <div class="rinfo"><b>${esc(t.name)}</b><small>${t.recipe.length} ta masalliq</small></div>
        <div class="ract"><button data-act="type-edit" data-v="${t.id}" aria-label="Retsept">✏️</button></div></div>`).join('') +
      '</div>').join('');
}

function hisHTML() {
  const total = S.st.today.reduce((s, x) => s + x.total, 0);
  return `<div class="stat"><small>Bugun tayyorlangan somsa</small><b>${total} ta</b></div>
  <div class="list">` + S.st.today.map(x => `<div class="row">
      <div class="rinfo"><b>${esc(x.name)}</b><small>${CAT[x.category] || ''}</small></div>
      <div class="rqty">${x.total} ta</div></div>`).join('') + `</div>
  <h2 class="gh">Ombor harakatlari</h2><div class="list">` +
  (S.st.log.length ? S.st.log.map(l => `<div class="row">
      <div class="rinfo"><b>${esc(l.name)}</b><small>${esc(l.note)} · ${fmtDate(l.created_at)}</small></div>
      <div class="rqty ${l.delta < 0 ? 'neg' : 'pos'}">${l.delta > 0 ? '+' : ''}${num(l.delta)} ${esc(l.unit)}</div></div>`).join('')
    : '<div class="muted">Hozircha harakat yo‘q</div>') + '</div>';
}

/* ---------- Taymer (sahifani qayta chizmasdan) ---------- */
function tick() {
  const now = Date.now() / 1000;
  document.querySelectorAll('.tandir.busy').forEach(c => {
    const s = +c.dataset.start, e = +c.dataset.end, rem = e - now;
    c.querySelector('.clock').textContent = rem > 0 ? fmtTime(rem) : 'TAYYOR!';
    c.querySelector('.bar i').style.width = Math.min(100, Math.max(0, (now - s) / (e - s) * 100)) + '%';
    c.classList.toggle('ready', rem <= 0);
  });
}

/* ---------- Tandirga joylash ---------- */
function needHTML(tid, cnt) {
  const t = S.st.types.find(x => x.id === tid);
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
  return ['juftli', 'katta'].map(c => `<optgroup label="${CAT[c]}">` +
    S.st.types.filter(t => t.category === c).map(t =>
      `<option value="${t.id}" ${t.id === selected ? 'selected' : ''}>${esc(t.name)}</option>`).join('') +
    '</optgroup>').join('');
}
function openPlace(tid) {
  openSheet(`<h2>${ORD[tid - 1] || tid + '-chi'} tandir</h2>
    <label class="field"><span>Somsa turi</span><select id="pt">${typeOptions()}</select></label>
    <div class="grid2f">
      <label class="field"><span>Soni (dona)</span><input id="pc" type="number" min="1" inputmode="numeric" value="20"></label>
      <label class="field"><span>Pishish (daqiqa)</span><input id="pb" type="number" min="1" value="${S.st.defaultBake}"></label>
    </div>
    <h4>Ombordan ketadigan masalliqlar</h4><div id="need"></div>
    <button class="primary block" id="go">Joylash va ombordan ayirish</button>`);
  const upd = () => { $('#need').innerHTML = needHTML(+$('#pt').value, +$('#pc').value); };
  $('#pt').onchange = upd; $('#pc').oninput = upd; upd();
  $('#go').onclick = () => run(async () => {
    await api('tandir_place', { tandir_id: tid, type_id: +$('#pt').value, count: +$('#pc').value, bake_min: +$('#pb').value });
    closeSheet(); toast('Joylandi'); await load();
  });
}

/* ---------- Ombor: kirim / chiqim / tahrirlash ---------- */
function openMove(id, sign) {
  const i = ing(id);
  openSheet(`<h2>${sign > 0 ? 'Kirim' : 'Chiqim'}: ${esc(i.name)}</h2>
    <p class="muted">Omborda: ${num(i.stock)} ${esc(i.unit)}</p>
    <label class="field"><span>Miqdor (${esc(i.unit)})</span><input id="mq" type="number" step="any" min="0" inputmode="decimal"></label>
    <label class="field"><span>Izoh</span><input id="mn" placeholder="masalan: bozordan olindi"></label>
    <button class="primary block" id="go">Saqlash</button>`);
  $('#go').onclick = () => run(async () => {
    const q = Math.abs(+$('#mq').value);
    if (!(q > 0)) throw new Error('Miqdorni kiriting');
    await api('ing_move', { id, delta: sign * q, note: $('#mn').value });
    closeSheet(); await load();
  });
}
function openIng(id) {
  const i = id ? ing(id) : { name: '', unit: 'kg', min_stock: 0 };
  const units = [...new Set(['kg', 'g', 'dona', 'litr', i.unit])];
  openSheet(`<h2>${id ? 'Masalliqni tahrirlash' : 'Yangi masalliq'}</h2>
    <label class="field"><span>Nomi</span><input id="in" value="${esc(i.name)}"></label>
    <div class="grid2f">
      <label class="field"><span>O‘lchov birligi</span><select id="iu">${units.map(u => `<option ${u === i.unit ? 'selected' : ''}>${esc(u)}</option>`).join('')}</select></label>
      <label class="field"><span>Minimal qoldiq</span><input id="im" type="number" step="any" min="0" value="${i.min_stock}"></label>
    </div>
    <button class="primary block" id="go">Saqlash</button>`);
  $('#go').onclick = () => run(async () => {
    await api('ing_save', { id, name: $('#in').value, unit: $('#iu').value, min_stock: +$('#im').value || 0 });
    closeSheet(); await load();
  });
}

/* ---------- Retsept: tur + 1 ta somsa uchun miqdorlar ---------- */
function openType(id) {
  const t = id ? S.st.types.find(x => x.id === id) : { name: '', category: 'juftli', recipe: [] };
  const q = {};
  t.recipe.forEach(r => { q[r.ingredient_id] = r.qty; });
  const rows = S.st.ings.map(i => `<label class="rrow"><span>${esc(i.name)}</span>
      <input type="number" step="any" min="0" inputmode="decimal" data-ing="${i.id}" value="${q[i.id] ?? ''}" placeholder="0">
      <em>${esc(i.unit)}</em></label>`).join('');
  openSheet(`<h2>${id ? 'Somsa turini tahrirlash' : 'Yangi somsa turi'}</h2>
    <label class="field"><span>Nomi</span><input id="tn" value="${esc(t.name)}"></label>
    <label class="field"><span>Guruh</span><select id="tc">
      <option value="juftli" ${t.category === 'juftli' ? 'selected' : ''}>Juftli somsa</option>
      <option value="katta" ${t.category === 'katta' ? 'selected' : ''}>Katta somsa</option></select></label>
    <h4>Retsept — 1 ta somsaga ketadigan miqdor</h4>
    <div>${rows}</div>
    <div class="row2">${id ? '<button class="ghost danger" id="del">O‘chirish</button>' : '<span></span>'}
      <button class="primary" id="go">Saqlash</button></div>`);
  $('#go').onclick = () => run(async () => {
    const saved = await api('type_save', { id, name: $('#tn').value, category: $('#tc').value });
    const items = [...document.querySelectorAll('[data-ing]')].map(el => ({ ingredient_id: +el.dataset.ing, qty: +el.value || 0 }));
    await api('recipe_save', { type_id: saved.id, items });
    closeSheet(); toast('Saqlandi'); await load();
  });
  if (id) $('#del').onclick = () => run(async () => {
    if (!confirm('Bu somsa turini o‘chirasizmi?')) return;
    await api('type_delete', { id });
    closeSheet(); await load();
  });
}

/* ---------- Tugmalar (delegatsiya) ---------- */
document.addEventListener('click', e => {
  const t = e.target.closest('[data-tab],[data-act]');
  if (!t) return;
  if (t.dataset.tab) { S.tab = t.dataset.tab; return render(); }
  const v = Number(t.dataset.v);
  switch (t.dataset.act) {
    case 'logout': return run(async () => { await api('logout', {}); S.st = null; location.reload(); });
    case 'close': return closeSheet();
    case 'place': return openPlace(v);
    case 'take': return run(async () => {
      if (!confirm('Somsalar chiqarildimi? Katak bo‘shaydi.')) return;
      await api('tandir_take', { tandir_id: v }); await load();
    });
    case 'ing-in': return openMove(v, 1);
    case 'ing-out': return openMove(v, -1);
    case 'ing-edit': return openIng(v);
    case 'ing-new': return openIng(0);
    case 'type-edit': return openType(v);
    case 'type-new': return openType(0);
  }
});

load();
</script>
</body>
</html>
HTML;
