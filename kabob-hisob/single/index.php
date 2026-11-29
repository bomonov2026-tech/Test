<?php
/**
 * KABOB HISOB — bitta faylli versiya (PHP 7.4+, MySQL 5.7+/8.0).
 *
 * O'rnatish: shu faylni hostingga yuklang (masalan public_html/index.php),
 * pastdagi CONFIG ni to'ldiring va brauzer/Telegram orqali oching.
 * Jadvallar birinchi so'rovda avtomatik yaratiladi.
 *
 * CLI:  php index.php install   — jadvallar va boshlang'ich ma'lumotlar
 *       php index.php check     — sozlama va ulanishni tekshirish
 *
 * To'lov integratsiyasi yo'q — faqat ichki hisob-kitob.
 */
declare(strict_types=1);

namespace Kh;

use PDO;
use PDOException;
use Throwable;

// ============================================================================
// SOZLAMALAR — shu qismni to'ldiring
// ============================================================================
const CONFIG = [
    'app' => [
        'name'     => 'KABOB HISOB',
        'env'      => 'production',   // 'local' — faqat lokal test uchun
        'debug'    => false,
        'timezone' => 'Asia/Tashkent',
    ],
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'cpanel_kabob',
        'user' => 'cpanel_kabob_user',
        'pass' => 'CHANGE_ME',
    ],
    'telegram' => [
        'bot_token'         => 'CHANGE_ME:BOT_TOKEN',
        'owner_telegram_id' => 0,        // birinchi owner shu ID bilan yaratiladi
        'max_auth_age'      => 86400,
    ],
    'auth' => [
        'session_name'     => 'KHSESS',
        'session_lifetime' => 43200,
        'dev_login'        => false,     // faqat app.env = local bo'lganda ishlaydi
    ],
];

// ============================================================================
// YADRO
// ============================================================================

final class Config
{
    private static $items = [];

    public static function load(array $items): void
    {
        self::$items = $items;
    }

    /** Config::get('db.host') */
    public static function get(string $key, $default = null)
    {
        $value = self::$items;
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }
}

class HttpException extends \RuntimeException
{
    /** @var int */
    public $status;
    /** @var array */
    public $errors;

    public function __construct(int $status, string $message, array $errors = [])
    {
        parent::__construct($message);
        $this->status = $status;
        $this->errors = $errors;
    }
}

final class ValidationException extends HttpException
{
    public function __construct(array $errors, string $message = 'Ma\'lumotlar noto\'g\'ri kiritilgan')
    {
        parent::__construct(422, $message, $errors);
    }
}

final class Request
{
    private static $json = null;

    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    /** API yo'li ?r= parametridan: index.php?r=/sales/12 */
    public static function path(): string
    {
        return '/' . trim((string) ($_GET['r'] ?? ''), '/');
    }

    public static function json(): array
    {
        if (self::$json === null) {
            $raw = file_get_contents('php://input');
            $decoded = ($raw === '' || $raw === false) ? [] : json_decode($raw, true);
            if (!is_array($decoded)) {
                throw new HttpException(400, 'JSON formati noto\'g\'ri');
            }
            self::$json = $decoded;
        }
        return self::$json;
    }

    public static function setJson(?array $data): void
    {
        self::$json = $data;
    }

    public static function query(string $key, $default = null)
    {
        return $_GET[$key] ?? $default;
    }

    public static function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return isset($_SERVER[$key]) ? (string) $_SERVER[$key] : null;
    }

    public static function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    }
}

/** JSON bo'lmagan javob (CSV, chop etish uchun HTML). */
final class RawResponse
{
    private $body;
    private $contentType;
    private $filename;

    public function __construct(string $body, string $contentType, ?string $filename = null)
    {
        $this->body = $body;
        $this->contentType = $contentType;
        $this->filename = $filename;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            header('Content-Type: ' . $this->contentType);
            header('Cache-Control: no-store');
            if ($this->filename !== null) {
                header('Content-Disposition: attachment; filename="' . $this->filename . '"');
            }
        }
        echo $this->body;
    }
}

final class Response
{
    public static function json($data, int $status = 200): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store');
        }
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function error(HttpException $e): void
    {
        $payload = ['ok' => false, 'message' => $e->getMessage()];
        if ($e->errors) {
            $payload['errors'] = $e->errors;
        }
        self::json($payload, $e->status);
    }
}

/** PDO qatlami — barcha so'rovlar prepared statement orqali. */
final class Database
{
    /** @var PDO|null */
    private static $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $c = Config::get('db', []);
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], (int) $c['port'], $c['name']);
            self::$pdo = new PDO($dsn, $c['user'], $c['pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+05:00',"
                    . " sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'",
            ]);
        }
        return self::$pdo;
    }

    public static function setPdo(?PDO $pdo): void
    {
        self::$pdo = $pdo;
    }

    public static function all(string $sql, array $params = []): array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $params = [])
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        $v = $stmt->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function exec(string $sql, array $params = []): int
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public static function insert(string $sql, array $params = []): int
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return (int) self::pdo()->lastInsertId();
    }

    /** Tranzaksiya: xato bo'lsa rollback. */
    public static function transaction(callable $fn)
    {
        $pdo = self::pdo();
        $nested = $pdo->inTransaction();
        if (!$nested) {
            $pdo->beginTransaction();
        }
        try {
            $result = $fn();
            if (!$nested) {
                $pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if (!$nested && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}

/** Jadvallarni avtomatik yaratish (birinchi so'rovda yoki `php index.php install`). */
final class Installer
{
    public static function isInstalled(): bool
    {
        try {
            return (int) Database::value("SELECT COUNT(*) FROM schema_migrations WHERE version = '001_init.sql'") > 0;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function ensure(): void
    {
        if (self::isInstalled()) {
            return;
        }
        $pdo = Database::pdo();
        // Bir vaqtda ikki so'rov o'rnatishni boshlamasligi uchun
        $pdo->query("SELECT GET_LOCK('kabob_hisob_install', 15)");
        try {
            if (!self::isInstalled()) {
                self::runSql(schema_sql());
                self::runSql(seed_sql());
            }
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('kabob_hisob_install')");
        }
    }

    /** SQL faylni alohida buyruqlarga bo'lib bajarish (izohlar va qatorlardagi ';' hisobga olinadi). */
    private static function runSql(string $sql): void
    {
        $pdo = Database::pdo();
        $buffer = '';
        $inString = false;
        $len = strlen($sql);
        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            if (!$inString && $ch === '-' && ($sql[$i + 1] ?? '') === '-') {
                $nl = strpos($sql, "\n", $i);
                $i = $nl === false ? $len : $nl;
                $buffer .= "\n";
                continue;
            }
            if ($ch === "'") {
                if ($inString && ($sql[$i + 1] ?? '') === "'") {
                    $buffer .= "''";
                    $i++;
                    continue;
                }
                $inString = !$inString;
            }
            if ($ch === ';' && !$inString) {
                if (trim($buffer) !== '') {
                    $pdo->exec($buffer);
                }
                $buffer = '';
                continue;
            }
            $buffer .= $ch;
        }
        if (trim($buffer) !== '') {
            $pdo->exec($buffer);
        }
    }
}

/**
 * Server-side validatsiya.
 * Qoidalar: required, nullable, string, int, id, number, min:N, max:N, in:a,b, date, datetime, array
 */
final class Validator
{
    public static function validate(array $data, array $rules): array
    {
        $errors = [];
        $clean = [];
        foreach ($rules as $field => $ruleString) {
            $ruleList = explode('|', $ruleString);
            $value = $data[$field] ?? null;
            if ($value === null || $value === '') {
                if (in_array('required', $ruleList, true)) {
                    $errors[$field] = 'Majburiy maydon';
                } else {
                    $clean[$field] = null;
                }
                continue;
            }
            $fieldError = null;
            $typed = $value;
            foreach ($ruleList as $rule) {
                $parts = explode(':', $rule, 2);
                $name = $parts[0];
                $arg = $parts[1] ?? null;
                $result = self::applyRule($name, $arg, $value);
                if ($result === false) {
                    $fieldError = self::message($name, $arg);
                    break;
                }
                if ($result !== true) {
                    $typed = $result;
                }
            }
            if ($fieldError !== null) {
                $errors[$field] = $fieldError;
            } else {
                $clean[$field] = $typed;
            }
        }
        if ($errors) {
            throw new ValidationException($errors);
        }
        return $clean;
    }

    /** @return true|false|mixed (true = o'tdi, false = xato, boshqa = normallashtirilgan qiymat) */
    private static function applyRule(string $name, ?string $arg, $value)
    {
        switch ($name) {
            case 'required':
            case 'nullable':
                return true;
            case 'string':
                return (is_string($value) || is_numeric($value)) ? trim((string) $value) : false;
            case 'int':
            case 'id':
                return self::toInt($value, $name === 'id');
            case 'number':
                return self::toNumber($value);
            case 'min':
                return is_numeric($value) && (float) $value >= (float) $arg;
            case 'max':
                return self::checkMax($value, (string) $arg);
            case 'in':
                return in_array((string) $value, explode(',', (string) $arg), true);
            case 'date':
                return self::isDate((string) $value, 'Y-m-d');
            case 'datetime':
                return self::isDate((string) $value, 'Y-m-d H:i:s') || self::isDate((string) $value, 'Y-m-d H:i');
            case 'array':
                return is_array($value);
            default:
                return true;
        }
    }

    private static function checkMax($value, string $arg): bool
    {
        if (is_numeric($value) && !is_string($value)) {
            return (float) $value <= (float) $arg;
        }
        if (is_string($value)) {
            return mb_strlen($value) <= (int) $arg;
        }
        return false;
    }

    private static function toInt($value, bool $positive)
    {
        if (!is_numeric($value) || (float) $value != (int) $value) {
            return false;
        }
        $i = (int) $value;
        return ($positive && $i <= 0) ? false : $i;
    }

    private static function toNumber($value)
    {
        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }
        return is_numeric($value) ? (float) $value : false;
    }

    private static function isDate(string $value, string $format): bool
    {
        $d = \DateTime::createFromFormat($format, $value);
        return $d !== false && $d->format($format) === $value;
    }

    private static function message(string $rule, ?string $arg): string
    {
        $map = [
            'string' => 'Matn bo\'lishi kerak',
            'int' => 'Butun son bo\'lishi kerak',
            'id' => 'Butun son bo\'lishi kerak',
            'number' => 'Son bo\'lishi kerak',
            'min' => "Minimal qiymat: $arg",
            'max' => "Maksimal qiymat/uzunlik: $arg",
            'in' => 'Ruxsat etilmagan qiymat',
            'date' => 'Sana formati: YYYY-MM-DD',
            'datetime' => 'Sana-vaqt formati: YYYY-MM-DD HH:MM',
            'array' => 'Ro\'yxat bo\'lishi kerak',
        ];
        return $map[$rule] ?? 'Noto\'g\'ri qiymat';
    }
}

/**
 * Autentifikatsiya: Telegram initData (HMAC-SHA256) → PHP session → CSRF token → permissionlar.
 */
final class Auth
{
    private static $current = null;
    private static $loaded = false;

    public static function startSession(): void
    {
        if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_name((string) Config::get('auth.session_name', 'KHSESS'));
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', (string) (int) Config::get('auth.session_lifetime', 43200));
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => $https ? 'None' : 'Lax', // Telegram WebView ichida (HTTPS)
        ]);
        session_start();
    }

    /**
     * secret = HMAC_SHA256(key="WebAppData", data=bot_token)
     * hash   = HEX(HMAC_SHA256(key=secret, data=data_check_string))
     */
    public static function verifyInitData(string $initData, string $botToken, int $maxAge, ?int $now = null): array
    {
        if ($initData === '' || $botToken === '') {
            throw new HttpException(401, 'Telegram initData yo\'q');
        }
        $pairs = [];
        foreach (explode('&', $initData) as $part) {
            if ($part === '') {
                continue;
            }
            $kv = explode('=', $part, 2);
            $pairs[urldecode($kv[0])] = urldecode($kv[1] ?? '');
        }
        $hash = $pairs['hash'] ?? null;
        unset($pairs['hash']);
        if (!$hash) {
            throw new HttpException(401, 'initData imzosi topilmadi');
        }
        ksort($pairs);
        $lines = [];
        foreach ($pairs as $k => $v) {
            $lines[] = $k . '=' . $v;
        }
        $secret = hash_hmac('sha256', $botToken, 'WebAppData', true);
        $calculated = hash_hmac('sha256', implode("\n", $lines), $secret);
        if (!hash_equals($calculated, strtolower($hash))) {
            throw new HttpException(401, 'initData imzosi noto\'g\'ri');
        }
        $authDate = (int) ($pairs['auth_date'] ?? 0);
        $now = $now ?? time();
        if ($authDate <= 0 || ($now - $authDate) > $maxAge) {
            throw new HttpException(401, 'initData muddati tugagan. Ilovani qayta oching.');
        }
        $user = json_decode($pairs['user'] ?? 'null', true);
        if (!is_array($user) || !isset($user['id'])) {
            throw new HttpException(401, 'Telegram foydalanuvchisi aniqlanmadi');
        }
        return ['user' => $user, 'auth_date' => $authDate];
    }

    public static function login(array $user): array
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['uid'] = (int) $user['id'];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        self::resetCache();
        Database::exec('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$user['id']]);
        $me = self::user();
        if ($me === null) {
            throw new HttpException(401, 'Sessiya xatosi');
        }
        return $me;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        self::resetCache();
    }

    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$current;
        }
        self::$loaded = true;
        $uid = $_SESSION['uid'] ?? null;
        if (!$uid) {
            return null;
        }
        $row = Database::one(
            'SELECT u.id, u.telegram_id, u.full_name, u.username, u.role_code, u.is_active, r.name AS role_name
               FROM users u JOIN roles r ON r.code = u.role_code
              WHERE u.id = ? AND u.is_active = 1',
            [(int) $uid]
        );
        if ($row === null) {
            return null;
        }
        $perms = Database::all('SELECT permission_code FROM role_permissions WHERE role_code = ?', [$row['role_code']]);
        $row['permissions'] = array_column($perms, 'permission_code');
        $row['csrf'] = $_SESSION['csrf'] ?? '';
        self::$current = $row;
        return $row;
    }

    public static function require(): array
    {
        $user = self::user();
        if ($user === null) {
            throw new HttpException(401, 'Avval tizimga kiring');
        }
        return $user;
    }

    public static function can(string $permission): bool
    {
        $user = self::user();
        return $user !== null && in_array($permission, $user['permissions'], true);
    }

    public static function assertCsrf(): void
    {
        $sent = Request::header('X-CSRF-Token') ?? '';
        $expected = $_SESSION['csrf'] ?? '';
        if ($expected === '' || $sent === '' || !hash_equals($expected, $sent)) {
            throw new HttpException(419, 'CSRF token noto\'g\'ri yoki eskirgan. Sahifani yangilang.');
        }
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u === null ? null : (int) $u['id'];
    }

    public static function resetCache(): void
    {
        self::$current = null;
        self::$loaded = false;
    }
}

final class Audit
{
    public static function log(string $action, string $entity, ?int $entityId = null, array $details = []): void
    {
        Database::insert(
            'INSERT INTO audit_logs (user_id, action, entity, entity_id, details, ip, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())',
            [Auth::id(), $action, $entity, $entityId, $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null, Request::ip()]
        );
    }
}

final class Router
{
    private $routes = [];

    public function add(string $method, string $pattern, array $handler, ?string $permission = null, bool $public = false): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'regex' => '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#',
            'handler' => $handler,
            'permission' => $permission,
            'public' => $public,
        ];
    }

    public function get(string $p, array $h, ?string $perm = null, bool $public = false): void
    {
        $this->add('GET', $p, $h, $perm, $public);
    }

    public function post(string $p, array $h, ?string $perm = null, bool $public = false): void
    {
        $this->add('POST', $p, $h, $perm, $public);
    }

    public function put(string $p, array $h, ?string $perm = null): void
    {
        $this->add('PUT', $p, $h, $perm);
    }

    public function delete(string $p, array $h, ?string $perm = null): void
    {
        $this->add('DELETE', $p, $h, $perm);
    }

    public function dispatch(string $method, string $path): void
    {
        $pathMatched = false;
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $m)) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $method) {
                continue;
            }
            if (!$route['public']) {
                Auth::require();
                if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    Auth::assertCsrf();
                }
                if ($route['permission'] !== null && !Auth::can($route['permission'])) {
                    throw new HttpException(403, 'Bu amal uchun ruxsatingiz yo\'q');
                }
            }
            $params = array_filter($m, static function ($k) {
                return is_string($k);
            }, ARRAY_FILTER_USE_KEY);
            $class = $route['handler'][0];
            $data = (new $class())->{$route['handler'][1]}($params);
            if ($data instanceof RawResponse) {
                $data->send();
                return;
            }
            Response::json(['ok' => true, 'data' => $data]);
            return;
        }
        if ($pathMatched) {
            throw new HttpException(405, 'Metod ruxsat etilmagan');
        }
        throw new HttpException(404, 'Manzil topilmadi');
    }
}

/** Ro'yxat (list) yoki assotsiativ massivmi — PHP 7.4 uchun array_is_list o'rnida. */
function is_list(array $a): bool
{
    $i = 0;
    foreach ($a as $k => $_) {
        if ($k !== $i++) {
            return false;
        }
    }
    return true;
}

// ============================================================================
// SERVISLAR
// ============================================================================

/**
 * Xom ashyo ombori: kirim (partiyalar), FIFO chiqim, go'sht tozalash, inventarizatsiya.
 * consume* metodlari tranzaksiya ichida chaqiriladi.
 */
final class InventoryService
{
    const EPS = 0.0005;

    public static function overview(): array
    {
        $rows = Database::all(
            'SELECT i.id, i.name, i.category, i.unit, i.min_stock, i.is_active,
                    COALESCE(SUM(b.remaining_qty), 0) AS stock, COALESCE(SUM(b.remaining_cost), 0) AS stock_value
               FROM ingredients i LEFT JOIN inventory_batches b ON b.ingredient_id = i.id
              GROUP BY i.id, i.name, i.category, i.unit, i.min_stock, i.is_active
              ORDER BY i.category, i.name'
        );
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['min_stock'] = (float) $r['min_stock'];
            $r['stock'] = (float) $r['stock'];
            $r['stock_value'] = round((float) $r['stock_value'], 2);
            $r['avg_unit_cost'] = $r['stock'] > self::EPS ? round($r['stock_value'] / $r['stock'], 4) : 0.0;
            $r['is_low'] = $r['min_stock'] > 0 && $r['stock'] <= $r['min_stock'];
            $r['is_active'] = (bool) $r['is_active'];
        }
        unset($r);
        return $rows;
    }

    public static function lowStock(): array
    {
        return array_values(array_filter(self::overview(), static function ($r) {
            return $r['is_low'];
        }));
    }

    public static function stockOf(int $ingredientId): float
    {
        return round((float) Database::value(
            'SELECT COALESCE(SUM(remaining_qty), 0) FROM inventory_batches WHERE ingredient_id = ?',
            [$ingredientId]
        ), 3);
    }

    public static function lastUnitCost(int $ingredientId): float
    {
        $price = Database::value(
            'SELECT pi.unit_price FROM inventory_batches b JOIN purchase_items pi ON pi.id = b.purchase_item_id
              WHERE b.ingredient_id = ? ORDER BY b.received_at DESC, b.id DESC LIMIT 1',
            [$ingredientId]
        );
        return $price === null ? 0.0 : (float) $price;
    }

    public static function addPurchase(array $d): array
    {
        $userId = Auth::id();
        return Database::transaction(function () use ($d, $userId) {
            $total = 0.0;
            $prepared = [];
            foreach ($d['items'] as $i => $item) {
                $ing = Database::one('SELECT id, name, is_active FROM ingredients WHERE id = ? FOR UPDATE', [$item['ingredient_id']]);
                if ($ing === null || !(bool) $ing['is_active']) {
                    throw new ValidationException(["items.$i.ingredient_id" => 'Ingredient topilmadi yoki faol emas']);
                }
                $lineTotal = round($item['quantity'] * $item['unit_price'], 2);
                $total += $lineTotal;
                $prepared[] = ['ing' => $ing, 'qty' => $item['quantity'], 'price' => $item['unit_price'], 'total' => $lineTotal];
            }
            if (!$prepared) {
                throw new ValidationException(['items' => 'Kamida bitta qator kerak']);
            }
            $purchaseId = Database::insert(
                'INSERT INTO purchases (supplier_id, purchase_date, total_amount, note, created_by, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
                [$d['supplier_id'] ?? null, $d['purchase_date'], round($total, 2), $d['note'] ?? null, $userId]
            );
            $receivedAt = $d['purchase_date'] . ' ' . date('H:i:s');
            foreach ($prepared as $p) {
                $itemId = Database::insert(
                    'INSERT INTO purchase_items (purchase_id, ingredient_id, quantity, unit_price, line_total) VALUES (?, ?, ?, ?, ?)',
                    [$purchaseId, $p['ing']['id'], $p['qty'], $p['price'], $p['total']]
                );
                $batchId = Database::insert(
                    "INSERT INTO inventory_batches (ingredient_id, purchase_item_id, source, initial_qty, remaining_qty, remaining_cost, received_at, created_at)
                     VALUES (?, ?, 'purchase', ?, ?, ?, ?, NOW())",
                    [$p['ing']['id'], $itemId, $p['qty'], $p['qty'], $p['total'], $receivedAt]
                );
                Database::insert(
                    "INSERT INTO inventory_movements (ingredient_id, batch_id, movement_type, qty, amount, ref_type, ref_id, created_by, created_at)
                     VALUES (?, ?, 'purchase', ?, ?, 'purchase', ?, ?, NOW())",
                    [$p['ing']['id'], $batchId, $p['qty'], $p['total'], $purchaseId, $userId]
                );
            }
            Audit::log('purchase.create', 'purchase', $purchaseId, ['total' => round($total, 2), 'lines' => count($prepared)]);
            return ['id' => $purchaseId, 'total_amount' => round($total, 2)];
        });
    }

    /** FIFO chiqim. Qaytaradi: sarflangan qiymat (UZS). */
    public static function consumeFifo(int $ingredientId, float $qty, string $refType, int $refId, ?int $userId, string $movementType = 'consumption'): float
    {
        $qty = round($qty, 3);
        if ($qty <= self::EPS) {
            return 0.0;
        }
        $ing = Database::one('SELECT name, unit FROM ingredients WHERE id = ? FOR UPDATE', [$ingredientId]);
        if ($ing === null) {
            throw new HttpException(422, 'Ingredient topilmadi');
        }
        $batches = Database::all(
            'SELECT id, remaining_qty, remaining_cost FROM inventory_batches
              WHERE ingredient_id = ? AND remaining_qty > 0 ORDER BY received_at ASC, id ASC FOR UPDATE',
            [$ingredientId]
        );
        $need = $qty;
        $total = 0.0;
        foreach ($batches as $b) {
            if ($need <= self::EPS) {
                break;
            }
            $available = (float) $b['remaining_qty'];
            $availableCost = (float) $b['remaining_cost'];
            $take = min($available, $need);
            $cost = ($take >= $available - self::EPS) ? $availableCost : round($take * $availableCost / $available, 2);
            Database::exec(
                'UPDATE inventory_batches SET remaining_qty = remaining_qty - ?, remaining_cost = remaining_cost - ? WHERE id = ?',
                [self::fmt($take), $cost, $b['id']]
            );
            Database::insert(
                'INSERT INTO inventory_movements (ingredient_id, batch_id, movement_type, qty, amount, ref_type, ref_id, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())',
                [$ingredientId, $b['id'], $movementType, '-' . self::fmt($take), -$cost, $refType, $refId, $userId]
            );
            $total += $cost;
            $need = round($need - $take, 3);
        }
        if ($need > self::EPS) {
            $short = round($need, 3);
            throw new ValidationException(
                ['qty' => "Omborda yetarli emas: {$ing['name']} (yetishmaydi: $short {$ing['unit']})"],
                "Omborda yetarli emas: {$ing['name']}"
            );
        }
        return round($total, 2);
    }

    /** Go'sht tozalash: sof = yalpi − (suyak + yog' + chiqindi); tannarx sof go'shtga o'tadi. */
    public static function trimMeat(int $batchId, array $d): array
    {
        $userId = Auth::id();
        return Database::transaction(function () use ($batchId, $d, $userId) {
            $batch = Database::one(
                'SELECT b.*, i.category, i.name FROM inventory_batches b JOIN ingredients i ON i.id = b.ingredient_id WHERE b.id = ? FOR UPDATE',
                [$batchId]
            );
            if ($batch === null) {
                throw new HttpException(404, 'Partiya topilmadi');
            }
            if ($batch['category'] !== 'meat') {
                throw new ValidationException(['batch_id' => 'Faqat go\'sht partiyasini tozalash mumkin']);
            }
            if (Database::value('SELECT id FROM meat_trimmings WHERE batch_id = ?', [$batchId])) {
                throw new ValidationException(['batch_id' => 'Bu partiya allaqachon tozalangan']);
            }
            if (abs((float) $batch['remaining_qty'] - (float) $batch['initial_qty']) > self::EPS) {
                throw new ValidationException(['batch_id' => 'Partiyadan sarf boshlangan — avval tozalash kerak edi']);
            }
            $gross = (float) $batch['initial_qty'];
            $bone = round((float) ($d['bone_qty'] ?? 0), 3);
            $fat = round((float) ($d['fat_qty'] ?? 0), 3);
            $waste = round((float) ($d['waste_qty'] ?? 0), 3);
            $net = round($gross - $bone - $fat - $waste, 3);
            if ($bone < 0 || $fat < 0 || $waste < 0) {
                throw new ValidationException(['bone_qty' => 'Miqdor manfiy bo\'lishi mumkin emas']);
            }
            if ($net <= 0) {
                throw new ValidationException(['net_qty' => 'Sof go\'sht miqdori 0 dan katta bo\'lishi kerak']);
            }
            $cost = (float) $batch['remaining_cost'];
            $unitCost = $cost / $gross;
            Database::insert(
                'INSERT INTO meat_trimmings (batch_id, gross_qty, bone_qty, fat_qty, waste_qty, net_qty, note, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())',
                [$batchId, $gross, $bone, $fat, $waste, $net, $d['note'] ?? null, $userId]
            );
            Database::exec('UPDATE inventory_batches SET remaining_qty = ? WHERE id = ?', [$net, $batchId]);
            foreach (['bone' => $bone, 'fat' => $fat, 'waste' => $waste] as $part => $q) {
                if ($q <= 0) {
                    continue;
                }
                Database::insert(
                    "INSERT INTO inventory_movements (ingredient_id, batch_id, movement_type, qty, amount, ref_type, ref_id, created_by, created_at)
                     VALUES (?, ?, 'trim_loss', ?, ?, 'trim', ?, ?, NOW())",
                    [$batch['ingredient_id'], $batchId, -$q, -round($q * $unitCost, 2), $batchId, $userId]
                );
            }
            Audit::log('meat.trim', 'inventory_batch', $batchId, compact('gross', 'bone', 'fat', 'waste', 'net'));
            return [
                'batch_id' => $batchId, 'gross_qty' => $gross, 'bone_qty' => $bone, 'fat_qty' => $fat,
                'waste_qty' => $waste, 'net_qty' => $net, 'net_unit_cost' => round($cost / $net, 4),
            ];
        });
    }

    public static function stocktake(array $d): array
    {
        $userId = Auth::id();
        return Database::transaction(function () use ($d, $userId) {
            $stId = Database::insert(
                'INSERT INTO stocktakes (stocktake_date, note, created_by, created_at) VALUES (?, ?, ?, NOW())',
                [$d['stocktake_date'], $d['note'] ?? null, $userId]
            );
            $results = [];
            foreach ($d['items'] as $item) {
                $ing = Database::one('SELECT id, name FROM ingredients WHERE id = ? FOR UPDATE', [$item['ingredient_id']]);
                if ($ing === null) {
                    throw new ValidationException(['items' => 'Ingredient topilmadi']);
                }
                $system = self::stockOf((int) $ing['id']);
                $counted = round((float) $item['counted_qty'], 3);
                $diff = round($counted - $system, 3);
                $amount = 0.0;
                if ($diff < -self::EPS) {
                    $amount = -self::consumeFifo((int) $ing['id'], -$diff, 'stocktake', $stId, $userId, 'stocktake_out');
                } elseif ($diff > self::EPS) {
                    $amount = round($diff * self::lastUnitCost((int) $ing['id']), 2);
                    $batchId = Database::insert(
                        "INSERT INTO inventory_batches (ingredient_id, source, initial_qty, remaining_qty, remaining_cost, received_at, created_at)
                         VALUES (?, 'stocktake', ?, ?, ?, NOW(), NOW())",
                        [$ing['id'], $diff, $diff, $amount]
                    );
                    Database::insert(
                        "INSERT INTO inventory_movements (ingredient_id, batch_id, movement_type, qty, amount, ref_type, ref_id, created_by, created_at)
                         VALUES (?, ?, 'stocktake_in', ?, ?, 'stocktake', ?, ?, NOW())",
                        [$ing['id'], $batchId, $diff, $amount, $stId, $userId]
                    );
                }
                Database::insert(
                    'INSERT INTO stocktake_items (stocktake_id, ingredient_id, system_qty, counted_qty, diff_qty, amount) VALUES (?, ?, ?, ?, ?, ?)',
                    [$stId, $ing['id'], $system, $counted, $diff, $amount]
                );
                $results[] = ['ingredient' => $ing['name'], 'system_qty' => $system, 'counted_qty' => $counted, 'diff_qty' => $diff];
            }
            Audit::log('stocktake.create', 'stocktake', $stId, ['items' => count($results)]);
            return ['id' => $stId, 'items' => $results];
        });
    }

    public static function batches(?int $ingredientId = null, bool $onlyMeat = false, bool $onlyOpen = true): array
    {
        $where = [];
        $params = [];
        if ($ingredientId) {
            $where[] = 'b.ingredient_id = ?';
            $params[] = $ingredientId;
        }
        if ($onlyMeat) {
            $where[] = "i.category = 'meat'";
        }
        if ($onlyOpen) {
            $where[] = 'b.remaining_qty > 0';
        }
        $rows = Database::all(
            'SELECT b.id, b.ingredient_id, b.source, b.initial_qty, b.remaining_qty, b.remaining_cost, b.received_at,
                    i.name AS ingredient_name, i.category, i.unit,
                    t.id AS trimming_id, t.bone_qty, t.fat_qty, t.waste_qty, t.net_qty
               FROM inventory_batches b JOIN ingredients i ON i.id = b.ingredient_id
          LEFT JOIN meat_trimmings t ON t.batch_id = b.id'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY b.received_at DESC, b.id DESC LIMIT 300',
            $params
        );
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['initial_qty'] = (float) $r['initial_qty'];
            $r['remaining_qty'] = (float) $r['remaining_qty'];
            $r['remaining_cost'] = (float) $r['remaining_cost'];
            $r['unit_cost'] = $r['remaining_qty'] > self::EPS ? round($r['remaining_cost'] / $r['remaining_qty'], 4) : 0.0;
            $r['can_trim'] = $r['category'] === 'meat' && $r['trimming_id'] === null
                && abs($r['remaining_qty'] - $r['initial_qty']) <= self::EPS;
        }
        unset($r);
        return $rows;
    }

    private static function fmt(float $v): string
    {
        return number_format($v, 3, '.', '');
    }
}

