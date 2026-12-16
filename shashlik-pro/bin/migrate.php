<?php
declare(strict_types=1);

/*
 * Migratsiya va seed.
 *   php bin/migrate.php            — yangi migratsiyalarni qo‘llash + standart ma’lumotlar
 *   php bin/migrate.php --status   — qaysi migratsiyalar qo‘llangani
 * Konfiguratsiya: config/config.php (yoki SHP_CONFIG muhit o‘zgaruvchisi bilan boshqa yo‘l).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Faqat CLI.\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';
shp_boot((string) (getenv('SHP_CONFIG') ?: SHP_ROOT . '/config/config.php'));

use App\Database\Migrator;
use App\Database\Seeders\DatabaseSeeder;

$migrator = new Migrator(SHP_ROOT . '/database/migrations');

if (in_array('--status', $argv, true)) {
    $applied = $migrator->applied();
    foreach ($migrator->files() as $name => $path) {
        $state = isset($applied[$name]) ? 'qo‘llangan' : 'KUTILMOQDA';
        echo str_pad($name, 40), $state, PHP_EOL;
    }
    exit(0);
}

try {
    $ran = $migrator->migrate();
    DatabaseSeeder::run();
} catch (Throwable $e) {
    fwrite(STDERR, 'XATO: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

echo $ran === [] ? "Yangi migratsiya yo‘q.\n" : 'Qo‘llandi: ' . implode(', ', $ran) . "\n";
echo "Standart rollar va sozlamalar yangilandi.\n";
exit(0);
