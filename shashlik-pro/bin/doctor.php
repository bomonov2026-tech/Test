<?php
declare(strict_types=1);

/*
 * Tizim holati tekshiruvi: PHP, kengaytmalar, konfiguratsiya, DB, migratsiyalar, fayl ruxsatlari.
 *   php bin/doctor.php        — chiqish kodi 1 bo‘lsa, muammo bor (FAIL)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Faqat CLI.\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';

$results = [];
$add = static function (string $level, string $check, string $detail = '') use (&$results): void {
    $results[] = [$level, $check, $detail];
};

$add(PHP_VERSION_ID >= 80200 ? 'OK' : 'FAIL', 'PHP versiyasi', PHP_VERSION);
foreach (['pdo_mysql', 'mbstring', 'json', 'session', 'openssl'] as $ext) {
    $add(extension_loaded($ext) ? 'OK' : 'FAIL', "PHP kengaytma: {$ext}");
}

$configFile = (string) (getenv('SHP_CONFIG') ?: SHP_ROOT . '/config/config.php');
if (!is_file($configFile)) {
    $add('FAIL', 'config/config.php', 'Topilmadi. config/config.example.php dan nusxa oling.');
} else {
    $add('OK', 'config/config.php', 'mavjud');
    $perms = fileperms($configFile) & 0777;
    $add(($perms & 0007) === 0 ? 'OK' : 'WARN', 'config.php ruxsatlari', sprintf('%o', $perms) . ' (dunyo o‘qiy olmasligi kerak)');
}

try {
    shp_boot($configFile);
} catch (Throwable $e) {
    $add('FAIL', 'Konfiguratsiyani yuklash', $e->getMessage());
    render($results);
}

$key = (string) \App\Core\Config::get('app.app_key', '');
$add(strlen($key) >= 32 ? 'OK' : 'FAIL', 'app.app_key', strlen($key) >= 32 ? 'sozlangan' : 'kamida 32 belgi kerak');
$add(\App\Core\Config::get('app.debug') ? 'WARN' : 'OK', 'app.debug', \App\Core\Config::get('app.debug') ? 'yoqilgan (production’da o‘chiring)' : 'o‘chiq');
$add((string) \App\Core\Config::get('telegram.bot_token', '') !== '' ? 'OK' : 'WARN', 'Telegram bot token', 'Mini App uchun zarur');

foreach (['storage/logs', 'storage/uploads', 'storage/exports', 'storage/backups'] as $dir) {
    $path = SHP_ROOT . '/' . $dir;
    $add(is_dir($path) && is_writable($path) ? 'OK' : 'FAIL', "Yozish ruxsati: {$dir}");
}
$add(is_file(SHP_ROOT . '/public/.htaccess') ? 'OK' : 'WARN', 'public/.htaccess');

try {
    \App\Core\Database::pdo();
    $add('OK', 'Ma’lumotlar bazasi', 'ulanish muvaffaqiyatli');

    $migrator = new \App\Database\Migrator(SHP_ROOT . '/database/migrations');
    $applied = $migrator->applied();
    $pending = array_diff(array_keys($migrator->files()), array_keys($applied));
    $add($pending === [] ? 'OK' : 'FAIL', 'Migratsiyalar', $pending === [] ? count($applied) . ' ta qo‘llangan' : 'kutilmoqda: ' . implode(', ', $pending));

    $superAdmins = (int) \App\Core\Database::fetchValue(
        'SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code = ? AND u.is_active = 1',
        ['super_admin']
    );
    $add($superAdmins > 0 ? 'OK' : 'WARN', 'Faol Super Admin', $superAdmins > 0 ? "{$superAdmins} ta" : 'php bin/create-admin.php bilan yarating');

    $orphans = (int) \App\Core\Database::fetchValue(
        'SELECT COUNT(*) FROM role_permissions rp LEFT JOIN permissions p ON p.id = rp.permission_id WHERE p.id IS NULL'
    );
    $add($orphans === 0 ? 'OK' : 'FAIL', 'Ruxsat bog‘lanishlari (FK izchilligi)', $orphans === 0 ? 'buzilmagan' : "{$orphans} ta yetim yozuv");
} catch (Throwable $e) {
    $add('FAIL', 'Ma’lumotlar bazasi', $e->getMessage());
}

render($results);

function render(array $results): never
{
    $fail = false;
    foreach ($results as [$level, $check, $detail]) {
        $fail = $fail || $level === 'FAIL';
        echo str_pad("[{$level}]", 8), str_pad($check, 42), $detail, PHP_EOL;
    }
    exit($fail ? 1 : 0);
}
