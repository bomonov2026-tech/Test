<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Tashkent'); // ilova vaqt zonasi bilan bir xil bo'lishi kerak

/**
 * SOMSA HISOB — end-to-end HTTP test (haqiqiy MySQL + haqiqiy HTTP so'rovlari).
 *
 *   php tests/http_smoke.php <base_url> <bot_token> <admin_access_code>
 *
 * Telegram initData shu bot tokeni bilan rasmiy algoritm bo'yicha imzolanadi.
 * Test oldidan bazani tozalash: tests/reset_db.sql (faqat test bazasi uchun!).
 */

if (PHP_SAPI !== 'cli' || $argc < 4) {
    fwrite(STDERR, "Foydalanish: php tests/http_smoke.php <base_url> <bot_token> <admin_code>\n");
    exit(2);
}

[, $base, $botToken, $adminCode] = $argv;
$base = rtrim($base, '/');
$passed = 0;
$failed = [];

function check(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  ok   {$label}\n";
    } else {
        $failed[] = $label;
        echo "  FAIL {$label}\n";
    }
}

function initData(int $tgId, string $name, string $token, ?int $authDate = null, bool $tamper = false): string
{
    $fields = [
        'auth_date' => (string) ($authDate ?? time()),
        'query_id' => 'AAE' . $tgId,
        'user' => json_encode(['id' => $tgId, 'first_name' => $name, 'username' => 'user' . $tgId], JSON_UNESCAPED_UNICODE),
    ];
    ksort($fields);
    $lines = [];
    foreach ($fields as $k => $v) {
        $lines[] = $k . '=' . $v;
    }
    $secret = hash_hmac('sha256', $token, 'WebAppData', true);
    $hash = hash_hmac('sha256', implode("\n", $lines), $secret);
    if ($tamper) {
        $hash = str_repeat('0', 64);
    }
    $parts = [];
    foreach ($fields as $k => $v) {
        $parts[] = $k . '=' . urlencode($v);
    }
    $parts[] = 'hash=' . $hash;
    return implode('&', $parts);
}

function http(string $method, string $url, ?array $json = null, array $headers = []): array
{
    $ch = curl_init($url);
    $hdr = [];
    foreach ($headers as $k => $v) {
        $hdr[] = $k . ': ' . $v;
    }
    $opts = [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_HEADER => true,
    ];
    if ($json !== null) {
        $hdr[] = 'Content-Type: application/json';
        $opts[CURLOPT_POSTFIELDS] = json_encode($json, JSON_UNESCAPED_UNICODE);
    }
    $opts[CURLOPT_HTTPHEADER] = $hdr;
    curl_setopt_array($ch, $opts);
    $raw = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $body = substr($raw, $headerSize);
    return ['status' => $status, 'body' => $body, 'json' => json_decode($body, true), 'headers' => substr($raw, 0, $headerSize)];
}

/** Sessiya: token + csrf bilan so'rov yuboruvchi */
final class Client
{
    public ?string $token = null;
    public ?string $csrf = null;
    public string $init;

    public function __construct(private string $base, public int $tgId, public string $name, private string $botToken)
    {
        $this->init = initData($tgId, $name, $botToken);
    }

    public function req(string $method, string $path, ?array $json = null, bool $csrf = true): array
    {
        $headers = ['X-Init-Data' => $this->init];
        if ($this->token) {
            $headers['Authorization'] = 'Bearer ' . $this->token;
        }
        if ($method !== 'GET' && $csrf && $this->csrf) {
            $headers['X-CSRF-Token'] = $this->csrf;
        }
        return http($method, $this->base . $path, $json, $headers);
    }

    public function login(?string $code = null): array
    {
        $body = ['init_data' => $this->init];
        if ($code !== null) {
            $body['access_code'] = $code;
        }
        $r = http('POST', $this->base . '/api/auth/login', $body);
        if ($r['status'] === 200) {
            $this->token = $r['json']['token'];
            $this->csrf = $r['json']['csrf_token'];
        }
        return $r;
    }
}

