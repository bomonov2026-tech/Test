<?php
declare(strict_types=1);

/**
 * SOMSA HISOB — yagona fayl yig'uvchi.
 *
 *   php tools/build-single.php
 *
 * app/, database/, public_html/assets/ dagi manba fayllarni bitta dist/somsa.php ga yig'adi.
 * Natijada butun tizim (PHP kodi, HTML, CSS, JS, SQL, shriftlar) bitta PHP faylda bo'ladi.
 * dist/somsa.php ni qo'lda tahrirlamang: o'zgartirish manba fayllarda qilinadi, so'ng qayta yig'iladi.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Faqat CLI.');
}

$root = dirname(__DIR__);
$out = $root . '/dist/somsa.php';

$read = static function (string $rel) use ($root): string {
    $s = file_get_contents($root . '/' . $rel);
    if ($s === false) {
        throw new RuntimeException("O'qib bo'lmadi: {$rel}");
    }
    return $s;
};
$replaceOnce = static function (string $subject, string $search, string $replace, string $where): string {
    if (substr_count($subject, $search) !== 1) {
        throw new RuntimeException("Almashtirish topilmadi yoki ko'p: {$where}: " . substr($search, 0, 70));
    }
    return str_replace($search, $replace, $subject);
};
$stripOpen = static function (string $s): string {
    $s = preg_replace('/\A\s*<\?php\s*/', '', $s, 1);
    return preg_replace('/^declare\(strict_types=1\);[ \t]*$/m', '', $s, 1);
};
$noHeredocClash = static function (string $body, string $marker, string $where): void {
    if (preg_match('/^' . preg_quote($marker, '/') . ';?$/m', $body)) {
        throw new RuntimeException("{$where}: heredoc belgisi to'qnashadi ({$marker})");
    }
};

/* ---------- 1. Klass fayllari: har biri o'z namespace bloklarida ---------- */
$classFiles = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/app', FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $rel = substr($file->getPathname(), strlen($root) + 1);
    if (in_array($rel, ['app/bootstrap.php', 'app/routes.php', 'app/views/shell.php'], true)) {
        continue;
    }
    $classFiles[] = $rel;
}
sort($classFiles, SORT_STRING);

$classCode = '';
$fontRewrites = [
    "SOMSA_ROOT . '/app/resources/fonts/DejaVuSans.ttf'" => "\\somsa_font_path('DejaVuSans.ttf')",
    "SOMSA_ROOT . '/app/resources/fonts/DejaVuSans-Bold.ttf'" => "\\somsa_font_path('DejaVuSans-Bold.ttf')",
];
foreach ($classFiles as $rel) {
    $src = $stripOpen($read($rel));
    if (!preg_match('/^namespace\s+([^;]+);/m', $src, $m)) {
        throw new RuntimeException("namespace topilmadi: {$rel}");
    }
    foreach (token_get_all('<?php ' . $src) as $tok) {
        if (is_array($tok) && $tok[0] === T_CLOSE_TAG) {
            throw new RuntimeException("PHP teg klass faylida: {$rel}");
        }
    }
    $src = preg_replace('/^namespace\s+[^;]+;[ \t]*$/m', '', $src, 1);
    if ($rel === 'app/Services/ReportImageService.php') {
        foreach ($fontRewrites as $search => $replace) {
            $src = $replaceOnce($src, $search, $replace, $rel);
        }
    }
    $classCode .= "\n// ---- {$rel} ----\nnamespace {$m[1]} {\n" . $src . "\n}\n";
}

/* ---------- 2. Marshrutlar: use qatorlari global blokka ko'chiriladi ---------- */
$routes = $stripOpen($read('app/routes.php'));
preg_match_all('/^use\s+[^;]+;[ \t]*$/m', $routes, $um);
$routeUses = $um[0];
$routes = preg_replace('/^use\s+[^;]+;[ \t]*$/m', '', $routes);

/* ---------- 3. HTML qobig'i: CSS, JS, ikonka ichiga joylanadi ---------- */
$shell = $read('app/views/shell.php');
$cut = strpos($shell, "?>\n");
if ($cut === false) {
    throw new RuntimeException('shell.php: ochilish PHP bloki topilmadi');
}
if (!preg_match("/\\\$v = '([^']+)';/", substr($shell, 0, $cut), $vm)) {
    throw new RuntimeException('shell.php: $v topilmadi');
}
$tpl = substr($shell, $cut + 3);
$tpl = $replaceOnce($tpl, '<link rel="icon" href="<?= $base ?>/assets/img/icon.svg" type="image/svg+xml">',
    '<link rel="icon" href="data:image/svg+xml;base64,<?= SOMSA_ICON_B64 ?>" type="image/svg+xml">', 'shell icon');
