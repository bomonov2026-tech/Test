<?php
declare(strict_types=1);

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

        case 'settings_save':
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