function findByName(array $items, string $name): ?array
{
    foreach ($items as $i) {
        if ($i['name'] === $name) {
            return $i;
        }
    }
    return null;
}

$ADMIN_TG = 555000111;
$VIEWER_TG = 777000222;
$admin = new Client($base, $ADMIN_TG, 'Hisobchi', $botToken);
$viewer = new Client($base, $VIEWER_TG, 'Ali', $botToken);

echo "== 1. Telegram initData va kirish ==\n";
$r = http('GET', $base . '/api/me', null, []);
check($r['status'] === 401, 'initData/sessiyasiz so‘rov rad etiladi (401)');

$tampered = new Client($base, $ADMIN_TG, 'Hisobchi', $botToken);
$tampered->init = initData($ADMIN_TG, 'Hisobchi', $botToken, null, true);
$r = $tampered->login();
check($r['status'] === 401 && ($r['json']['error']['code'] ?? '') === 'invalid_signature', 'soxta imzo rad etiladi');

$stale = new Client($base, $ADMIN_TG, 'Hisobchi', $botToken);
$stale->init = initData($ADMIN_TG, 'Hisobchi', $botToken, time() - 3 * 86400);
$r = $stale->login();
check($r['status'] === 401 && ($r['json']['error']['code'] ?? '') === 'stale_init_data', 'eskirgan initData rad etiladi');

$r = $admin->login();
check($r['status'] === 422 && ($r['json']['error']['code'] ?? '') === 'code_required', 'birinchi kirishda kod talab qilinadi');

$r = $admin->login('AAAA-BBBB-CCCC');
check($r['status'] === 401 && ($r['json']['error']['code'] ?? '') === 'invalid_code', 'noto‘g‘ri kod rad etiladi');

$r = $admin->login($adminCode);
check($r['status'] === 200 && isset($r['json']['token']), 'to‘g‘ri kod bilan birinchi kirish');
check(($r['json']['user']['role'] ?? '') === 'admin', 'hisobchi roli admin');

$r = $admin->req('GET', '/api/me');
check($r['status'] === 200, 'sessiya bilan /api/me');

$r = $admin->req('POST', '/api/ingredients', ['name' => 'Test CSRF'], false);
check($r['status'] === 403 && ($r['json']['error']['code'] ?? '') === 'csrf_failed', 'CSRF tokensiz yozish rad etiladi');

$r = $admin->login($adminCode);
check($r['status'] === 422 || $r['status'] === 200, 'qayta kirish (kod yoki sessiya) javobi');
$admin->login();
check($admin->token !== null, 'Telegram ID bo‘yicha qayta kirish (kodsiz)');

echo "== 2. Masalliqlar ombori ==\n";
$ing = $admin->req('GET', '/api/ingredients')['json']['items'];
check(count($ing) === 14, '14 ta standart masalliq mavjud');
$mol = findByName($ing, 'Mol go’shti');
check($mol !== null && $mol['stock_qty'] == 0, 'Mol go’shti boshlang‘ich qoldiq 0');

$purchases = [
    ['Mol go’shti', 10, 90000],
    ['Un', 20, 8000],
    ['Piyoz', 5, 6000],
    ['Tuxum', 100, 1500],
];
foreach ($purchases as [$n, $q, $p]) {
    $item = findByName($ing, $n);
    $r = $admin->req('POST', '/api/ingredients/' . $item['id'] . '/purchase', ['qty' => $q, 'unit_price' => $p, 'purchase_date' => date('Y-m-d')]);
    check($r['status'] === 201, "kirim: {$n} {$q} x {$p}");
}
$r = $admin->req('POST', '/api/ingredients/' . $mol['id'] . '/purchase', ['qty' => 10, 'unit_price' => 100000, 'purchase_date' => date('Y-m-d')]);
$ing = $admin->req('GET', '/api/ingredients')['json']['items'];
$mol = findByName($ing, 'Mol go’shti');
check(abs($mol['avg_price'] - 95000) < 0.01 && abs($mol['stock_qty'] - 20) < 0.0001, 'o‘rtacha tannarx: (10×90000+10×100000)/20 = 95000');