$tpl = $replaceOnce($tpl, '<link rel="stylesheet" href="<?= $base ?>/assets/css/app.css?v=<?= $v ?>">',
    '<style><?= SOMSA_CSS ?></style>', 'shell css');
$tpl = $replaceOnce($tpl, '  <script src="<?= $base ?>/assets/js/app.js?v=<?= $v ?>" defer></script>' . "\n" .
    '  <script src="<?= $base ?>/assets/js/pages.js?v=<?= $v ?>" defer></script>',
    '  <script nonce="<?= $nonce ?>"><?= SOMSA_JS ?></script>', 'shell js');
if (str_contains($tpl, '/assets/')) {
    throw new RuntimeException('shell: hali tashqi /assets/ havolasi bor');
}
$shellFn = "function somsa_render_shell(string \$base, string \$name, string \$nonce): void\n{\n"
    . "    \$v = '{$vm[1]}';\n?>\n" . $tpl . "\n<?php\n}\n";

/* ---------- 4. Statik manbalar: CSS, JS, ikonka, SQL, shriftlar ---------- */
$css = $read('public_html/assets/css/app.css');
$js = $read('public_html/assets/js/app.js') . "\n" . $read('public_html/assets/js/pages.js');
$icon = base64_encode($read('public_html/assets/img/icon.svg'));
$sql = $read('database/migrations/001_init_schema.sql');
$noHeredocClash($css, 'CSS', 'app.css');
$noHeredocClash($js, 'JS', 'js');
$noHeredocClash($sql, 'SQL', 'sql');

$fontLines = '';
foreach (['DejaVuSans.ttf', 'DejaVuSans-Bold.ttf'] as $font) {
    $fontLines .= "    '{$font}' => '" . base64_encode((string) file_get_contents($root . '/app/resources/fonts/' . $font)) . "',\n";
}

$routesFn = "function somsa_routes(): \\Closure\n{\n" . $routes . "\n}\n";

$useSet = array_values(array_unique(array_merge($routeUses, [
    'use Somsa\Core\Config;',
    'use Somsa\Core\Database;',
    'use Somsa\Core\ErrorHandler;',
    'use Somsa\Core\HttpException;',
    'use Somsa\Core\Request;',
    'use Somsa\Core\Response;',
    'use Somsa\Core\Router;',
    'use Somsa\Core\Security;',
    'use Somsa\Services\TelegramService;',
])));
sort($useSet, SORT_STRING);

/* ---------- 5. Yakuniy fayl ---------- */
$header = <<<'HDR'
<?php
declare(strict_types=1);

/*
 * SOMSA HISOB — YAGONA FAYL (dist/somsa.php).
 * Bu fayl tools/build-single.php orqali manba fayllardan yig'iladi. Qo'lda tahrirlamang.
 *
 * O'rnatish:
 *   1. Shu faylni public_html/index.php nomi bilan yuklang.
 *   2. Pastdagi SOZLAMALAR bo'limini to'ldiring (DB, bot tokeni, kanal, app.key).
 *   3. SSH/Terminal orqali:  php index.php doctor
 *                            php index.php migrate
 *                            php index.php admin --name="Ism Familiya"
 *   4. Ilovani Telegram Mini App orqali oching.
 *
 * Ichida: Telegram initData tekshiruvi, bir martalik kirish kodlari, rate limit, CSRF,
 * audit log, ombor/retsept/ishlab chiqarish/sotuv hisobi, hisobotlar, PNG/XLSX/CSV/PDF,
 * Telegram kanalga yuborish. Shriftlar (DejaVu) fayl ichida joylashgan.
 */