/** Mahsulotlar va retsept versiyalari (versiya yozilgach o'zgarmaydi). */
final class RecipeService
{
    public static function products(bool $activeOnly = false): array
    {
        $rows = Database::all(
            'SELECT p.id, p.code, p.name, p.product_type, p.sale_price, p.is_active,
                    rv.id AS version_id, rv.version_no, rv.yield_qty,
                    (SELECT COALESCE(SUM(remaining_qty), 0) FROM product_batches pb WHERE pb.product_id = p.id) AS finished_stock
               FROM products p
          LEFT JOIN recipe_versions rv ON rv.product_id = p.id AND rv.is_active = 1
              ' . ($activeOnly ? 'WHERE p.is_active = 1' : '') . '
              ORDER BY p.product_type, p.name'
        );
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['sale_price'] = (float) $r['sale_price'];
            $r['is_active'] = (bool) $r['is_active'];
            $r['finished_stock'] = (int) $r['finished_stock'];
            $r['has_recipe'] = $r['version_id'] !== null;
        }
        unset($r);
        return $rows;
    }

    public static function findProduct(int $id): array
    {
        $p = Database::one('SELECT * FROM products WHERE id = ?', [$id]);
        if ($p === null) {
            throw new HttpException(404, 'Mahsulot topilmadi');
        }
        return $p;
    }

    public static function saveProduct(?int $id, array $d): int
    {
        $dup = Database::value('SELECT id FROM products WHERE code = ?', [$d['code']]);
        if ($dup && (int) $dup !== (int) $id) {
            throw new ValidationException(['code' => 'Bu kod band']);
        }
        if ($id === null) {
            $newId = Database::insert(
                'INSERT INTO products (code, name, product_type, sale_price, is_active, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
                [$d['code'], $d['name'], $d['product_type'], $d['sale_price'], $d['is_active'] ?? 1]
            );
            Audit::log('product.create', 'product', $newId, $d);
            return $newId;
        }
        self::findProduct($id);
        Database::exec(
            'UPDATE products SET code = ?, name = ?, product_type = ?, sale_price = ?, is_active = ? WHERE id = ?',
            [$d['code'], $d['name'], $d['product_type'], $d['sale_price'], $d['is_active'] ?? 1, $id]
        );
        Audit::log('product.update', 'product', $id, $d);
        return $id;
    }

    public static function activeVersion(int $productId): ?array
    {
        $v = Database::one('SELECT * FROM recipe_versions WHERE product_id = ? AND is_active = 1 LIMIT 1', [$productId]);
        return $v === null ? null : self::withItems($v);
    }

    public static function versions(int $productId): array
    {
        $rows = Database::all(
            'SELECT rv.*, u.full_name AS created_by_name FROM recipe_versions rv LEFT JOIN users u ON u.id = rv.created_by
              WHERE rv.product_id = ? ORDER BY rv.version_no DESC',
            [$productId]
        );
        return array_map(static function ($v) {
            return RecipeService::withItems($v);
        }, $rows);
    }

    public static function createVersion(int $productId, array $d): int
    {
        $userId = Auth::id();
        self::findProduct($productId);
        return Database::transaction(function () use ($productId, $d, $userId) {
            $seen = [];
            foreach ($d['items'] as $i => $item) {
                if (isset($seen[$item['ingredient_id']])) {
                    throw new ValidationException(["items.$i.ingredient_id" => 'Bir masalliq ikki marta kiritilgan']);
                }
                $seen[$item['ingredient_id']] = true;
                $active = Database::value('SELECT is_active FROM ingredients WHERE id = ?', [$item['ingredient_id']]);
                if ($active === null || !(bool) $active) {
                    throw new ValidationException(["items.$i.ingredient_id" => 'Masalliq topilmadi yoki faol emas']);
                }
            }
            if (!$d['items']) {
                throw new ValidationException(['items' => 'Retseptda kamida bitta masalliq bo\'lishi kerak']);
            }
            $next = (int) Database::value('SELECT COALESCE(MAX(version_no), 0) + 1 FROM recipe_versions WHERE product_id = ?', [$productId]);
            Database::exec('UPDATE recipe_versions SET is_active = 0 WHERE product_id = ?', [$productId]);
            $versionId = Database::insert(
                'INSERT INTO recipe_versions (product_id, version_no, yield_qty, note, is_active, created_by, created_at) VALUES (?, ?, ?, ?, 1, ?, NOW())',
                [$productId, $next, $d['yield_qty'], $d['note'] ?? null, $userId]
            );
            foreach ($d['items'] as $item) {
                Database::insert(
                    'INSERT INTO recipe_items (recipe_version_id, ingredient_id, quantity) VALUES (?, ?, ?)',
                    [$versionId, $item['ingredient_id'], $item['quantity']]
                );
            }
            Audit::log('recipe.version', 'recipe_version', $versionId, ['product_id' => $productId, 'version_no' => $next]);
            return $versionId;
        });
    }

    /** Taxminiy tannarx: oxirgi kirim narxlari bo'yicha (haqiqiysi — FIFO). */
    public static function costEstimate(array $version): array
    {
        $total = 0.0;
        $items = [];
        foreach ($version['items'] as $item) {
            $price = (float) Database::value(
                'SELECT pi.unit_price FROM purchase_items pi JOIN purchases p ON p.id = pi.purchase_id
                  WHERE pi.ingredient_id = ? ORDER BY p.purchase_date DESC, pi.id DESC LIMIT 1',
                [$item['ingredient_id']]
            );
            $lineCost = round($price * (float) $item['quantity'], 2);
            $total += $lineCost;
            $items[] = array_merge($item, ['unit_price' => $price, 'line_cost' => $lineCost]);
        }
        $yield = (float) $version['yield_qty'];
        return ['items' => $items, 'batch_cost' => round($total, 2), 'unit_cost' => $yield > 0 ? round($total / $yield, 4) : 0.0];
    }

    public static function withItems(array $v): array
    {
        $v['id'] = (int) $v['id'];
        $v['product_id'] = (int) $v['product_id'];
        $v['version_no'] = (int) $v['version_no'];
        $v['yield_qty'] = (float) $v['yield_qty'];
        $v['is_active'] = (bool) $v['is_active'];
        $v['items'] = array_map(static function ($i) {
            $i['ingredient_id'] = (int) $i['ingredient_id'];
            $i['quantity'] = (float) $i['quantity'];
            return $i;
        }, Database::all(
            'SELECT ri.ingredient_id, ri.quantity, i.name AS ingredient_name, i.unit, i.category
               FROM recipe_items ri JOIN ingredients i ON i.id = ri.ingredient_id
              WHERE ri.recipe_version_id = ? ORDER BY i.category, i.name',
            [$v['id']]
        ));
        return $v;
    }
}

/** Ishlab chiqarish: retsept × porsiya FIFO bo'yicha sarflanadi, tayyor mahsulot partiyasi ochiladi. */
final class ProductionService
{
    public static function list(array $f): array
    {
        $where = ['pb.production_date BETWEEN ? AND ?'];
        $params = [$f['from'], $f['to']];
        if (!empty($f['product_id'])) {
            $where[] = 'pb.product_id = ?';
            $params[] = (int) $f['product_id'];
        }
        $rows = Database::all(
            'SELECT pb.*, p.name AS product_name, p.product_type, rv.version_no, u.full_name AS created_by_name
               FROM production_batches pb
               JOIN products p ON p.id = pb.product_id
               JOIN recipe_versions rv ON rv.id = pb.recipe_version_id
          LEFT JOIN users u ON u.id = pb.created_by
              WHERE ' . implode(' AND ', $where) . '
              ORDER BY pb.production_date DESC, pb.id DESC LIMIT 300',
            $params
        );
        return array_map([self::class, 'shape'], $rows);
    }

    public static function create(array $d): array
    {
        $userId = Auth::id();
        $defect = (int) ($d['defect_qty'] ?? 0);
        $waste = (int) ($d['waste_qty'] ?? 0);
        $produced = (int) $d['produced_qty'];
        if ($defect + $waste > $produced) {
            throw new ValidationException(['produced_qty' => 'Brak va chiqindi ishlab chiqarilgandan ko\'p bo\'lolmaydi']);
        }
        $finished = $produced - $defect - $waste;
        if ($finished <= 0) {
            throw new ValidationException(['produced_qty' => 'Tayyor mahsulot 0 dan katta bo\'lishi kerak']);
        }
        return Database::transaction(function () use ($d, $userId, $defect, $waste, $produced, $finished) {
            $product = RecipeService::findProduct((int) $d['product_id']);
            if (!(bool) $product['is_active']) {
                throw new ValidationException(['product_id' => 'Mahsulot faol emas']);
            }
            $version = RecipeService::activeVersion((int) $product['id']);
            if ($version === null) {
                throw new ValidationException(['product_id' => 'Bu mahsulot uchun faol retsept yo\'q']);
            }
            $portions = round((float) $d['portions'], 3);
            $planned = (int) round((float) $version['yield_qty'] * $portions);
            $prodId = Database::insert(
                'INSERT INTO production_batches (product_id, recipe_version_id, production_date, portions, planned_qty, produced_qty,
                        defect_qty, waste_qty, finished_qty, input_cost, unit_cost, note, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?, ?, NOW())',
                [$product['id'], $version['id'], $d['production_date'], $portions, $planned, $produced, $defect, $waste, $finished, $d['note'] ?? null, $userId]
            );
            $inputCost = 0.0;
            foreach ($version['items'] as $item) {
                $inputCost += InventoryService::consumeFifo((int) $item['ingredient_id'], (float) $item['quantity'] * $portions, 'production', $prodId, $userId);
            }
            $inputCost = round($inputCost, 2);
            $unitCost = round($inputCost / $finished, 4);
            Database::exec('UPDATE production_batches SET input_cost = ?, unit_cost = ? WHERE id = ?', [$inputCost, $unitCost, $prodId]);
            Database::insert(
                'INSERT INTO product_batches (product_id, production_id, initial_qty, remaining_qty, remaining_cost, produced_at) VALUES (?, ?, ?, ?, ?, ?)',
                [$product['id'], $prodId, $finished, $finished, $inputCost, $d['production_date'] . ' ' . date('H:i:s')]
            );
            Audit::log('production.create', 'production', $prodId, [
                'product' => $product['name'], 'produced' => $produced, 'finished' => $finished, 'input_cost' => $inputCost,
            ]);
            return self::shape(Database::one(
                'SELECT pb.*, p.name AS product_name, p.product_type, rv.version_no, NULL AS created_by_name
                   FROM production_batches pb JOIN products p ON p.id = pb.product_id
                   JOIN recipe_versions rv ON rv.id = pb.recipe_version_id WHERE pb.id = ?',
                [$prodId]
            ));
        });
    }

    public static function shape(array $r): array
    {
        foreach (['id', 'product_id', 'recipe_version_id', 'planned_qty', 'produced_qty', 'defect_qty', 'waste_qty', 'finished_qty'] as $k) {
            if (isset($r[$k])) {
                $r[$k] = (int) $r[$k];
            }
        }
        $r['portions'] = (float) $r['portions'];
        $r['input_cost'] = (float) $r['input_cost'];
        $r['unit_cost'] = (float) $r['unit_cost'];
        $r['plan_diff'] = $r['produced_qty'] - $r['planned_qty'];
        return $r;
    }
}

/** Savdo: tayyor mahsulot FIFO bo'yicha; qaytarish shu partiyaga tannarxi bilan qaytadi. */
final class SalesService
{
    public static function list(array $f): array
    {
        $rows = Database::all(
            'SELECT s.id, s.sold_at, s.status, s.total_amount, s.cost_amount, s.note, s.cancel_reason, s.cancelled_at,
                    u.full_name AS created_by_name, COUNT(si.id) AS line_count,
                    COALESCE(SUM(si.quantity - si.returned_qty), 0) AS qty,
                    COALESCE(SUM(si.line_total - si.refunded_amount), 0) AS net_amount
               FROM sales s
          LEFT JOIN sale_items si ON si.sale_id = s.id
          LEFT JOIN users u ON u.id = s.created_by
              WHERE s.sold_at BETWEEN ? AND ?
              GROUP BY s.id, s.sold_at, s.status, s.total_amount, s.cost_amount, s.note, s.cancel_reason, s.cancelled_at, u.full_name
              ORDER BY s.sold_at DESC, s.id DESC LIMIT 300',
            [$f['from'] . ' 00:00:00', $f['to'] . ' 23:59:59']
        );
        return array_map(static function ($r) {
            $r['id'] = (int) $r['id'];
            $r['total_amount'] = (float) $r['total_amount'];
            $r['cost_amount'] = (float) $r['cost_amount'];
            $r['net_amount'] = (float) $r['net_amount'];
            $r['qty'] = (int) $r['qty'];
            $r['lines'] = (int) $r['line_count'];
            unset($r['line_count']);
            return $r;
        }, $rows);
    }

    public static function get(int $id): array
    {
        $sale = Database::one('SELECT * FROM sales WHERE id = ?', [$id]);
        if ($sale === null) {
            throw new HttpException(404, 'Savdo topilmadi');
        }
        $sale['id'] = (int) $sale['id'];
        $sale['total_amount'] = (float) $sale['total_amount'];
        $sale['cost_amount'] = (float) $sale['cost_amount'];
        $sale['items'] = Database::all(
            'SELECT si.*, p.name AS product_name FROM sale_items si JOIN products p ON p.id = si.product_id WHERE si.sale_id = ? ORDER BY si.id',
            [$id]
        );
        foreach ($sale['items'] as &$it) {
            $it['id'] = (int) $it['id'];
            $it['quantity'] = (int) $it['quantity'];
            $it['returned_qty'] = (int) $it['returned_qty'];
            $it['remaining_qty'] = $it['quantity'] - $it['returned_qty'];
            foreach (['unit_price', 'discount_amount', 'line_total', 'cost_amount', 'refunded_amount', 'returned_cost'] as $k) {
                $it[$k] = (float) $it[$k];
            }
        }
        unset($it);
        $sale['returns'] = Database::all(
            'SELECT sr.id, sr.sale_item_id, sr.quantity, sr.refund_amount, sr.reason, sr.created_at, u.full_name AS by_name
               FROM sale_returns sr LEFT JOIN users u ON u.id = sr.created_by WHERE sr.sale_id = ? ORDER BY sr.id DESC',
            [$id]
        );
        return $sale;
    }

    public static function finishedStock(): array
    {
        return Database::all(
            'SELECT p.id, p.name, p.product_type, p.sale_price,
                    COALESCE(SUM(pb.remaining_qty), 0) AS qty, COALESCE(SUM(pb.remaining_cost), 0) AS value
               FROM products p LEFT JOIN product_batches pb ON pb.product_id = p.id
              WHERE p.is_active = 1
              GROUP BY p.id, p.name, p.product_type, p.sale_price ORDER BY p.product_type, p.name'
        );
    }

    public static function create(array $d): array
    {
        $userId = Auth::id();
        return Database::transaction(function () use ($d, $userId) {
            $saleId = Database::insert(
                "INSERT INTO sales (sold_at, status, total_amount, cost_amount, note, created_by, created_at) VALUES (?, 'completed', 0, 0, ?, ?, NOW())",
                [$d['sold_at'] ?? date('Y-m-d H:i:s'), $d['note'] ?? null, $userId]
            );
            $total = 0.0;
            $cost = 0.0;
            $discountTotal = 0.0;
            foreach ($d['items'] as $i => $item) {
                $product = RecipeService::findProduct((int) $item['product_id']);
                if (!(bool) $product['is_active']) {
                    throw new ValidationException(["items.$i.product_id" => 'Mahsulot faol emas']);
                }
                $qty = (int) $item['quantity'];
                $price = (isset($item['unit_price']) && $item['unit_price'] !== null)
                    ? round((float) $item['unit_price'], 2) : (float) $product['sale_price'];
                $discount = round((float) ($item['discount_amount'] ?? 0), 2);
                $gross = round($qty * $price, 2);
                if ($discount < 0 || $discount > $gross) {
                    throw new ValidationException(["items.$i.discount_amount" => 'Chegirma noto\'g\'ri']);
                }
                $lineTotal = round($gross - $discount, 2);
                $itemId = Database::insert(
                    'INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, discount_amount, line_total, cost_amount, returned_qty, refunded_amount, returned_cost)
                     VALUES (?, ?, ?, ?, ?, ?, 0, 0, 0, 0)',
                    [$saleId, $product['id'], $qty, $price, $discount, $lineTotal]
                );
                $lineCost = self::consumeFinished((int) $product['id'], $qty, $itemId, $product['name']);
                Database::exec('UPDATE sale_items SET cost_amount = ? WHERE id = ?', [$lineCost, $itemId]);
                $total += $lineTotal;
                $cost += $lineCost;
                $discountTotal += $discount;
                if ($discount > 0) {
                    Audit::log('sale.discount', 'sale', $saleId, ['product' => $product['name'], 'discount' => $discount]);
                }
            }
            Database::exec('UPDATE sales SET total_amount = ?, cost_amount = ? WHERE id = ?', [round($total, 2), round($cost, 2), $saleId]);
            Audit::log('sale.create', 'sale', $saleId, ['total' => round($total, 2), 'discount' => round($discountTotal, 2)]);
            return self::get($saleId);
        });
    }

    public static function returnItem(int $saleId, int $saleItemId, int $qty, ?string $reason): array
    {
        $userId = Auth::id();
        return Database::transaction(function () use ($saleId, $saleItemId, $qty, $reason, $userId) {
            $sale = Database::one('SELECT id, status FROM sales WHERE id = ? FOR UPDATE', [$saleId]);
            if ($sale === null) {
                throw new HttpException(404, 'Savdo topilmadi');
            }
            if ($sale['status'] !== 'completed') {
                throw new ValidationException(['sale' => 'Bekor qilingan savdodan qaytarish mumkin emas']);
            }
            $it = Database::one('SELECT * FROM sale_items WHERE id = ? AND sale_id = ? FOR UPDATE', [$saleItemId, $saleId]);
            if ($it === null) {
                throw new HttpException(404, 'Savdo qatori topilmadi');
            }
            $remaining = (int) $it['quantity'] - (int) $it['returned_qty'];
            if ($qty <= 0 || $qty > $remaining) {
                throw new ValidationException(['quantity' => "Qaytarish miqdori 1 dan $remaining gacha bo'lishi kerak"]);
            }
            $srId = self::applyReturn($saleId, $it, $qty, $reason, $userId);
            Audit::log('sale.return', 'sale', $saleId, ['item' => $saleItemId, 'qty' => $qty, 'return_id' => $srId]);
            return self::get($saleId);
        });
    }

    public static function cancel(int $saleId, string $reason): array
    {
        $userId = Auth::id();
        return Database::transaction(function () use ($saleId, $reason, $userId) {
            $sale = Database::one('SELECT id, status FROM sales WHERE id = ? FOR UPDATE', [$saleId]);
            if ($sale === null) {
                throw new HttpException(404, 'Savdo topilmadi');
            }
            if ($sale['status'] !== 'completed') {
                throw new ValidationException(['sale' => 'Savdo allaqachon bekor qilingan']);
            }
            foreach (Database::all('SELECT * FROM sale_items WHERE sale_id = ? FOR UPDATE', [$saleId]) as $it) {
                $rem = (int) $it['quantity'] - (int) $it['returned_qty'];
                if ($rem > 0) {
                    self::applyReturn($saleId, $it, $rem, 'Bekor qilish: ' . $reason, $userId);
                }
            }
            Database::exec(
                "UPDATE sales SET status = 'cancelled', cancelled_by = ?, cancelled_at = NOW(), cancel_reason = ? WHERE id = ?",
                [$userId, $reason, $saleId]
            );
            Audit::log('sale.cancel', 'sale', $saleId, ['reason' => $reason]);
            return self::get($saleId);
        });
    }

    /** Qaytarish: tannarx partiyaga qaytadi, summa proporsional qaytariladi. */
    private static function applyReturn(int $saleId, array $it, int $qty, ?string $reason, ?int $userId): int
    {
        $remaining = (int) $it['quantity'] - (int) $it['returned_qty'];
        $restored = self::restoreFinished((int) $it['id'], $qty);
        $netRevenue = round((float) $it['line_total'] - (float) $it['refunded_amount'], 2);
        $refund = $qty === $remaining ? $netRevenue : round($netRevenue * $qty / $remaining, 2);
        Database::exec(
            'UPDATE sale_items SET returned_qty = returned_qty + ?, refunded_amount = refunded_amount + ?, returned_cost = returned_cost + ? WHERE id = ?',
            [$qty, $refund, $restored, $it['id']]
        );
        return Database::insert(
            'INSERT INTO sale_returns (sale_id, sale_item_id, quantity, refund_amount, cost_restored, reason, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
            [$saleId, $it['id'], $qty, $refund, $restored, $reason, $userId]
        );
    }

    private static function consumeFinished(int $productId, int $qty, int $saleItemId, string $productName): float
    {
        $batches = Database::all(
            'SELECT id, remaining_qty, remaining_cost FROM product_batches
              WHERE product_id = ? AND remaining_qty > 0 ORDER BY produced_at ASC, id ASC FOR UPDATE',
            [$productId]
        );
        $available = 0;
        foreach ($batches as $b) {
            $available += (int) $b['remaining_qty'];
        }
        if ($available < $qty) {
            throw new ValidationException(
                ['quantity' => "Omborda yetarli tayyor mahsulot yo'q: $productName (mavjud: $available)"],
                "Omborda yetarli tayyor mahsulot yo'q: $productName"
            );
        }
        $need = $qty;
        $total = 0.0;
        foreach ($batches as $b) {
            if ($need <= 0) {
                break;
            }
            $rq = (int) $b['remaining_qty'];
            $rc = (float) $b['remaining_cost'];
            $take = min($rq, $need);
            $amount = $take === $rq ? $rc : round($rc * $take / $rq, 2);
            Database::exec(
                'UPDATE product_batches SET remaining_qty = remaining_qty - ?, remaining_cost = remaining_cost - ? WHERE id = ?',
                [$take, $amount, $b['id']]
            );
            Database::insert(
                'INSERT INTO sale_item_costs (sale_item_id, product_batch_id, quantity, amount, returned_qty, returned_amount) VALUES (?, ?, ?, ?, 0, 0)',
                [$saleItemId, $b['id'], $take, $amount]
            );
            $total += $amount;
            $need -= $take;
        }
        return round($total, 2);
    }

    private static function restoreFinished(int $saleItemId, int $qty): float
    {
        $rows = Database::all(
            'SELECT id, product_batch_id, quantity, amount, returned_qty, returned_amount FROM sale_item_costs
              WHERE sale_item_id = ? AND returned_qty < quantity ORDER BY id ASC FOR UPDATE',
            [$saleItemId]
        );
        $need = $qty;
        $restored = 0.0;
        foreach ($rows as $r) {
            if ($need <= 0) {
                break;
            }
            $avail = (int) $r['quantity'] - (int) $r['returned_qty'];
            $take = min($avail, $need);
            $left = (float) $r['amount'] - (float) $r['returned_amount'];
            $part = $take === $avail ? $left : round($left * $take / $avail, 2);
            Database::exec('UPDATE sale_item_costs SET returned_qty = returned_qty + ?, returned_amount = returned_amount + ? WHERE id = ?', [$take, $part, $r['id']]);
            Database::exec('UPDATE product_batches SET remaining_qty = remaining_qty + ?, remaining_cost = remaining_cost + ? WHERE id = ?', [$take, $part, $r['product_batch_id']]);
            $restored += $part;
            $need -= $take;
        }
        if ($need > 0) {
            throw new HttpException(500, 'Qaytarish izi topilmadi');
        }
        return round($restored, 2);
    }
}

final class FinanceService
{
    public static function categories(): array
    {
        $rows = Database::all(
            'SELECT c.id, c.name, c.is_active, COUNT(e.id) AS expense_count
               FROM expense_categories c LEFT JOIN expenses e ON e.category_id = c.id
              GROUP BY c.id, c.name, c.is_active ORDER BY c.name'
        );
        return array_map(static function ($r) {
            return array_merge($r, ['id' => (int) $r['id'], 'is_active' => (bool) $r['is_active'], 'expense_count' => (int) $r['expense_count']]);
        }, $rows);
    }