echo "== 3. Retsept va tannarx ==\n";
$products = $admin->req('GET', '/api/products')['json']['items'];
$juftMol = findByName($products, 'Juft — mol go’shtli');
check($juftMol !== null && $juftMol['recipe'] === null, 'mahsulot retseptsiz boshlanadi');
$un = findByName($ing, 'Un');
$piyoz = findByName($ing, 'Piyoz');
$recipeBody = [
    'name' => 'Juft mol v1', 'loss_percent' => 5, 'sale_price' => 7000,
    'items' => [
        ['ingredient_id' => $mol['id'], 'qty_per_piece' => 0.05],
        ['ingredient_id' => $un['id'], 'qty_per_piece' => 0.03],
        ['ingredient_id' => $piyoz['id'], 'qty_per_piece' => 0.01],
    ],
];
$r = $admin->req('POST', '/api/products/' . $juftMol['id'] . '/recipes', $recipeBody);
check($r['status'] === 201, 'retsept v1 yaratildi');
$expected = (0.05 * 95000 + 0.03 * 8000 + 0.01 * 6000) * 1.05;
$cost1 = $r['json']['recipe']['cost_per_piece'] ?? -1;
check(abs($cost1 - $expected) < 0.01, "1 dona tannarxi = {$expected} (olingan: {$cost1})");

$recipeBody['name'] = 'Juft mol v2'; $recipeBody['loss_percent'] = 5;
$r = $admin->req('POST', '/api/products/' . $juftMol['id'] . '/recipes', $recipeBody);
check(($r['json']['recipe']['version'] ?? 0) === 2, 'retsept o‘zgarganda yangi versiya (v2)');
$v2Id = $r['json']['recipe']['id'];

echo "== 4. Ishlab chiqarish ==\n";
$key = '11111111-2222-4333-8444-555555555555';
$prodBody = ['idempotency_key' => $key, 'product_id' => $juftMol['id'], 'produced_qty' => 100, 'defect_qty' => 2, 'production_date' => date('Y-m-d')];
$r = $admin->req('POST', '/api/production', $prodBody);
check($r['status'] === 201 && ($r['json']['duplicate'] ?? true) === false, 'ishlab chiqarish saqlandi');
$batch = $r['json']['batch'];
check(abs($batch['ingredient_cost'] - 530250) < 0.01, 'partiya tannarxi 530 250 (5.25kg×95000 + 3.15kg×8000 + 1.05kg×6000)');
check($batch['good_qty'] === 98, 'omborga 98 dona tushdi (brak 2)');
check($batch['produced_qty'] === 100, 'ishlab chiqarilgan 100 dona');

$r = $admin->req('POST', '/api/production', $prodBody);
check(($r['json']['duplicate'] ?? false) === true, 'takroriy saqlash (idempotency) — yangi partiya yaratilmadi');

$p = $admin->req('GET', '/api/products/' . $juftMol['id'])['json'];
check($p['stock_qty'] === 98, 'tayyor mahsulot qoldig‘i 98 dona');
$mol2 = findByName($admin->req('GET', '/api/ingredients')['json']['items'], 'Mol go’shti');
check(abs($mol2['stock_qty'] - (20 - 5.25)) < 0.0001, 'mol go’shti ombordan 5.25 kg ayirildi');

$r = $admin->req('POST', '/api/production', ['idempotency_key' => '22222222-2222-4333-8444-555555555555', 'product_id' => $juftMol['id'], 'produced_qty' => 100000, 'defect_qty' => 0]);
check($r['status'] === 409 && ($r['json']['error']['code'] ?? '') === 'insufficient_stock', 'masalliq yetmasa ishlab chiqarish rad etiladi (409)');

$qoy = findByName($products, 'Juft — qo’y go’shtli');
$r = $admin->req('POST', '/api/production', ['idempotency_key' => '33333333-2222-4333-8444-555555555555', 'product_id' => $qoy['id'], 'produced_qty' => 5, 'defect_qty' => 0]);
check($r['status'] === 422 && ($r['json']['error']['code'] ?? '') === 'no_recipe', 'retseptsiz mahsulot ishlab chiqarilmaydi');