// ============================================================================
// SOZLAMALAR — shu bo'limni to'ldiring. Maxfiy ma'lumotlarni boshqa joyga bermang.
// ============================================================================
$SOMSA_CONFIG = [
    'app' => [
        'name'             => 'SOMSA HISOB',
        'env'              => 'production',           // production | development
        'url'              => 'https://myxvest.ru',
        // 64 belgili tasodifiy qator: openssl rand -hex 32  (bir marta yarating, keyin o'zgartirmang)
        'key'              => 'CHANGE_ME_TO_64_RANDOM_HEX_CHARS',
        'timezone'         => 'Asia/Tashkent',
        'session_ttl'      => 43200,                  // sessiya, sekund (12 soat)
        'initdata_max_age' => 86400,                  // Telegram initData yangiligi, sekund
        'base_path'        => '',                     // domen ildizida bo'sh
    ],
    'db' => [
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'CHANGE_ME_DB_NAME',
        'user'    => 'CHANGE_ME_DB_USER',
        'pass'    => 'CHANGE_ME_DB_PASSWORD',
        'charset' => 'utf8mb4',
    ],
    'telegram' => [
        'bot_token'  => 'CHANGE_ME_BOT_TOKEN',        // @BotFather dan
        'channel_id' => '@CHANGE_ME_CHANNEL',         // kanal @username yoki -100xxxxxxxxxx
        'bot_admin'  => true,
    ],
    'security' => [
        'login_max_attempts'  => 5,
        'login_lock_minutes'  => 15,
        'rate_window_minutes' => 15,
    ],
    'paths' => [
        // Loglar va vaqtinchalik fayllar: public_html dan tashqarida (/home/USER/somsa-storage)
        'storage' => dirname(__DIR__) . '/somsa-storage',
    ],
];
// ============================================================================

HDR;

$constants = "const SOMSA_ICON_B64 = '{$icon}';\n\n"
    . "const SOMSA_CSS = <<<'CSS'\n{$css}\nCSS;\n\n"
    . "const SOMSA_JS = <<<'JS'\n{$js}\nJS;\n\n"
    . "const SOMSA_SQL_001 = <<<'SQL'\n{$sql}\nSQL;\n\n"
    . "const SOMSA_FONTS = [\n{$fontLines}];\n";

$globalHelpers = <<<'PHP'

function somsa_font_path(string $name): string
{
    $dir = (string) \Somsa\Core\Config::get('paths.storage') . '/tmp/fonts';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $path = $dir . '/' . $name;
    $data = base64_decode(SOMSA_FONTS[$name] ?? '', true);
    if ($data === false) {
        throw new \RuntimeException('Shrift ma\'lumoti buzilgan: ' . $name);
    }
    if (!is_file($path) || filesize($path) !== strlen($data)) {
        file_put_contents($path, $data, LOCK_EX);
    }
    return $path;
}