    public static function saveCategory(?int $id, string $name): int
    {
        $dup = Database::value('SELECT id FROM expense_categories WHERE name = ?', [$name]);
        if ($dup && (int) $dup !== (int) $id) {
            throw new ValidationException(['name' => 'Bunday kategoriya mavjud']);
        }
        if ($id === null) {
            $newId = Database::insert('INSERT INTO expense_categories (name, is_active) VALUES (?, 1)', [$name]);
            Audit::log('expense_category.create', 'expense_category', $newId, ['name' => $name]);
            return $newId;
        }
        Database::exec('UPDATE expense_categories SET name = ? WHERE id = ?', [$name, $id]);
        Audit::log('expense_category.update', 'expense_category', $id, ['name' => $name]);
        return $id;
    }

    public static function list(string $from, string $to): array
    {
        $rows = Database::all(
            'SELECT e.id, e.expense_date, e.amount, e.description, e.category_id, c.name AS category_name, u.full_name AS created_by_name
               FROM expenses e JOIN expense_categories c ON c.id = e.category_id LEFT JOIN users u ON u.id = e.created_by
              WHERE e.expense_date BETWEEN ? AND ? ORDER BY e.expense_date DESC, e.id DESC LIMIT 500',
            [$from, $to]
        );
        $total = 0.0;
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['category_id'] = (int) $r['category_id'];
            $r['amount'] = (float) $r['amount'];
            $total += $r['amount'];
        }
        unset($r);
        return ['items' => $rows, 'total' => round($total, 2)];
    }

    public static function create(array $d): int
    {
        $cat = Database::value('SELECT is_active FROM expense_categories WHERE id = ?', [$d['category_id']]);
        if ($cat === null || !(bool) $cat) {
            throw new ValidationException(['category_id' => 'Kategoriya topilmadi yoki faol emas']);
        }
        $id = Database::insert(
            'INSERT INTO expenses (category_id, expense_date, amount, description, created_by, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
            [$d['category_id'], $d['expense_date'], round($d['amount'], 2), $d['description'] ?? null, Auth::id()]
        );
        Audit::log('expense.create', 'expense', $id, ['amount' => $d['amount'], 'category_id' => $d['category_id']]);
        return $id;
    }

    public static function delete(int $id): void
    {
        $row = Database::one('SELECT id, amount FROM expenses WHERE id = ?', [$id]);
        if ($row === null) {
            throw new HttpException(404, 'Xarajat topilmadi');
        }
        Database::exec('DELETE FROM expenses WHERE id = ?', [$id]);
        Audit::log('expense.delete', 'expense', $id, ['amount' => (float) $row['amount']]);
    }
}

/**
 * Hisobot: Sof savdo − sotilgan tannarx = yalpi foyda; − xarajat = sof foyda.
 * Sotilmagan tayyor mahsulot foydaga ta'sir qilmaydi (tayyor qoldiq sifatida turadi).
 */
final class ReportService
{
    public static function range(string $period, ?string $anchor = null): array
    {
        $day = $anchor ? new \DateTimeImmutable($anchor) : new \DateTimeImmutable('today');
        switch ($period) {
            case 'day':
                return ['from' => $day->format('Y-m-d'), 'to' => $day->format('Y-m-d')];
            case 'week':
                return ['from' => $day->modify('monday this week')->format('Y-m-d'), 'to' => $day->modify('sunday this week')->format('Y-m-d')];
            case 'month':
                return ['from' => $day->modify('first day of this month')->format('Y-m-d'), 'to' => $day->modify('last day of this month')->format('Y-m-d')];
            default:
                throw new ValidationException(['period' => 'day, week yoki month bo\'lishi kerak']);
        }
    }

    public static function checkRange(string $from, string $to): void
    {
        if ($from > $to) {
            throw new ValidationException(['to' => 'Tugash sanasi boshlanish sanasidan oldin bo\'lmasin']);
        }
        if ((new \DateTime($to))->diff(new \DateTime($from))->days > 370) {
            throw new ValidationException(['to' => 'Maksimal oraliq: 370 kun']);
        }
    }

    public static function summary(string $from, string $to, bool $finance): array
    {
        self::checkRange($from, $to);
        $dtFrom = $from . ' 00:00:00';
        $dtTo = $to . ' 23:59:59';

        $products = Database::all(
            'SELECT p.id, p.name, p.product_type,
                    COALESCE(pr.produced, 0) AS produced, COALESCE(pr.defect, 0) AS defect, COALESCE(pr.waste, 0) AS waste,
                    COALESCE(pr.finished, 0) AS finished, COALESCE(pr.planned, 0) AS planned, COALESCE(pr.input_cost, 0) AS input_cost,
                    COALESCE(sl.sold, 0) AS sold, COALESCE(sl.revenue, 0) AS revenue, COALESCE(sl.cogs, 0) AS cogs
               FROM products p
          LEFT JOIN (SELECT product_id, SUM(planned_qty) planned, SUM(produced_qty) produced, SUM(defect_qty) defect,
                            SUM(waste_qty) waste, SUM(finished_qty) finished, SUM(input_cost) input_cost
                       FROM production_batches WHERE production_date BETWEEN ? AND ? GROUP BY product_id) pr ON pr.product_id = p.id
          LEFT JOIN (SELECT si.product_id, SUM(si.quantity - si.returned_qty) sold, SUM(si.line_total - si.refunded_amount) revenue,
                            SUM(si.cost_amount - si.returned_cost) cogs
                       FROM sale_items si JOIN sales s ON s.id = si.sale_id
                      WHERE s.sold_at BETWEEN ? AND ? GROUP BY si.product_id) sl ON sl.product_id = p.id
              ORDER BY p.product_type, p.name',
            [$from, $to, $dtFrom, $dtTo]
        );
        $stock = [];
        foreach (Database::all('SELECT product_id, SUM(remaining_qty) qty, SUM(remaining_cost) value FROM product_batches GROUP BY product_id') as $s) {
            $stock[(int) $s['product_id']] = ['qty' => (int) $s['qty'], 'value' => (float) $s['value']];
        }
        $totals = ['produced' => 0, 'sold' => 0, 'revenue' => 0.0, 'cogs' => 0.0, 'input_cost' => 0.0];
        foreach ($products as &$p) {
            $p['id'] = (int) $p['id'];
            foreach (['produced', 'defect', 'waste', 'finished', 'planned', 'sold'] as $k) {
                $p[$k] = (int) $p[$k];
            }
            $p['revenue'] = round((float) $p['revenue'], 2);
            $p['cogs'] = round((float) $p['cogs'], 2);
            $p['input_cost'] = round((float) $p['input_cost'], 2);
            $p['gross_profit'] = round($p['revenue'] - $p['cogs'], 2);
            $p['stock_qty'] = $stock[$p['id']]['qty'] ?? 0;
            $p['stock_value'] = round($stock[$p['id']]['value'] ?? 0.0, 2);
            $totals['produced'] += $p['produced'];
            $totals['sold'] += $p['sold'];
            $totals['revenue'] += $p['revenue'];
            $totals['cogs'] += $p['cogs'];
            $totals['input_cost'] += $p['input_cost'];
        }
        unset($p);

        $expenses = array_map(static function ($e) {
            return ['id' => (int) $e['id'], 'name' => $e['name'], 'amount' => round((float) $e['amount'], 2)];
        }, Database::all(
            'SELECT c.id, c.name, COALESCE(SUM(e.amount), 0) AS amount
               FROM expense_categories c LEFT JOIN expenses e ON e.category_id = c.id AND e.expense_date BETWEEN ? AND ?
              GROUP BY c.id, c.name HAVING amount > 0 ORDER BY amount DESC',
            [$from, $to]
        ));
        $expenseTotal = round(array_sum(array_column($expenses, 'amount')), 2);
        $salesCount = (int) Database::value("SELECT COUNT(*) FROM sales WHERE sold_at BETWEEN ? AND ? AND status = 'completed'", [$dtFrom, $dtTo]);
        $daily = Database::all(
            'SELECT DATE(s.sold_at) AS day, SUM(si.line_total - si.refunded_amount) AS revenue, SUM(si.cost_amount - si.returned_cost) AS cogs
               FROM sale_items si JOIN sales s ON s.id = si.sale_id
              WHERE s.sold_at BETWEEN ? AND ? GROUP BY DATE(s.sold_at) ORDER BY day',
            [$dtFrom, $dtTo]
        );
        $revenue = round($totals['revenue'], 2);
        $cogs = round($totals['cogs'], 2);
        $gross = round($revenue - $cogs, 2);

        $result = [
            'period' => ['from' => $from, 'to' => $to],
            'totals' => [
                'revenue' => $revenue,
                'expenses' => $expenseTotal,
                'produced' => $totals['produced'],
                'sold' => $totals['sold'],
                'sales_count' => $salesCount,
                'average_check' => $salesCount > 0 ? round($revenue / $salesCount, 2) : 0.0,
            ],
            'products' => $products,
            'expenses' => $expenses,
            'meat' => self::meatSummary($from, $to, $dtFrom, $dtTo),
            'daily' => array_map(static function ($d) use ($finance) {
                $row = ['day' => $d['day'], 'revenue' => round((float) $d['revenue'], 2)];
                if ($finance) {
                    $row['gross_profit'] = round((float) $d['revenue'] - (float) $d['cogs'], 2);
                }
                return $row;
            }, $daily),
        ];
        if ($finance) {
            $result['totals']['cogs'] = $cogs;
            $result['totals']['gross_profit'] = $gross;
            $result['totals']['net_profit'] = round($gross - $expenseTotal, 2);
            $result['totals']['input_cost'] = round($totals['input_cost'], 2);
            $result['totals']['finished_stock_value'] = round(array_sum(array_column($products, 'stock_value')), 2);
        } else {
            foreach ($result['products'] as &$p) {
                unset($p['cogs'], $p['gross_profit'], $p['input_cost'], $p['stock_value']);
            }
            unset($p);
        }
        return $result;
    }

    public static function dashboard(string $period, bool $finance, ?string $anchor = null): array
    {
        $range = self::range($period, $anchor);
        $summary = self::summary($range['from'], $range['to'], $finance);
        $summary['period_name'] = $period;
        $summary['stock'] = [
            'finished' => SalesService::finishedStock(),
            'ingredients_low' => InventoryService::lowStock(),
        ];
        if ($finance) {
            $summary['stock']['ingredients_value'] = round(array_sum(array_column(InventoryService::overview(), 'stock_value')), 2);
        }
        return $summary;
    }

    /** Excel uchun CSV (UTF-8 BOM, ';'). */
    public static function csv(string $from, string $to, bool $finance): string
    {
        $s = self::summary($from, $to, $finance);
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");
        $line = static function (array $row) use ($out) {
            fputcsv($out, $row, ';');
        };
        $line(['KABOB HISOB — hisobot', $from . ' — ' . $to]);
        $line([]);
        $head = ['Mahsulot', 'Turi', 'Ishlab chiqarilgan', 'Brak', 'Chiqindi', 'Tayyor', 'Sotilgan', 'Savdo (UZS)'];
        if ($finance) {
            $head[] = 'Tannarx (UZS)';
            $head[] = 'Yalpi foyda (UZS)';
        }
        $line($head);
        foreach ($s['products'] as $p) {
            $row = [$p['name'], $p['product_type'], $p['produced'], $p['defect'], $p['waste'], $p['finished'], $p['sold'], $p['revenue']];
            if ($finance) {
                $row[] = $p['cogs'];
                $row[] = $p['gross_profit'];
            }
            $line($row);
        }
        $line([]);
        $line(['Xarajat kategoriyasi', 'Summa (UZS)']);
        foreach ($s['expenses'] as $e) {
            $line([$e['name'], $e['amount']]);
        }
        $line(['Jami xarajat', $s['totals']['expenses']]);
        $line([]);
        $line(['Go\'sht: sotib olingan (kg)', $s['meat']['purchased_kg']]);
        $line(['Go\'sht: tozalashda yo\'qolgan (kg)', $s['meat']['trim_loss_kg']]);
        $line(['Go\'sht: sof sarflangan (kg)', $s['meat']['used_kg']]);
        $line([]);
        $line(['Jami savdo (UZS)', $s['totals']['revenue']]);
        if ($finance) {
            $line(['Sotilgan tannarx (UZS)', $s['totals']['cogs']]);
            $line(['Yalpi foyda (UZS)', $s['totals']['gross_profit']]);
            $line(['Sof foyda (UZS)', $s['totals']['net_profit']]);
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);
        return $csv;
    }

    private static function meatSummary(string $from, string $to, string $dtFrom, string $dtTo): array
    {
        $purchased = Database::one(
            "SELECT COALESCE(SUM(pi.quantity), 0) AS kg, COALESCE(SUM(pi.line_total), 0) AS amount
               FROM purchase_items pi JOIN purchases p ON p.id = pi.purchase_id JOIN ingredients i ON i.id = pi.ingredient_id
              WHERE i.category = 'meat' AND p.purchase_date BETWEEN ? AND ?",
            [$from, $to]
        );
        $movement = static function (string $type) use ($dtFrom, $dtTo): float {
            return (float) Database::value(
                "SELECT COALESCE(SUM(-m.qty), 0) FROM inventory_movements m JOIN ingredients i ON i.id = m.ingredient_id
                  WHERE i.category = 'meat' AND m.movement_type = ? AND m.created_at BETWEEN ? AND ?",
                [$type, $dtFrom, $dtTo]
            );
        };
        $stockKg = (float) Database::value(
            "SELECT COALESCE(SUM(b.remaining_qty), 0) FROM inventory_batches b JOIN ingredients i ON i.id = b.ingredient_id WHERE i.category = 'meat'"
        );
        return [
            'purchased_kg' => round((float) $purchased['kg'], 3),
            'purchase_amount' => round((float) $purchased['amount'], 2),
            'trim_loss_kg' => round($movement('trim_loss'), 3),
            'used_kg' => round($movement('consumption'), 3),
            'stock_kg' => round($stockKg, 3),
        ];
    }
}

// ============================================================================
// KONTROLLERLAR (API)
// ============================================================================

/** Sana oralig'i: ?from=&to= (validatsiya bilan). */
function range_from_query(string $defaultFrom, string $defaultTo): array
{
    $from = (string) Request::query('from', $defaultFrom);
    $to = (string) Request::query('to', $defaultTo);
    Validator::validate(['from' => $from, 'to' => $to], ['from' => 'required|date', 'to' => 'required|date']);
    return [$from, $to];
}

/** Ro'yxatning har bir elementini qayta ishlash; validatsiya xatosida qator raqamini ko'rsatish. */
function validate_items($items, array $rules): array
{
    if (!is_array($items)) {
        throw new ValidationException(['items' => 'Ro\'yxat bo\'lishi kerak']);
    }
    $out = [];
    foreach ($items as $i => $item) {
        if (!is_array($item)) {
            throw new ValidationException(["items.$i" => 'Qator noto\'g\'ri']);
        }
        $out[] = Validator::validate($item, $rules);
    }
    return $out;
}

final class AuthController
{
    public function telegram(): array
    {
        $body = Validator::validate(Request::json(), ['initData' => 'required|string']);
        $verified = Auth::verifyInitData($body['initData'], (string) Config::get('telegram.bot_token', ''), (int) Config::get('telegram.max_auth_age', 86400));
        $tg = $verified['user'];
        $telegramId = (int) $tg['id'];
        $user = Database::one('SELECT id, is_active FROM users WHERE telegram_id = ?', [$telegramId]);
        if ($user === null) {
            $ownerId = (int) Config::get('telegram.owner_telegram_id', 0);
            if ($ownerId === 0 || $telegramId !== $ownerId) {
                throw new HttpException(403, 'Sizga ruxsat berilmagan. Administrator bilan bog\'laning.');
            }
            $newId = Database::insert(
                "INSERT INTO users (telegram_id, full_name, username, role_code, is_active, created_at) VALUES (?, ?, ?, 'owner', 1, NOW())",
                [$telegramId, self::fullName($tg), $tg['username'] ?? null]
            );
            $user = ['id' => $newId, 'is_active' => 1];
        }
        if (!(bool) $user['is_active']) {
            throw new HttpException(403, 'Hisobingiz faol emas');
        }
        Database::exec('UPDATE users SET full_name = ?, username = ?, updated_at = NOW() WHERE id = ?', [self::fullName($tg), $tg['username'] ?? null, $user['id']]);
        $me = Auth::login(['id' => $user['id']]);
        Audit::log('auth.login', 'user', (int) $user['id'], ['method' => 'telegram']);
        return self::shape($me);
    }

    public function devLogin(): array
    {
        if (Config::get('app.env') !== 'local' || !Config::get('auth.dev_login', false)) {
            throw new HttpException(404, 'Manzil topilmadi');
        }
        $body = Validator::validate(Request::json(), ['telegram_id' => 'required|id']);
        $user = Database::one('SELECT id, is_active FROM users WHERE telegram_id = ?', [$body['telegram_id']]);
        if ($user === null || !(bool) $user['is_active']) {
            throw new HttpException(403, 'Test foydalanuvchi topilmadi yoki faol emas');
        }
        $me = Auth::login(['id' => $user['id']]);
        Audit::log('auth.login', 'user', (int) $user['id'], ['method' => 'dev']);
        return self::shape($me);
    }

    public function me(): array
    {
        $user = Auth::user();
        return $user ? self::shape($user) : ['user' => null];
    }

    public function logout(): array
    {
        Audit::log('auth.logout', 'user', Auth::id());
        Auth::logout();
        return ['loggedOut' => true];
    }

    private static function fullName(array $tg): string
    {
        $name = trim(($tg['first_name'] ?? '') . ' ' . ($tg['last_name'] ?? ''));
        return mb_substr($name !== '' ? $name : 'Foydalanuvchi', 0, 120);
    }

    private static function shape(array $u): array
    {
        return [
            'user' => [
                'id' => (int) $u['id'],
                'full_name' => $u['full_name'],
                'username' => $u['username'] ?? null,
                'role_code' => $u['role_code'],
                'role_name' => $u['role_name'],
                'permissions' => $u['permissions'],
                'finance' => in_array('reports.finance', $u['permissions'], true),
            ],
            'csrf' => $u['csrf'],
        ];
    }
}

final class InventoryController
{
    const CATEGORIES = 'meat,flour,fat,vegetable,spice,fuel,packaging,other';
    const UNITS = 'kg,litr,dona';

    public function overview(): array
    {
        $rows = InventoryService::overview();
        $low = 0;
        foreach ($rows as $r) {
            $low += $r['is_low'] ? 1 : 0;
        }
        return ['items' => $rows, 'low_count' => $low];
    }

    public function batches(): array
    {
        $ing = Request::query('ingredient_id');
        return InventoryService::batches(
            ($ing !== null && $ing !== '') ? (int) $ing : null,
            (bool) Request::query('meat', 0),
            (bool) Request::query('open', 1)
        );
    }

    public function ingredients(): array
    {
        return array_map(static function ($r) {
            return array_merge($r, ['id' => (int) $r['id'], 'min_stock' => (float) $r['min_stock'], 'is_active' => (bool) $r['is_active']]);
        }, Database::all('SELECT id, name, category, unit, min_stock, is_active FROM ingredients ORDER BY category, name'));
    }

    public function createIngredient(): array
    {
        $d = $this->validIngredient(Request::json());
        if (Database::value('SELECT id FROM ingredients WHERE name = ?', [$d['name']])) {
            throw new ValidationException(['name' => 'Bunday nomli masalliq mavjud']);
        }
        $id = Database::insert(
            'INSERT INTO ingredients (name, category, unit, min_stock, is_active, created_at) VALUES (?, ?, ?, ?, 1, NOW())',
            [$d['name'], $d['category'], $d['unit'], $d['min_stock']]
        );
        Audit::log('ingredient.create', 'ingredient', $id, $d);
        return ['id' => $id];
    }

    public function updateIngredient(array $p): array
    {
        $id = (int) $p['id'];
        $body = Request::json();
        $d = $this->validIngredient($body);
        $current = Database::one('SELECT category, unit FROM ingredients WHERE id = ?', [$id]);
        if ($current === null) {
            throw new HttpException(404, 'Masalliq topilmadi');
        }
        $dup = Database::value('SELECT id FROM ingredients WHERE name = ? AND id <> ?', [$d['name'], $id]);
        if ($dup) {
            throw new ValidationException(['name' => 'Bunday nomli masalliq mavjud']);
        }
        if (InventoryService::stockOf($id) > 0 && ($current['unit'] !== $d['unit'] || $current['category'] !== $d['category'])) {
            throw new HttpException(422, 'Qoldig\'i bor masalliqning birligi yoki kategoriyasini o\'zgartirib bo\'lmaydi');
        }
        Database::exec(
            'UPDATE ingredients SET name = ?, category = ?, unit = ?, min_stock = ?, is_active = ? WHERE id = ?',
            [$d['name'], $d['category'], $d['unit'], $d['min_stock'], (int) ($body['is_active'] ?? 1), $id]
        );
        Audit::log('ingredient.update', 'ingredient', $id, $d);
        return ['id' => $id];
    }

    public function suppliers(): array
    {
        return array_map(static function ($r) {
            return array_merge($r, ['id' => (int) $r['id'], 'is_active' => (bool) $r['is_active']]);
        }, Database::all('SELECT id, name, phone, note, is_active FROM suppliers ORDER BY name'));
    }

    public function createSupplier(): array
    {
        $d = Validator::validate(Request::json(), [
            'name' => 'required|string|max:150', 'phone' => 'nullable|string|max:40', 'note' => 'nullable|string|max:255',
        ]);
        $id = Database::insert('INSERT INTO suppliers (name, phone, note, is_active, created_at) VALUES (?, ?, ?, 1, NOW())', [$d['name'], $d['phone'], $d['note']]);
        Audit::log('supplier.create', 'supplier', $id, ['name' => $d['name']]);
        return ['id' => $id];
    }

    public function purchases(): array
    {
        list($from, $to) = range_from_query(date('Y-m-01'), date('Y-m-d'));
        return array_map(static function ($r) {
            $r['id'] = (int) $r['id'];
            $r['total_amount'] = (float) $r['total_amount'];
            $r['lines'] = (int) $r['line_count'];
            unset($r['line_count']);
            return $r;
        }, Database::all(
            'SELECT p.id, p.purchase_date, p.total_amount, p.note, s.name AS supplier_name, COUNT(pi.id) AS line_count, u.full_name AS created_by_name
               FROM purchases p
          LEFT JOIN suppliers s ON s.id = p.supplier_id
          LEFT JOIN purchase_items pi ON pi.purchase_id = p.id
          LEFT JOIN users u ON u.id = p.created_by
              WHERE p.purchase_date BETWEEN ? AND ?
              GROUP BY p.id, p.purchase_date, p.total_amount, p.note, s.name, u.full_name
              ORDER BY p.purchase_date DESC, p.id DESC LIMIT 300',
            [$from, $to]
        ));
    }

    public function createPurchase(): array
    {
        $body = Request::json();
        $d = Validator::validate($body, [
            'supplier_id' => 'nullable|id', 'purchase_date' => 'required|date', 'note' => 'nullable|string|max:255', 'items' => 'required|array',
        ]);
        if (count($d['items']) > 100) {
            throw new HttpException(422, 'Bir kirimda 100 tadan ko\'p qator bo\'lolmaydi');
        }
        $d['items'] = validate_items($d['items'], [
            'ingredient_id' => 'required|id', 'quantity' => 'required|number|min:0.001', 'unit_price' => 'required|number|min:0',
        ]);
        return InventoryService::addPurchase($d);
    }

    public function trim(array $p): array
    {
        $d = Validator::validate(Request::json(), [
            'bone_qty' => 'nullable|number|min:0', 'fat_qty' => 'nullable|number|min:0',
            'waste_qty' => 'nullable|number|min:0', 'note' => 'nullable|string|max:255',
        ]);
        return InventoryService::trimMeat((int) $p['id'], $d);
    }

    public function stocktake(): array
    {
        $body = Validator::validate(Request::json(), [
            'stocktake_date' => 'required|date', 'note' => 'nullable|string|max:255', 'items' => 'required|array',
        ]);
        $body['items'] = validate_items($body['items'], ['ingredient_id' => 'required|id', 'counted_qty' => 'required|number|min:0']);
        if (!$body['items']) {
            throw new HttpException(422, 'Kamida bitta masalliq kiriting');
        }
        return InventoryService::stocktake($body);
    }

    private function validIngredient(array $body): array
    {
        $clean = Validator::validate($body, [
            'name' => 'required|string|max:150',
            'category' => 'required|in:' . self::CATEGORIES,
            'unit' => 'required|in:' . self::UNITS,
            'min_stock' => 'nullable|number|min:0',
        ]);
        $clean['min_stock'] = (float) ($clean['min_stock'] ?? 0);
        return $clean;
    }
}

final class RecipeController
{
    public function products(): array
    {
        return RecipeService::products();
    }

    public function createProduct(): array
    {
        return ['id' => RecipeService::saveProduct(null, $this->validProduct(Request::json()))];
    }

    public function updateProduct(array $p): array
    {
        return ['id' => RecipeService::saveProduct((int) $p['id'], $this->validProduct(Request::json()))];
    }

    public function recipe(array $p): array
    {
        $product = RecipeService::findProduct((int) $p['id']);
        $version = RecipeService::activeVersion((int) $product['id']);
        return [
            'product' => [
                'id' => (int) $product['id'], 'code' => $product['code'], 'name' => $product['name'],
                'product_type' => $product['product_type'], 'sale_price' => (float) $product['sale_price'],
                'is_active' => (bool) $product['is_active'],
            ],
            'version' => $version,
            'estimate' => ($version && Auth::can('reports.finance')) ? RecipeService::costEstimate($version) : null,
        ];
    }

    public function versions(array $p): array
    {
        return RecipeService::versions((int) $p['id']);
    }

    public function newVersion(array $p): array
    {
        $d = Validator::validate(Request::json(), [
            'yield_qty' => 'required|number|min:0.001', 'note' => 'nullable|string|max:255', 'items' => 'required|array',
        ]);
        $d['items'] = validate_items($d['items'], ['ingredient_id' => 'required|id', 'quantity' => 'required|number|min:0.0001']);
        return ['version_id' => RecipeService::createVersion((int) $p['id'], $d)];
    }

    private function validProduct(array $body): array
    {
        $d = Validator::validate($body, [
            'code' => 'required|string|max:30', 'name' => 'required|string|max:150',
            'product_type' => 'required|in:kabob,somsa,other', 'sale_price' => 'required|number|min:0', 'is_active' => 'nullable|in:0,1',
        ]);
        $d['sale_price'] = round((float) $d['sale_price'], 2);
        $d['is_active'] = (int) ($d['is_active'] ?? 1);
        return $d;
    }
}

final class ProductionController
{
    public function list(): array
    {
        list($from, $to) = range_from_query(date('Y-m-01'), date('Y-m-d'));
        return $this->hideCost(ProductionService::list(['from' => $from, 'to' => $to, 'product_id' => Request::query('product_id')]));
    }

    public function plan(): array
    {
        $d = Validator::validate(
            ['product_id' => Request::query('product_id'), 'portions' => Request::query('portions', 1)],
            ['product_id' => 'required|id', 'portions' => 'required|number|min:0.001']
        );
        $product = RecipeService::findProduct((int) $d['product_id']);
        $version = RecipeService::activeVersion((int) $product['id']);
        if ($version === null) {
            throw new HttpException(422, 'Bu mahsulot uchun faol retsept yo\'q');
        }
        $portions = (float) $d['portions'];
        $needs = [];
        $ok = true;
        foreach ($version['items'] as $item) {
            $need = round((float) $item['quantity'] * $portions, 3);
            $stock = InventoryService::stockOf((int) $item['ingredient_id']);
            $enough = $stock + InventoryService::EPS >= $need;
            $ok = $ok && $enough;
            $needs[] = [
                'ingredient_id' => (int) $item['ingredient_id'], 'ingredient_name' => $item['ingredient_name'],
                'unit' => $item['unit'], 'need_qty' => $need, 'stock_qty' => $stock, 'enough' => $enough,
            ];
        }
        return [
            'product' => ['id' => (int) $product['id'], 'name' => $product['name']],
            'version_no' => $version['version_no'],
            'portions' => $portions,
            'planned_qty' => (int) round((float) $version['yield_qty'] * $portions),
            'needs' => $needs,
            'can_produce' => $ok,
        ];
    }