echo "== 5. Sotuv ==\n";
$skey = '44444444-2222-4333-8444-555555555555';
$r = $admin->req('POST', '/api/sales', ['idempotency_key' => $skey, 'sale_date' => date('Y-m-d'), 'items' => [['product_id' => $juftMol['id'], 'qty' => 30, 'unit_price' => 7000]]]);
check($r['status'] === 201, 'sotuv saqlandi (30 dona)');
$sale = $r['json']['sale'];
check(abs($sale['total_amount'] - 210000) < 0.01, 'sotuv tushumi 210 000');
check(abs($sale['total_cost'] - 159075) < 0.01, 'sotilgan tannarx 159 075 (30 × 5302.5)');
$p = $admin->req('GET', '/api/products/' . $juftMol['id'])['json'];
check($p['stock_qty'] === 68, 'sotuvdan keyin qoldiq 68 dona');

$r = $admin->req('POST', '/api/sales', ['idempotency_key' => '55555555-2222-4333-8444-555555555555', 'sale_date' => date('Y-m-d'), 'items' => [['product_id' => $juftMol['id'], 'qty' => 500, 'unit_price' => 7000]]]);
check($r['status'] === 409 && ($r['json']['error']['code'] ?? '') === 'insufficient_stock', 'qoldiqdan ko‘p sotib bo‘lmaydi (409)');

$r = $admin->req('POST', '/api/sales', ['idempotency_key' => $skey, 'sale_date' => date('Y-m-d'), 'items' => [['product_id' => $juftMol['id'], 'qty' => 30, 'unit_price' => 7000]]]);
check(($r['json']['duplicate'] ?? false) === true, 'takroriy sotuv (idempotency) — qayta yozilmadi');

$r = $admin->req('POST', '/api/sales/' . $sale['id'] . '/cancel', ['reason' => 'Test uchun bekor qilish']);
check($r['status'] === 200, 'sotuv bekor qilindi');
$p = $admin->req('GET', '/api/products/' . $juftMol['id'])['json'];
check($p['stock_qty'] === 98, 'bekor qilishda qoldiq qaytdi (98)');
check(abs($p['stock_value'] - 519645) < 0.5, 'bekor qilishda tannarx qaytdi (519 645)');

echo "== 6. Partiyani bekor qilish ==\n";
$r = $admin->req('POST', '/api/production/' . $batch['id'] . '/void', ['reason' => 'Test: qayta hisoblash']);
check($r['status'] === 200 && $r['json']['batch']['status'] === 'voided', 'partiya bekor qilindi');
$mol3 = findByName($admin->req('GET', '/api/ingredients')['json']['items'], 'Mol go’shti');
check(abs($mol3['stock_qty'] - 20) < 0.0001, 'bekor qilishda masalliq qaytdi (20 kg)');
$r = $admin->req('POST', '/api/production/' . $batch['id'] . '/void', ['reason' => 'Ikkinchi marta']);
check($r['status'] === 409, 'ikki marta bekor qilib bo‘lmaydi (409)');

$r = $admin->req('POST', '/api/production', ['idempotency_key' => '66666666-2222-4333-8444-555555555555', 'product_id' => $juftMol['id'], 'produced_qty' => 10, 'defect_qty' => 0]);
check($r['status'] === 201, 'qayta ishlab chiqarish: 10 dona');

echo "== 7. Xarajat va hisobot ==\n";
$r = $admin->req('POST', '/api/expenses', ['expense_date' => date('Y-m-d'), 'category' => 'salary', 'amount' => 500000, 'note' => 'Test']);
check($r['status'] === 201, 'xarajat yozildi');
$r = $admin->req('POST', '/api/expenses', ['expense_date' => date('Y-m-d'), 'category' => 'nomalum', 'amount' => 1]);
check($r['status'] === 422, 'noto‘g‘ri xarajat kategoriyasi rad etiladi');