function somsa_migrate(): void
{
    Database::pdo()->exec(
        'CREATE TABLE IF NOT EXISTS schema_migrations (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            migration VARCHAR(190) NOT NULL,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_schema_migrations (migration)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    $name = '001_init_schema.sql';
    $applied = array_column(Database::all('SELECT migration FROM schema_migrations'), 'migration');
    if (in_array($name, $applied, true)) {
        echo "  = {$name} (allaqachon bajarilgan)\n";
        echo "Yangi migratsiya yo'q.\n";
        return;
    }
    echo "  + {$name} ... ";
    Database::pdo()->exec(SOMSA_SQL_001);
    Database::run('INSERT INTO schema_migrations (migration) VALUES (?)', [$name]);
    echo "OK\nJami 1 ta migratsiya bajarildi.\n";
}

function somsa_create_admin(string $name, ?string $username): int
{
    $name = trim($name);
    $username = $username !== null && $username !== '' ? ltrim(trim($username), '@') : null;
    if (mb_strlen($name, 'UTF-8') < 2) {
        echo "Xato: --name=\"Ism Familiya\" majburiy.\n";
        return 1;
    }
    if ((int) Database::value("SELECT COUNT(*) FROM users WHERE role = 'admin'") > 0) {
        echo "Xato: hisobchi (admin) allaqachon mavjud. Tizimda faqat bitta hisobchi bo'ladi.\n";
        return 1;
    }
    $code = Security::generateAccessCode();
    $normalized = Security::normalizeCode($code);
    Database::tx(function () use ($name, $username, $normalized): void {
        $userId = Database::insert(
            "INSERT INTO users (full_name, username, role, status) VALUES (?, ?, 'admin', 'active')",
            [$name, $username]
        );
        Database::insert(
            'INSERT INTO access_codes (user_id, code_index, code_hash) VALUES (?, ?, ?)',
            [$userId, Security::codeIndex($normalized), Security::hashAccessCode($normalized)]
        );
    });
    echo "\nHisobchi (admin) yaratildi: {$name}\nKIRISH KODI: {$code}\n\n";
    echo "Bu kod faqat bir marta ko'rsatiladi. Telegram Web App ichida birinchi kirishda kiriting.\n";
    return 0;
}

function somsa_doctor(): int
{
    $checks = [];
    $checks[] = ['PHP 8.2 yoki yuqori', PHP_VERSION_ID >= 80200];
    foreach (['pdo_mysql', 'gd', 'curl', 'zip', 'mbstring', 'json', 'openssl'] as $ext) {
        $checks[] = ["PHP kengaytma: {$ext}", extension_loaded($ext)];
    }
    $key = (string) Config::get('app.key', '');
    $checks[] = ['app.key sozlangan (32+ belgi)', strlen($key) >= 32 && !str_contains($key, 'CHANGE_ME')];
    $token = (string) Config::get('telegram.bot_token', '');
    $checks[] = ['bot tokeni sozlangan', $token !== '' && !str_contains($token, 'CHANGE_ME')];
    $channel = (string) Config::get('telegram.channel_id', '');
    $checks[] = ['kanal ID sozlangan', $channel !== '' && !str_contains($channel, 'CHANGE_ME')];
    $storage = (string) Config::get('paths.storage');
    $checks[] = ['storage yozish uchun ochiq', is_dir($storage) && is_writable($storage)];
    $dbOk = false;
    $tables = 0;
    $admins = 0;
    try {
        Database::value('SELECT 1');
        $dbOk = true;
        $tables = (int) Database::value(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('users','ingredients','products','sales','production_batches')"
        );
        $admins = $tables === 5 ? (int) Database::value("SELECT COUNT(*) FROM users WHERE role = 'admin'") : 0;
    } catch (\Throwable) {
        $dbOk = false;
    }
    $tgOk = false;
    $tgMsg = '';
    if ($token !== '' && !str_contains($token, 'CHANGE_ME')) {
        try {
            $me = TelegramService::call('getMe', []);
            $tgOk = is_array($me) && isset($me['username']);
            $tgMsg = $tgOk ? '@' . $me['username'] : 'javob noto‘g‘ri';
        } catch (\Throwable $e) {
            $tgMsg = $e->getMessage();
        }
    }
    $checks[] = ['bot tokeni Telegram tomonidan qabul qilinadi' . ($tgMsg !== '' ? ' (' . $tgMsg . ')' : ''), $tgOk];
    $checks[] = ['MySQL ulanishi', $dbOk];
    $checks[] = ['jadvallar yaratilgan (migrate)', $tables === 5];
    $checks[] = ['hisobchi (admin) mavjud', $admins > 0];

    $failed = 0;
    foreach ($checks as [$label, $ok]) {
        echo ($ok ? '  OK    ' : '  XATO  ') . $label . "\n";
        $failed += $ok ? 0 : 1;
    }
    echo $failed === 0 ? "Hammasi tayyor.\n" : "Yuqoridagi xatolarni tuzating.\n";
    return $failed === 0 ? 0 : 1;
}

function somsa_webhook(): int
{
    $appUrl = rtrim((string) Config::get('app.url', ''), '/');
    TelegramService::call('setWebhook', [
        'url' => $appUrl . '/api/telegram/webhook',
        'secret_token' => hash('sha256', (string) Config::get('telegram.bot_token', '')),
        'allowed_updates' => ['message'],
    ]);
    TelegramService::call('setChatMenuButton', [
        'menu_button' => ['type' => 'web_app', 'text' => 'Panel', 'web_app' => ['url' => $appUrl . '/']],
    ]);
    echo "Webhook o'rnatildi: {$appUrl}/api/telegram/webhook\n";
    echo "Menyu tugmasi (Panel) o'rnatildi.\n";
    return 0;
}

function somsa_cli(array $argv): int
{
    $cmd = $argv[1] ?? 'help';
    if ($cmd === 'migrate') {
        somsa_migrate();
        return 0;
    }
    if ($cmd === 'admin') {
        $options = getopt('', ['name:', 'username::']);
        return somsa_create_admin((string) ($options['name'] ?? ''), isset($options['username']) ? (string) $options['username'] : null);
    }
    if ($cmd === 'doctor') {
        return somsa_doctor();
    }
    if ($cmd === 'webhook') {
        return somsa_webhook();
    }
    echo "Foydalanish:\n"
        . "  php index.php doctor\n"
        . "  php index.php migrate\n"
        . "  php index.php admin --name=\"Ism Familiya\" [--username=kanal_username]\n"
        . "  php index.php webhook\n";
    return 1;
}

function somsa_setup_web(): void
{
    $key = (string) Config::get('app.key', '');
    if ($key === '' || str_contains($key, 'CHANGE_ME') || !hash_equals($key, (string) ($_GET['key'] ?? ''))) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "Ruxsat yo'q. To'g'ri key kerak: ?setup=...&key=APP_KEY\n";
        return;
    }
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    ob_start();
    try {
        switch ((string) $_GET['setup']) {
            case 'doctor':
                somsa_doctor();
                break;
            case 'migrate':
                somsa_migrate();
                break;
            case 'admin':
                somsa_create_admin((string) ($_GET['name'] ?? ''), isset($_GET['username']) ? (string) $_GET['username'] : null);
                break;
            case 'webhook':
                somsa_webhook();
                break;
            default:
                echo "Noma'lum amal. Mavjudlari: doctor, migrate, admin (name=...), webhook\n";
        }
    } catch (\Throwable $e) {
        echo "\nXATO: " . $e->getMessage() . "\n";
    }
    echo ob_get_clean();
}

