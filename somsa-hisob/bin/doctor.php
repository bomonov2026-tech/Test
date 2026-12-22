<?php
declare(strict_types=1);

/**
 * Tekshiruv: php bin/doctor.php — sozlama, PHP kengaytmalari, baza ulanishi, shriftlar, papkalar.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Faqat CLI.');
}

define('SOMSA_ROOT', dirname(__DIR__));
require SOMSA_ROOT . '/app/bootstrap.php';

use Somsa\Core\Config;
use Somsa\Core\Database;

$ok = true;
$check = static function (string $label, bool $pass, string $hint = '') use (&$ok): void {
    $ok = $ok && $pass;
    echo ($pass ? '  [OK]   ' : '  [XATO] ') . $label . ($hint && !$pass ? " — {$hint}" : '') . "\n";
};

echo "SOMSA HISOB — tizim tekshiruvi\n";
$check('PHP >= 8.2', PHP_VERSION_ID >= 80200, 'PHP 8.2 yoki yangiroq o‘rnating');
foreach (['pdo_mysql', 'gd', 'curl', 'mbstring', 'json', 'zip', 'openssl', 'iconv'] as $ext) {
    $check("kengaytma: {$ext}", extension_loaded($ext), "php.ini / cPanel PHP Extensions da yoqing");
}
$key = (string) Config::get('app.key', '');
$check('app.key (>= 32 belgi)', strlen($key) >= 32 && !str_starts_with($key, 'CHANGE_ME'), 'openssl rand -hex 32');
$token = (string) Config::get('telegram.bot_token', '');
$check('telegram.bot_token', $token !== '' && !str_starts_with($token, 'CHANGE_ME'), 'BotFather tokenini kiriting');
$channel = (string) Config::get('telegram.channel_id', '');
$check('telegram.channel_id', $channel !== '' && !str_starts_with($channel, '@CHANGE_ME'), 'kanal @username yoki -100… ID');
$storage = (string) Config::get('paths.storage');
$check('storage papkasi yozilishi mumkin', is_dir($storage) && is_writable($storage), "chmod 750 {$storage}");
$check('shriftlar (app/resources/fonts)', is_file(SOMSA_ROOT . '/app/resources/fonts/DejaVuSans.ttf'), 'fayllarni yuklang');

try {
    $version = (string) Database::value('SELECT VERSION()');
    $check("MySQL ulanishi ({$version})", true);
    $tables = (int) Database::value("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'");
    $check('sxema o‘rnatilgan (users jadvali)', $tables === 1, 'php bin/migrate.php ni ishga tushiring');
    $admins = (int) Database::value("SELECT COUNT(*) FROM users WHERE role = 'admin'");
    $check('hisobchi (admin) yaratilgan', $admins >= 1, 'php bin/create_admin.php --name="..."');
} catch (\Throwable $e) {
    $check('MySQL ulanishi', false, 'config/config.php dagi db sozlamalarini tekshiring');
}

echo $ok ? "\nHammasi tayyor.\n" : "\nXatolarni tuzating va qayta ishga tushiring.\n";
exit($ok ? 0 : 1);