    public function create(): array
    {
        $d = Validator::validate(Request::json(), [
            'product_id' => 'required|id', 'production_date' => 'required|date', 'portions' => 'required|number|min:0.001',
            'produced_qty' => 'required|int|min:1', 'defect_qty' => 'nullable|int|min:0', 'waste_qty' => 'nullable|int|min:0',
            'note' => 'nullable|string|max:255',
        ]);
        return $this->hideCost(ProductionService::create($d));
    }

    /** Tannarx faqat reports.finance ruxsati bilan. */
    private function hideCost(array $row): array
    {
        if (Auth::can('reports.finance')) {
            return $row;
        }
        $strip = static function (array $r) {
            unset($r['input_cost'], $r['unit_cost']);
            return $r;
        };
        return is_list($row) ? array_map($strip, $row) : $strip($row);
    }
}

final class SalesController
{
    public function list(): array
    {
        list($from, $to) = range_from_query(date('Y-m-d'), date('Y-m-d'));
        $rows = SalesService::list(['from' => $from, 'to' => $to]);
        if (Auth::can('reports.finance')) {
            return $rows;
        }
        return array_map(static function ($r) {
            unset($r['cost_amount']);
            return $r;
        }, $rows);
    }

    public function show(array $p): array
    {
        $sale = SalesService::get((int) $p['id']);
        if (!Auth::can('reports.finance')) {
            unset($sale['cost_amount']);
            foreach ($sale['items'] as &$it) {
                unset($it['cost_amount'], $it['returned_cost']);
            }
            unset($it);
        }
        return $sale;
    }

    public function stock(): array
    {
        return SalesService::finishedStock();
    }

    public function create(): array
    {
        $body = Request::json();
        Validator::validate($body, ['sold_at' => 'nullable|datetime', 'note' => 'nullable|string|max:255', 'items' => 'required|array']);
        $items = validate_items($body['items'], [
            'product_id' => 'required|id', 'quantity' => 'required|int|min:1',
            'unit_price' => 'nullable|number|min:0', 'discount_amount' => 'nullable|number|min:0',
        ]);
        if (!$items) {
            throw new ValidationException(['items' => 'Kamida bitta mahsulot tanlang']);
        }
        return SalesService::create([
            'sold_at' => !empty($body['sold_at']) ? date('Y-m-d H:i:s', strtotime((string) $body['sold_at'])) : null,
            'note' => $body['note'] ?? null,
            'items' => $items,
        ]);
    }

    public function returnItem(array $p): array
    {
        $d = Validator::validate(Request::json(), [
            'sale_item_id' => 'required|id', 'quantity' => 'required|int|min:1', 'reason' => 'required|string|max:255',
        ]);
        return SalesService::returnItem((int) $p['id'], $d['sale_item_id'], $d['quantity'], $d['reason']);
    }

    public function cancel(array $p): array
    {
        $d = Validator::validate(Request::json(), ['reason' => 'required|string|max:255']);
        return SalesService::cancel((int) $p['id'], $d['reason']);
    }
}

final class FinanceController
{
    public function expenses(): array
    {
        list($from, $to) = range_from_query(date('Y-m-01'), date('Y-m-d'));
        return FinanceService::list($from, $to);
    }

    public function createExpense(): array
    {
        $d = Validator::validate(Request::json(), [
            'category_id' => 'required|id', 'expense_date' => 'required|date',
            'amount' => 'required|number|min:0.01', 'description' => 'nullable|string|max:255',
        ]);
        return ['id' => FinanceService::create($d)];
    }

    public function deleteExpense(array $p): array
    {
        FinanceService::delete((int) $p['id']);
        return ['deleted' => true];
    }

    public function categories(): array
    {
        return FinanceService::categories();
    }

    public function saveCategory(): array
    {
        $d = Validator::validate(Request::json(), ['name' => 'required|string|max:120']);
        return ['id' => FinanceService::saveCategory(null, $d['name'])];
    }

    public function updateCategory(array $p): array
    {
        $d = Validator::validate(Request::json(), ['name' => 'required|string|max:120']);
        return ['id' => FinanceService::saveCategory((int) $p['id'], $d['name'])];
    }

    public function dashboard(): array
    {
        $date = Request::query('date');
        if ($date !== null) {
            Validator::validate(['date' => $date], ['date' => 'date']);
        }
        return ReportService::dashboard((string) Request::query('period', 'day'), Auth::can('dashboard.finance'), $date);
    }
}

final class ReportController
{
    public function summary(): array
    {
        list($from, $to) = range_from_query(date('Y-m-01'), date('Y-m-d'));
        return ReportService::summary($from, $to, Auth::can('reports.finance'));
    }

    public function export(): RawResponse
    {
        list($from, $to) = range_from_query(date('Y-m-01'), date('Y-m-d'));
        return new RawResponse(ReportService::csv($from, $to, Auth::can('reports.finance')), 'text/csv; charset=utf-8', "kabob-hisob_{$from}_{$to}.csv");
    }

    /** Chop etish / "PDF ga saqlash" uchun HTML hisobot. */
    public function print(): RawResponse
    {
        list($from, $to) = range_from_query(date('Y-m-01'), date('Y-m-d'));
        $finance = Auth::can('reports.finance');
        $s = ReportService::summary($from, $to, $finance);
        $e = static function ($v) {
            return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };
        $money = static function ($v) {
            return number_format((float) $v, 0, '.', ' ') . ' UZS';
        };
        $t = $s['totals'];

        $rows = '';
        foreach ($s['products'] as $p) {
            $rows .= '<tr><td>' . $e($p['name']) . '</td><td class="n">' . (int) $p['produced'] . '</td><td class="n">' . (int) $p['defect']
                . '</td><td class="n">' . (int) $p['waste'] . '</td><td class="n">' . (int) $p['sold'] . '</td><td class="n">' . $money($p['revenue']) . '</td>'
                . ($finance ? '<td class="n">' . $money($p['cogs']) . '</td><td class="n">' . $money($p['gross_profit']) . '</td>' : '') . '</tr>';
        }
        $exp = '';
        foreach ($s['expenses'] as $x) {
            $exp .= '<tr><td>' . $e($x['name']) . '</td><td class="n">' . $money($x['amount']) . '</td></tr>';
        }
        $kpis = '<div class="kpi"><span>Jami savdo</span><b>' . $money($t['revenue']) . '</b></div>'
            . '<div class="kpi"><span>Xarajatlar</span><b>' . $money($t['expenses']) . '</b></div>'
            . '<div class="kpi"><span>Sotilgan mahsulot</span><b>' . (int) $t['sold'] . ' dona</b></div>'
            . '<div class="kpi"><span>Cheklar soni</span><b>' . (int) $t['sales_count'] . '</b></div>';
        if ($finance) {
            $kpis .= '<div class="kpi"><span>Yalpi foyda</span><b>' . $money($t['gross_profit']) . '</b></div>'
                . '<div class="kpi"><span>Sof foyda</span><b>' . $money($t['net_profit']) . '</b></div>';
        }
        $finHead = $finance ? '<th class="n">Tannarx</th><th class="n">Yalpi foyda</th>' : '';
        $m = $s['meat'];
        $name = $e(Config::get('app.name', 'KABOB HISOB'));
        $period = $e($from) . ' — ' . $e($to);
        $created = $e(date('Y-m-d H:i'));

        $html = '<!doctype html><html lang="uz"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . $name . ' — hisobot</title><style>'
            . 'body{font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#111;margin:24px;font-size:13px}h1{font-size:20px;margin:0 0 4px}'
            . 'h2{font-size:15px;margin:22px 0 8px}.sub{color:#666;margin-bottom:14px}.kpis{display:flex;gap:10px;flex-wrap:wrap}'
            . '.kpi{border:1px solid #ddd;border-radius:10px;padding:10px 14px;min-width:150px}.kpi span{display:block;color:#666;font-size:11px}.kpi b{font-size:16px}'
            . 'table{width:100%;border-collapse:collapse;margin-top:6px}th,td{border-bottom:1px solid #e5e5e5;padding:6px 8px;text-align:left}'
            . 'th{background:#f5f6f8;font-size:12px}td.n,th.n{text-align:right}'
            . '.btn{position:fixed;right:16px;top:16px;background:#2AABEE;color:#fff;border:0;border-radius:10px;padding:10px 16px;font-size:14px}'
            . '@media print{.btn{display:none}body{margin:10mm}}</style></head><body>'
            . '<button class="btn" onclick="window.print()">PDF / Chop etish</button>'
            . '<h1>' . $name . '</h1><div class="sub">Davr: ' . $period . '</div><div class="kpis">' . $kpis . '</div>'
            . '<h2>Mahsulotlar kesimida</h2><table><thead><tr><th>Mahsulot</th><th class="n">Ishlab chiqarildi</th><th class="n">Brak</th>'
            . '<th class="n">Chiqindi</th><th class="n">Sotildi</th><th class="n">Savdo</th>' . $finHead . '</tr></thead><tbody>' . $rows . '</tbody></table>'
            . '<h2>Xarajatlar</h2><table><thead><tr><th>Kategoriya</th><th class="n">Summa</th></tr></thead><tbody>' . $exp . '</tbody></table>'
            . '<h2>Go\'sht</h2><table><tbody>'
            . '<tr><td>Sotib olingan (kg)</td><td class="n">' . $e($m['purchased_kg']) . '</td></tr>'
            . '<tr><td>Tozalashda yo\'qolgan (kg)</td><td class="n">' . $e($m['trim_loss_kg']) . '</td></tr>'
            . '<tr><td>Sof sarflangan (kg)</td><td class="n">' . $e($m['used_kg']) . '</td></tr>'
            . '<tr><td>Omborda qoldiq (kg)</td><td class="n">' . $e($m['stock_kg']) . '</td></tr>'
            . '</tbody></table><p class="sub">Yaratilgan: ' . $created . '</p></body></html>';
        return new RawResponse($html, 'text/html; charset=utf-8');
    }
}

final class AdminController
{
    const SETTING_KEYS = ['company_name', 'address', 'phone'];

    public function users(): array
    {
        return array_map(static function ($r) {
            return array_merge($r, ['id' => (int) $r['id'], 'telegram_id' => (int) $r['telegram_id'], 'is_active' => (bool) $r['is_active']]);
        }, Database::all(
            'SELECT u.id, u.telegram_id, u.full_name, u.username, u.role_code, r.name AS role_name, u.is_active, u.last_login_at
               FROM users u JOIN roles r ON r.code = u.role_code ORDER BY u.id'
        ));
    }

    public function createUser(): array
    {
        $d = $this->validUser(Request::json(), true);
        if (Database::value('SELECT id FROM users WHERE telegram_id = ?', [$d['telegram_id']])) {
            throw new HttpException(422, 'Bu Telegram ID allaqachon ro\'yxatda');
        }
        $id = Database::insert(
            'INSERT INTO users (telegram_id, full_name, username, role_code, is_active, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
            [$d['telegram_id'], $d['full_name'], $d['username'], $d['role_code'], $d['is_active']]
        );
        Audit::log('user.create', 'user', $id, ['role' => $d['role_code'], 'telegram_id' => $d['telegram_id']]);
        return ['id' => $id];
    }

    public function updateUser(array $p): array
    {
        $id = (int) $p['id'];
        $current = Database::one('SELECT id, role_code, is_active FROM users WHERE id = ?', [$id]);
        if ($current === null) {
            throw new HttpException(404, 'Foydalanuvchi topilmadi');
        }
        $d = $this->validUser(Request::json(), false);
        if ($id === Auth::id() && ($d['role_code'] !== 'owner' || !$d['is_active'])) {
            throw new HttpException(422, 'O\'zingizning owner huquqingizni yoki faolligingizni o\'chira olmaysiz');
        }
        if ($current['role_code'] === 'owner' && $d['role_code'] !== 'owner'
            && (int) Database::value("SELECT COUNT(*) FROM users WHERE role_code = 'owner' AND is_active = 1") <= 1) {
            throw new HttpException(422, 'Kamida bitta owner qolishi kerak');
        }
        Database::exec(
            'UPDATE users SET full_name = ?, username = ?, role_code = ?, is_active = ?, updated_at = NOW() WHERE id = ?',
            [$d['full_name'], $d['username'], $d['role_code'], $d['is_active'], $id]
        );
        Audit::log('user.update', 'user', $id, ['role' => $d['role_code'], 'active' => $d['is_active']]);
        return ['id' => $id];
    }

    public function roles(): array
    {
        $roles = Database::all('SELECT code, name FROM roles ORDER BY code');
        $grouped = [];
        foreach (Database::all('SELECT role_code, permission_code FROM role_permissions') as $m) {
            $grouped[$m['role_code']][] = $m['permission_code'];
        }
        foreach ($roles as &$r) {
            $r['permissions'] = $grouped[$r['code']] ?? [];
        }
        unset($r);
        return ['roles' => $roles, 'permissions' => Database::all('SELECT code, label FROM permissions ORDER BY code')];
    }

    public function settings(): array
    {
        $out = ['company_name' => '', 'address' => '', 'phone' => ''];
        foreach (Database::all("SELECT k, v FROM settings WHERE k IN ('company_name','address','phone')") as $r) {
            $out[$r['k']] = (string) $r['v'];
        }
        return $out;
    }

    public function saveSettings(): array
    {
        $d = Validator::validate(Request::json(), [
            'company_name' => 'nullable|string|max:150', 'address' => 'nullable|string|max:255', 'phone' => 'nullable|string|max:40',
        ]);
        foreach (self::SETTING_KEYS as $k) {
            Database::exec(
                'INSERT INTO settings (k, v, updated_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE v = VALUES(v), updated_at = NOW()',
                [$k, $d[$k] ?? '']
            );
        }
        Audit::log('settings.update', 'settings', null, $d);
        return $this->settings();
    }

    public function audit(): array
    {
        $limit = min(500, max(1, (int) Request::query('limit', 100)));
        return array_map(static function ($r) {
            $r['id'] = (int) $r['id'];
            $r['details'] = $r['details'] ? json_decode($r['details'], true) : null;
            return $r;
        }, Database::all(
            "SELECT a.id, a.action, a.entity, a.entity_id, a.details, a.ip, a.created_at, u.full_name AS user_name
               FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT $limit"
        ));
    }

    private function validUser(array $body, bool $creating): array
    {
        $d = Validator::validate($body, [
            'telegram_id' => $creating ? 'required|id' : 'nullable|id',
            'full_name' => 'required|string|max:120',
            'username' => 'nullable|string|max:64',
            'role_code' => 'required|in:owner,manager,cook,accountant',
            'is_active' => 'nullable|in:0,1,true,false',
        ]);
        $d['username'] = $d['username'] ?? null;
        $d['is_active'] = isset($d['is_active']) ? (int) filter_var($d['is_active'], FILTER_VALIDATE_BOOLEAN) : 1;
        if ($creating) {
            $d['telegram_id'] = (int) $d['telegram_id'];
        }
        return $d;
    }
}

function routes(Router $r): void
{
    $r->post('/auth/telegram', [AuthController::class, 'telegram'], null, true);
    $r->post('/auth/dev-login', [AuthController::class, 'devLogin'], null, true);
    $r->get('/auth/me', [AuthController::class, 'me'], null, true);
    $r->post('/auth/logout', [AuthController::class, 'logout']);

    $r->get('/dashboard', [FinanceController::class, 'dashboard'], 'dashboard.view');

    $r->get('/inventory', [InventoryController::class, 'overview'], 'inventory.view');
    $r->get('/inventory/batches', [InventoryController::class, 'batches'], 'inventory.view');
    $r->get('/ingredients', [InventoryController::class, 'ingredients']);
    $r->post('/ingredients', [InventoryController::class, 'createIngredient'], 'inventory.manage');
    $r->put('/ingredients/{id}', [InventoryController::class, 'updateIngredient'], 'inventory.manage');
    $r->get('/suppliers', [InventoryController::class, 'suppliers'], 'inventory.view');
    $r->post('/suppliers', [InventoryController::class, 'createSupplier'], 'inventory.manage');
    $r->get('/purchases', [InventoryController::class, 'purchases'], 'inventory.view');
    $r->post('/purchases', [InventoryController::class, 'createPurchase'], 'inventory.manage');
    $r->post('/batches/{id}/trim', [InventoryController::class, 'trim'], 'inventory.manage');
    $r->post('/stocktakes', [InventoryController::class, 'stocktake'], 'inventory.manage');

    $r->get('/products', [RecipeController::class, 'products']);
    $r->post('/products', [RecipeController::class, 'createProduct'], 'recipes.manage');
    $r->put('/products/{id}', [RecipeController::class, 'updateProduct'], 'recipes.manage');
    $r->get('/products/{id}/recipe', [RecipeController::class, 'recipe'], 'recipes.view');
    $r->get('/products/{id}/versions', [RecipeController::class, 'versions'], 'recipes.view');
    $r->post('/products/{id}/recipe', [RecipeController::class, 'newVersion'], 'recipes.manage');

    $r->get('/production', [ProductionController::class, 'list'], 'production.view');
    $r->get('/production/plan', [ProductionController::class, 'plan'], 'production.view');
    $r->post('/production', [ProductionController::class, 'create'], 'production.manage');

    $r->get('/sales', [SalesController::class, 'list'], 'sales.view');
    $r->get('/sales/stock', [SalesController::class, 'stock'], 'sales.view');
    $r->get('/sales/{id}', [SalesController::class, 'show'], 'sales.view');
    $r->post('/sales', [SalesController::class, 'create'], 'sales.manage');
    $r->post('/sales/{id}/returns', [SalesController::class, 'returnItem'], 'sales.refund');
    $r->post('/sales/{id}/cancel', [SalesController::class, 'cancel'], 'sales.refund');

    $r->get('/expenses', [FinanceController::class, 'expenses'], 'expenses.view');
    $r->post('/expenses', [FinanceController::class, 'createExpense'], 'expenses.manage');
    $r->delete('/expenses/{id}', [FinanceController::class, 'deleteExpense'], 'expenses.manage');
    $r->get('/expense-categories', [FinanceController::class, 'categories'], 'expenses.view');
    $r->post('/expense-categories', [FinanceController::class, 'saveCategory'], 'expenses.manage');
    $r->put('/expense-categories/{id}', [FinanceController::class, 'updateCategory'], 'expenses.manage');

    $r->get('/reports', [ReportController::class, 'summary'], 'reports.view');
    $r->get('/reports/export', [ReportController::class, 'export'], 'reports.view');
    $r->get('/reports/print', [ReportController::class, 'print'], 'reports.view');

    $r->get('/admin/users', [AdminController::class, 'users'], 'users.manage');
    $r->post('/admin/users', [AdminController::class, 'createUser'], 'users.manage');
    $r->put('/admin/users/{id}', [AdminController::class, 'updateUser'], 'users.manage');
    $r->get('/admin/roles', [AdminController::class, 'roles'], 'users.manage');
    $r->get('/admin/audit', [AdminController::class, 'audit'], 'users.manage');
    $r->get('/admin/settings', [AdminController::class, 'settings'], 'settings.manage');
    $r->put('/admin/settings', [AdminController::class, 'saveSettings'], 'settings.manage');
}

// ============================================================================
// SQL: sxema va boshlang'ich ma'lumotlar (build.py database/ papkasidan joylaydi)
// ============================================================================