function somsa_web(): void
{
    if (isset($_GET['setup'])) {
        somsa_setup_web();
        return;
    }
    $isHttps = (($_SERVER['HTTPS'] ?? 'off') === 'on') || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    $isLocal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    if (Config::isProduction() && !$isHttps && !$isLocal) {
        $host = $_SERVER['HTTP_HOST'] ?? 'myxvest.ru';
        header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }

    try {
        $request = Request::capture();
        if (!str_starts_with($request->path, '/api/') && $request->path !== '/api') {
            if (!in_array($request->method, ['GET', 'HEAD'], true)) {
                throw new HttpException(405, 'Bu so‘rov usuli qo‘llab-quvvatlanmaydi.', 'method_not_allowed');
            }
            $nonce = base64_encode(random_bytes(16));
            header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-{$nonce}' https://telegram.org; "
                . "style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; connect-src 'self'; font-src 'self'; "
                . "object-src 'none'; base-uri 'self'; form-action 'self'; "
                . "frame-ancestors https://web.telegram.org https://*.telegram.org https://telegram.org");
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: no-cache');
            $base = rtrim((string) Config::get('app.base_path', ''), '/');
            $name = htmlspecialchars((string) Config::get('app.name', 'SOMSA HISOB'), ENT_QUOTES, 'UTF-8');
            somsa_render_shell($base, $name, $nonce);
            return;
        }
        $router = new Router();
        (somsa_routes())($router);
        $router->dispatch($request)->send();
    } catch (HttpException $e) {
        Response::error($e)->send();
    }
}

PHP;

$global = "\n// ---- ishga tushirish ----\n"
    . "namespace {\n"
    . implode("\n", $useSet) . "\n\n"
    . $constants . "\n"
    . $globalHelpers
    . $routesFn . "\n"
    . $shellFn . "\n"
    . <<<'BOOT'
Config::load($SOMSA_CONFIG);
date_default_timezone_set((string) Config::get('app.timezone', 'Asia/Tashkent'));
$storageDir = (string) Config::get('paths.storage');
foreach (['logs', 'tmp'] as $dir) {
    if (!is_dir($storageDir . '/' . $dir)) {
        @mkdir($storageDir . '/' . $dir, 0750, true);
    }
}
ErrorHandler::register();

if (PHP_SAPI === 'cli') {
    try {
        exit(somsa_cli($GLOBALS['argv'] ?? []));
    } catch (\Throwable $e) {
        fwrite(STDERR, 'XATO: ' . $e->getMessage() . "\n");
        exit(1);
    }
}
somsa_web();

}

BOOT;

$marker = "// ============================================================================\n// SOZLAMALAR";
$cfgPos = strpos($header, $marker);
if ($cfgPos === false) {
    throw new RuntimeException('Sozlamalar bo\'limi topilmadi');
}
$preamble = substr($header, 0, $cfgPos);
$configBlock = substr($header, $cfgPos);
$content = $preamble . $classCode . "\nnamespace {\n" . $configBlock . substr($global, strlen("\n// ---- ishga tushirish ----\nnamespace {\n"));

if (!is_dir(dirname($out))) {
    mkdir(dirname($out), 0755, true);
}
file_put_contents($out, $content);
echo 'Yozildi: ' . $out . ' (' . strlen($content) . " bayt)\n";