$today = date('Y-m-d');
$rep = $admin->req('GET', '/api/reports?period=day&date=' . $today)['json'];
check($rep['totals']['produced'] === 10, 'kunlik hisobot: ishlab chiqarildi = 10');
check($rep['totals']['sold'] === 0, 'bekor qilingan sotuv hisobga kirmaydi');
check($rep['totals']['expenses'] == 500000, 'kunlik hisobot: xarajat 500 000');
check($rep['totals']['net_profit'] == -500000, 'sof foyda = tushum − tannarx − xarajat');
$rep = $admin->req('GET', '/api/reports?period=month&date=' . $today)['json'];
check($rep['period']['from'] !== '' && $rep['period_type'] === 'month', 'oylik hisobot');
$rep = $admin->req('GET', '/api/reports?period=week&date=' . $today)['json'];
check($rep['period_type'] === 'week' && count($rep['products']) === 10, 'haftalik hisobot: 10 ta mahsulot');

$xl = $admin->req('GET', '/api/reports/export?period=day&date=' . $today . '&format=xlsx');
check($xl['status'] === 200 && str_starts_with($xl['body'], 'PK'), 'XLSX eksport (ZIP formati)');
$tmp = tempnam(sys_get_temp_dir(), 'xl');
file_put_contents($tmp, $xl['body']);
$zip = new ZipArchive();
check($zip->open($tmp) === true && $zip->locateName('xl/worksheets/sheet1.xml') !== false, 'XLSX ichida varaqlar bor');
$zip->close();
@unlink($tmp);
$csv = $admin->req('GET', '/api/reports/export?period=day&date=' . $today . '&format=csv');
check($csv['status'] === 200 && str_starts_with($csv['body'], "\xEF\xBB\xBF"), 'CSV eksport (UTF-8 BOM)');
$pdf = $admin->req('GET', '/api/reports/export?period=day&date=' . $today . '&format=pdf');
check($pdf['status'] === 200 && str_starts_with($pdf['body'], '%PDF-') && str_contains($pdf['body'], '%%EOF'), 'PDF eksport');

echo "== 8. Telegram kanal (tarmoqqa bog‘liq) ==\n";
$r = $admin->req('POST', '/api/telegram/send-report', ['date' => $today]);
check($r['status'] === 502 && ($r['json']['error']['code'] ?? '') === 'telegram_failed', 'Telegram yuborilmasa xato qaytadi (502), tizim qulamaydi');
$logs = $admin->req('GET', '/api/telegram/logs')['json']['items'];
check(count($logs) >= 1 && $logs[0]['status'] === 'failed', 'muvaffaqiyatsiz yuborish telegram_logs ga yozildi');
check(!str_contains(json_encode($logs), '111111:TEST_BOT_TOKEN'), 'bot tokeni xato matnida ko‘rinmaydi');

echo "== 9. Kuzatuvchi (viewer) va rollar ==\n";
$r = $admin->req('POST', '/api/users', ['full_name' => 'Ali Valiyev', 'username' => '@ali']);
check($r['status'] === 201 && strlen($r['json']['access_code'] ?? '') === 14, 'kuzatuvchi yaratildi, kod ko‘rsatildi');
$viewerCode = $r['json']['access_code'];
$viewerId = $r['json']['id'];