function schema_sql(): string
{
    return <<<'SQL'
/*KH:SCHEMA:BEGIN*/
-- ============================================================================
-- KABOB HISOB — 001_init: to'liq schema
-- MySQL 8.0+ (MariaDB 10.5+ ham mos). InnoDB, utf8mb4.
-- Pul: DECIMAL(14,2) | Miqdor (kg/litr): DECIMAL(14,3) | Birlik narxi: DECIMAL(14,4)
-- Ma'lumotlar bazasi nomi migrate.php tomonidan config.php dan olinadi.
-- ============================================================================

-- ---------- Rollar va ruxsatlar ----------------------------------------------
CREATE TABLE IF NOT EXISTS roles (
    code VARCHAR(20) NOT NULL PRIMARY KEY,
    name VARCHAR(60) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS permissions (
    code  VARCHAR(60) NOT NULL PRIMARY KEY,
    label VARCHAR(160) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS role_permissions (
    role_code       VARCHAR(20) NOT NULL,
    permission_code VARCHAR(60) NOT NULL,
    PRIMARY KEY (role_code, permission_code),
    CONSTRAINT fk_rp_role FOREIGN KEY (role_code) REFERENCES roles(code) ON DELETE CASCADE,
    CONSTRAINT fk_rp_perm FOREIGN KEY (permission_code) REFERENCES permissions(code) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    telegram_id   BIGINT UNSIGNED NOT NULL,
    full_name     VARCHAR(120) NOT NULL,
    username      VARCHAR(64) NULL,
    role_code     VARCHAR(20) NOT NULL,
    is_active     TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NULL,
    UNIQUE KEY uq_users_telegram (telegram_id),
    KEY idx_users_role (role_code),
    CONSTRAINT fk_users_role FOREIGN KEY (role_code) REFERENCES roles(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
    k          VARCHAR(80) NOT NULL PRIMARY KEY,
    v          TEXT NULL,
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_logs (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NULL,
    action      VARCHAR(80) NOT NULL,
    entity      VARCHAR(60) NOT NULL,
    entity_id   BIGINT UNSIGNED NULL,
    details     TEXT NULL,
    ip          VARCHAR(45) NULL,
    created_at  DATETIME NOT NULL,
    KEY idx_audit_created (created_at),
    KEY idx_audit_entity (entity, entity_id),
    KEY idx_audit_user (user_id),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Ta'minotchilar va ingredientlar ----------------------------------
CREATE TABLE IF NOT EXISTS suppliers (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(150) NOT NULL,
    phone      VARCHAR(40) NULL,
    note       VARCHAR(255) NULL,
    is_active  TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ingredients (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(150) NOT NULL,
    category   ENUM('meat','flour','fat','vegetable','spice','fuel','packaging','other') NOT NULL,
    unit       ENUM('kg','litr','dona') NOT NULL,
    min_stock  DECIMAL(14,3) NOT NULL DEFAULT 0,
    is_active  TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ingredients_name (name),
    KEY idx_ingredients_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Kirim (xarid) ----------------------------------------------------
CREATE TABLE IF NOT EXISTS purchases (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    supplier_id   INT UNSIGNED NULL,
    purchase_date DATE NOT NULL,
    total_amount  DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    note          VARCHAR(255) NULL,
    created_by    INT UNSIGNED NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_purchases_date (purchase_date),
    CONSTRAINT fk_purchases_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
    CONSTRAINT fk_purchases_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchase_items (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    purchase_id   BIGINT UNSIGNED NOT NULL,
    ingredient_id INT UNSIGNED NOT NULL,
    quantity      DECIMAL(14,3) NOT NULL,
    unit_price    DECIMAL(14,2) NOT NULL,
    line_total    DECIMAL(14,2) NOT NULL,
    KEY idx_pi_purchase (purchase_id),
    KEY idx_pi_ingredient (ingredient_id),
    CONSTRAINT fk_pi_purchase FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE CASCADE,
    CONSTRAINT fk_pi_ingredient FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Ombor partiyalari (FIFO) -----------------------------------------
-- Har bir kirim qatori = bitta partiya. remaining_cost — qoldiqning qiymati.
-- Birlik narx = remaining_cost / remaining_qty (tozalashdan keyin avtomatik oshadi).
CREATE TABLE IF NOT EXISTS inventory_batches (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ingredient_id     INT UNSIGNED NOT NULL,
    purchase_item_id  BIGINT UNSIGNED NULL,
    source            ENUM('purchase','stocktake') NOT NULL DEFAULT 'purchase',
    initial_qty       DECIMAL(14,3) NOT NULL,
    remaining_qty     DECIMAL(14,3) NOT NULL,
    remaining_cost    DECIMAL(14,2) NOT NULL,
    received_at       DATETIME NOT NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_batch_fifo (ingredient_id, remaining_qty, received_at, id),
    CONSTRAINT fk_batch_ingredient FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE RESTRICT,
    CONSTRAINT fk_batch_pi FOREIGN KEY (purchase_item_id) REFERENCES purchase_items(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Go'sht tozalash: yalpi -> suyak, yog', chiqindi -> sof go'sht
CREATE TABLE IF NOT EXISTS meat_trimmings (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    batch_id    BIGINT UNSIGNED NOT NULL,
    gross_qty   DECIMAL(14,3) NOT NULL,
    bone_qty    DECIMAL(14,3) NOT NULL DEFAULT 0,
    fat_qty     DECIMAL(14,3) NOT NULL DEFAULT 0,
    waste_qty   DECIMAL(14,3) NOT NULL DEFAULT 0,
    net_qty     DECIMAL(14,3) NOT NULL,
    note        VARCHAR(255) NULL,
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_trim_batch (batch_id),
    CONSTRAINT fk_trim_batch FOREIGN KEY (batch_id) REFERENCES inventory_batches(id) ON DELETE CASCADE,
    CONSTRAINT fk_trim_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ombor harakatlari (ledger). qty: kirim +, chiqim -.
CREATE TABLE IF NOT EXISTS inventory_movements (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ingredient_id INT UNSIGNED NOT NULL,
    batch_id      BIGINT UNSIGNED NULL,
    movement_type ENUM('purchase','consumption','trim_loss','stocktake_in','stocktake_out') NOT NULL,
    qty           DECIMAL(14,3) NOT NULL,
    amount        DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    ref_type      VARCHAR(30) NULL,
    ref_id        BIGINT UNSIGNED NULL,
    created_by    INT UNSIGNED NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mov_ing_date (ingredient_id, created_at),
    KEY idx_mov_type_date (movement_type, created_at),
    KEY idx_mov_ref (ref_type, ref_id),
    CONSTRAINT fk_mov_ingredient FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE RESTRICT,
    CONSTRAINT fk_mov_batch FOREIGN KEY (batch_id) REFERENCES inventory_batches(id) ON DELETE SET NULL,
    CONSTRAINT fk_mov_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stocktakes (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    stocktake_date DATE NOT NULL,
    note           VARCHAR(255) NULL,
    created_by     INT UNSIGNED NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_st_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stocktake_items (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    stocktake_id  BIGINT UNSIGNED NOT NULL,
    ingredient_id INT UNSIGNED NOT NULL,
    system_qty    DECIMAL(14,3) NOT NULL,
    counted_qty   DECIMAL(14,3) NOT NULL,
    diff_qty      DECIMAL(14,3) NOT NULL,
    amount        DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    CONSTRAINT fk_sti_st FOREIGN KEY (stocktake_id) REFERENCES stocktakes(id) ON DELETE CASCADE,
    CONSTRAINT fk_sti_ing FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Mahsulotlar (kabob, somsa) va retseptlar -------------------------
CREATE TABLE IF NOT EXISTS products (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    code         VARCHAR(30) NOT NULL,
    name         VARCHAR(150) NOT NULL,
    product_type ENUM('kabob','somsa','other') NOT NULL,
    sale_price   DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    is_active    TINYINT(1) NOT NULL DEFAULT 1,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_products_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Retsept versiyalari. Versiya yozilgach o'zgarmaydi (immutable).
-- yield_qty: bir "porsiya" (bir partiya) dan necha dona chiqadi.
CREATE TABLE IF NOT EXISTS recipe_versions (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    product_id  INT UNSIGNED NOT NULL,
    version_no  INT UNSIGNED NOT NULL,
    yield_qty   DECIMAL(14,3) NOT NULL,
    note        VARCHAR(255) NULL,
    is_active   TINYINT(1) NOT NULL DEFAULT 0,
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_rv_product_version (product_id, version_no),
    KEY idx_rv_active (product_id, is_active),
    CONSTRAINT fk_rv_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    CONSTRAINT fk_rv_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- quantity: bir porsiya uchun, ingredient birligida (kg/litr/dona)
CREATE TABLE IF NOT EXISTS recipe_items (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    recipe_version_id INT UNSIGNED NOT NULL,
    ingredient_id     INT UNSIGNED NOT NULL,
    quantity          DECIMAL(14,4) NOT NULL,
    UNIQUE KEY uq_ri (recipe_version_id, ingredient_id),
    CONSTRAINT fk_ri_version FOREIGN KEY (recipe_version_id) REFERENCES recipe_versions(id) ON DELETE CASCADE,
    CONSTRAINT fk_ri_ingredient FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Ishlab chiqarish -------------------------------------------------
-- input_cost: FIFO bo'yicha sarflangan masalliqlar qiymati (snapshot).
-- Retsept keyin o'zgarsa ham bu yozuv o'zgarmaydi.
CREATE TABLE IF NOT EXISTS production_batches (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    product_id        INT UNSIGNED NOT NULL,
    recipe_version_id INT UNSIGNED NOT NULL,
    production_date   DATE NOT NULL,
    portions          DECIMAL(14,3) NOT NULL,
    planned_qty       INT UNSIGNED NOT NULL,
    produced_qty      INT UNSIGNED NOT NULL,
    defect_qty        INT UNSIGNED NOT NULL DEFAULT 0,
    waste_qty         INT UNSIGNED NOT NULL DEFAULT 0,
    finished_qty      INT UNSIGNED NOT NULL,
    input_cost        DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    unit_cost         DECIMAL(14,4) NOT NULL DEFAULT 0.0000,
    note              VARCHAR(255) NULL,
    created_by        INT UNSIGNED NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pb_product_date (product_id, production_date),
    CONSTRAINT fk_pb_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pb_version FOREIGN KEY (recipe_version_id) REFERENCES recipe_versions(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pb_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tayyor mahsulot partiyalari (FIFO) — omborda tayyor qoldiq shu yerda
CREATE TABLE IF NOT EXISTS product_batches (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    product_id      INT UNSIGNED NOT NULL,
    production_id   BIGINT UNSIGNED NOT NULL,
    initial_qty     INT UNSIGNED NOT NULL,
    remaining_qty   INT UNSIGNED NOT NULL,
    remaining_cost  DECIMAL(14,2) NOT NULL,
    produced_at     DATETIME NOT NULL,
    KEY idx_pdb_fifo (product_id, remaining_qty, produced_at, id),
    CONSTRAINT fk_pdb_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pdb_production FOREIGN KEY (production_id) REFERENCES production_batches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Savdo ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS sales (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    sold_at       DATETIME NOT NULL,
    status        ENUM('completed','cancelled') NOT NULL DEFAULT 'completed',
    total_amount  DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    cost_amount   DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    note          VARCHAR(255) NULL,
    created_by    INT UNSIGNED NULL,
    cancelled_by  INT UNSIGNED NULL,
    cancelled_at  DATETIME NULL,
    cancel_reason VARCHAR(255) NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_sales_date (sold_at),
    KEY idx_sales_status (status),
    CONSTRAINT fk_sales_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_sales_cancel_user FOREIGN KEY (cancelled_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- line_total = quantity * unit_price - discount_amount
-- refunded_amount / returned_cost / returned_qty — qaytarishlar yig'indisi
CREATE TABLE IF NOT EXISTS sale_items (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    sale_id         BIGINT UNSIGNED NOT NULL,
    product_id      INT UNSIGNED NOT NULL,
    quantity        INT UNSIGNED NOT NULL,
    unit_price      DECIMAL(14,2) NOT NULL,
    discount_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    line_total      DECIMAL(14,2) NOT NULL,
    cost_amount     DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    returned_qty    INT UNSIGNED NOT NULL DEFAULT 0,
    refunded_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    returned_cost   DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    KEY idx_si_sale (sale_id),
    KEY idx_si_product (product_id),
    CONSTRAINT fk_si_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
    CONSTRAINT fk_si_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sotilgan qatorning qaysi tayyor-mahsulot partiyasidan olinganligi (FIFO iz)
CREATE TABLE IF NOT EXISTS sale_item_costs (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    sale_item_id      BIGINT UNSIGNED NOT NULL,
    product_batch_id  BIGINT UNSIGNED NOT NULL,
    quantity          INT UNSIGNED NOT NULL,
    amount            DECIMAL(14,2) NOT NULL,
    returned_qty      INT UNSIGNED NOT NULL DEFAULT 0,
    returned_amount   DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    KEY idx_sic_item (sale_item_id),
    CONSTRAINT fk_sic_item FOREIGN KEY (sale_item_id) REFERENCES sale_items(id) ON DELETE CASCADE,
    CONSTRAINT fk_sic_batch FOREIGN KEY (product_batch_id) REFERENCES product_batches(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sale_returns (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    sale_id         BIGINT UNSIGNED NOT NULL,
    sale_item_id    BIGINT UNSIGNED NOT NULL,
    quantity        INT UNSIGNED NOT NULL,
    refund_amount   DECIMAL(14,2) NOT NULL,
    cost_restored   DECIMAL(14,2) NOT NULL,
    reason          VARCHAR(255) NULL,
    created_by      INT UNSIGNED NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_sr_sale (sale_id),
    CONSTRAINT fk_sr_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
    CONSTRAINT fk_sr_item FOREIGN KEY (sale_item_id) REFERENCES sale_items(id) ON DELETE CASCADE,
    CONSTRAINT fk_sr_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Xarajatlar -------------------------------------------------------
CREATE TABLE IF NOT EXISTS expense_categories (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(120) NOT NULL,
    is_active  TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uq_expense_cat_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS expenses (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    category_id  INT UNSIGNED NOT NULL,
    expense_date DATE NOT NULL,
    amount       DECIMAL(14,2) NOT NULL,
    description  VARCHAR(255) NULL,
    created_by   INT UNSIGNED NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_exp_date (expense_date),
    KEY idx_exp_category (category_id),
    CONSTRAINT fk_exp_category FOREIGN KEY (category_id) REFERENCES expense_categories(id) ON DELETE RESTRICT,
    CONSTRAINT fk_exp_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*KH:SCHEMA:END*/
SQL;
}

function seed_sql(): string
{
    return <<<'SQL'
/*KH:SEED:BEGIN*/
-- ============================================================================
-- KABOB HISOB — seed.sql (boshlang'ich ma'lumotlar)
-- Mazmuni database/seed.php bilan bir xil. phpMyAdmin / cPanel'da
-- 001_init.sql dan KEYIN import qilinadi. Qayta import qilish xavfsiz (idempotent).
-- Savdo, kirim va ishlab chiqarish ma'lumotlari QO'SHILMAYDI.
-- ============================================================================

INSERT INTO roles (code, name) VALUES
  ('owner', 'Owner (egasi)'),
  ('manager', 'Menejer'),
  ('cook', 'Oshpaz'),
  ('accountant', 'Buxgalter')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO permissions (code, label) VALUES
  ('dashboard.view', 'Bosh sahifa (asosiy ko''rsatkichlar)'),
  ('dashboard.finance', 'Bosh sahifada foyda ko''rsatkichlari'),
  ('inventory.view', 'Ombor qoldig''ini ko''rish'),
  ('inventory.manage', 'Kirim, tozalash, inventarizatsiya, masalliqlar'),
  ('recipes.view', 'Retseptlarni ko''rish'),
  ('recipes.manage', 'Retsept va mahsulotlarni boshqarish'),
  ('production.view', 'Ishlab chiqarishni ko''rish'),
  ('production.manage', 'Ishlab chiqarish yozuvi yaratish'),
  ('sales.view', 'Savdolarni ko''rish'),
  ('sales.manage', 'Savdo yaratish'),
  ('sales.refund', 'Chegirma, qaytarish va bekor qilish'),
  ('expenses.view', 'Xarajatlarni ko''rish'),
  ('expenses.manage', 'Xarajat qo''shish/o''zgartirish'),
  ('reports.view', 'Hisobotlarni ko''rish va eksport'),
  ('reports.finance', 'Hisobotda tannarx va foyda'),
  ('users.manage', 'Xodimlar, rollar, audit jurnali'),
  ('settings.manage', 'Tizim sozlamalari')
ON DUPLICATE KEY UPDATE label = VALUES(label);

-- Owner — barcha ruxsatlar
DELETE FROM role_permissions WHERE role_code = 'owner';
INSERT INTO role_permissions (role_code, permission_code)
  SELECT 'owner', code FROM permissions;

DELETE FROM role_permissions WHERE role_code IN ('manager', 'cook', 'accountant');
INSERT INTO role_permissions (role_code, permission_code) VALUES
  ('manager', 'dashboard.view'), ('manager', 'inventory.view'), ('manager', 'inventory.manage'),
  ('manager', 'recipes.view'), ('manager', 'recipes.manage'), ('manager', 'production.view'),
  ('manager', 'production.manage'), ('manager', 'sales.view'), ('manager', 'sales.manage'),
  ('manager', 'sales.refund'), ('manager', 'expenses.view'), ('manager', 'expenses.manage'),
  ('manager', 'reports.view'),
  ('cook', 'dashboard.view'), ('cook', 'inventory.view'), ('cook', 'recipes.view'),
  ('cook', 'production.view'), ('cook', 'production.manage'),
  ('accountant', 'dashboard.view'), ('accountant', 'inventory.view'), ('accountant', 'sales.view'),
  ('accountant', 'expenses.view'), ('accountant', 'expenses.manage'), ('accountant', 'reports.view');

INSERT IGNORE INTO expense_categories (name, is_active) VALUES
  ('Ish haqi', 1), ('Ijara', 1), ('Elektr energiya', 1), ('Gaz (kommunal)', 1),
  ('Transport', 1), ('Ta''mirlash', 1), ('Boshqa', 1);

INSERT IGNORE INTO products (code, name, product_type, sale_price, is_active, created_at) VALUES
  ('KABOB', 'Kabob (shashlik)', 'kabob', 0, 1, NOW()),
  ('SOMSA', 'Somsa', 'somsa', 0, 1, NOW());

INSERT IGNORE INTO ingredients (name, category, unit, min_stock, is_active, created_at) VALUES
  ('Mol go''shti', 'meat', 'kg', 0, 1, NOW()),
  ('Qo''y go''shti', 'meat', 'kg', 0, 1, NOW()),
  ('Un', 'flour', 'kg', 0, 1, NOW()),
  ('Piyoz', 'vegetable', 'kg', 0, 1, NOW()),
  ('Yog''', 'fat', 'kg', 0, 1, NOW()),
  ('Ziravor (aralash)', 'spice', 'kg', 0, 1, NOW()),
  ('Tuz', 'spice', 'kg', 0, 1, NOW()),
  ('Ko''mir', 'fuel', 'kg', 0, 1, NOW()),
  ('Gaz (balon)', 'fuel', 'dona', 0, 1, NOW()),
  ('Shashlik sixi', 'packaging', 'dona', 0, 1, NOW()),
  ('Somsa qadoq qog''ozi', 'packaging', 'dona', 0, 1, NOW());

-- Migratsiya jadvalini ham belgilash (phpMyAdmin orqali import qilingan bo'lsa)
CREATE TABLE IF NOT EXISTS schema_migrations (
    version VARCHAR(190) NOT NULL PRIMARY KEY,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO schema_migrations (version) VALUES ('001_init.sql');
/*KH:SEED:END*/
SQL;
}

// ============================================================================
// ISHGA TUSHIRISH
// ============================================================================

function boot(): void
{
    // Testlar KH_TEST_CONFIG orqali sozlamalarni almashtira oladi (production'da yo'q)
    $config = CONFIG;
    if (defined('KH_TEST_CONFIG')) {
        $config = array_replace_recursive($config, constant('KH_TEST_CONFIG'));
    }
    Config::load($config);
    date_default_timezone_set((string) Config::get('app.timezone', 'Asia/Tashkent'));
    ini_set('display_errors', Config::get('app.debug') ? '1' : '0');
    error_reporting(E_ALL);
}

function run_api(): void
{
    header('Referrer-Policy: strict-origin-when-cross-origin');
    try {
        Installer::ensure();
        Auth::startSession();
        $r = new Router();
        routes($r);
        $r->dispatch(Request::method(), Request::path());
    } catch (HttpException $e) {
        Response::error($e);
    } catch (PDOException $e) {
        error_log('[KABOB][PDO] ' . $e->getMessage());
        $msg = 'Ma\'lumotlar bazasi xatosi. Qayta urinib ko\'ring.';
        if (Config::get('app.debug')) {
            $msg .= ' (' . $e->getMessage() . ')';
        }
        Response::error(new HttpException(500, $msg));
    } catch (Throwable $e) {
        error_log('[KABOB] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        $msg = 'Ichki server xatosi. Qayta urinib ko\'ring.';
        if (Config::get('app.debug')) {
            $msg .= ' (' . $e->getMessage() . ')';
        }
        Response::error(new HttpException(500, $msg));
    }
}

function run_cli(array $argv): int
{
    $cmd = $argv[1] ?? 'help';
    try {
        if ($cmd === 'install') {
            Installer::ensure();
            echo "O'rnatildi: jadvallar va boshlang'ich ma'lumotlar tayyor.\n";
            return 0;
        }
        if ($cmd === 'check') {
            echo 'PHP: ' . PHP_VERSION . (version_compare(PHP_VERSION, '7.4.0', '>=') ? " (OK)\n" : " (7.4+ kerak)\n");
            foreach (['pdo_mysql', 'mbstring', 'json'] as $ext) {
                echo "Kengaytma $ext: " . (extension_loaded($ext) ? 'OK' : 'YO\'Q') . "\n";
            }
            echo 'MySQL: ' . Database::value('SELECT VERSION()') . "\n";
            echo 'O\'rnatilgan: ' . (Installer::isInstalled() ? 'ha' : 'yo\'q') . "\n";
            echo 'Bot token: ' . (strpos((string) Config::get('telegram.bot_token'), 'CHANGE_ME') === false ? 'kiritilgan' : 'KIRITILMAGAN') . "\n";
            echo 'Owner Telegram ID: ' . ((int) Config::get('telegram.owner_telegram_id') > 0 ? 'kiritilgan' : 'KIRITILMAGAN') . "\n";
            return 0;
        }
    } catch (Throwable $e) {
        fwrite(STDERR, 'Xato: ' . $e->getMessage() . "\n");
        return 1;
    }
    echo "Foydalanish: php index.php install | check\n";
    return 0;
}

boot();

if (defined('KH_LIBRARY')) {
    return; // testlar faqat klasslarni yuklaydi
}
if (PHP_SAPI === 'cli') {
    exit(run_cli($_SERVER['argv'] ?? []));
}
if (isset($_GET['r'])) {
    run_api();
    exit;
}

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
?><!doctype html>
<html lang="uz">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="color-scheme" content="light dark">
  <title>KABOB HISOB</title>
  <script src="https://telegram.org/js/telegram-web-app.js"></script>
  <style>
/*KH:CSS:BEGIN*/
/* KABOB HISOB — Telegram Wallet uslubi.
 * Ranglar Telegram tema o'zgaruvchilaridan olinadi (--tg-theme-*), Telegram'dan
 * tashqarida esa iOS/Wallet palitrasiga qaytadi. */
:root {
  --bg: var(--tg-theme-secondary-bg-color, #efeff4);
  --section: var(--tg-theme-section-bg-color, var(--tg-theme-bg-color, #ffffff));
  --text: var(--tg-theme-text-color, #000000);
  --muted: var(--tg-theme-hint-color, #8e8e93);
  --accent: var(--tg-theme-button-color, #2aabee);
  --accent-ink: var(--tg-theme-button-text-color, #ffffff);
  --link: var(--tg-theme-link-color, #168acd);
  --divider: var(--tg-theme-section-separator-color, rgba(60, 60, 67, .16));
  --field: var(--tg-theme-secondary-bg-color, #efeff4);
  --header: var(--tg-theme-section-header-text-color, #6d6d72);
  --destructive: var(--tg-theme-destructive-text-color, #ff3b30);
  --ok: #34c759;
  --warn: #ff9500;
  --danger: var(--destructive);
  --nav-bg: rgba(249, 249, 249, .86);
  --radius: 14px;
  --nav-h: 58px;
  /* eski nomlar (komponentlar ishlatadi) */
  --card: var(--section);
  --card-strong: var(--field);
  --border: var(--divider);
}
:root[data-theme="light"] {
  --bg: #efeff4; --section: #ffffff; --text: #000000; --muted: #8e8e93;
  --divider: rgba(60, 60, 67, .16); --field: #efeff4; --header: #6d6d72; --nav-bg: rgba(249, 249, 249, .86);
}
:root[data-theme="dark"] {
  --bg: #000000; --section: #1c1c1e; --text: #ffffff; --muted: #8d8e93;
  --divider: rgba(84, 84, 88, .55); --field: #2c2c2e; --header: #8d8e93; --nav-bg: rgba(22, 22, 24, .86);
}
@media (prefers-color-scheme: dark) {
  /* Telegram ichida (.tg) tema Telegram'dan keladi; tashqarida tizim temasi */
  :root:not(.tg):not([data-theme="light"]) {
    --bg: #000000; --section: #1c1c1e; --text: #ffffff; --muted: #8d8e93;
    --divider: rgba(84, 84, 88, .55); --field: #2c2c2e; --header: #8d8e93; --nav-bg: rgba(22, 22, 24, .86);
  }
}
:root.tg-dark { --nav-bg: rgba(22, 22, 24, .86); }

* { box-sizing: border-box; -webkit-tap-highlight-color: transparent; }
html, body { margin: 0; padding: 0; }
body {
  background: var(--bg);
  color: var(--text);
  font: 16px/1.35 -apple-system, BlinkMacSystemFont, "SF Pro Text", "Segoe UI", Roboto, Arial, sans-serif;
  -webkit-font-smoothing: antialiased;
  padding-bottom: calc(var(--nav-h) + env(safe-area-inset-bottom));
  overflow-x: hidden;
}
button, input, select, textarea { font: inherit; color: inherit; }
button { cursor: pointer; }
a { color: var(--link); }
[hidden] { display: none !important; }
svg.ic { width: 24px; height: 24px; fill: none; stroke: currentColor; stroke-width: 1.9; stroke-linecap: round; stroke-linejoin: round; display: block; }

/* ---------- Topbar ---------- */
.topbar {
  position: sticky; top: 0; z-index: 10;
  display: flex; align-items: center; justify-content: space-between;
  padding: 10px 16px; background: var(--bg);
}
.brand { display: flex; gap: 10px; align-items: center; min-width: 0; }
.logo {
  width: 36px; height: 36px; border-radius: 50%; display: grid; place-items: center;
  background: var(--accent); color: var(--accent-ink); font-size: 18px; flex: none;
}
.brand-title { font-weight: 700; font-size: 15px; }
.brand-sub { color: var(--muted); font-size: 13px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 200px; }
.icon-btn {
  width: 36px; height: 36px; border-radius: 50%; border: 0; padding: 0;
  background: var(--section); color: var(--accent); display: grid; place-items: center;
}
.icon-btn svg.ic { width: 20px; height: 20px; }

/* ---------- Layout ---------- */
.view { padding: 4px 16px 28px; max-width: 640px; margin: 0 auto; }
.center { text-align: center; padding: 48px 0; }
.muted { color: var(--muted); }
.small { font-size: 13px; }
.row { display: flex; gap: 10px; align-items: center; }
.row.between { justify-content: space-between; }
.stack > * + * { margin-top: 10px; }
.grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.grid3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; }
h2.section {
  font-size: 13px; margin: 24px 16px 7px; color: var(--header); font-weight: 400;
  text-transform: uppercase; letter-spacing: .02em;
}
.h-title { font-size: 28px; font-weight: 700; margin: 6px 0 14px; letter-spacing: -.3px; }

/* ---------- Cards (section) ---------- */
.card { background: var(--section); border-radius: var(--radius); padding: 14px 16px; min-width: 0; }
.kpi-label { color: var(--muted); font-size: 13px; }
.kpi-value { font-size: 20px; font-weight: 700; margin-top: 3px; letter-spacing: -.2px; word-break: break-word; }
.kpi-value.big { font-size: 30px; }
.kpi-value.pos, .amount.pos { color: var(--ok); }
.kpi-value.neg, .amount.neg { color: var(--danger); }
.kpi-sub { color: var(--muted); font-size: 12px; margin-top: 2px; }

/* ---------- Wallet balance (bosh sahifa) ---------- */
.card.hero { background: transparent; text-align: center; padding: 18px 0 6px; }
.hero .kpi-label { font-size: 15px; }
.balance { font-size: 44px; font-weight: 700; letter-spacing: -1px; line-height: 1.1; margin-top: 6px; word-break: break-word; }
.balance .cur { font-size: 24px; color: var(--muted); font-weight: 600; letter-spacing: 0; }
.hero .kpi-sub { font-size: 14px; margin-top: 6px; }
.actions { display: flex; justify-content: center; gap: 22px; margin: 18px 0 6px; flex-wrap: wrap; }
.action {
  display: flex; flex-direction: column; align-items: center; gap: 6px; border: 0; background: none;
  color: var(--accent); font-size: 13px; text-decoration: none; padding: 0; min-width: 60px;
}
.action .circle {
  width: 52px; height: 52px; border-radius: 50%; display: grid; place-items: center;
  background: var(--section); color: var(--accent);
}
.action:active .circle { opacity: .6; }

/* ---------- Grouped list (Wallet asset list) ---------- */
.list { display: flex; flex-direction: column; background: var(--section); border-radius: var(--radius); overflow: hidden; }
.list > .muted, .list > .hint { padding: 14px 16px; }
.item {
  display: flex; justify-content: space-between; gap: 12px; align-items: center; position: relative;
  background: var(--section); padding: 11px 16px; width: 100%; min-height: 52px;
  border: 0; border-radius: 0; text-align: left; color: inherit; text-decoration: none;
}
.list > .item + .item::before {
  content: ""; position: absolute; top: 0; right: 0; left: 16px; height: .5px; background: var(--divider);
}
.list > .item.has-avatar + .item::before, .list > .item + .item.has-avatar::before { left: 68px; }
.stack > .item, .modal-body .item { border-radius: var(--radius); }
.item .main { min-width: 0; flex: 1; }
.item .name { font-weight: 500; font-size: 16px; overflow-wrap: anywhere; }
.item .kpi-label { color: var(--text); font-size: 16px; font-weight: 500; }
.item .meta { color: var(--muted); font-size: 13px; margin-top: 2px; }
.item .amount { font-weight: 600; white-space: nowrap; text-align: right; }
.item .amount .meta { font-weight: 400; }
button.item:active, a.item:active { background: var(--field); }
button.item:disabled { opacity: 1; cursor: default; }
.chev { color: var(--muted); opacity: .6; flex: none; }
.chev svg.ic { width: 16px; height: 16px; }
.avatar {
  width: 40px; height: 40px; border-radius: 50%; flex: none; display: grid; place-items: center;
  font-size: 21px; color: #fff; background: var(--tint, var(--accent));
}
.avatar svg.ic { width: 21px; height: 21px; stroke-width: 2.1; }

.badge {
  display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600;
  background: var(--field); color: var(--muted); vertical-align: middle;
}
.badge.ok { background: rgba(52, 199, 89, .15); color: var(--ok); }
.badge.warn { background: rgba(255, 149, 0, .15); color: var(--warn); }
.badge.danger { background: rgba(255, 59, 48, .13); color: var(--danger); }
.badge.accent { background: rgba(42, 171, 238, .15); color: var(--accent); }

/* ---------- Segmented control ---------- */
.seg { display: flex; background: var(--field); border-radius: 9px; padding: 2px; gap: 2px; margin-bottom: 12px; }
.view > .seg { background: rgba(118, 118, 128, .12); }
.seg button {
  flex: 1; border: 0; background: transparent; padding: 6px 4px; border-radius: 7px;
  color: var(--text); font-weight: 500; font-size: 13px;
}
.seg button.active { background: var(--section); font-weight: 600; box-shadow: 0 3px 8px rgba(0, 0, 0, .12), 0 3px 1px rgba(0, 0, 0, .04); }

/* ---------- Buttons ---------- */
.btn {
  border: 0; border-radius: 12px; padding: 13px 16px; font-weight: 600; font-size: 16px;
  background: var(--accent); color: var(--accent-ink); min-height: 50px;
}
.btn.secondary { background: var(--section); color: var(--accent); }
.modal-body .btn.secondary, .card .btn.secondary { background: var(--field); }
.btn.ghost { background: transparent; color: var(--link); padding-left: 0; padding-right: 0; min-height: 36px; }
.btn.danger { background: var(--danger); color: #fff; }
.btn.small { min-height: 36px; padding: 7px 14px; font-size: 14px; border-radius: 10px; }
.btn.block { width: 100%; }
.btn:disabled { opacity: .5; }
.btn:active { opacity: .75; }
.fab {
  position: fixed; right: 16px; bottom: calc(var(--nav-h) + 16px + env(safe-area-inset-bottom));
  width: 54px; height: 54px; border-radius: 50%; border: 0; background: var(--accent); color: var(--accent-ink);
  font-size: 30px; font-weight: 300; line-height: 1; box-shadow: 0 6px 20px rgba(0, 0, 0, .18); z-index: 5;
}

/* ---------- Forms ---------- */
.field { display: flex; flex-direction: column; gap: 6px; margin-bottom: 12px; min-width: 0; }
.field label { font-size: 13px; color: var(--header); text-transform: uppercase; letter-spacing: .02em; padding-left: 4px; }
.input, select.input, textarea.input {
  width: 100%; background: var(--section); border: 1px solid transparent; border-radius: 12px;
  padding: 11px 14px; font-size: 16px; min-height: 46px; outline: none; -webkit-appearance: none; appearance: none;
}
select.input {
  background-image: linear-gradient(45deg, transparent 50%, var(--muted) 50%), linear-gradient(135deg, var(--muted) 50%, transparent 50%);
  background-position: calc(100% - 18px) 50%, calc(100% - 13px) 50%;
  background-size: 5px 5px; background-repeat: no-repeat; padding-right: 32px;
}
.card .input, .repeat-row .input { background-color: var(--field); }
/* Sheet foni kulrang — maydonlar oq bo'lsin */
.modal-body .input { background-color: var(--section); }
.modal-body .card .input, .modal-body .repeat-row .input { background-color: var(--field); }
.input:focus { border-color: var(--accent); }
.err { color: var(--danger); font-size: 13px; }
.hint { color: var(--muted); font-size: 13px; }
.check { display: flex; gap: 10px; align-items: center; }
.check input { width: 20px; height: 20px; accent-color: var(--accent); }
.repeat-row {
  display: flex; flex-wrap: wrap; gap: 6px; align-items: center;
  background: var(--section); border-radius: 12px; padding: 8px; margin-bottom: 8px;
}
/* 1-qator: masalliq/mahsulot to'liq kenglikda; 2-qator: miqdor, narx, chegirma */
.repeat-row > select.input, .repeat-row > .main { flex: 1 1 100%; }
.repeat-row > .input { flex: 1 1 0; min-width: 0; }
.repeat-row > span:empty { display: none; }
.repeat-row > .main + .input { flex: 1 1 auto; }
.repeat-row .input { padding: 9px 10px; min-height: 40px; font-size: 15px; }
.repeat-row .rm { flex: none; border: 0; background: transparent; color: var(--danger); font-size: 22px; width: 32px; height: 36px; }
.total-box {
  display: flex; justify-content: space-between; align-items: center; background: var(--field);
  border-radius: 12px; padding: 13px 16px; margin: 10px 0 14px; font-weight: 600;
}

/* ---------- Table ---------- */
.table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; border-radius: var(--radius); background: var(--section); }
table.tbl { width: 100%; border-collapse: collapse; font-size: 14px; }
table.tbl th, table.tbl td { padding: 10px 12px; text-align: left; border-bottom: .5px solid var(--divider); white-space: nowrap; }
table.tbl th { color: var(--muted); font-weight: 500; font-size: 12px; }
table.tbl td.n, table.tbl th.n { text-align: right; font-variant-numeric: tabular-nums; }
table.tbl tr:last-child td { border-bottom: 0; }

/* ---------- Chart ---------- */
.chart { width: 100%; height: 140px; display: block; }
.chart .bar { fill: var(--accent); }
.chart .lbl { fill: var(--muted); font-size: 10px; }

/* ---------- Bottom tab bar ---------- */
.bottomnav {
  position: fixed; left: 0; right: 0; bottom: 0; z-index: 20;
  display: grid; grid-auto-flow: column; grid-auto-columns: 1fr;
  height: calc(var(--nav-h) + env(safe-area-inset-bottom));
  padding-bottom: env(safe-area-inset-bottom);
  background: var(--nav-bg); -webkit-backdrop-filter: saturate(180%) blur(20px); backdrop-filter: saturate(180%) blur(20px);
  border-top: .5px solid var(--divider);
}
.bottomnav a {
  display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px;
  text-decoration: none; color: var(--muted); font-size: 10.5px; font-weight: 500; text-align: center; line-height: 1.1;
}
.bottomnav a .ico svg.ic { width: 25px; height: 25px; }
.bottomnav a.active { color: var(--accent); }

/* ---------- Bottom sheet & toasts ---------- */
.modal-backdrop {
  position: fixed; inset: 0; background: rgba(0, 0, 0, .4); z-index: 50;
  display: flex; align-items: flex-end; justify-content: center;
}
.modal {
  width: 100%; max-width: 640px; max-height: 92vh; background: var(--bg); color: var(--text);
  border-radius: 14px 14px 0 0; display: flex; flex-direction: column;
  padding-bottom: env(safe-area-inset-bottom); animation: sheet-up .22s ease-out;
}
.modal::before { content: ""; width: 36px; height: 5px; border-radius: 3px; background: var(--muted); opacity: .4; margin: 7px auto 0; }
@keyframes sheet-up { from { transform: translateY(40px); opacity: .4; } to { transform: none; opacity: 1; } }
@media (min-width: 680px) {
  .modal-backdrop { align-items: center; }
  .modal { border-radius: 14px; max-height: 88vh; }
}
.modal-head { display: flex; justify-content: space-between; align-items: center; padding: 8px 16px 8px; }
.modal-head h3 { margin: 0; font-size: 17px; font-weight: 600; }
.modal-head .icon-btn { width: 30px; height: 30px; background: var(--field); color: var(--muted); font-size: 14px; }
.modal-body { padding: 6px 16px 20px; overflow-y: auto; -webkit-overflow-scrolling: touch; }
.modal-body .card { background: var(--section); }
.modal-body .total-box { background: var(--section); }

.toasts { position: fixed; left: 12px; right: 12px; top: 10px; z-index: 100; display: flex; flex-direction: column; gap: 8px; pointer-events: none; }
.toast {
  background: rgba(30, 30, 32, .92); color: #fff; padding: 12px 16px; border-radius: 14px; font-size: 14px;
  -webkit-backdrop-filter: blur(12px); backdrop-filter: blur(12px);
  box-shadow: 0 8px 26px rgba(0, 0, 0, .22); pointer-events: auto; max-width: 520px; margin: 0 auto; width: 100%;
}
.toast.error { background: rgba(255, 59, 48, .95); }
.toast.success { background: rgba(52, 199, 89, .95); }

/* ---------- Login ---------- */
.login { max-width: 420px; margin: 30px auto; }
.login .card { background: var(--section); }
.logo-big { font-size: 58px; text-align: center; }

@media (max-width: 380px) {
  .balance { font-size: 38px; }
  .actions { gap: 14px; }
}
/*KH:CSS:END*/
  </style>
</head>
<body>
<!--KH:BODY:BEGIN-->
  <header class="topbar">
    <div class="brand">
      <span class="logo">🍢</span>
      <div>
        <div class="brand-title">KABOB HISOB</div>
        <div class="brand-sub" id="userLine">Yuklanmoqda…</div>
      </div>
    </div>
    <div class="row" style="gap:8px"><button class="icon-btn" id="themeBtn" aria-label="Mavzu">🌓</button><button class="icon-btn" id="logoutBtn" aria-label="Chiqish">⏻</button></div>
  </header>

  <main id="view" class="view" aria-live="polite">
    <div class="center muted">Yuklanmoqda…</div>
  </main>

  <nav class="bottomnav" id="bottomnav" aria-label="Asosiy menyu"></nav>

  <div class="modal-backdrop" id="modal" hidden>
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
      <div class="modal-head">
        <h3 id="modalTitle"></h3>
        <button class="icon-btn" id="modalClose" aria-label="Yopish">✕</button>
      </div>
      <div class="modal-body" id="modalBody"></div>
    </div>
  </div>

  <div class="toasts" id="toasts" aria-live="assertive"></div>

  
<!--KH:BODY:END-->
  <script>
/*KH:JS:BEGIN*/
/* KABOB HISOB — Telegram Mini App (vanilla ES6, framework yo'q) */
(() => {
  'use strict';

  // ------------------------------------------------------------------ helpers
  const $ = (sel, root = document) => root.querySelector(sel);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const num = (v) => { const n = Number(String(v ?? '').replace(',', '.')); return Number.isFinite(n) ? n : 0; };
  const fmtInt = (v) => Math.round(num(v)).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
  const money = (v) => `${fmtInt(v)} UZS`;
  const qty = (v) => num(v).toFixed(3).replace(/\.?0+$/, '') || '0';
  const kg = (v) => `${qty(v)} kg`;
  const dt = (s) => (s ? `${s.slice(8, 10)}.${s.slice(5, 7)} ${s.slice(11, 16)}` : '');
  const dmy = (s) => (s ? `${s.slice(8, 10)}.${s.slice(5, 7)}.${s.slice(0, 4)}` : '');
  const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Tashkent' }).format(new Date());
  const monthStart = () => today().slice(0, 8) + '01';
  const can = (p) => !!state.user && state.user.permissions.includes(p);
  const view = (html) => { $('#view').innerHTML = html; };
  const kpi = (label, value, cls = '', sub = '') =>
    `<div class="card"><div class="kpi-label">${esc(label)}</div><div class="kpi-value ${cls}">${value}</div>${sub ? `<div class="kpi-sub">${sub}</div>` : ''}</div>`;
  // Minimal chiziqli ikonalar (Wallet uslubi)
  const ICONS = {
    home: '<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
    box: '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5M12 13v8"/>',
    flame: '<path d="M12 22c3.9 0 7-2.9 7-6.8 0-3.7-2.6-5.9-4-9.2-1 2-2.1 3-3.6 3.2.3-2.4-.6-4.6-2.1-6.2-.8 4.4-5.3 7.2-5.3 12.2C4 19.1 8.1 22 12 22z"/>',
    receipt: '<path d="M6 2.5h12V21l-3-2-3 2-3-2-3 2z"/><path d="M9 7.5h6M9 11.5h6M9 15.5h3.5"/>',
    chart: '<path d="M4 20V11M10 20V5M16 20v-6M21 20H3"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    down: '<path d="M12 4v11m-5-5 5 5 5-5M5 20h14"/>',
    coins: '<circle cx="12" cy="12" r="9"/><path d="M14.8 9.4c-.5-.9-1.5-1.4-2.8-1.4-1.6 0-2.8.8-2.8 1.9s1.2 1.7 2.8 2 2.8.9 2.8 2-1.2 2-2.8 2c-1.3 0-2.4-.5-2.9-1.5M12 6.2V8m0 8v1.8"/>',
    up: '<path d="m3 16 6-6 4 4 8-8M15 6h6v6"/>',
    trend: '<path d="M3 20h18M7 16V9m5 7V5m5 11v-4"/>',
    scale: '<path d="M6 20h12M12 4v16M5 8h14M5 8l-2.5 6a3 3 0 0 0 5 0zM19 8l-2.5 6a3 3 0 0 0 5 0z"/>',
    alert: '<path d="M12 3 2 20h20zM12 10v4M12 17.5v.01"/>',
    chevron: '<path d="m9 6 6 6-6 6"/>',
    moon: '<path d="M20.5 13.5A8.5 8.5 0 1 1 10.5 3.5a6.6 6.6 0 0 0 10 10z"/>',
    logout: '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
    gear: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
  };
  const ic = (name) => `<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">${ICONS[name] || ''}</svg>`;
  const tg = () => (window.Telegram && window.Telegram.WebApp) || null;
  const haptic = (kind) => { try { const t = tg(); if (t && t.HapticFeedback) t.HapticFeedback.notificationOccurred(kind); } catch (_) { /* yo'q */ } };
  /** Wallet ro'yxat qatori: rangli dumaloq ikona, nom, izoh, o'ng tomonda qiymat. */
  const assetRow = ({ icon, tint, title, sub = '', value = '', valueCls = '', href = '', cls = '', labelCls = 'name' }) => {
    const tag = href ? 'a' : 'div';
    return `<${tag} class="item has-avatar ${cls}"${href ? ` href="${href}"` : ''}>
      <span class="avatar" style="--tint:${tint}">${icon}</span>
      <div class="main"><div class="${labelCls}">${esc(title)}</div>${sub ? `<div class="meta">${sub}</div>` : ''}</div>
      <div class="amount ${valueCls}">${value}</div>${href ? `<span class="chev">${ic('chevron')}</span>` : ''}
    </${tag}>`;
  };
  const unitLabel = { kg: 'kg', litr: 'litr', dona: 'dona' };
  const CATS = { meat: 'Go\'sht', flour: 'Un', fat: 'Yog\'', vegetable: 'Sabzavot', spice: 'Ziravor', fuel: 'Yoqilg\'i', packaging: 'Qadoq/sixi', other: 'Boshqa' };
  const TYPES = { kabob: 'Kabob', somsa: 'Somsa', other: 'Boshqa' };

  /** Bitta faylli versiya: API shu faylning o'ziga ?r=/yo'l bilan murojaat qiladi. */
  const apiUrl = (path) => { const i = path.indexOf('?'); const route = i < 0 ? path : path.slice(0, i); return `${location.pathname}?r=${encodeURIComponent(route)}${i < 0 ? '' : '&' + path.slice(i + 1)}`; };
  const state = { user: null, csrf: '', products: [], ingredients: [], period: 'day', invTab: 'stock', salesDate: today(), prodMonth: monthStart() };

  // ------------------------------------------------------------------ api & ui
  async function api(method, path, body) {
    const opts = { method, credentials: 'same-origin', headers: { Accept: 'application/json' } };
    if (body !== undefined) {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(body);
    }
    if (method !== 'GET') opts.headers['X-CSRF-Token'] = state.csrf;
    let res;
    try {
      res = await fetch(apiUrl(path), opts);
    } catch (e) {
      throw Object.assign(new Error('Tarmoq xatosi. Internetni tekshirib, qayta urinib ko\'ring.'), { status: 0 });
    }
    let json;
    try {
      json = await res.json();
    } catch (e) {
      throw Object.assign(new Error(`Server javobi noto'g'ri (HTTP ${res.status})`), { status: res.status });
    }
    if (!res.ok || !json.ok) {
      const err = new Error(json.message || 'Noma\'lum xatolik');
      err.status = res.status;
      err.errors = json.errors || null;
      throw err;
    }
    return json.data;
  }

  function toast(message, kind = 'info') {
    const el = document.createElement('div');
    el.className = `toast ${kind}`;
    el.textContent = message;
    $('#toasts').appendChild(el);
    if (kind === 'success' || kind === 'error') haptic(kind);
    setTimeout(() => el.remove(), kind === 'error' ? 5200 : 2800);
  }

  function errorToast(e) {
    let msg = e.message;
    if (e.errors) {
      const details = Object.values(e.errors).filter(Boolean);
      if (details.length) msg += ': ' + details.join('; ');
    }
    toast(msg, 'error');
    if (e.status === 401 || e.status === 419) {
      // Sessiya tugagan — qayta kirish
      setTimeout(() => bootstrap(), 600);
    }
  }

  function confirmBox(message) {
    const tg = window.Telegram && window.Telegram.WebApp;
    if (tg && typeof tg.showConfirm === 'function') {
      return new Promise((resolve) => tg.showConfirm(message, (ok) => resolve(!!ok)));
    }
    return Promise.resolve(window.confirm(message));
  }

  function openModal(title, html, onMount) {
    $('#modalTitle').textContent = title;
    // Har ochilishda yangi body elementi: oldingi modalning listenerlari qolib ketmasligi uchun
    const old = $('#modalBody');
    const body = old.cloneNode(false);
    old.replaceWith(body);
    body.innerHTML = html;
    $('#modal').hidden = false;
    const close = () => { $('#modal').hidden = true; body.innerHTML = ''; };
    if (onMount) onMount(body, close);
    return close;
  }
  $('#modalClose').addEventListener('click', () => { $('#modal').hidden = true; });
  $('#modal').addEventListener('click', (e) => { if (e.target.id === 'modal') $('#modal').hidden = true; });

  /** Forma maydonlaridan yig'ish: [data-f] atributli elementlar. */
  function readForm(root) {
    const out = {};
    root.querySelectorAll('[data-f]').forEach((el) => {
      const key = el.dataset.f;
      if (el.type === 'checkbox') out[key] = el.checked;
      else out[key] = el.value.trim();
    });
    return out;
  }

  /** Qatorli ro'yxat (masalliq, mahsulot). Qator ma'lumotlari state'da saqlanadi, qayta chizish faqat qo'shish/o'chirishda. */
  function rowEditor(host, rows, makeRow, onChange) {
    const draw = () => {
      host.innerHTML = rows.map((r, i) => `
        <div class="repeat-row" data-idx="${i}">
          ${makeRow(r, i)}
          <button type="button" class="rm" data-rm="${i}" aria-label="Qatorni o'chirish">×</button>
        </div>`).join('') || '<div class="hint">Qator yo\'q</div>';
    };
    const sync = (e) => {
      const el = e.target;
      const row = el.closest('[data-idx]');
      if (!row || !el.dataset.k) return;
      rows[Number(row.dataset.idx)][el.dataset.k] = el.value;
      if (onChange) onChange();
    };
    host.addEventListener('input', sync);
    host.addEventListener('change', sync);
    host.addEventListener('click', (e) => {
      const b = e.target.closest('[data-rm]');
      if (!b) return;
      rows.splice(Number(b.dataset.rm), 1);
      draw();
      if (onChange) onChange();
    });
    draw();
    return { add(r) { rows.push(r); draw(); if (onChange) onChange(); }, draw };
  }

  function setBusy(btn, busy, label) {
    btn.disabled = busy;
    if (busy) { btn.dataset.label = btn.textContent; btn.textContent = '…'; } else if (btn.dataset.label) { btn.textContent = label || btn.dataset.label; }
  }

  // ------------------------------------------------------------------ auth & shell
  async function bootstrap() {
    const tg = window.Telegram && window.Telegram.WebApp;
    if (tg) { try { tg.ready(); tg.expand(); } catch (_) { /* ignore */ } }
    try {
      const me = await api('GET', '/auth/me');
      if (me.user) return enterApp(me);
    } catch (_) { /* tarmoq — pastda ko'rsatiladi */ }
    if (tg && tg.initData) {
      try {
        const r = await api('POST', '/auth/telegram', { initData: tg.initData });
        return enterApp(r);
      } catch (e) {
        return showLogin(e.message);
      }
    }
    showLogin();
  }

  function enterApp(data) {
    state.user = data.user;
    state.csrf = data.csrf;
    $('#userLine').textContent = `${data.user.full_name} · ${data.user.role_name}`;
    buildNav();
    loadRefs().then(navigate).catch(errorToast);
  }

  async function loadRefs() {
    const [products, ingredients] = await Promise.all([api('GET', '/products'), api('GET', '/ingredients')]);
    state.products = products;
    state.ingredients = ingredients;
  }

  function showLogin(message = '') {
    state.user = null;
    $('#userLine').textContent = 'Kirish';
    $('#bottomnav').innerHTML = '';
    const tg = window.Telegram && window.Telegram.WebApp;
    view(`
      <div class="login stack">
        <div class="card stack" style="padding:22px">
          <div class="logo-big">🍢</div>
          <div class="h-title" style="text-align:center;margin:0">KABOB HISOB</div>
          <p class="muted" style="text-align:center;margin:0">Oshxonaning ichki hisob-kitobi va boshqaruvi</p>
          ${tg && tg.initData
            ? '<button class="btn block" id="tgLogin">Telegram orqali kirish</button>'
            : '<p class="hint" style="text-align:center">Ilovani Telegram ichidan oching.</p>'}
          ${message ? `<div class="err" style="text-align:center">${esc(message)}</div>` : ''}
          <details>
            <summary class="hint">Test rejimi (lokal)</summary>
            <div class="field" style="margin-top:10px"><label for="devId">Telegram ID</label>
              <input class="input" id="devId" inputmode="numeric" placeholder="masalan 111111"></div>
            <button class="btn secondary block" id="devLogin">Test kirish</button>
          </details>
        </div>
      </div>`);
    const tgBtn = $('#tgLogin');
    if (tgBtn) tgBtn.addEventListener('click', () => bootstrap());
    $('#devLogin').addEventListener('click', async (e) => {
      const btn = e.currentTarget;
      setBusy(btn, true);
      try {
        const r = await api('POST', '/auth/dev-login', { telegram_id: Number($('#devId').value) });
        enterApp(r);
      } catch (err) {
        errorToast(err);
        setBusy(btn, false);
      }
    });
  }

  const NAV = [
    { href: '#/home', label: 'Bosh sahifa', ico: 'home', perm: 'dashboard.view' },
    { href: '#/inventory', label: 'Ombor', ico: 'box', perm: 'inventory.view' },
    { href: '#/production', label: 'Ishlab chiqarish', ico: 'flame', perm: 'production.view' },
    { href: '#/sales', label: 'Savdo', ico: 'receipt', perm: 'sales.view' },
    { href: '#/reports', label: 'Hisobot', ico: 'chart', perm: 'reports.view' },
  ];

  function buildNav() {
    $('#bottomnav').innerHTML = NAV.filter((n) => can(n.perm))
      .map((n) => `<a href="${n.href}" data-href="${n.href}"><span class="ico">${ic(n.ico)}</span>${esc(n.label)}</a>`).join('');
  }

  function markNav(hash) {
    document.querySelectorAll('#bottomnav a').forEach((a) => a.classList.toggle('active', a.dataset.href === hash));
  }

  // ------------------------------------------------------------------ router
  const ROUTES = [
    [/^#\/home$/, pageHome, 'dashboard.view'],
    [/^#\/inventory$/, pageInventory, 'inventory.view'],
    [/^#\/production$/, pageProduction, 'production.view'],
    [/^#\/sales$/, pageSales, 'sales.view'],
    [/^#\/reports$/, pageReports, 'reports.view'],
    [/^#\/expenses$/, pageExpenses, 'expenses.view'],
    [/^#\/product\/(\d+)$/, pageProduct, 'recipes.view'],
    [/^#\/admin$/, pageAdmin, 'users.manage'],
  ];

  async function navigate() {
    if (!state.user) return;
    let hash = location.hash || '#/home';
    if (!ROUTES.some(([re]) => re.test(hash))) hash = '#/home';
    if (location.hash !== hash) history.replaceState(null, '', hash);
    $('#modal').hidden = true; // sahifa almashganda ochiq oyna yopiladi
    markNav(hash.startsWith('#/product') ? '' : hash);
    syncBackButton(hash);
    const [re, fn, perm] = ROUTES.find(([r]) => r.test(hash));
    if (!can(perm)) {
      view('<div class="center muted">Bu bo\'lim sizga ochiq emas.</div>');
      return;
    }
    view('<div class="center muted">Yuklanmoqda…</div>');
    const m = hash.match(re);
    try {
      await fn(m[1]);
    } catch (e) {
      view(`<div class="center"><div class="err">${esc(e.message)}</div><button class="btn secondary small" style="margin-top:12px" onclick="location.reload()">Qayta yuklash</button></div>`);
      errorToast(e);
    }
  }
  window.addEventListener('hashchange', navigate);

  /** Pastki menyuda yo'q sahifalarda Telegram'ning "Orqaga" tugmasini ko'rsatish. */
  function syncBackButton(hash) {
    const t = tg();
    if (!t || !t.BackButton) return;
    const inner = !NAV.some((n) => n.href === hash);
    try { if (inner) t.BackButton.show(); else t.BackButton.hide(); } catch (_) { /* eski versiya */ }
  }

  function rerender() { return navigate(); }

  // ------------------------------------------------------------------ BOSH SAHIFA
  async function pageHome() {
    const period = state.period;
    const [d] = await Promise.all([api('GET', `/dashboard?period=${period}`), loadRefsSilent()]);
    const t = d.totals;
    const fin = can('dashboard.finance');
    const pLabel = { day: 'Kun', week: 'Hafta', month: 'Oy' };
    const max = Math.max(1, ...d.daily.map((x) => x.revenue));
    const bars = d.daily.map((x, i) => {
      const w = 300 / Math.max(d.daily.length, 1);
      const h = Math.max(2, (x.revenue / max) * 96);
      return `<rect class="bar" x="${(i * w + w * 0.18).toFixed(1)}" y="${(110 - h).toFixed(1)}" width="${(w * 0.64).toFixed(1)}" height="${h.toFixed(1)}" rx="3"><title>${esc(x.day)}: ${money(x.revenue)}</title></rect>`
        + (d.daily.length <= 10 ? `<text class="lbl" x="${(i * w + w / 2).toFixed(1)}" y="124" text-anchor="middle">${esc(x.day.slice(8, 10))}</text>` : '');
    }).join('');
    const emoji = (type) => (type === 'kabob' ? '🍢' : type === 'somsa' ? '🥟' : '🍽️');
    const tint = (type) => (type === 'kabob' ? '#ff9500' : type === 'somsa' ? '#ffcc00' : '#8e8e93');
    const tiles = state.products.filter((p) => p.is_active).map((p) => assetRow({
      icon: emoji(p.product_type), tint: tint(p.product_type), title: p.name, href: `#/product/${p.id}`, cls: 'tile',
      sub: `Tayyor: ${p.finished_stock} dona${p.has_recipe ? '' : ' · <span class="badge warn">Retsept yo\'q</span>'}`,
      value: money(p.sale_price),
    })).join('');
    const sign = (v) => (v >= 0 ? 'pos' : 'neg');
    const metrics = [
      fin && { icon: ic('up'), tint: '#34c759', title: 'Yalpi foyda', sub: 'Savdo − sotilgan tannarx', value: money(t.gross_profit), valueCls: sign(t.gross_profit) },
      fin && { icon: ic('trend'), tint: '#007aff', title: 'Sof foyda', sub: 'Yalpi foyda − xarajat', value: money(t.net_profit), valueCls: sign(t.net_profit) },
      fin && { icon: ic('receipt'), tint: '#5856d6', title: 'Sotilgan tannarx', sub: `Ishlab chiqarish: ${money(t.input_cost)}`, value: money(t.cogs) },
      { icon: ic('coins'), tint: '#ff3b30', title: 'Xarajatlar', value: money(t.expenses), href: can('expenses.view') ? '#/expenses' : '' },
      { icon: ic('flame'), tint: '#ff9500', title: 'Ishlab chiqarildi', sub: `Sotildi: ${t.sold} dona`, value: `${t.produced} dona` },
      { icon: ic('scale'), tint: '#af52de', title: 'Go\'sht sarfi', sub: `Tozalashda yo'qotish: ${kg(d.meat.trim_loss_kg)}`, value: kg(d.meat.used_kg) },
    ].filter(Boolean).map((m) => assetRow({ ...m, labelCls: 'name kpi-label' })).join('');
    const stockRows = d.stock.finished.map((f) => assetRow({
      icon: emoji(f.product_type), tint: tint(f.product_type), title: f.name,
      sub: fin ? `Qiymati: ${money(f.value)}` : 'Tayyor mahsulot', value: `${fmtInt(f.qty)} dona`,
    })).join('');
    const low = d.stock.ingredients_low.map((i) => assetRow({
      icon: ic('alert'), tint: '#ff3b30', title: i.name, sub: `Minimal: ${kg(i.min_stock)}`, value: kg(i.stock), valueCls: 'neg',
    })).join('');
    const action = (id, icon, label, href = '') => (href
      ? `<a class="action" href="${href}"><span class="circle">${ic(icon)}</span>${label}</a>`
      : `<button class="action" id="${id}"><span class="circle">${ic(icon)}</span>${label}</button>`);
    const actions = [
      can('sales.manage') && action('qSale', 'receipt', 'Savdo'),
      can('production.manage') && action('qProd', 'flame', 'Ishlab'),
      can('inventory.manage') && action('qBuy', 'down', 'Kirim'),
      can('expenses.view') && action('', 'coins', 'Xarajat', '#/expenses'),
    ].filter(Boolean).join('');
    const [whole, cur] = [fmtInt(t.revenue), 'UZS'];

    view(`
      <div class="seg" role="tablist">${['day', 'week', 'month'].map((p) =>
        `<button data-period="${p}" class="${p === period ? 'active' : ''}">${pLabel[p]}</button>`).join('')}</div>

      <div class="card hero">
        <div class="kpi-label">Sof savdo</div>
        <div class="balance">${whole} <span class="cur">${cur}</span></div>
        <div class="kpi-sub">${t.sales_count} ta chek · o'rtacha ${money(t.average_check)}</div>
        <div class="kpi-sub">${esc(dmy(d.period.from))}${d.period.from !== d.period.to ? ' — ' + esc(dmy(d.period.to)) : ''}</div>
      </div>
      ${actions ? `<div class="actions">${actions}</div>` : ''}

      <h2 class="section">Ko'rsatkichlar</h2>
      <div class="list">${metrics}</div>

      <h2 class="section">Kabob va somsa</h2>
      <div class="list">${tiles || '<div class="muted">Mahsulotlar yo\'q</div>'}</div>

      <h2 class="section">Kunlik savdo</h2>
      <div class="card">
        ${d.daily.length
          ? `<svg class="chart" viewBox="0 0 300 130" preserveAspectRatio="none" role="img" aria-label="Kunlik savdo grafigi">${bars}</svg>`
          : '<div class="muted small">Bu davrda savdo yo\'q</div>'}
      </div>

      <h2 class="section">Tayyor mahsulot qoldig'i</h2>
      <div class="list">${stockRows || '<div class="muted">Qoldiq yo\'q</div>'}</div>
      ${low ? `<h2 class="section">Minimal qoldiq ogohlantirishi</h2><div class="list">${low}</div>` : ''}
      ${can('users.manage') ? `<h2 class="section">Boshqaruv</h2><div class="list">${assetRow({
        icon: ic('gear'), tint: '#8e8e93', title: 'Admin panel', sub: 'Xodimlar, rollar, sozlamalar, audit', href: '#/admin',
      })}</div>` : ''}
    `);

    document.querySelectorAll('[data-period]').forEach((b) => b.addEventListener('click', () => { state.period = b.dataset.period; rerender(); }));
    const qs = $('#qSale'); if (qs) qs.addEventListener('click', () => openSaleModal());
    const qp = $('#qProd'); if (qp) qp.addEventListener('click', () => openProductionModal());
    const qb = $('#qBuy'); if (qb) qb.addEventListener('click', () => { state.invTab = 'purchases'; location.hash = '#/inventory'; openPurchaseModal(); });
  }

  async function loadRefsSilent() {
    try { await loadRefs(); } catch (_) { /* ignore */ }
  }

  // ------------------------------------------------------------------ OMBOR
  async function pageInventory() {
    const tabs = [['stock', 'Qoldiq'], ['purchases', 'Kirim'], ['meat', 'Go\'sht'], ['count', 'Inventar']];
    const tabBar = `<div class="seg">${tabs.filter(([k]) => k !== 'count' || can('inventory.manage')).map(([k, l]) =>
      `<button data-tab="${k}" class="${state.invTab === k ? 'active' : ''}">${l}</button>`).join('')}</div>`;
    let body = '';
    let fab = '';
    if (state.invTab === 'stock') {
      const inv = await api('GET', '/inventory');
      const groups = {};
      inv.items.forEach((i) => { (groups[i.category] = groups[i.category] || []).push(i); });
      body = `${inv.low_count ? `<div class="badge warn" style="margin-bottom:10px">${inv.low_count} ta masalliq minimal darajada</div>` : ''}`
        + Object.entries(groups).map(([cat, items]) => `
          <h2 class="section">${esc(CATS[cat] || cat)}</h2>
          <div class="list">${items.map((i) => `
            <button class="item" data-ing="${i.id}" ${can('inventory.manage') ? '' : 'disabled'}>
              <div class="main"><div class="name">${esc(i.name)}</div>
                <div class="meta">${i.is_low ? '<span class="badge danger">Minimal</span> ' : ''}${i.is_active ? '' : '<span class="badge">Nofaol</span> '}Birlik: ${esc(i.unit)}${can('reports.finance') || can('inventory.manage') ? ` · ${money(i.stock_value)}` : ''}</div></div>
              <div class="amount">${qty(i.stock)} ${esc(i.unit)}</div>
            </button>`).join('')}</div>`).join('') || '<div class="muted">Masalliqlar yo\'q</div>';
      if (can('inventory.manage')) fab = '<button class="fab" id="fabAdd" aria-label="Masalliq qo\'shish">+</button>';
    } else if (state.invTab === 'purchases') {
      const from = monthStart();
      const to = today();
      const rows = await api('GET', `/purchases?from=${from}&to=${to}`);
      body = `<div class="muted small" style="margin-bottom:8px">Bu oy: ${esc(from)} — ${esc(to)}</div>
        <div class="list">${rows.map((p) => `
          <div class="item"><div class="main"><div class="name">${esc(p.supplier_name || 'Ta\'minotchi ko\'rsatilmagan')}</div>
          <div class="meta">${esc(p.purchase_date)} · ${p.lines} qator${p.note ? ' · ' + esc(p.note) : ''}</div></div>
          <div class="amount">${money(p.total_amount)}</div></div>`).join('') || '<div class="muted">Kirimlar yo\'q</div>'}</div>`;
      if (can('inventory.manage')) fab = '<button class="fab" id="fabAdd" aria-label="Kirim qo\'shish">+</button>';
    } else if (state.invTab === 'meat') {
      const batches = await api('GET', '/inventory/batches?meat=1&open=1');
      body = `<div class="hint" style="margin-bottom:8px">Yangi kelgan go'shtni tozalang: suyak, yog' va chiqindi ajratilib, sof go'sht tannarxi avtomatik hisoblanadi.</div>
        <div class="list">${batches.map((b) => `
          <div class="item"><div class="main"><div class="name">${esc(b.ingredient_name)}</div>
            <div class="meta">${dt(b.received_at)} · ${b.trimming_id ? `tozalangan · sof ${kg(b.net_qty)}` : 'tozalanmagan'} · birlik ${money(b.unit_cost)}/kg</div></div>
            <div class="row" style="gap:6px">
              <div class="amount">${kg(b.remaining_qty)}</div>
              ${b.can_trim && can('inventory.manage') ? `<button class="btn small" data-trim="${b.id}">Tozalash</button>` : ''}
            </div></div>`).join('') || '<div class="muted">Ochiq go\'sht partiyalari yo\'q</div>'}</div>`;
    } else if (state.invTab === 'count') {
      body = `<div class="card stack">
        <div class="field" style="margin:0"><label for="cDate">Inventarizatsiya sanasi</label><input class="input" type="date" id="cDate" value="${today()}"></div>
        <div class="hint">Har bir masalliqning haqiqiy sanalgan qoldig'ini kiriting. Farq avtomatik tuzatiladi va tarixga yoziladi.</div>
        <div id="countRows" class="stack"></div>
        <button class="btn block" id="countSave">Inventarizatsiyani saqlash</button>
      </div>`;
    }

    view(`<div class="h-title">Ombor</div>${tabBar}${body}${fab}`);
    document.querySelectorAll('[data-tab]').forEach((b) => b.addEventListener('click', () => { state.invTab = b.dataset.tab; rerender(); }));
    document.querySelectorAll('[data-ing]').forEach((b) => b.addEventListener('click', () => {
      const ing = state.ingredients.find((x) => String(x.id) === b.dataset.ing);
      if (ing) openIngredientModal(ing);
    }));
    document.querySelectorAll('[data-trim]').forEach((b) => b.addEventListener('click', () => openTrimModal(b.dataset.trim)));
    const fabBtn = $('#fabAdd');
    if (fabBtn) fabBtn.addEventListener('click', () => {
      if (state.invTab === 'purchases') openPurchaseModal(); else openIngredientModal(null);
    });
    if (state.invTab === 'count') setupCount();
  }

  function openIngredientModal(ing) {
    const isNew = !ing;
    const cat = ing ? ing.category : 'other';
    const units = ['kg', 'litr', 'dona'];
    openModal(isNew ? 'Yangi masalliq' : 'Masalliqni tahrirlash', `
      <div class="field"><label for="iName">Nomi</label><input class="input" id="iName" data-f="name" value="${esc(ing?.name || '')}" maxlength="150"></div>
      <div class="field"><label for="iCat">Kategoriya</label><select class="input" id="iCat" data-f="category">
        ${Object.entries(CATS).map(([k, v]) => `<option value="${k}" ${k === cat ? 'selected' : ''}>${esc(v)}</option>`).join('')}</select></div>
      <div class="field"><label for="iUnit">Birlik</label><select class="input" id="iUnit" data-f="unit">
        ${units.map((u) => `<option value="${u}" ${u === (ing?.unit || 'kg') ? 'selected' : ''}>${u}</option>`).join('')}</select>
        <span class="hint">Qoldig'i bor masalliqning birligi o'zgartirilmaydi.</span></div>
      <div class="field"><label for="iMin">Minimal qoldiq (ogohlantirish chegarasi)</label><input class="input" id="iMin" data-f="min_stock" inputmode="decimal" value="${esc(ing?.min_stock ?? 0)}"></div>
      ${isNew ? '' : `<label class="check" style="margin-bottom:14px"><input type="checkbox" data-f="is_active" ${ing.is_active ? 'checked' : ''}> Faol</label>`}
      <button class="btn block" id="iSave">Saqlash</button>`, (root, close) => {
      $('#iSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        const body = { name: f.name, category: f.category, unit: f.unit, min_stock: num(f.min_stock), is_active: isNew ? 1 : (f.is_active ? 1 : 0) };
        setBusy(btn, true);
        try {
          if (isNew) await api('POST', '/ingredients', body);
          else await api('PUT', `/ingredients/${ing.id}`, body);
          toast('Saqlandi', 'success');
          close();
          await loadRefs();
          rerender();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
    });
  }

  function ingredientOptions(selected = '', filter = () => true) {
    return `<option value="">— tanlang —</option>` + state.ingredients.filter((i) => i.is_active && filter(i)).map((i) =>
      `<option value="${i.id}" ${String(i.id) === String(selected) ? 'selected' : ''}>${esc(i.name)} (${esc(i.unit)})</option>`).join('');
  }

  async function openPurchaseModal() {
    const suppliers = await api('GET', '/suppliers');
    const rows = [{ ingredient_id: '', quantity: '', unit_price: '' }];
    openModal('Yangi kirim', `
      <div class="field"><label for="pSup">Ta'minotchi</label><select class="input" id="pSup" data-f="supplier_id">
        <option value="">— ko'rsatilmagan —</option>${suppliers.filter((s) => s.is_active).map((s) => `<option value="${s.id}">${esc(s.name)}</option>`).join('')}</select></div>
      <div class="grid2">
        <div class="field"><label for="pDate">Sana</label><input class="input" type="date" id="pDate" data-f="purchase_date" value="${today()}"></div>
        <div class="field"><label for="pNote">Izoh</label><input class="input" id="pNote" data-f="note" maxlength="255"></div>
      </div>
      <div class="field"><label>Qatorlar</label><div id="pRows" class="stack"></div>
        <button class="btn secondary small" id="pAddRow" type="button" style="align-self:flex-start">+ Qator</button></div>
      <div class="total-box"><span>Jami</span><span id="pTotal">0 UZS</span></div>
      <button class="btn block" id="pSave">Kirimni saqlash</button>
      <div class="hint" style="margin-top:8px">Har bir qator alohida partiya bo'lib ombor qoldig'iga qo'shiladi.</div>`, (root, close) => {
      const host = $('#pRows', root);
      const recalc = () => {
        const total = rows.reduce((s, r) => s + num(r.quantity) * num(r.unit_price), 0);
        $('#pTotal', root).textContent = money(total);
      };
      const editor = rowEditor(host, rows, (r) => `
        <select class="input" data-k="ingredient_id">${ingredientOptions(r.ingredient_id)}</select>
        <input class="input" data-k="quantity" inputmode="decimal" placeholder="Miqdor" value="${esc(r.quantity)}">
        <input class="input price" data-k="unit_price" inputmode="decimal" placeholder="Narx/birlik" value="${esc(r.unit_price)}">`, recalc);
      $('#pAddRow', root).addEventListener('click', () => editor.add({ ingredient_id: '', quantity: '', unit_price: '' }));
      $('#pSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        const items = rows.filter((r) => r.ingredient_id).map((r) => ({
          ingredient_id: Number(r.ingredient_id), quantity: num(r.quantity), unit_price: num(r.unit_price),
        }));
        if (!items.length) return toast('Kamida bitta qator kiriting', 'error');
        setBusy(btn, true);
        try {
          await api('POST', '/purchases', {
            supplier_id: f.supplier_id ? Number(f.supplier_id) : null,
            purchase_date: f.purchase_date, note: f.note || null, items,
          });
          toast('Kirim saqlandi', 'success');
          close();
          rerender();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
      recalc();
    });
  }

  async function openTrimModal(batchId) {
    const batches = await api('GET', '/inventory/batches?meat=1&open=1');
    const b = batches.find((x) => String(x.id) === String(batchId));
    if (!b) return toast('Partiya topilmadi', 'error');
    openModal(`Tozalash: ${b.ingredient_name}`, `
      <div class="card" style="margin-bottom:12px"><div class="kpi-label">Yalpi (kirim) miqdori</div>
        <div class="kpi-value">${kg(b.initial_qty)}</div><div class="kpi-sub">Partiya tannarxi: ${money(b.remaining_cost)}</div></div>
      <div class="grid3">
        <div class="field"><label for="tBone">Suyak (kg)</label><input class="input" id="tBone" data-f="bone_qty" inputmode="decimal" value="0"></div>
        <div class="field"><label for="tFat">Yog' (kg)</label><input class="input" id="tFat" data-f="fat_qty" inputmode="decimal" value="0"></div>
        <div class="field"><label for="tWaste">Chiqindi (kg)</label><input class="input" id="tWaste" data-f="waste_qty" inputmode="decimal" value="0"></div>
      </div>
      <div class="total-box"><span>Sof go'sht</span><span id="tNet">${kg(b.initial_qty)}</span></div>
      <div class="field"><label for="tNote">Izoh</label><input class="input" id="tNote" data-f="note" maxlength="255"></div>
      <button class="btn block" id="tSave">Tozalashni saqlash</button>
      <div class="hint" style="margin-top:8px">Tozalashdan keyin tannarx faqat sof go'shtga o'tadi. Bu amalni qaytarib bo'lmaydi.</div>`, (root, close) => {
      const recalc = () => {
        const net = num(b.initial_qty) - ['tBone', 'tFat', 'tWaste'].reduce((s, id) => s + num($('#' + id, root).value), 0);
        $('#tNet', root).textContent = kg(net);
        $('#tNet', root).style.color = net <= 0 ? 'var(--danger)' : '';
      };
      root.addEventListener('input', recalc);
      $('#tSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        setBusy(btn, true);
        try {
          const r = await api('POST', `/batches/${b.id}/trim`, {
            bone_qty: num(f.bone_qty), fat_qty: num(f.fat_qty), waste_qty: num(f.waste_qty), note: f.note || null,
          });
          toast(`Sof go'sht: ${kg(r.net_qty)} · ${money(r.net_unit_cost)}/kg`, 'success');
          close();
          rerender();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
    });
  }

  async function setupCount() {
    const inv = await api('GET', '/inventory');
    const rows = inv.items.filter((i) => i.is_active).map((i) => ({ id: i.id, name: i.name, unit: i.unit, system: i.stock, counted: String(qty(i.stock)) }));
    const host = $('#countRows');
    rowEditor(host, rows, (r) => `
      <div class="main" style="min-width:0"><div class="name" style="font-weight:700">${esc(r.name)}</div>
        <div class="meta small muted">Hisobda: ${qty(r.system)} ${esc(r.unit)}</div></div>
      <input class="input" data-k="counted" inputmode="decimal" value="${esc(r.counted)}" aria-label="Sanalgan qoldiq">
      <span></span>`, null);
    // Inventarizatsiyada qatorni o'chirib bo'lmaydi — barcha masalliq sanaladi
    host.querySelectorAll('.rm').forEach((b) => { b.style.display = 'none'; });
    $('#countSave').addEventListener('click', async (e) => {
      const btn = e.currentTarget;
      const items = rows.map((r) => ({ ingredient_id: r.id, counted_qty: num(r.counted) }));
      setBusy(btn, true);
      try {
        const r = await api('POST', '/stocktakes', { stocktake_date: $('#cDate').value, items });
        const changed = r.items.filter((x) => Math.abs(num(x.diff_qty)) > 0.0005);
        toast(changed.length ? `Saqlandi: ${changed.length} ta masalliq tuzatildi` : 'Saqlandi: farq yo\'q', 'success');
        rerender();
      } catch (err) { errorToast(err); setBusy(btn, false); }
    });
  }

  // ------------------------------------------------------------------ ISHLAB CHIQARISH
  async function pageProduction() {
    const from = state.prodMonth;
    const to = today();
    const rows = await api('GET', `/production?from=${from}&to=${to}`);
    const fin = can('reports.finance');
    view(`
      <div class="h-title">Ishlab chiqarish</div>
      <div class="hint" style="margin-bottom:8px">${esc(from)} — ${esc(to)} · ${rows.length} ta partiya</div>
      <div class="list">${rows.map((p) => `
        <div class="item"><div class="main">
          <div class="name">${esc(p.product_name)} <span class="small muted">· v${p.version_no}</span></div>
          <div class="meta">${esc(p.production_date)} · ${qty(p.portions)} porsiya · reja ${p.planned_qty} / amalda ${p.produced_qty}
            ${p.defect_qty ? ` · brak ${p.defect_qty}` : ''}${p.waste_qty ? ` · chiqindi ${p.waste_qty}` : ''}</div>
          ${fin ? `<div class="meta">Tannarx: ${money(p.input_cost)} · dona ${money(p.unit_cost)}</div>` : ''}
        </div>
        <div class="amount"><span class="badge ${p.plan_diff >= 0 ? 'ok' : 'warn'}">${p.plan_diff >= 0 ? '+' : ''}${p.plan_diff}</span>
          <div style="margin-top:4px">${p.finished_qty} tayyor</div></div></div>`).join('') || '<div class="muted">Bu oyda ishlab chiqarish yo\'q</div>'}</div>
      ${can('production.manage') ? '<button class="fab" id="fabProd" aria-label="Ishlab chiqarish">+</button>' : ''}`);
    const fabP = $('#fabProd');
    if (fabP) fabP.addEventListener('click', () => openProductionModal());
  }

  function openProductionModal(productId = null) {
    const active = state.products.filter((p) => p.is_active && p.has_recipe);
    if (!active.length) return toast('Faol retseptli mahsulot yo\'q', 'error');
    const pid = productId || active[0].id;
    openModal('Ishlab chiqarish', `
      <div class="field"><label for="prProd">Mahsulot</label><select class="input" id="prProd" data-f="product_id">
        ${active.map((p) => `<option value="${p.id}" ${String(p.id) === String(pid) ? 'selected' : ''}>${esc(p.name)}</option>`).join('')}</select></div>
      <div class="grid2">
        <div class="field"><label for="prDate">Sana</label><input class="input" type="date" id="prDate" data-f="production_date" value="${today()}"></div>
        <div class="field"><label for="prPort">Porsiya soni</label><input class="input" id="prPort" data-f="portions" inputmode="decimal" value="1"></div>
      </div>
      <div class="card" id="prPlan" style="margin-bottom:12px"><div class="muted small">Reja hisoblanmoqda…</div></div>
      <div class="grid3">
        <div class="field"><label for="prProduced">Ishlab chiqarildi</label><input class="input" id="prProduced" data-f="produced_qty" inputmode="numeric" value=""></div>
        <div class="field"><label for="prDefect">Brak</label><input class="input" id="prDefect" data-f="defect_qty" inputmode="numeric" value="0"></div>
        <div class="field"><label for="prWaste">Chiqindi</label><input class="input" id="prWaste" data-f="waste_qty" inputmode="numeric" value="0"></div>
      </div>
      <div class="field"><label for="prNote">Izoh</label><input class="input" id="prNote" data-f="note" maxlength="255"></div>
      <button class="btn block" id="prSave">Ishlab chiqarishni saqlash</button>
      <div class="hint" style="margin-top:8px">Masalliqlar FIFO bo'yicha ombordan chiqariladi. Tayyor mahsulot = ishlab chiqarildi − brak − chiqindi.</div>`, (root, close) => {
      let timer = null;
      const loadPlan = async () => {
        const f = readForm(root);
        if (!f.product_id || !num(f.portions)) return;
        try {
          const p = await api('GET', `/production/plan?product_id=${f.product_id}&portions=${encodeURIComponent(f.portions)}`);
          $('#prPlan', root).innerHTML = `
            <div class="row between"><b>Reja: ${p.planned_qty} dona</b><span class="badge ${p.can_produce ? 'ok' : 'danger'}">${p.can_produce ? 'Ombor yetarli' : 'Ombor yetmaydi'}</span></div>
            <div class="stack" style="margin-top:8px">${p.needs.map((n) => `
              <div class="row between small"><span>${esc(n.ingredient_name)}</span>
              <span class="${n.enough ? '' : 'err'}">${qty(n.need_qty)} / ${qty(n.stock_qty)} ${esc(n.unit)}</span></div>`).join('')}</div>`;
          $('#prProduced', root).placeholder = String(p.planned_qty);
        } catch (e) {
          $('#prPlan', root).innerHTML = `<div class="err">${esc(e.message)}</div>`;
        }
      };
      root.addEventListener('change', () => { clearTimeout(timer); timer = setTimeout(loadPlan, 150); });
      root.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(loadPlan, 350); });
      $('#prSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        setBusy(btn, true);
        try {
          const r = await api('POST', '/production', {
            product_id: Number(f.product_id), production_date: f.production_date,
            portions: num(f.portions), produced_qty: parseInt(f.produced_qty, 10) || 0,
            defect_qty: parseInt(f.defect_qty, 10) || 0, waste_qty: parseInt(f.waste_qty, 10) || 0,
            note: f.note || null,
          });
          toast(`Saqlandi: ${r.finished_qty} ta tayyor mahsulot`, 'success');
          close();
          rerender();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
      loadPlan();
    });
  }

  // ------------------------------------------------------------------ SAVDO
  async function pageSales() {
    const date = state.salesDate;
    const [rows, stock] = await Promise.all([
      api('GET', `/sales?from=${date}&to=${date}`),
      api('GET', '/sales/stock'),
    ]);
    const fin = can('reports.finance');
    const net = rows.filter((r) => r.status === 'completed').reduce((s, r) => s + r.net_amount, 0);
    view(`
      <div class="h-title">Savdo</div>
      <div class="field"><label for="sDate">Sana</label><input class="input" type="date" id="sDate" value="${esc(date)}"></div>
      <div class="card hero" style="margin-bottom:10px">
        <div class="kpi-label">Sof savdo (shu kun)</div>
        <div class="kpi-value big">${money(net)}</div>
        <div class="kpi-sub">${rows.filter((r) => r.status === 'completed').length} ta chek</div>
      </div>
      <h2 class="section">Tayyor qoldiq</h2>
      <div class="grid2">${stock.map((s) => kpi(s.name, `${s.qty} dona`, '', `Narx: ${money(s.sale_price)}`)).join('')}</div>
      <h2 class="section">Cheklar</h2>
      <div class="list">${rows.map((r) => `
        <button class="item" data-sale="${r.id}">
          <div class="main"><div class="name">${esc(dt(r.sold_at))} · ${r.qty} dona</div>
          <div class="meta">${r.status === 'cancelled' ? '<span class="badge danger">Bekor qilingan</span> ' : ''}${esc(r.created_by_name || '')}${r.note ? ' · ' + esc(r.note) : ''}</div></div>
          <div class="amount">${money(r.net_amount)}${fin ? `<div class="meta">tannarx ${money(r.cost_amount)}</div>` : ''}</div>
        </button>`).join('') || '<div class="muted">Bu kunda savdo yo\'q</div>'}</div>
      ${can('sales.manage') ? '<button class="fab" id="fabSale" aria-label="Savdo qo\'shish">+</button>' : ''}`);
    $('#sDate').addEventListener('change', (e) => { state.salesDate = e.target.value || today(); rerender(); });
    document.querySelectorAll('[data-sale]').forEach((b) => b.addEventListener('click', () => openSaleDetail(b.dataset.sale)));
    const fabS = $('#fabSale');
    if (fabS) fabS.addEventListener('click', () => openSaleModal());
  }

  function openSaleModal(productId = null) {
    const active = state.products.filter((p) => p.is_active);
    if (!active.length) return toast('Mahsulot yo\'q', 'error');
    const first = productId || active[0].id;
    const rows = [{ product_id: String(first), quantity: '1', unit_price: '', discount_amount: '0' }];
    const priceOf = (pid) => { const p = active.find((x) => String(x.id) === String(pid)); return p ? p.sale_price : 0; };
    rows[0].unit_price = String(priceOf(first));
    openModal('Yangi savdo', `
      <div class="field"><label>Mahsulotlar</label><div id="sRows" class="stack"></div>
        <button class="btn secondary small" id="sAdd" type="button" style="align-self:flex-start">+ Mahsulot</button></div>
      <div class="field"><label for="sNote">Izoh</label><input class="input" id="sNote" data-f="note" maxlength="255"></div>
      <div class="total-box"><span>Jami (chegirmadan keyin)</span><span id="sTotal">0 UZS</span></div>
      <button class="btn block" id="sSave">Savdoni saqlash</button>
      <div class="hint" style="margin-top:8px">To'lov qabul qilinmaydi — faqat ichki sotuv qiymati saqlanadi. Tayyor qoldiqdan avtomatik chiqariladi.</div>`, (root, close) => {
      const recalc = () => {
        const total = rows.reduce((s, r) => {
          const gross = num(r.quantity) * num(r.unit_price);
          return s + Math.max(0, gross - num(r.discount_amount));
        }, 0);
        $('#sTotal', root).textContent = money(total);
      };
      const editor = rowEditor($('#sRows', root), rows, (r) => `
        <select class="input" data-k="product_id">${active.map((p) => `<option value="${p.id}" ${String(p.id) === String(r.product_id) ? 'selected' : ''}>${esc(p.name)} (${p.finished_stock} dona)</option>`).join('')}</select>
        <input class="input" data-k="quantity" inputmode="numeric" value="${esc(r.quantity)}" placeholder="Soni" aria-label="Soni">
        <input class="input price" data-k="unit_price" inputmode="decimal" value="${esc(r.unit_price)}" placeholder="Narx" aria-label="Narx">
        <input class="input" data-k="discount_amount" inputmode="decimal" value="${esc(r.discount_amount)}" placeholder="Chegirma" aria-label="Chegirma">`, recalc);
      $('#sAdd', root).addEventListener('click', () => editor.add({ product_id: String(active[0].id), quantity: '1', unit_price: String(active[0].sale_price), discount_amount: '0' }));
      root.addEventListener('change', (e) => {
        // Mahsulot almashsa, narxni avtomatik to'ldirish
        if (e.target.dataset.k === 'product_id') {
          const row = rows[Number(e.target.closest('[data-idx]').dataset.idx)];
          row.unit_price = String(priceOf(row.product_id));
          editor.draw();
        }
        recalc();
      });
      recalc();
      $('#sSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        const items = rows.map((r) => ({
          product_id: Number(r.product_id), quantity: parseInt(r.quantity, 10) || 0,
          unit_price: num(r.unit_price), discount_amount: num(r.discount_amount),
        }));
        if (!items.length) return toast('Kamida bitta mahsulot', 'error');
        setBusy(btn, true);
        try {
          await api('POST', '/sales', { note: f.note || null, items });
          toast('Savdo saqlandi', 'success');
          close();
          state.salesDate = today();
          rerender();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
    });
  }

  async function openSaleDetail(id) {
    const s = await api('GET', `/sales/${id}`);
    const fin = can('reports.finance');
    const canRefund = can('sales.refund');
    const itemsHtml = s.items.map((it) => `
      <div class="item" style="display:block">
        <div class="row between"><div class="name">${esc(it.product_name)}</div><div class="amount">${money(it.line_total - it.refunded_amount)}</div></div>
        <div class="meta">${it.quantity} dona · narx ${money(it.unit_price)}${it.discount_amount > 0 ? ` · chegirma ${money(it.discount_amount)}` : ''}${it.returned_qty ? ` · qaytarilgan ${it.returned_qty}` : ''}${fin ? ` · tannarx ${money(it.cost_amount - it.returned_cost)}` : ''}</div>
        ${canRefund && s.status === 'completed' && it.remaining_qty > 0 ? `<div style="margin-top:8px"><button class="btn secondary small" data-ret="${it.id}" data-max="${it.remaining_qty}">Qaytarish (${it.remaining_qty} dona)</button></div>` : ''}
      </div>`).join('');
    const returns = s.returns.map((r) => `<div class="small muted">${esc(dt(r.created_at))} · ${r.quantity} dona · −${money(r.refund_amount)} · ${esc(r.reason || '')} · ${esc(r.by_name || '')}</div>`).join('');
    openModal(`Savdo #${s.id}`, `
      <div class="row between" style="margin-bottom:10px"><span class="muted small">${esc(dt(s.sold_at))}</span>
        ${s.status === 'cancelled' ? '<span class="badge danger">Bekor qilingan</span>' : '<span class="badge ok">Yakunlangan</span>'}</div>
      ${s.cancel_reason ? `<div class="hint" style="margin-bottom:10px">Bekor sababi: ${esc(s.cancel_reason)}</div>` : ''}
      <div class="stack">${itemsHtml}</div>
      <div class="total-box"><span>Sof summa</span><span>${money(s.items.reduce((a, i) => a + i.line_total - i.refunded_amount, 0))}</span></div>
      ${returns ? `<h2 class="section" style="margin-top:14px">Qaytarishlar</h2><div class="stack">${returns}</div>` : ''}
      ${canRefund && s.status === 'completed' ? '<button class="btn danger block" id="cancelSale" style="margin-top:14px">Savdoni bekor qilish</button>' : ''}`, (root, close) => {
      root.querySelectorAll('[data-ret]').forEach((b) => b.addEventListener('click', () => openReturnModal(s.id, b.dataset.ret, Number(b.dataset.max), () => { close(); rerender(); })));
      const cb = $('#cancelSale', root);
      if (cb) cb.addEventListener('click', () => openCancelModal(s.id, () => { close(); rerender(); }));
    });
  }

  function openReturnModal(saleId, itemId, max, done) {
    openModal('Qaytarish', `
      <div class="field"><label for="rQty">Soni (1–${max})</label><input class="input" id="rQty" data-f="quantity" inputmode="numeric" value="1"></div>
      <div class="field"><label for="rReason">Sabab</label><input class="input" id="rReason" data-f="reason" maxlength="255" placeholder="Masalan: sifat past"></div>
      <div class="hint" style="margin-bottom:12px">Tovar tayyor qoldiqqa tannarxi bilan qaytariladi.</div>
      <button class="btn block" id="rSave">Qaytarish</button>`, (root, close) => {
      $('#rSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        setBusy(btn, true);
        try {
          await api('POST', `/sales/${saleId}/returns`, { sale_item_id: Number(itemId), quantity: parseInt(f.quantity, 10) || 0, reason: f.reason });
          toast('Qaytarildi', 'success');
          close();
          done();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
    });
  }

  function openCancelModal(saleId, done) {
    openModal('Savdoni bekor qilish', `
      <div class="field"><label for="cReason">Sabab (majburiy)</label><input class="input" id="cReason" data-f="reason" maxlength="255"></div>
      <div class="hint" style="margin-bottom:12px">Barcha qatorlar omborga qaytariladi va savdo hisobdan chiqariladi. Audit jurnaliga yoziladi.</div>
      <button class="btn danger block" id="cSave">Bekor qilish</button>`, (root, close) => {
      $('#cSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        setBusy(btn, true);
        try {
          await api('POST', `/sales/${saleId}/cancel`, { reason: f.reason });
          toast('Savdo bekor qilindi', 'success');
          close();
          done();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
    });
  }

  // ------------------------------------------------------------------ HISOBOT
  async function pageReports() {
    const from = state.repFrom || monthStart();
    const to = state.repTo || today();
    const s = await api('GET', `/reports?from=${from}&to=${to}`);
    const fin = can('reports.finance');
    const t = s.totals;
    const max = Math.max(1, ...s.daily.map((x) => x.revenue));
    const w = 300 / Math.max(s.daily.length, 1);
    const bars = s.daily.map((x, i) => {
      const h = Math.max(2, (x.revenue / max) * 96);
      return `<rect class="bar" x="${(i * w + w * 0.18).toFixed(1)}" y="${(110 - h).toFixed(1)}" width="${(w * 0.64).toFixed(1)}" height="${h.toFixed(1)}" rx="3"><title>${esc(x.day)}: ${money(x.revenue)}</title></rect>`;
    }).join('');
    view(`
      <div class="h-title">Hisobot</div>
      <div class="grid2">
        <div class="field"><label for="rFrom">Boshlanish</label><input class="input" type="date" id="rFrom" value="${esc(from)}"></div>
        <div class="field"><label for="rTo">Tugash</label><input class="input" type="date" id="rTo" value="${esc(to)}"></div>
      </div>
      <div class="grid3" style="margin-bottom:12px">
        <button class="btn secondary small" id="rRefresh">Yangilash</button>
        <button class="btn secondary small" id="rCsv">Excel (CSV)</button>
        <button class="btn secondary small" id="rPdf">PDF / chop</button>
      </div>
      <div class="grid2">
        ${kpi('Jami savdo', money(t.revenue), '', `${t.sales_count} ta chek`)}
        ${kpi('Xarajatlar', money(t.expenses))}
        ${kpi('Sotilgan dona', String(t.sold), '', `Ishlab chiqarildi: ${t.produced}`)}
        ${fin ? kpi('Sof foyda', money(t.net_profit), t.net_profit >= 0 ? 'pos' : 'neg', `Yalpi: ${money(t.gross_profit)}`) : kpi('O\'rtacha chek', money(t.average_check))}
      </div>
      <h2 class="section">Mahsulotlar</h2>
      <div class="table-wrap"><table class="tbl">
        <thead><tr><th>Mahsulot</th><th class="n">Ishl.</th><th class="n">Brak</th><th class="n">Chiq.</th><th class="n">Sotildi</th><th class="n">Savdo</th>${fin ? '<th class="n">Tannarx</th><th class="n">Foyda</th>' : ''}<th class="n">Qoldiq</th></tr></thead>
        <tbody>${s.products.map((p) => `<tr><td>${esc(p.name)}</td><td class="n">${p.produced}</td><td class="n">${p.defect}</td><td class="n">${p.waste}</td><td class="n">${p.sold}</td><td class="n">${fmtInt(p.revenue)}</td>${fin ? `<td class="n">${fmtInt(p.cogs)}</td><td class="n">${fmtInt(p.gross_profit)}</td>` : ''}<td class="n">${p.stock_qty}</td></tr>`).join('')}</tbody>
      </table></div>
      <h2 class="section">Xarajatlar</h2>
      <div class="list">${s.expenses.map((e) => `<div class="item"><div class="name">${esc(e.name)}</div><div class="amount">${money(e.amount)}</div></div>`).join('') || '<div class="muted">Xarajat yo\'q</div>'}</div>
      <h2 class="section">Go'sht</h2>
      <div class="grid2">
        ${kpi('Sotib olingan', kg(s.meat.purchased_kg))}
        ${kpi('Tozalashda yo\'qolgan', kg(s.meat.trim_loss_kg))}
        ${kpi('Sof sarflangan', kg(s.meat.used_kg))}
        ${kpi('Omborda qoldiq', kg(s.meat.stock_kg))}
      </div>
      <h2 class="section">Kunlik savdo</h2>
      <div class="card">${s.daily.length ? `<svg class="chart" viewBox="0 0 300 130" preserveAspectRatio="none">${bars}</svg>` : '<div class="muted small">Ma\'lumot yo\'q</div>'}</div>
      <p class="hint" style="margin-top:12px">Qaytarilgan savdolar sotuv sanasi bo'yicha hisobga olinadi. Bekor qilingan savdolar hisobga kirmaydi.</p>`);

    $('#rRefresh').addEventListener('click', () => { state.repFrom = $('#rFrom').value; state.repTo = $('#rTo').value; rerender(); });
    $('#rCsv').addEventListener('click', () => {
      window.open(apiUrl(`/reports/export?from=${encodeURIComponent($('#rFrom').value)}&to=${encodeURIComponent($('#rTo').value)}`), '_blank');
    });
    $('#rPdf').addEventListener('click', () => {
      window.open(apiUrl(`/reports/print?from=${encodeURIComponent($('#rFrom').value)}&to=${encodeURIComponent($('#rTo').value)}`), '_blank');
    });
  }

  // ------------------------------------------------------------------ XARAJATLAR
  async function pageExpenses() {
    const from = state.expFrom || monthStart();
    const to = state.expTo || today();
    const [ex, cats] = await Promise.all([
      api('GET', `/expenses?from=${from}&to=${to}`),
      api('GET', '/expense-categories'),
    ]);
    const manage = can('expenses.manage');
    view(`
      <div class="h-title">Xarajatlar</div>
      <div class="grid2">
        <div class="field"><label for="xFrom">Boshlanish</label><input class="input" type="date" id="xFrom" value="${esc(from)}"></div>
        <div class="field"><label for="xTo">Tugash</label><input class="input" type="date" id="xTo" value="${esc(to)}"></div>
      </div>
      <button class="btn secondary small block" id="xFilter" style="margin-bottom:12px">Filtrlash</button>
      <div class="card hero" style="margin-bottom:12px"><div class="kpi-label">Jami xarajat</div><div class="kpi-value big">${money(ex.total)}</div></div>
      ${manage ? '<button class="btn secondary small block" id="xCats" style="margin-bottom:12px">Kategoriyalar</button>' : ''}
      <div class="list">${ex.items.map((x) => `
        <button class="item" data-exp="${x.id}" ${manage ? '' : 'disabled'}>
          <div class="main"><div class="name">${esc(x.category_name)}</div>
          <div class="meta">${esc(x.expense_date)}${x.description ? ' · ' + esc(x.description) : ''}${x.created_by_name ? ' · ' + esc(x.created_by_name) : ''}</div></div>
          <div class="amount">${money(x.amount)}</div></button>`).join('') || '<div class="muted">Xarajat yo\'q</div>'}</div>
      ${manage ? '<button class="fab" id="fabExp" aria-label="Xarajat qo\'shish">+</button>' : ''}`);
    $('#xFilter').addEventListener('click', () => { state.expFrom = $('#xFrom').value; state.expTo = $('#xTo').value; rerender(); });
    const cb = $('#xCats'); if (cb) cb.addEventListener('click', () => openCategoriesModal(cats));
    const fab = $('#fabExp'); if (fab) fab.addEventListener('click', () => openExpenseModal(cats.filter((c) => c.is_active)));
    document.querySelectorAll('[data-exp]').forEach((b) => b.addEventListener('click', async () => {
      const item = ex.items.find((x) => String(x.id) === b.dataset.exp);
      if (!item) return;
      if (!(await confirmBox(`${money(item.amount)} — ${item.category_name} xarajatini o'chirasizmi?`))) return;
      try { await api('DELETE', `/expenses/${item.id}`); toast('O\'chirildi', 'success'); rerender(); } catch (e) { errorToast(e); }
    }));
  }

  function openExpenseModal(cats) {
    openModal('Yangi xarajat', `
      <div class="field"><label for="xCat">Kategoriya</label><select class="input" id="xCat" data-f="category_id">
        ${cats.map((c) => `<option value="${c.id}">${esc(c.name)}</option>`).join('')}</select></div>
      <div class="grid2">
        <div class="field"><label for="xDate">Sana</label><input class="input" type="date" id="xDate" data-f="expense_date" value="${today()}"></div>
        <div class="field"><label for="xAmt">Summa (UZS)</label><input class="input" id="xAmt" data-f="amount" inputmode="decimal"></div>
      </div>
      <div class="field"><label for="xDesc">Izoh</label><input class="input" id="xDesc" data-f="description" maxlength="255"></div>
      <button class="btn block" id="xSave">Saqlash</button>`, (root, close) => {
      $('#xSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        setBusy(btn, true);
        try {
          await api('POST', '/expenses', { category_id: Number(f.category_id), expense_date: f.expense_date, amount: num(f.amount), description: f.description || null });
          toast('Saqlandi', 'success');
          close();
          rerender();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
    });
  }

  function openCategoriesModal(cats) {
    openModal('Xarajat kategoriyalari', `
      <div class="stack">${cats.map((c) => `
        <div class="item" style="display:block"><div class="row between">
          <div class="name">${esc(c.name)} <span class="small muted">· ${c.expense_count} ta</span></div></div>
          <div class="row" style="margin-top:8px"><input class="input" data-cat-input="${c.id}" value="${esc(c.name)}" maxlength="120">
          <button class="btn secondary small" data-cat-save="${c.id}">Saqlash</button></div></div>`).join('')}</div>
      <div class="field" style="margin-top:14px"><label for="catNew">Yangi kategoriya</label>
        <div class="row"><input class="input" id="catNew" maxlength="120"><button class="btn small" id="catAdd">Qo'shish</button></div></div>`, (root) => {
      root.addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const save = e.target.closest('[data-cat-save]');
        if (save) {
          const id = save.dataset.catSave;
          const name = root.querySelector(`[data-cat-input="${id}"]`).value.trim();
          if (!name) return toast('Nom bo\'sh bo\'lmasin', 'error');
          try { await api('PUT', `/expense-categories/${id}`, { name }); toast('Saqlandi', 'success'); rerender(); } catch (err) { errorToast(err); }
        }
      });
      $('#catAdd', root).addEventListener('click', async () => {
        const name = $('#catNew', root).value.trim();
        if (!name) return;
        try { await api('POST', '/expense-categories', { name }); toast('Qo\'shildi', 'success'); rerender(); } catch (err) { errorToast(err); }
      });
    });
  }

  // ------------------------------------------------------------------ MAHSULOT / RETSEPT
  async function pageProduct(id) {
    const [data, prods] = await Promise.all([api('GET', `/products/${id}/recipe`), api('GET', '/products')]);
    state.products = prods;
    const p = data.product;
    const v = data.version;
    const est = data.estimate;
    const stockP = prods.find((x) => x.id === p.id);
    const fin = can('reports.finance');
    const versions = can('recipes.view') ? await api('GET', `/products/${id}/versions`) : [];
    view(`
      <div class="row" style="margin-bottom:6px"><a href="#/home" class="btn ghost small">← Orqaga</a></div>
      <div class="h-title">${p.product_type === 'kabob' ? '🍢' : p.product_type === 'somsa' ? '🥟' : '🍽️'} ${esc(p.name)}</div>
      <div class="grid2">
        ${kpi('Tayyor qoldiq', `${stockP ? stockP.finished_stock : 0} dona`)}
        ${kpi('Sotuv narxi', money(p.sale_price))}
      </div>
      <div class="row" style="margin:12px 0;flex-wrap:wrap">
        ${can('production.manage') ? `<button class="btn small" id="pProd">🔥 Ishlab chiqarish</button>` : ''}
        ${can('sales.manage') ? `<button class="btn secondary small" id="pSale">🧾 Sotish</button>` : ''}
        ${can('recipes.manage') ? `<button class="btn secondary small" id="pEdit">✏️ Tahrirlash</button>` : ''}
        ${can('recipes.manage') ? `<button class="btn secondary small" id="pNewV">+ Yangi retsept versiyasi</button>` : ''}
      </div>
      <h2 class="section">Faol retsept ${v ? `· v${v.version_no}` : ''}</h2>
      ${v ? `
        <div class="card stack">
          <div class="row between"><span class="muted small">Porsiya: ${qty(v.yield_qty)} dona chiqadi</span>${fin && est ? `<span class="badge accent">Taxminiy tannarx: ${money(est.unit_cost)}/dona</span>` : ''}</div>
          ${v.note ? `<div class="hint">${esc(v.note)}</div>` : ''}
          <div class="table-wrap"><table class="tbl"><thead><tr><th>Masalliq</th><th class="n">1 porsiyaga</th>${fin ? '<th class="n">Narx</th><th class="n">Summa</th>' : ''}</tr></thead>
          <tbody>${v.items.map((it, i) => {
            const e = est ? est.items[i] : null;
            return `<tr><td>${esc(it.ingredient_name)}</td><td class="n">${it.unit === 'kg' ? `${fmtInt(num(it.quantity) * 1000)} g` : `${qty(it.quantity)} ${esc(it.unit)}`}</td>${fin && e ? `<td class="n">${money(e.unit_price)}</td><td class="n">${money(e.line_cost)}</td>` : ''}</tr>`;
          }).join('')}</tbody></table></div>
          ${fin && est ? `<div class="hint">Taxminiy: oxirgi kirim narxlari bo'yicha. Haqiqiy tannarx FIFO bilan ishlab chiqarishda hisoblanadi.</div>` : ''}
        </div>` : '<div class="card muted">Faol retsept yo\'q. Yangi versiya yarating.</div>'}
      <h2 class="section">Versiyalar tarixi</h2>
      <div class="list">${versions.map((x) => `
        <div class="item"><div class="main"><div class="name">v${x.version_no} ${x.is_active ? '<span class="badge ok">Faol</span>' : ''}</div>
        <div class="meta">${esc(dt(x.created_at))} · ${x.items.length} masalliq · ${qty(x.yield_qty)} dona/porsiya${x.note ? ' · ' + esc(x.note) : ''}</div></div></div>`).join('') || '<div class="muted">Versiya yo\'q</div>'}</div>
    `);
    const bind = (sel, fn) => { const el = $(sel); if (el) el.addEventListener('click', fn); };
    bind('#pProd', () => openProductionModal(p.id));
    bind('#pSale', () => openSaleModal(p.id));
    bind('#pEdit', () => openProductModal(p));
    bind('#pNewV', () => openVersionModal(p, v));
  }

  function openProductModal(p) {
    openModal('Mahsulotni tahrirlash', `
      <div class="field"><label for="prCode">Kod</label><input class="input" id="prCode" data-f="code" value="${esc(p.code)}" maxlength="30"></div>
      <div class="field"><label for="prName">Nomi</label><input class="input" id="prName" data-f="name" value="${esc(p.name)}" maxlength="150"></div>
      <div class="grid2">
        <div class="field"><label for="prType">Turi</label><select class="input" id="prType" data-f="product_type">
          ${Object.entries(TYPES).map(([k, v]) => `<option value="${k}" ${k === p.product_type ? 'selected' : ''}>${v}</option>`).join('')}</select></div>
        <div class="field"><label for="prPrice">Sotuv narxi (UZS)</label><input class="input" id="prPrice" data-f="sale_price" inputmode="decimal" value="${esc(p.sale_price)}"></div>
      </div>
      <label class="check" style="margin-bottom:14px"><input type="checkbox" data-f="is_active" ${p.is_active ? 'checked' : ''}> Faol</label>
      <button class="btn block" id="prSaveP">Saqlash</button>`, (root, close) => {
      $('#prSaveP', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        setBusy(btn, true);
        try {
          await api('PUT', `/products/${p.id}`, { code: f.code, name: f.name, product_type: f.product_type, sale_price: num(f.sale_price), is_active: f.is_active ? 1 : 0 });
          toast('Saqlandi', 'success');
          close();
          rerender();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
    });
  }

  function openVersionModal(p, current) {
    const rows = (current ? current.items : []).map((it) => ({ ingredient_id: String(it.ingredient_id), quantity: String(it.quantity) }));
    if (!rows.length) rows.push({ ingredient_id: '', quantity: '' });
    openModal(`Yangi retsept: ${p.name}`, `
      <div class="field"><label for="vYield">Bir porsiyadan necha dona chiqadi</label><input class="input" id="vYield" data-f="yield_qty" inputmode="decimal" value="${esc(current ? current.yield_qty : '')}"></div>
      <div class="field"><label>Masalliqlar (1 porsiya uchun, kg/litr/dona)</label><div id="vRows" class="stack"></div>
        <button class="btn secondary small" id="vAdd" type="button" style="align-self:flex-start">+ Masalliq</button>
        <span class="hint">Go'sht uchun kg (masalan 0,1 = 100 g). Eski versiya saqlanib qoladi.</span></div>
      <div class="field"><label for="vNote">Izoh</label><input class="input" id="vNote" data-f="note" maxlength="255" placeholder="Masalan: go'sht miqdori oshirildi"></div>
      <button class="btn block" id="vSave">Versiyani saqlash</button>`, (root, close) => {
      const editor = rowEditor($('#vRows', root), rows, (r) => `
        <select class="input" data-k="ingredient_id">${ingredientOptions(r.ingredient_id)}</select>
        <input class="input" data-k="quantity" inputmode="decimal" placeholder="Miqdor" value="${esc(r.quantity)}">
        <span></span>`);
      $('#vAdd', root).addEventListener('click', () => editor.add({ ingredient_id: '', quantity: '' }));
      $('#vSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        const items = rows.filter((r) => r.ingredient_id).map((r) => ({ ingredient_id: Number(r.ingredient_id), quantity: num(r.quantity) }));
        setBusy(btn, true);
        try {
          await api('POST', `/products/${p.id}/recipe`, { yield_qty: num(f.yield_qty), note: f.note || null, items });
          toast('Yangi versiya saqlandi', 'success');
          close();
          rerender();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
    });
  }

  // ------------------------------------------------------------------ ADMIN
  async function pageAdmin() {
    const tab = state.adminTab || 'users';
    const tabs = [['users', 'Xodimlar'], ['roles', 'Rollar'], ['settings', 'Sozlamalar'], ['audit', 'Audit']];
    const bar = `<div class="seg">${tabs.map(([k, l]) => `<button data-atab="${k}" class="${tab === k ? 'active' : ''}">${l}</button>`).join('')}</div>`;
    let body = '';
    let fab = '';
    if (tab === 'users') {
      const users = await api('GET', '/admin/users');
      body = `<div class="list">${users.map((u) => `
        <button class="item" data-user="${u.id}"><div class="main"><div class="name">${esc(u.full_name)} ${u.is_active ? '' : '<span class="badge">nofaol</span>'}</div>
        <div class="meta">${esc(u.role_name)} · TG: ${u.telegram_id}${u.last_login_at ? ' · kirgan: ' + esc(dt(u.last_login_at)) : ''}</div></div><span class="badge accent">${esc(u.role_code)}</span></button>`).join('')}</div>`;
      fab = '<button class="fab" id="fabUser" aria-label="Xodim qo\'shish">+</button>';
      state.adminUsers = users;
    } else if (tab === 'roles') {
      const r = await api('GET', '/admin/roles');
      body = r.roles.map((role) => `
        <div class="card" style="margin-bottom:10px"><div class="name" style="font-weight:800">${esc(role.name)} <span class="small muted">(${esc(role.code)})</span></div>
        <div class="row" style="flex-wrap:wrap;margin-top:8px;gap:6px">${role.permissions.map((pc) => {
          const label = (r.permissions.find((x) => x.code === pc) || {}).label || pc;
          return `<span class="badge" title="${esc(label)}">${esc(pc)}</span>`;
        }).join('')}</div></div>`).join('');
    } else if (tab === 'settings') {
      const st = await api('GET', '/admin/settings');
      body = `<div class="card">
        <div class="field"><label for="sCo">Korxona nomi</label><input class="input" id="sCo" value="${esc(st.company_name)}" maxlength="150"></div>
        <div class="field"><label for="sAddr">Manzil</label><input class="input" id="sAddr" value="${esc(st.address)}" maxlength="255"></div>
        <div class="field"><label for="sPhone">Telefon</label><input class="input" id="sPhone" value="${esc(st.phone)}" maxlength="40"></div>
        <button class="btn block" id="sSaveSet">Saqlash</button></div>`;
    } else if (tab === 'audit') {
      const rows = await api('GET', '/admin/audit?limit=100');
      body = `<div class="list">${rows.map((a) => `
        <div class="item"><div class="main"><div class="name" style="font-size:14px">${esc(a.action)}</div>
        <div class="meta">${esc(a.user_name || 'tizim')} · ${esc(dt(a.created_at))} · ${esc(a.entity)}${a.entity_id ? ' #' + a.entity_id : ''}${a.ip ? ' · ' + esc(a.ip) : ''}</div>
        ${a.details ? `<div class="meta">${esc(JSON.stringify(a.details)).slice(0, 180)}</div>` : ''}</div></div>`).join('') || '<div class="muted">Yozuv yo\'q</div>'}</div>`;
    }

    view(`<div class="h-title">Admin panel</div>${bar}${body}${fab}`);
    document.querySelectorAll('[data-atab]').forEach((b) => b.addEventListener('click', () => { state.adminTab = b.dataset.atab; rerender(); }));
    document.querySelectorAll('[data-user]').forEach((b) => b.addEventListener('click', () => {
      const u = state.adminUsers.find((x) => String(x.id) === b.dataset.user);
      if (u) openUserModal(u);
    }));
    const fu = $('#fabUser'); if (fu) fu.addEventListener('click', () => openUserModal(null));
    const sv = $('#sSaveSet');
    if (sv) sv.addEventListener('click', async (e) => {
      const btn = e.currentTarget;
      setBusy(btn, true);
      try {
        await api('PUT', '/admin/settings', { company_name: $('#sCo').value, address: $('#sAddr').value, phone: $('#sPhone').value });
        toast('Sozlamalar saqlandi', 'success');
        setBusy(btn, false);
      } catch (err) { errorToast(err); setBusy(btn, false); }
    });
  }

  function openUserModal(u) {
    const roles = { owner: 'Owner (egasi)', manager: 'Menejer', cook: 'Oshpaz', accountant: 'Buxgalter' };
    openModal(u ? 'Xodimni tahrirlash' : 'Yangi xodim', `
      ${u ? '' : `<div class="field"><label for="uTg">Telegram ID</label><input class="input" id="uTg" data-f="telegram_id" inputmode="numeric"></div>`}
      <div class="field"><label for="uName">Ism</label><input class="input" id="uName" data-f="full_name" value="${esc(u?.full_name || '')}" maxlength="120"></div>
      <div class="field"><label for="uUser">Username (ixtiyoriy)</label><input class="input" id="uUser" data-f="username" value="${esc(u?.username || '')}" maxlength="64"></div>
      <div class="field"><label for="uRole">Rol</label><select class="input" id="uRole" data-f="role_code">
        ${Object.entries(roles).map(([k, v]) => `<option value="${k}" ${k === (u?.role_code || 'cook') ? 'selected' : ''}>${esc(v)}</option>`).join('')}</select></div>
      <label class="check" style="margin-bottom:14px"><input type="checkbox" data-f="is_active" ${!u || u.is_active ? 'checked' : ''}> Faol</label>
      <button class="btn block" id="uSave">Saqlash</button>
      <div class="hint" style="margin-top:8px">Oshpaz faqat ishlab chiqarish va retsept bo'limlarini ko'radi. Foyda va umumiy moliyaviy hisobot faqat owner'da.</div>`, (root, close) => {
      $('#uSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        const body = { full_name: f.full_name, username: f.username || null, role_code: f.role_code, is_active: f.is_active };
        setBusy(btn, true);
        try {
          if (u) await api('PUT', `/admin/users/${u.id}`, body);
          else await api('POST', '/admin/users', { ...body, telegram_id: Number(f.telegram_id) });
          toast('Saqlandi', 'success');
          close();
          rerender();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
    });
  }

  // ------------------------------------------------------------------ theme & start
  const THEMES = ['auto', 'light', 'dark'];
  function applyTheme(t) {
    document.documentElement.dataset.theme = t === 'auto' ? '' : t;
    if (t === 'auto') document.documentElement.removeAttribute('data-theme');
  }
  let theme = 'auto';
  try { theme = localStorage.getItem('kh-theme') || 'auto'; } catch (_) { /* yozib bo'lmasa — default */ }
  applyTheme(theme);
  $('#themeBtn').addEventListener('click', () => {
    theme = THEMES[(THEMES.indexOf(theme) + 1) % THEMES.length];
    applyTheme(theme);
    try { localStorage.setItem('kh-theme', theme); } catch (_) { /* ignore */ }
    toast(`Mavzu: ${{ auto: 'avto', light: 'yorug\'', dark: 'qorong\'i' }[theme]}`);
  });

  $('#logoutBtn').addEventListener('click', async () => {
    if (!(await confirmBox('Tizimdan chiqasizmi?'))) return;
    try { await api('POST', '/auth/logout'); } catch (_) { /* sessiya baribir tugatiladi */ }
    state.csrf = '';
    showLogin();
  });

  // Topbar: SVG ikonalar
  $('#themeBtn').innerHTML = ic('moon');
  $('#logoutBtn').innerHTML = ic('logout');

  // Telegram integratsiyasi: tema ranglari, header rangi, "Orqaga" tugmasi
  (function initTelegram() {
    const t = tg();
    if (!t || !t.initData) return;
    document.documentElement.classList.add('tg');
    const applyScheme = () => document.documentElement.classList.toggle('tg-dark', t.colorScheme === 'dark');
    applyScheme();
    try {
      t.setHeaderColor('secondary_bg_color');
      t.setBackgroundColor('secondary_bg_color');
      t.onEvent('themeChanged', applyScheme);
      t.BackButton.onClick(() => { if (history.length > 1) history.back(); else location.hash = '#/home'; });
    } catch (_) { /* eski Telegram versiyasi */ }
  })();

  bootstrap();
})();
/*KH:JS:END*/
  </script>
</body>
</html>