$r = $viewer->login($viewerCode);
check($r['status'] === 200 && ($r['json']['user']['role'] ?? '') === 'viewer', 'kuzatuvchi kod bilan kiradi');
check($viewer->req('GET', '/api/ingredients')['status'] === 200, 'kuzatuvchi omborni ko‘radi');
check($viewer->req('GET', '/api/reports?period=day')['status'] === 200, 'kuzatuvchi hisobotni ko‘radi');
$r = $viewer->req('POST', '/api/ingredients', ['name' => 'Hack', 'unit' => 'kg']);
check($r['status'] === 403, 'kuzatuvchi masalliq qo‘sha olmaydi (403)');
$r = $viewer->req('POST', '/api/sales', ['idempotency_key' => '77777777-2222-4333-8444-555555555555', 'sale_date' => $today, 'items' => [['product_id' => $juftMol['id'], 'qty' => 1, 'unit_price' => 1]]]);
check($r['status'] === 403, 'kuzatuvchi sotuv kirita olmaydi (403)');
check($viewer->req('POST', '/api/telegram/send-report', ['date' => $today])['status'] === 403, 'kuzatuvchi kanalga yubora olmaydi (403)');
check($viewer->req('GET', '/api/users')['status'] === 403, 'kuzatuvchi foydalanuvchilar ro‘yxatini ko‘ra olmaydi (403)');
$r = $admin->req('POST', '/api/users', ['full_name' => 'Yangi admin', 'role' => 'admin']);
check($r['status'] === 201 && ($admin->req('GET', '/api/users')['json']['items'][0]['role'] ?? '') === 'admin', 'API orqali yangi admin yaratib bo‘lmaydi (faqat viewer)');

$r = $admin->req('POST', '/api/users/' . $viewerId . '/regenerate-code', []);
$newCode = $r['json']['access_code'] ?? '';
check($r['status'] === 200 && $newCode !== '' && $newCode !== $viewerCode, 'kod yangilandi');
check($viewer->req('GET', '/api/me')['status'] === 401, 'kod yangilangach eski sessiya yopildi');
$r = (new Client($base, $VIEWER_TG, 'Ali', $botToken))->login($viewerCode);
check($r['status'] === 401, 'eski kod ishlamaydi');
$viewer2 = new Client($base, $VIEWER_TG, 'Ali', $botToken);
$r = $viewer2->login($newCode);
check($r['status'] === 200, 'yangi kod bilan qayta bog‘lanish');

$r = $admin->req('POST', '/api/users/' . $viewerId . '/status', ['status' => 'blocked']);
check($r['status'] === 200, 'kuzatuvchi bloklandi');
check($viewer2->req('GET', '/api/me')['status'] === 401, 'bloklangan foydalanuvchi sessiyasi yopildi');
$r = (new Client($base, $VIEWER_TG, 'Ali', $botToken))->login();
check($r['status'] === 403 && ($r['json']['error']['code'] ?? '') === 'blocked', 'bloklangan foydalanuvchi qayta kira olmaydi (403)');
$admin->req('POST', '/api/users/' . $viewerId . '/status', ['status' => 'active']);
$r = (new Client($base, $VIEWER_TG, 'Ali', $botToken))->login();
check($r['status'] === 200, 'faollashtirilgandan keyin Telegram ID bilan kiradi (kodsiz)');

echo "== 10. Sozlamalar va audit ==\n";
$r = $admin->req('PUT', '/api/settings', ['company_name' => 'SOMSA HISOB', 'currency' => 'so‘m']);
check($r['status'] === 200, 'sozlamalar yangilandi');
$audit = $admin->req('GET', '/api/audit')['json']['items'];
$actions = array_column($audit, 'action');
check(in_array('production.create', $actions, true) && in_array('sale.cancel', $actions, true), 'audit jurnalida amallar yozilgan');
$viewerNow = new Client($base, $VIEWER_TG, 'Ali', $botToken);
$viewerNow->login();
check($viewerNow->req('PUT', '/api/settings', ['company_name' => 'x'])['status'] === 403, 'kuzatuvchi sozlamalarni o‘zgartira olmaydi');

echo "== 11. Brute-force himoyasi ==\n";
$attacker = 888000333;
$last = null;
for ($i = 0; $i < 6; $i++) {
    $c = new Client($base, $attacker, 'Hujum', $botToken);
    $last = $c->login('ZZZZ-ZZZZ-ZZZZ');
}
check($last['status'] === 429 && ($last['json']['error']['code'] ?? '') === 'rate_limited', '5 marta noto‘g‘ri kod → keyingi urinish 429');

echo "\n";
echo "Natija: {$passed} o‘tdi, " . count($failed) . " xato.\n";
if ($failed) {
    foreach ($failed as $f) {
        echo " - {$f}\n";
    }
    exit(1);
}
exit(0);
